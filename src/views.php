<?php
declare(strict_types=1);

function pageStart(string $title, string $class = ''): void
{
    ?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f5f5f0">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($title) ?> · Gazin Eventos</title>
    <link rel="stylesheet" href="assets/app.css">
    <script src="assets/qrcode.js" defer></script>
    <script src="assets/app.js" defer></script>
</head>
<body class="<?= e($class) ?>">
    <?php
}

function pageEnd(): void
{
    echo '</body></html>';
}

function brand(): void
{
    ?><span class="brand"><span class="brand-mark" aria-hidden="true"><i></i><i></i><i></i></span><span>Gazin <b>Eventos</b></span></span><?php
}

function csrfField(): void
{
    ?><input type="hidden" name="csrf" value="<?= e(csrf()) ?>"><?php
}

function alertBox(?array $notice): void
{
    if ($notice) {
        ?><p class="notice<?= $notice['error'] ? ' error' : '' ?>" role="<?= $notice['error'] ? 'alert' : 'status' ?>"><?= e($notice['text']) ?></p><?php
    }
}

function visitorHeader(bool $showBack = false): void
{
    ?>
    <header class="visitor-header">
        <?php brand(); ?>
        <?php if ($showBack): ?>
            <a class="visitor-back" href="<?= e(linkTo()) ?>"><span aria-hidden="true">←</span> Voltar ao início</a>
        <?php endif; ?>
    </header>
    <?php
}

function messagePage(string $title, string $copy, int $status): void
{
    http_response_code($status);
    pageStart($title, 'visitor');
    ?>
    <main class="visitor-shell">
        <?php visitorHeader(true); ?>
        <section class="visitor-card receipt">
            <h1><?= e($title) ?></h1>
            <p><?= e($copy) ?></p>
        </section>
    </main>
    <?php
    pageEnd();
}

function landingPage(): void
{
    pageStart('Início', 'visitor');
    ?>
    <main class="visitor-shell presence-shell">
        <?php visitorHeader(); ?>
        <section class="presence-intro">
            <h1>Lista de presença</h1>
            <p>Tenha seu CPF em mãos. Depois de escolher o evento, você poderá preencher a lista de presença e assinar na tela.</p>
            <div class="presence-links">
                <a class="button primary" href="<?= e(linkTo(['participar' => '1'])) ?>">Registrar presença <span aria-hidden="true">→</span></a>
            </div>
        </section>
        <footer class="visitor-footer"><a href="<?= e(linkTo(['painel' => '1'])) ?>">Administração</a></footer>
    </main>
    <?php
    pageEnd();
}

function availableEventsPage(array $events): void
{
    $title = $events ? 'Escolha o evento' : 'Nenhuma lista aberta no momento';
    pageStart('Registrar presença', 'visitor');
    ?>
    <main class="visitor-shell presence-shell">
        <?php visitorHeader(true); ?>
        <section class="presence-intro">
            <h1><?= e($title) ?></h1>
            <?php if (!$events): ?>
                <p>As listas aparecem aqui quando a organização libera o registro. Se você já está no evento, confirme com a equipe quando poderá assinar.</p>
                <div class="presence-links">
                    <a class="button secondary" href="<?= e(linkTo(['participar' => '1'])) ?>">Verificar novamente</a>
                </div>
            <?php else: ?>
                <ul class="public-events">
                    <?php foreach ($events as $event): ?>
                        <li><a href="<?= e(linkTo(['presenca' => $event['codigo'], 'formulario' => '1'])) ?>">
                            <span><strong><?= e($event['nome']) ?></strong><time datetime="<?= e($event['data_evento']) ?>"><?= e(dateLabel($event['data_evento'])) ?></time></span>
                            <span aria-hidden="true">→</span>
                        </a></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </main>
    <?php
    pageEnd();
}

