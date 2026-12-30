# Gazin Eventos (SIPAT 2027)

Contexto para o Claude e para quem assumir o projeto. Instalação e uso estão no [README.md](README.md).

O projeto passa de um aprendiz para outro, às vezes a cada dia. **Ao terminar o trabalho, atualize as seções "Situação" e "Histórico" deste arquivo.** Responda em português e explique sem supor experiência com PHP, Docker ou Git.

## O que foi pedido

Vinicius, da T.I., pediu:

- QR Code que o funcionário lê no celular e abre um formulário com nome, CPF, departamento, assinatura e checkbox "Eu concordo que estou presente no evento...";
- área administrativa simples para sortear brindes entre quem preencheu a lista;
- tela com o nome do sorteado e o brinde, **com todos aparecendo de uma vez**. O sorteio por brinde veio depois, então mantenha também a opção de sortear tudo junto.

## Situação

Atualizado em 30/12/2026. Tudo o que foi pedido funciona no ambiente local. Falta:

- [ ] Hospedar com HTTPS e PostgreSQL (depende da T.I.). O servidor do `compose.yaml` é só para desenvolvimento.
- [ ] Preencher `GAZIN_BASE_URL` com o endereço final **antes** de imprimir o QR Code.
- [ ] Trocar a lista provisória de [src/departamentos.php](src/departamentos.php) pela oficial. Os nomes atuais são genéricos.
- [ ] Testar em celulares de verdade: leitura do QR Code e assinatura com o dedo (Android e iPhone).
- [ ] Testar o telão no projetor e no som do local. Os sons foram disparados nos testes, mas a qualidade precisa ser ouvida.
- [ ] Colocar o logo oficial. O atual é genérico, feito em CSS (`brand()` em `src/views.php`).
- [ ] Confirmar com o responsável pela LGPD quem acessa e por quanto tempo guardar CPF e assinatura.
- [ ] Confirmar se o CSV precisa ter CPF. Hoje sai só nome, departamento e horário.
- [ ] Testar muitos envios de presença ao mesmo tempo no servidor definitivo. O servidor local atendeu 7.500 envios sem falha, mas o definitivo será outro.

Na hospedagem, confira o bloqueio de login: ele usa `REMOTE_ADDR`, e atrás de um proxy todos podem parecer o mesmo endereço.

## Comandos

```powershell
docker compose up -d                                   # ligar
docker compose stop                                    # desligar, mantendo os dados
docker compose exec web php bin/setup.php schema       # criar ou atualizar as tabelas
docker compose exec web php -l src/arquivo.php         # conferir a sintaxe
docker compose logs web --tail 50                      # ver erros
```

Site em http://127.0.0.1:8000/. Alterações em PHP, CSS e JS valem ao recarregar a página, sem reiniciar.

**`docker compose down -v` apaga o banco.** Não use sem a pessoa pedir.

Cada computador tem o próprio `.env`, banco e senha do painel. Nada disso vai para o Git. Para trocar uma senha esquecida, rode de novo o comando `admin` do README.

## Onde fica cada coisa

PHP 8.2+ sem framework, PostgreSQL, JavaScript e CSS puros. Não há etapa de build.

| Arquivo | Conteúdo |
|---|---|
| `public/index.php` | Entrada única. O parâmetro da URL escolhe a página |
| `src/bootstrap.php` | Configuração, banco, sessão e funções básicas |
| `src/actions.php` | Login, criar, alterar e excluir evento |
| `src/attendance.php` | Validar, gravar, filtrar e exportar presenças |
| `src/draw.php` | Regras do sorteio |
| `src/stage.php` | Telas do telão, dados que ele consulta e aviso de que está aberto |
| `src/views.php` | Páginas públicas, login, cartaz e cabeçalho do HTML |
| `src/stage-view.php` | HTML do telão |
| `src/admin-view.php` | Painel: menu, topo do evento e Dashboard |
| `src/admin-new-event-view.php` | Tela de novo evento e de duplicar |
| `src/admin-attendance-view.php` | Aba Lista de presença |
| `src/admin-draw-view.php` | Aba Sorteio |
| `src/admin-stage-view.php` | Aba Telão: escolha da tela e mensagem |
| `src/departamentos.php` | Lista do botão "Adicionar todos" |
| `public/assets/app.js` | Comum a todas as páginas |
| `public/assets/attendance.js` | CPF e assinatura |
| `public/assets/admin.js` | Modal, avisos, abas e atualização sem recarregar |
| `public/assets/new-event.js` | Calendário e departamentos |
| `public/assets/stage.js` | Telão: consulta ao servidor e troca de telas |
| `public/assets/stage-draw.js` | Telão: apresentação do sorteio (roleta e suspense) |
| `public/assets/stage-effects.js` | Telão: som, confete e tamanho das letras |
| `public/assets/wheel.js` | Desenho da roleta |
| `public/assets/app.css` | Todo o visual, dividido em seções comentadas |
| `public/assets/qrcode.js` | Biblioteca pronta que gera o QR Code. Não altere |
| `bin/setup.php` | Instalação: tabelas e acesso ao painel |
| `database/001_gazin_eventos.sql` | Tabelas. Pode ser executado de novo sem perder dados |

