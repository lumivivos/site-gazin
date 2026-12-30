<?php
declare(strict_types=1);

// Painel do organizador: menu, topo do evento e Dashboard. Cada uma das outras telas tem o próprio arquivo admin-*-view.php.

function statusBadge(array $event): void
{
    $state = eventState($event);
    $labels = ['open' => 'Presença aberta', 'closed' => 'Presença encerrada', 'drawn' => 'Sorteio concluído'];
    ?><span class="status <?= e($state) ?>"><?= e($labels[$state]) ?></span><?php
}

/** Atributos que fazem o formulário abrir o modal de confirmação antes de enviar. */
function confirmation(string $title, string $text, string $button, bool $danger = false): string
{
    return 'data-confirm="' . e($text) . '" data-confirm-title="' . e($title) . '" data-confirm-button="' . e($button) . '"'
        . ($danger ? ' data-confirm-danger' : '');
}

/** Botão que executa uma ação do evento (veja updateEvent, em actions.php). */
function actionButton(string $action, string $label, string $class = 'secondary', string $confirmation = ''): void
{
    ?>
    <form method="post" <?= $confirmation ?>>
        <?php csrfField(); ?>
        <button class="button <?= e($class) ?>" name="acao" value="<?= e($action) ?>" type="submit"><?= e($label) ?></button>
    </form>
    <?php
}

function closeAttendanceButton(): void
{
    actionButton('encerrar', 'Encerrar lista de presença', 'primary', confirmation(
        'Encerrar a lista de presença?',
        'Ninguém mais vai conseguir registrar presença. Você pode reabrir a lista enquanto o sorteio não for feito.',
        'Sim, encerrar'
    ));
}

function adminSidebar(array $events, ?array $event, bool $creating): void
{
    ?>
    <aside class="sidebar">
        <a class="sidebar-brand" href="<?= e(linkTo(['painel' => '1'])) ?>"><?php brand(); ?></a>
        <a class="button new-event" href="<?= e(linkTo(['novo' => '1'])) ?>"><span aria-hidden="true">+</span> Novo evento</a>
        <nav class="event-navigation" aria-label="Eventos">
            <p class="eyebrow">Eventos</p>
            <?php if (!$events): ?><p class="sidebar-empty">Nenhum evento cadastrado</p><?php endif; ?>
            <?php foreach ($events as $item): ?>
                <a href="<?= e(linkTo(['evento' => $item['codigo']])) ?>" <?= !$creating && $event && $item['id'] === $event['id'] ? 'aria-current="page"' : '' ?>>
                    <span><?= e($item['nome']) ?></span><time datetime="<?= e($item['data_evento']) ?>"><?= e(formatDate($item['data_evento'], 'd/m/Y')) ?></time>
                </a>
            <?php endforeach; ?>
        </nav>
        <div class="sidebar-footer"><?php actionButton('sair', 'Sair da conta', 'sidebar-logout', confirmation('Deseja sair?', 'A sessão será encerrada e você volta para a página inicial.', 'Sim, sair')); ?></div>
    </aside>
    <?php
}

/** Atributos de um link que troca de aba. admin.js faz a troca sem recarregar. */
function tabLink(array $event, string $tab, string $class, bool $current = false): string
{
    return 'class="' . e($class) . '" data-tab-link="' . e($tab) . '" href="' . e(linkTo(['evento' => $event['codigo'], 'aba' => $tab])) . '"'
        . ($current ? ' aria-current="page"' : '');
}

