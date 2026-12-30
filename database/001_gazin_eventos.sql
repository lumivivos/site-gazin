-- Tabelas do Gazin Eventos. Pode ser executado de novo: só cria o que falta e não apaga dados.
-- Mudança nova entra no fim, antes do COMMIT, com um comando que possa rodar duas vezes (ADD COLUMN IF NOT EXISTS).
-- O nome 'gazin_eventos' entre aspas é trocado por bin/setup.php quando o schema configurado é outro.

BEGIN;

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_catalog.pg_namespace WHERE nspname = 'gazin_eventos') THEN
        CREATE SCHEMA "gazin_eventos";
    END IF;
END
$$;

SET LOCAL search_path TO "gazin_eventos", pg_catalog;

-- Quem acessa o painel. A senha é guardada só como hash.
CREATE TABLE IF NOT EXISTS gazin_eventos_administradores (
    usuario varchar(80) PRIMARY KEY,
    senha_hash varchar(255) NOT NULL
);

-- Senhas erradas por endereço, para bloquear por 15 minutos depois de 8 erros.
CREATE TABLE IF NOT EXISTS gazin_eventos_tentativas_login (
    origem varchar(64) PRIMARY KEY,
    quantidade integer NOT NULL CHECK (quantidade > 0),
    inicio timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Estado do evento: sem encerrado_em, recebe presenças; com encerrado_em, pode sortear; com sorteado_em, está finalizado.
-- codigo vai no link do QR Code e codigo_telao no link do telão. Quem tem um não descobre o outro.
CREATE TABLE IF NOT EXISTS gazin_eventos_eventos (
    id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    codigo varchar(32) NOT NULL UNIQUE,
    codigo_telao varchar(32) NOT NULL UNIQUE,
    nome varchar(140) NOT NULL,
    data_evento date NOT NULL,
    texto_presenca text NOT NULL,
    criado_em timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    encerrado_em timestamptz,
    sorteado_em timestamptz,
    CHECK (sorteado_em IS NULL OR encerrado_em IS NOT NULL)
);

-- Departamentos de cada evento.
CREATE TABLE IF NOT EXISTS gazin_eventos_departamentos (
    id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    evento_id bigint NOT NULL REFERENCES gazin_eventos_eventos (id),
    nome varchar(100) NOT NULL,
    UNIQUE (evento_id, nome),
    UNIQUE (evento_id, id)
);

-- Lista de presença. Cada CPF entra uma vez por evento. A assinatura é uma lista de traços com pontos [x, y] de 0 a 1000.
-- texto_confirmado guarda o texto aceito pela pessoa, mesmo que o do evento mude.
CREATE TABLE IF NOT EXISTS gazin_eventos_presencas (
    id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    evento_id bigint NOT NULL REFERENCES gazin_eventos_eventos (id),
    departamento_id bigint NOT NULL,
    nome varchar(140) NOT NULL,
    cpf varchar(11) NOT NULL CHECK (cpf ~ '^[0-9]{11}$'),
    assinatura jsonb NOT NULL CHECK (jsonb_typeof(assinatura) = 'array'),
    texto_confirmado text NOT NULL,
    registrado_em timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (evento_id, departamento_id) REFERENCES gazin_eventos_departamentos (evento_id, id),
    UNIQUE (evento_id, cpf),
    UNIQUE (evento_id, id)
);

-- Brindes de cada evento.
CREATE TABLE IF NOT EXISTS gazin_eventos_brindes (
    id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    evento_id bigint NOT NULL REFERENCES gazin_eventos_eventos (id),
    nome varchar(120) NOT NULL,
    quantidade integer NOT NULL CHECK (quantidade > 0),
    UNIQUE (evento_id, id)
);

-- Ganhadores na ordem do sorteio. Cada presença só pode sair uma vez por evento.
CREATE TABLE IF NOT EXISTS gazin_eventos_resultados (
    evento_id bigint NOT NULL REFERENCES gazin_eventos_eventos (id),
    ordem integer NOT NULL CHECK (ordem > 0),
    presenca_id bigint NOT NULL,
    brinde_id bigint,
    PRIMARY KEY (evento_id, ordem),
    UNIQUE (evento_id, presenca_id),
    FOREIGN KEY (evento_id, presenca_id) REFERENCES gazin_eventos_presencas (evento_id, id),
    FOREIGN KEY (evento_id, brinde_id) REFERENCES gazin_eventos_brindes (evento_id, id)
);

-- Um resultado sem brinde representa um suplente. A alteração também atualiza instalações existentes.
ALTER TABLE gazin_eventos_resultados ALTER COLUMN brinde_id DROP NOT NULL;

-- Cada sorteio de brinde é um lote, com o modo de apresentação usado no telão.
ALTER TABLE gazin_eventos_resultados ADD COLUMN IF NOT EXISTS lote integer NOT NULL DEFAULT 1;
ALTER TABLE gazin_eventos_resultados ADD COLUMN IF NOT EXISTS modo varchar(10) NOT NULL DEFAULT 'suspense';

-- Último sinal do telão. O sorteio só é liberado com o telão aberto.
ALTER TABLE gazin_eventos_eventos ADD COLUMN IF NOT EXISTS telao_visto_em timestamptz;

-- Tela escolhida pelo organizador para o telão. As opções ficam em SCREENS, em src/stage.php.
ALTER TABLE gazin_eventos_eventos ADD COLUMN IF NOT EXISTS telao_tela varchar(12) NOT NULL DEFAULT 'auto';

-- Mensagem escrita pelo organizador para aparecer no telão.
ALTER TABLE gazin_eventos_eventos ADD COLUMN IF NOT EXISTS telao_mensagem varchar(200) NOT NULL DEFAULT '';

COMMIT;