`pageScripts()`, em `src/views.php`, define quais scripts cada página carrega.

## Como funciona

**Estados do evento:** `open` (recebendo presenças) → `closed` (lista encerrada, sorteio liberado) → `drawn` (finalizado). Dá para reabrir a lista só enquanto ninguém foi sorteado.

**Sorteio:** o servidor escolhe o ganhador com `random_int` e grava antes de o telão mostrar. Cada sorteio é um `lote` em `gazin_eventos_resultados`, e o telão pede sempre o próximo lote que ainda não apresentou. Quem ganhou não participa dos seguintes. Resultado sem brinde é suplente. O sorteio não pode ser refeito: isso é proposital.

**Telão:** consulta o servidor a cada segundo. O navegador só libera som depois de um clique ("Ativar som") e pausa animações em abas escondidas; por isso o sorteio espera a aba aparecer. O painel mostra o ganhador antes do telão, então projete só o telão.

**Roleta:** o ganhador já está gravado, mas a roleta só gira quando alguém clica nela ou em "Girar a roleta", no telão. Com vários ganhadores, é um clique para cada. Durante a apresentação, `stage.js` põe `&lote=N` na URL: se a página for atualizada, o sorteio é apresentado de novo em vez de ser pulado. A tela só volta aos ganhadores quando `throwConfetti()` termina, ou seja, quando a última peça sai da tela.

**Tela do telão:** o organizador escolhe na aba Telão (`telao_tela` e `telao_mensagem` no evento; opções em `SCREENS`, em `src/stage.php`). `currentScreen()` decide a tela que vale agora. Quando a escolhida não está disponível, ou o valor é `auto`, o telão acompanha o evento: QR Code, espera e ganhadores. Todo sorteio volta o valor para `auto`, que é interno e não aparece no painel. Para criar outra tela, inclua em `SCREENS` e `screenAvailable()`, em `src/stage.php`, no HTML de `stage-view.php` e em `render()`, no `stage.js`.

**Lista de presença:** 18 pessoas por página (`ATTENDANCE_PAGE`). As ordens ficam em `ATTENDANCE_ORDERS`, em `src/attendance.php`, e valem também para o CSV.

**Desenho da roleta:** `wheel.js` calcula o raio para o maior nome caber na fatia. Com muitos nomes, a roleta cresce e passa das bordas da tela em vez de diminuir a letra. Cada nome é escrito uma vez só em uma imagem de apoio, e a cada quadro só se giram os recortes: escrever as letras giradas a cada quadro baixava a animação para 12 quadros por segundo. O giro é medido em nomes, não em voltas, para não ficar rápido demais.

**Cor dos ganhadores:** cada brinde tem uma de 6 cores (`cor`, em `winners()`; classes `prize-1` a `prize-5` no CSS, e a 0 é a padrão). A partir do sétimo brinde as cores se repetem.

**Telão obrigatório:** `stage.js` avisa o servidor a cada 5 segundos e ao fechar a página (`telao_visto_em` no evento). Sem aviso nos últimos 70 segundos, `updateEvent()` recusa sortear e o painel bloqueia os botões. Se o telão cair sem avisar (queda de rede ou energia), a liberação pode demorar esses 70 segundos para ser retirada. **Finalizar sorteio** não exige telão.

**Painel sem recarregar:** `admin.js` envia o formulário, recebe a página completa e troca só as partes que mudaram. Ao criar uma parte que muda com as ações, inclua o seletor em `updateEvent()`.

**Atualização automática:** `checkEvent()`, em `admin.js`, consulta `?evento=...&situacao=1` a cada 2 segundos. Quando alguém registra presença, `attendanceVersion()` muda e o painel troca as partes marcadas com `data-live`. Ela espera se houver modal aberto ou ação em andamento, e não mexe nos campos de busca. Para uma parte nova acompanhar as presenças, ponha nela um `data-live` com nome único. O telão atualiza a contagem na própria consulta.

**Data do evento:** não pode ser anterior a hoje, também ao duplicar. `createEvent()` recusa e o calendário (`new-event.js`) bloqueia os dias passados. "Hoje" vem de `today()`, no fuso configurado.