/** Mostra no Dashboard o que o organizador deve fazer agora. */
function nextStep(array $event, int $people, int $quantity, int $drawn): void
{
    $state = eventState($event);
    [$title, $text] = match (true) {
        $state === 'drawn' => ['Sorteio concluído', 'Os resultados estão salvos. Consulte os ganhadores na aba Sorteio ou no telão.'],
        $state === 'open' => ['Lista de presença aberta', 'Mostre o QR Code para os funcionários assinarem. Quando todos terminarem, encerre a lista.'],
        $people === 0 => ['Lista encerrada sem presenças', 'Reabra a lista para os funcionários assinarem.'],
        $quantity === 0 => ['Cadastre os brindes', 'A lista está encerrada. Adicione os brindes para começar o sorteio.'],
        $drawn > 0 => ['Sorteio em andamento', $drawn . ' de ' . $quantity . ' brindes sorteados.'],
        default => ['Tudo pronto para o sorteio', 'A lista está encerrada. Abra o telão e sorteie os brindes.'],
    };
    ?>
    <section class="next-step" data-live="next-step">
        <div><p class="eyebrow">Agora</p><h2><?= e($title) ?></h2><p><?= e($text) ?></p></div>
        <div class="next-step-actions">
            <?php if ($state === 'open'): ?>
                <?php closeAttendanceButton(); ?>
            <?php else: ?>
                <?php if ($state === 'closed' && $drawn === 0) { actionButton('reabrir', 'Reabrir lista de presença', 'secondary'); } ?>
                <?php if ($people > 0): ?><a <?= tabLink($event, 'sorteio', 'button primary') ?>><?= $state === 'drawn' ? 'Ver ganhadores' : 'Ir para o sorteio' ?> <span aria-hidden="true">→</span></a><?php endif; ?>
            <?php endif; ?>
        </div>
    </section>
    <?php
}

