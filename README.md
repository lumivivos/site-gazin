# Gazin Eventos

Lista de presença com QR Code, assinatura no celular ou no computador, painel de administração e telão de sorteio. A aplicação roda em PHP e PostgreSQL, com JavaScript e CSS próprios.

Para continuar o desenvolvimento, leia o [CLAUDE.md](CLAUDE.md): ele traz o que falta fazer, onde fica cada coisa, as regras do código e o histórico de mudanças.

## Instalação

1. Use PHP 8.2 ou superior com as extensões `pdo_pgsql` e `iconv`. Aponte a raiz pública da hospedagem para a pasta `public/`.
2. Copie `config.example.json` para `config.local.json` e informe o banco em `dsn`, o usuário em `user` e a senha em `password`. Na hospedagem também é possível configurar `GAZIN_DB_DSN`, `GAZIN_DB_USER` e `GAZIN_DB_PASSWORD`. Mantenha o arquivo local fora do controle de versão.
3. Execute [database/001_gazin_eventos.sql](database/001_gazin_eventos.sql) no banco escolhido ou rode `php bin/setup.php schema`. O SQL usa `gazin_eventos` como schema padrão. Para instalar em um schema já existente, defina `schema` (ou `GAZIN_DB_SCHEMA`) e use o comando PHP. A conta de instalação precisa de `USAGE` e `CREATE` no schema de destino ou de `CREATE` no banco para abrir um schema novo. Todas as tabelas e sequências da aplicação usam o prefixo `gazin_eventos_`.
4. Defina temporariamente `GAZIN_ADMIN_PASSWORD` com a senha do painel e rode `php bin/setup.php admin organizador`. O comando guarda o hash da senha no banco. Remova a variável após o comando. A senha aceita de 12 a 72 bytes e é independente da senha do PostgreSQL.
5. Configure `base_url` (ou `GAZIN_BASE_URL`) com a URL HTTPS de acesso ao evento, por exemplo `https://eventos.exemplo.com.br/`. Em produção, essa URL é a que o QR Code usa, inclusive se o painel for aberto por um endereço interno. A opção `timezone` usa `America/Sao_Paulo` por padrão.

O SQL é uma instalação inicial vazia. CPF, assinatura, credenciais, eventos e resultados ficam no banco configurado na aplicação.

Em uma instalação existente, execute o SQL atualizado ou rode `php bin/setup.php schema` novamente para habilitar suplentes, o sorteio por brinde, a verificação do telão, a escolha da tela e a mensagem. Os resultados de sorteios anteriores continuam disponíveis.

Se a hospedagem separar as contas do banco, use a conta de instalação para rodar os passos 3 e 4. A conta da aplicação precisa de `USAGE` no schema e nas sequências. Nas tabelas com prefixo `gazin_eventos_`, conceda leitura em `administradores`, leitura, inserção e exclusão em `departamentos`, `presencas` e `resultados`, e leitura, inserção, atualização e exclusão em `tentativas_login`, `brindes` e `eventos`.

## Executar com Docker

É o caminho mais simples para desenvolver, porque já traz o PHP com `pdo_pgsql` e um PostgreSQL só do projeto. Com o Docker aberto, copie o modelo e troque a senha no `.env` criado (ele fica fora do Git).

```powershell
Copy-Item .env.example .env
```

Na primeira vez, suba os containers, instale as tabelas e crie o acesso ao painel. No PowerShell:

```powershell
docker compose up -d --build
docker compose exec web php bin/setup.php schema
$env:GAZIN_ADMIN_PASSWORD = 'senha_do_painel_com_12_ou_mais'
docker compose exec -e GAZIN_ADMIN_PASSWORD web php bin/setup.php admin organizador
Remove-Item Env:GAZIN_ADMIN_PASSWORD
```

