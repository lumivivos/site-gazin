<?php
declare(strict_types=1);

// HTML do telão. Todas as telas vão na página, e render(), em public/assets/stage.js, mostra uma por vez.

/** Cards dos ganhadores, usados no telão e na aba Sorteio. render(), em stage.js, monta os mesmos cards. */
function winnerCards(array $winners): void
{
    foreach ($winners as $winner) {
        ?>
        <li class="winner prize-<?= e($winner['cor']) ?>"><span><?= e($winner['brinde']) ?></span><strong><?= e($winner['pessoa']) ?></strong></li>
        <?php
    }
}

function screenPage(array $event, array $data, int $seen): void
{
    $state = $data['state'];
    $screen = $data['screen'];
    $showWinners = $screen === 'ganhadores';
    $presence = publicLink(['presenca' => $event['codigo']]);
    $label = $state === 'drawn' ? 'Resultado do sorteio' : 'Sorteio em andamento';
    pageStart('Telão · ' . $event['nome'], 'stage');
    ?>
    <main class="stage-shell" data-stage="<?= e(linkTo(['telao' => $event['codigo_telao'], 'estado' => '1'])) ?>" data-view="<?= e($screen) ?>" data-seen="<?= e($seen) ?>">
        <header class="stage-header">
            <?php brand(); ?>
            <div class="stage-actions">
                <button class="button stage-button" data-stage-compact type="button" aria-pressed="false" hidden>Modo compacto</button>
                <button class="button stage-button stage-sound" data-stage-sound type="button" <?= $state === 'drawn' && !$data['draw'] ? 'hidden' : '' ?>>Ativar som</button>
                <button class="button stage-button" data-fullscreen type="button">Tela cheia</button>
            </div>
        </header>
        <section class="stage-hero">
            <p class="eyebrow" data-stage-label <?= $showWinners ? '' : 'hidden' ?>><?= e($label) ?></p>
            <h1 class="<?= e(nameSize($event['nome'])) ?>"><?= e($event['nome']) ?></h1>
        </section>
        <div class="stage-checkin" data-stage-open <?= $screen === 'qr' ? '' : 'hidden' ?>>
            <div class="stage-qr"><?php qrCanvas($presence); ?></div>
            <div class="stage-call">
                <h2>Registre sua presença</h2>
                <p>Aponte a câmera do celular para o QR Code.</p>
                <div class="stage-call-actions">
                    <button class="button" data-qr-open type="button">Ampliar QR Code <span aria-hidden="true">⤢</span></button>
                    <a href="<?= e($presence) ?>">Abrir formulário</a>
                </div>
            </div>
        </div>
        <div class="stage-closed" data-stage-closed <?= $screen === 'espera' ? '' : 'hidden' ?>>
            <h2>O sorteio já vai começar</h2><p>A lista de presença está encerrada.</p>
        </div>
        <div class="stage-wheel" data-stage-wheel <?= $screen === 'roleta' ? '' : 'hidden' ?>><canvas role="img" aria-label="Roleta com os nomes dos participantes"></canvas></div>
        <p class="stage-message" data-stage-message <?= $screen === 'mensagem' ? '' : 'hidden' ?>><?= e($data['message']) ?></p>
        <div class="stage-end" data-stage-end <?= $screen === 'encerramento' ? '' : 'hidden' ?>>
            <h2>Obrigado pela participação!</h2><p>Até o próximo evento.</p>
        </div>
        <p class="stage-count" data-stage-count-wrap <?= in_array($screen, ['qr', 'espera', 'inicio'], true) ? '' : 'hidden' ?>><strong data-stage-count><?= e($data['count']) ?></strong> <span data-stage-count-label><?= e(attendanceLabel($data['count'])) ?></span></p>
        <ul class="winners-grid" data-stage-winners aria-label="Ganhadores" <?= $showWinners ? '' : 'hidden' ?>><?php winnerCards($data['winners']); ?></ul>
        <p class="stage-poll-error" data-stage-error hidden>Reconectando ao painel…</p>
        <section class="qr-full" data-qr-full role="dialog" aria-modal="true" aria-label="QR Code da lista de presença" hidden>
            <button class="button stage-button" data-qr-close type="button">Fechar <span aria-hidden="true">×</span></button>
            <h2><?= e($event['nome']) ?></h2>
            <div class="qr-full-code"><?php qrCanvas($presence); ?></div>
            <p>Aponte a câmera e registre sua presença</p>
        </section>
        <section class="draw-show" data-draw aria-label="Sorteio" hidden>
            <div class="draw-intro" data-draw-intro hidden><p>Vamos sortear</p><strong data-draw-intro-prize></strong></div>
            <div class="draw-body" data-draw-body hidden>
                <p class="draw-prize" data-draw-prize></p>
                <div class="wheel" data-draw-wheel hidden><canvas aria-hidden="true"></canvas></div>
                <p class="draw-count" data-draw-count aria-hidden="true" hidden></p>
                <div class="draw-foot">
                    <p class="draw-name" data-draw-name></p>
                    <button class="button draw-spin" data-draw-spin type="button" hidden>Girar a roleta</button>
                </div>
            </div>
            <p class="visually-hidden" data-draw-status role="status"></p>
        </section>
        <canvas class="confetti" data-confetti aria-hidden="true" hidden></canvas>
    </main>
    <?php
    pageEnd();
}
