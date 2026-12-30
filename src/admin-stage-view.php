<?php
declare(strict_types=1);

// Aba Telão do painel: situação do telão, escolha da tela e mensagem do organizador.

/** Situação do telão. admin.js consulta o endereço em data-screen-check e atualiza os botões com data-needs-screen. */
function screenStatus(array $event): void
{
    $open = screenIsOpen((int) $event['id']);
    ?>
    <div class="screen-status<?= $open ? ' open' : '' ?>" data-screen-check="<?= e(linkTo(['evento' => $event['codigo'], 'telao_aberto' => '1'])) ?>">
        <p role="status" data-screen-text><?= $open ? 'Telão aberto' : 'Telão fechado. Abra o telão para usar.' ?></p>
        <a class="button primary compact" href="<?= e(linkTo(['telao' => $event['codigo_telao']])) ?>" target="_blank" rel="noopener" data-screen-link <?= $open ? 'hidden' : '' ?>>Abrir telão <span aria-hidden="true">↗</span></a>
    </div>
    <?php
}

function adminStage(array $event, int $people, int $winners, bool $visible): void
{
    $current = currentScreen($event, $people, $winners);
    ?>
    <section class="panel" id="telao" data-tab="telao" <?= $visible ? '' : 'hidden' ?>>
        <div class="panel-heading"><h2>Telão</h2><p>Escolha o que o público vê. Se um sorteio estiver na tela, a troca acontece quando ele terminar.</p></div>
        <?php screenStatus($event); ?>
        <form method="post" class="screen-choice" aria-label="Tela do telão">
            <?php csrfField(); ?>
            <input type="hidden" name="acao" value="trocar_tela">
            <?php foreach (SCREENS as $key => [$label, $description, $condition]): ?>
                <?php $available = screenAvailable($key, $event, $people, $winners); ?>
                <button name="tela" value="<?= e($key) ?>" type="submit" aria-pressed="<?= $key === $current ? 'true' : 'false' ?>" <?= $available ? '' : 'disabled' ?>>
                    <strong><?= e($label) ?></strong>
                    <span><?= e($available ? $description : $condition) ?></span>
                </button>
            <?php endforeach; ?>
        </form>
        <form method="post" class="screen-message">
            <?php csrfField(); ?>
            <h3>Escrever uma mensagem</h3>
            <label>Mensagem
                <textarea name="mensagem" rows="3" maxlength="200" required placeholder="Ex.: Voltamos em 10 minutos"><?= e($event['telao_mensagem']) ?></textarea>
            </label>
            <p class="help">Até 200 caracteres. Textos curtos aparecem maiores. Você pode pular linhas.</p>
            <button class="button primary" name="acao" value="mostrar_mensagem" type="submit">Mostrar mensagem no telão</button>
        </form>
    </section>
    <?php
}