**Texto do checkbox:** é montado em `createEvent()` e fica salvo no evento e em cada presença. Mudar o código só vale para eventos novos.

## Regras ao alterar

- **Nada de `style="..."` nem `<script>` dentro do HTML:** a Content-Security-Policy de `index.php` bloqueia. Use os arquivos de `public/assets/`.
- Mostre dados com `e()` no PHP e `textContent` (ou `element()`) no JavaScript. Nunca use `innerHTML` com o que as pessoas digitam.
- Passe valores ao SQL sempre por `query($sql, [$valores])`.
- Todo formulário do painel precisa de `csrfField()`. Ação perigosa precisa de `confirmation()`.
- Mudança no banco: acrescente ao fim do SQL um comando que possa rodar duas vezes (`ADD COLUMN IF NOT EXISTS`) e avise que é preciso rodar `setup.php schema`.
- Algumas regras existem no PHP e no JavaScript e devem ser iguais:
  - separação de departamentos: `splitDepartments()` e `separator`, em `new-event.js`;
  - cards dos ganhadores: `winnerCards()` e `render()`, em `stage.js`;
  - textos do telão (contagem, título e situação): `attendanceLabel()`, `screenPage()` e `screenStatus()`, com `render()`, em `stage.js`, e `showScreenStatus()`, em `admin.js`;
  - limite de 10 unidades na roleta: `drawPrize()` e `limitUnits()`, em `admin.js`.
- Ação nova do painel: trate em `updateEvent()`, no PHP, diga a aba dela no `match` de `public/index.php` e inclua em `LIVE_ACTIONS`, em `admin.js`, para não recarregar a página.
- Número inteiro vindo de formulário ou da URL: use `positiveInt()`. Data na tela: `formatDate()` ou `dateLabel()`.
- Cores: use a paleta do Move Car (`@gazin/design-system`), pelas variáveis no topo do `app.css`, como `var(--blue)`. Azul principal `#0B109F`, azul escuro `#070A5F`, azul claro `#D1D6FF`, fundo `#F4F4F7`.
- Não coloque senhas, CPFs reais ou o conteúdo do `.env` no código, no Git ou neste arquivo. Teste com nomes e CPFs fictícios.
- Não há testes automáticos no repositório. Depois de mudar, percorra criar evento → registrar presença → encerrar → sortear com o telão aberto, e confira também em largura de celular. Faça isso em um evento de teste e apague só ele.

## Histórico

### 30/12/2026

O projeto já tinha formulário, assinatura, painel, sorteio de todos os brindes de uma vez e telão simples. Neste dia foram feitos:

- **Ambiente:** `compose.yaml` com PHP e PostgreSQL, `.env.example` e instruções no README.
- **Visual:** cores da Gazin, tela inicial, página do QR Code e formulário novos.
- **Novo evento:** tela centralizada, calendário próprio, departamentos por vírgula, ponto, ponto e vírgula ou linha, "Adicionar todos" e "Remover todos".
- **Painel:** abas Dashboard, Sorteio, Telão e Lista de presença; modal de confirmação; avisos temporários no canto; ações e filtros sem recarregar.
- **Sorteio:** escolha do brinde e da quantidade, modos roleta e suspense, som, confete e nome grande. O banco ganhou as colunas `lote` e `modo`.
- **Verificação do telão:** só é possível sortear com o telão do evento aberto. O banco ganhou a coluna `telao_visto_em`.
- **Roleta manual e transições:** botão "Girar a roleta" no telão, anúncio do brinde antes da roleta e telas que mudam aos poucos. Os ganhadores só voltam quando o confete acaba.
- **Aba Telão:** escolha da tela, mensagem escrita pelo organizador e tela de encerramento. O banco ganhou as colunas `telao_tela` e `telao_mensagem`.
- **Atualização automática:** presenças novas aparecem sozinhas no Dashboard, na lista e no telão.
- **Lista de presença:** ordem alfabética ou de registro, 18 por página e paginação numerada. Barras de rolagem no estilo do site.
- **Roleta e ganhadores:** roleta legível com centenas de nomes, e cards numerados com uma cor por brinde.
- **Telão e cartaz:** QR Code maior, com opção de ampliar em tela cheia. Cartaz A4 só com o essencial.
- **Data do evento:** não é mais possível criar evento com data passada.
- **Texto do checkbox:** trocado para "Eu concordo que estou presente no evento...", como no pedido.
- **Código:** separado em arquivos por assunto e comentado. Uma revisão removeu sobras e repetições, separou as telas do telão (`stage.php`, `stage-draw.js`, `stage-effects.js`) e as do painel, e reorganizou o CSS, sem mudar o visual nem o funcionamento.