Abra [http://127.0.0.1:8000/](http://127.0.0.1:8000/). Nos dias seguintes basta `docker compose up -d`, e `docker compose stop` para parar. Os dados ficam no volume `dados`; `docker compose down -v` apaga tudo. O `.env` e o banco são de cada computador, então cada pessoa cria os seus. O servidor só aceita acesso da própria máquina e serve para desenvolvimento, não para o evento.

## Executar localmente sem Docker

Com a conexão e as tabelas prontas, inicie o servidor de desenvolvimento na raiz do projeto.

```sh
php -S 127.0.0.1:8000 -t public
```

Abra [http://127.0.0.1:8000/](http://127.0.0.1:8000/) para acessar a página pública. Use **Registrar presença** para escolher um evento aberto e **Administração** para abrir a tela de login do painel. Para testar o QR Code com um celular, use uma URL que o aparelho consiga acessar.

Se o PHP instalado no Windows tiver o driver PostgreSQL disponível na pasta `ext`, mas desativado no `php.ini`, o PowerShell pode carregá-lo para esse processo.

```powershell
$phpExt = Join-Path (Split-Path (Get-Command php).Source) 'ext'
php -d "extension_dir=$phpExt" -d extension=pdo_pgsql -S 127.0.0.1:8000 -t public
```

## Usar no evento

O painel de cada evento tem quatro abas: **Dashboard** (próximo passo, números e QR Code), **Sorteio**, **Telão** e **Lista de presença**. As presenças novas aparecem sozinhas, sem recarregar a página.

1. Crie o evento com nome, data e departamentos. Copie o link ou imprima o cartaz pelo painel.
2. Abra o telão para exibir o QR Code e acompanhar o total de presenças. O QR leva à página do evento. Ao tocar em **Registrar presença**, o funcionário abre o formulário e pode assinar com dedo, mouse ou trackpad.
3. Cadastre os brindes e clique em **Encerrar lista de presença**. Abra o telão e clique em **Ativar som** nele: sem o telão aberto, os botões de sortear ficam bloqueados. Escolha o brinde, a quantidade e o modo (**Roleta** ou **Suspense**) e clique em **Sortear brinde**. Na roleta, clique em **Girar a roleta** no telão, uma vez para cada ganhador. Quem já ganhou não participa dos próximos. Também é possível sortear de uma vez tudo o que resta. No fim, clique em **Finalizar sorteio** e indique os suplentes, se quiser.
   Na aba **Telão**, você escolhe o que o público vê: Abertura, QR Code, Espera, Roleta, Ganhadores, Encerramento ou uma mensagem escrita na hora. Ao encerrar a lista e ao sortear, o telão muda sozinho.
4. Volte ao painel ou ao telão para consultar o resultado salvo. A ficha no painel administrativo mostra o CPF, a assinatura e o texto aceito pelo participante.
5. Para remover um evento, clique em **Excluir evento** no fim do painel desse evento e confirme. O painel apaga a lista de presença, os brindes e os resultados vinculados.

Na lista de presença, busque por nome, filtre por departamento e ordene por horário de registro ou em ordem alfabética. São 18 pessoas por página. **Exportar CSV** baixa todos os registros correspondentes aos filtros, na ordem escolhida, com nome, departamento e horário, em um formato que abre no Excel.

Na criação do evento, os departamentos podem ser separados por vírgula, ponto, ponto e vírgula ou quebra de linha. O botão **Adicionar todos** usa a lista de [src/departamentos.php](src/departamentos.php), que é provisória, somada aos departamentos de eventos anteriores.

**Duplicar evento** abre uma cópia dos departamentos para revisão e reaproveita os brindes. Escolha a data e crie a cópia para gerar outro QR Code e uma lista vazia.

Antes de sortear, você pode indicar a quantidade de suplentes entre os participantes que sobrarem depois de distribuir os brindes. Os suplentes ficam em ordem de sorteio no painel administrativo. No telão, use **Modo compacto** para ajustar a grade. O modo começa ativo a partir de dez ganhadores.