/** Topo do evento e as quatro abas. Todas vão no HTML; as que não estão abertas ficam escondidas. */
function eventOverview(array $event, ?array $notice): void
{
    $id = (int) $event['id'];
    $people = attendanceCount($id);
    $prizes = eventPrizes($id);
    $quantity = (int) array_sum(array_column($prizes, 'quantidade'));
    $drawn = (int) array_sum(array_column($prizes, 'sorteados'));
    $publicUrl = publicLink(['presenca' => $event['codigo']]);
    $tabs = ['painel' => 'Dashboard', 'sorteio' => 'Sorteio', 'telao' => 'Telão', 'presencas' => 'Lista de presença'];
    $tab = input($_GET, 'aba');
    if (!isset($tabs[$tab])) {
        $tab = 'painel';
    }
    $departments = query(
        'SELECT d.nome, count(p.id) AS total FROM gazin_eventos_departamentos d
           LEFT JOIN gazin_eventos_presencas p ON p.departamento_id = d.id
          WHERE d.evento_id = ? GROUP BY d.id ORDER BY total DESC, d.nome',
        [$id]
    )->fetchAll();
    $latest = query(
        'SELECT nome, registrado_em FROM gazin_eventos_presencas WHERE evento_id = ? ORDER BY id DESC LIMIT 5',
        [$id]
    )->fetchAll();
    ?>
    <header class="event-heading">
        <div>
            <?php statusBadge($event); ?>
            <div class="event-title"><h1><?= e($event['nome']) ?></h1><time datetime="<?= e($event['data_evento']) ?>"><?= e(dateLabel($event['data_evento'])) ?></time></div>
        </div>
        <a class="button secondary" target="_blank" rel="noopener" href="<?= e(linkTo(['telao' => $event['codigo_telao']])) ?>">Abrir telão <span aria-hidden="true">↗</span></a>
    </header>
    <?php alertBox($notice); ?>
    <nav class="event-tabs" aria-label="Seções do evento" data-event-check="<?= e(linkTo(['evento' => $event['codigo'], 'situacao' => '1'])) ?>" data-attendance="<?= e(attendanceVersion($id)) ?>">
        <?php foreach ($tabs as $key => $label): ?><a <?= tabLink($event, $key, '', $key === $tab) ?>><?= e($label) ?></a><?php endforeach; ?>
    </nav>
    <div class="dashboard" data-tab="painel" <?= $tab === 'painel' ? '' : 'hidden' ?>>
        <?php nextStep($event, $people, $quantity, $drawn); ?>
        <div class="metrics" data-live="metrics">
            <a <?= tabLink($event, 'presencas', 'metric panel') ?>><strong><?= e($people) ?></strong><span>Presenças</span><i aria-hidden="true">→</i></a>
            <a <?= tabLink($event, 'sorteio', 'metric panel') ?>><strong><?= e($quantity) ?></strong><span>Brindes</span><i aria-hidden="true">→</i></a>
            <a <?= tabLink($event, 'sorteio', 'metric panel') ?>><strong><?= e($drawn) ?></strong><span>Sorteados</span><i aria-hidden="true">→</i></a>
        </div>
        <section class="share-panel panel">
            <div class="share-code"><?php qrCanvas($publicUrl); ?></div>
            <div class="share-description">
                <h2>Formulário de presença</h2>
                <p>Compartilhe o QR Code ou o link do evento.</p>
                <div class="share-actions">
                    <button class="button secondary compact" type="button" data-copy="<?= e($publicUrl) ?>">Copiar link</button>
                    <a class="button secondary compact" href="<?= e(linkTo(['imprimir' => $event['codigo']])) ?>">Imprimir QR</a>
                    <a class="text-button" href="<?= e($publicUrl) ?>" target="_blank" rel="noopener">Abrir formulário <span aria-hidden="true">↗</span></a>
                </div>
            </div>
        </section>
        <div class="dashboard-lists">
            <section class="panel" data-live="latest">
                <h2>Últimas presenças</h2>
                <?php if ($latest): ?>
                    <ul class="summary-list"><?php foreach ($latest as $person): ?><li><span><?= e($person['nome']) ?></span><time><?= e(formatDate($person['registrado_em'])) ?></time></li><?php endforeach; ?></ul>
                <?php else: ?><p class="empty-note">Ninguém assinou ainda.</p><?php endif; ?>
            </section>
            <section class="panel">
                <h2>Por departamento</h2>
                <ul class="summary-list summary-scroll" data-live="departments"><?php foreach ($departments as $department): ?><li><span><?= e($department['nome']) ?></span><b><?= e($department['total']) ?></b></li><?php endforeach; ?></ul>
            </section>
        </div>
        <div class="event-deletion" data-live="deletion">
            <a class="button secondary" href="<?= e(linkTo(['novo' => '1', 'duplicar' => $event['codigo']])) ?>">Duplicar evento</a>
            <form method="post" action="<?= e(linkTo(['evento' => $event['codigo']])) ?>" <?= confirmation(
                'Excluir este evento?',
                'Você vai apagar "' . $event['nome'] . '" com ' . $people . ' ' . attendanceLabel($people)
                    . ', assinaturas, brindes e resultado do sorteio. Não é possível recuperar depois.',
                'Sim, excluir',
                true
            ) ?>>
                <?php csrfField(); ?>
                <button class="button danger-action" name="acao" value="excluir_evento" type="submit">Excluir evento</button>
            </form>
        </div>
    </div>
    <?php adminDraw($event, $prizes, $people, $tab === 'sorteio'); ?>
    <?php adminStage($event, $people, $drawn, $tab === 'telao'); ?>
    <?php attendanceList($event, $people, $tab === 'presencas'); ?>
    <?php
}

function adminPage(array $events, ?array $event, bool $creating, ?array $notice, array $draft = [], ?array $source = null): void
{
    pageStart($creating ? ($source ? 'Duplicar evento' : 'Novo evento') : $event['nome'], 'admin');
    ?>
    <div class="admin-shell">
        <?php adminSidebar($events, $event, $creating); ?>
        <main class="admin-main<?= $creating ? ' admin-main-center' : '' ?>">
            <?php if ($creating): ?>
                <?php newEventForm($draft, $source, $notice, $events !== []); ?>
            <?php else: ?>
                <?php eventOverview($event, $notice); ?>
            <?php endif; ?>
        </main>
    </div>
    <?php
    pageEnd();
}