function loginPage(?array $notice): void
{
    pageStart('Acesso ao painel', 'login');
    ?>
    <main class="login-shell">
        <div class="login-intro">
            <?php brand(); ?>
            <div class="login-intro-copy">
                <p class="eyebrow">Organização de eventos</p>
                <h1>Presença <br>e sorteios</h1>
            </div>
            <div class="login-pattern" aria-hidden="true"><i></i><i></i><i></i></div>
        </div>
        <div class="login-main">
            <form method="post" action="<?= e(linkTo(['painel' => '1'])) ?>" class="login-form form-stack">
                <?php csrfField(); ?>
                <input type="hidden" name="acao" value="entrar">
                <div><h2>Acessar painel</h2><p class="muted">Entre com seu usuário de administração.</p></div>
                <?php alertBox($notice); ?>
                <label>Usuário<input name="usuario" autocomplete="username" maxlength="80" required></label>
                <label>Senha<input type="password" name="senha" autocomplete="current-password" required></label>
                <button class="button primary wide" type="submit">Entrar <span aria-hidden="true">→</span></button>
                <a class="login-back" href="<?= e(linkTo()) ?>">Voltar à página de presença</a>
            </form>
        </div>
    </main>
    <?php
    pageEnd();
}

function attendancePage(array $event, array $departments, bool $received, bool $showForm, ?string $error): void
{
    $state = eventState($event);
    $showIntro = !$received && ($state !== 'open' || !$showForm);
    pageStart('Lista de presença', 'visitor');
    ?>
    <main class="visitor-shell<?= $showIntro ? ' presence-shell' : '' ?>">
        <?php visitorHeader(true); ?>
        <section class="<?= $showIntro ? 'presence-intro' : 'visitor-card' ?>">
            <header class="<?= $showIntro ? 'presence-heading' : 'visitor-title' ?>">
                <p class="eyebrow"><time datetime="<?= e($event['data_evento']) ?>"><?= e(dateLabel($event['data_evento'])) ?></time></p>
                <h1><?= e($event['nome']) ?></h1>
            </header>
            <?php if ($received): ?>
                <div class="receipt" role="status">
                    <span class="receipt-mark" aria-hidden="true">✓</span>
                    <h2>Presença registrada</h2>
                    <p>Seu registro foi recebido. Você já pode fechar esta página.</p>
                </div>
            <?php elseif ($state !== 'open'): ?>
                <h2>Lista de presença encerrada</h2>
                <p>O período para registrar presença neste evento terminou. Se você participou e ficou com alguma dúvida sobre o registro, fale com a equipe do evento.</p>
            <?php elseif (!$showForm): ?>
                <p>Você vai informar seu nome, CPF e departamento e assinar na tela. No celular, pode assinar com o dedo. No computador, use o mouse.</p>
                <div class="presence-links">
                    <a class="button primary" href="<?= e(linkTo(['presenca' => $event['codigo'], 'formulario' => '1'])) ?>">Registrar presença <span aria-hidden="true">→</span></a>
                </div>
            <?php else: ?>
                <form method="post" class="form-stack attendance-form">
                    <?php csrfField(); ?>
                    <?php if ($error) { alertBox(['text' => $error, 'error' => true]); } ?>
                    <label for="nome">Nome completo
                        <input id="nome" name="nome" autocomplete="name" maxlength="140" value="<?= e(input($_POST, 'nome')) ?>" required>
                    </label>
                    <div class="form-columns">
                        <label for="cpf">CPF
                            <input id="cpf" name="cpf" data-cpf type="text" inputmode="numeric" placeholder="000.000.000-00" maxlength="14" value="<?= e(input($_POST, 'cpf')) ?>" required>
                        </label>
                        <div class="field">
                            <label for="departamento">Departamento</label>
                            <select id="departamento" name="departamento" required>
                                <option value="">Selecione</option>
                                <?php foreach ($departments as $department): ?>
                                    <option value="<?= e($department['id']) ?>" <?= input($_POST, 'departamento') === (string) $department['id'] ? 'selected' : '' ?>><?= e($department['nome']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="signature-field" data-signature>
                        <div class="signature-heading">
                            <strong id="signature-title">Assinatura</strong>
                            <button class="text-button" data-signature-clear type="button">Limpar assinatura</button>
                        </div>
                        <canvas aria-labelledby="signature-title signature-help" tabindex="0"></canvas>
                        <input type="hidden" name="assinatura" value="<?= e(signatureJson(input($_POST, 'assinatura'))) ?>">
                        <p class="help" id="signature-help" aria-live="polite">Assine com o dedo ou clique e arraste com o mouse.</p>
                    </div>
                    <label class="checkbox">
                        <input type="checkbox" name="confirmacao" value="sim" <?= input($_POST, 'confirmacao') === 'sim' ? 'checked' : '' ?> required>
                        <span><?= e($event['texto_presenca']) ?></span>
                    </label>
                    <button class="button primary" type="submit">Confirmar presença <span aria-hidden="true">→</span></button>
                    <noscript><p class="notice error">Ative o JavaScript no navegador para assinar.</p></noscript>
                </form>
            <?php endif; ?>
        </section>
    </main>
    <?php
    pageEnd();
}

function qrCanvas(string $url): void
{
    ?><canvas class="qr" data-qr="<?= e($url) ?>" width="240" height="240" role="img" aria-label="QR Code do formulário de presença"></canvas><?php
}

function posterPage(array $event): void
{
    $url = publicLink(['presenca' => $event['codigo']]);
    pageStart('Imprimir QR Code', 'visitor print-page');
    ?>
    <main class="poster-wrap">
        <nav class="poster-tools">
            <a class="button secondary" href="<?= e(linkTo(['evento' => $event['codigo']])) ?>">Voltar ao evento</a>
            <button class="button primary" type="button" data-print>Imprimir QR Code</button>
        </nav>
        <article class="poster">
            <?php brand(); ?>
            <div><p class="eyebrow">Lista de presença</p><h1><?= e($event['nome']) ?></h1></div>
            <?php qrCanvas($url); ?>
            <p>Aponte a câmera do celular para o QR Code.</p>
            <a href="<?= e($url) ?>"><?= e($url) ?></a>
        </article>
    </main>
    <?php
    pageEnd();
}

function winnerCards(array $winners): void
{
    foreach ($winners as $winner) {
        ?>
        <li class="winner"><span><?= e($winner['brinde']) ?></span><strong><?= e($winner['pessoa']) ?></strong></li>
        <?php
    }
}

function screenPage(array $event, array $data): void
{
    $state = $data['state'];
    $presence = publicLink(['presenca' => $event['codigo']]);
    pageStart('Telão · ' . $event['nome'], 'stage');
    ?>
    <main class="stage-shell" data-stage="<?= e(linkTo(['telao' => $event['codigo_telao'], 'estado' => '1'])) ?>" data-state="<?= e($state) ?>">
        <header class="stage-header">
            <?php brand(); ?>
            <div class="stage-actions">
                <button class="button stage-button" data-stage-compact type="button" aria-pressed="false" hidden>Modo compacto</button>
                <button class="button stage-button" data-fullscreen type="button">Tela cheia</button>
            </div>
        </header>
        <section class="stage-hero">
            <p class="eyebrow" data-stage-label><?= $state === 'drawn' ? 'Resultado do sorteio' : 'Lista de presença' ?></p>
            <h1><?= e($event['nome']) ?></h1>
        </section>
        <div class="stage-checkin" data-stage-open <?= $state !== 'open' ? 'hidden' : '' ?>>
            <div class="stage-qr"><?php qrCanvas($presence); ?></div>
            <div><h2>Registre sua presença</h2><p>Aponte a câmera do celular para o QR Code.</p><a href="<?= e($presence) ?>">Abrir formulário</a></div>
        </div>
        <div class="stage-closed" data-stage-closed <?= $state !== 'closed' ? 'hidden' : '' ?>>
            <h2>Inscrições encerradas</h2><p>Aguarde a divulgação dos ganhadores.</p>
        </div>
        <p class="stage-count" data-stage-count-wrap <?= $state === 'drawn' ? 'hidden' : '' ?>><strong data-stage-count><?= e($data['count']) ?></strong> presenças registradas</p>
        <ul class="winners-grid" data-stage-winners aria-label="Ganhadores" <?= $state !== 'drawn' ? 'hidden' : '' ?>><?php winnerCards($data['winners']); ?></ul>
        <p class="stage-poll-error" data-stage-error hidden>Reconectando ao painel…</p>
    </main>
    <?php
    pageEnd();
}
