<?php
declare(strict_types=1);

// Painel do organizador: menu, novo evento, Dashboard e lista de presença. As abas Sorteio e Telão estão em admin-draw-view.php e admin-stage-view.php.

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
                    <span><?= e($item['nome']) ?></span><time datetime="<?= e($item['data_evento']) ?>"><?= e((new DateTimeImmutable($item['data_evento']))->format('d/m/Y')) ?></time>
                </a>
            <?php endforeach; ?>
        </nav>
        <div class="sidebar-footer"><?php actionButton('sair', 'Sair da conta', 'sidebar-logout', confirmation('Deseja sair?', 'A sessão será encerrada e você volta para a página inicial.', 'Sim, sair')); ?></div>
    </aside>
    <?php
}

function newEventForm(array $draft, ?array $source, ?array $notice, bool $canCancel): void
{
    $formUrl = ['novo' => '1'];
    if ($source) {
        $formUrl['duplicar'] = $source['codigo'];
        if (!$draft) {
            $draft = [
                'nome' => $source['nome'],
                'departamentos' => implode("\n", array_column(eventDepartments((int) $source['id']), 'nome')),
            ];
        }
    }
    $title = $source ? 'Duplicar evento' : 'Novo evento';
    ?>
    <section class="new-event-card">
        <header class="new-event-heading">
            <p class="eyebrow">Eventos</p>
            <h1><?= e($title) ?></h1>
            <?php if ($source): ?>
                <p>Escolha a data da cópia de <strong><?= e($source['nome']) ?></strong>. O novo evento terá os mesmos brindes, um QR Code próprio e uma lista de presença vazia.</p>
            <?php else: ?>
                <p>Preencha os dados para liberar a lista de presença.</p>
            <?php endif; ?>
        </header>
        <?php alertBox($notice); ?>
        <form method="post" action="<?= e(linkTo($formUrl)) ?>" class="form-stack">
            <?php csrfField(); ?>
            <input type="hidden" name="acao" value="criar">
            <div class="new-event-columns">
                <label>Nome do evento<input name="nome" maxlength="140" placeholder="Ex.: SIPAT 2027" value="<?= e(input($draft, 'nome')) ?>" required></label>
                <div class="field date-field" data-date>
                    <label for="data" data-date-label>Data do evento</label>
                    <input id="data" type="date" name="data" value="<?= e(input($draft, 'data')) ?>" required>
                    <div class="date-entry" data-date-entry hidden>
                        <input id="data-texto" type="text" inputmode="numeric" placeholder="dd/mm/aaaa" maxlength="10" autocomplete="off">
                        <button type="button" data-date-open aria-label="Abrir calendário" aria-expanded="false">
                            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="3"/><path d="M8 3v4M16 3v4M3 10h18"/></svg>
                        </button>
                    </div>
                    <div class="calendar" data-date-calendar role="dialog" aria-label="Escolher data" hidden></div>
                </div>
            </div>
            <div class="departments" data-departments="<?= e(json_encode(departmentOptions(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)) ?>">
                <label for="departamentos" data-departments-label>Departamentos</label>
                <textarea id="departamentos" name="departamentos" rows="5" aria-describedby="departments-help" required><?= e(input($draft, 'departamentos')) ?></textarea>
                <div class="departments-entry" data-departments-ui hidden>
                    <input id="novo-departamento" type="text" placeholder="Ex.: TI, RH, Financeiro" autocomplete="off" aria-describedby="departments-help">
                    <button class="button secondary" type="button" data-departments-add>Adicionar</button>
                </div>
                <p class="help" id="departments-help">Separe por vírgula, ponto, ponto e vírgula ou quebra de linha.</p>
                <div class="departments-box" data-departments-ui hidden>
                    <div class="departments-bar">
                        <strong data-departments-count aria-live="polite"></strong>
                        <span>
                            <button class="text-button" type="button" data-departments-all>Adicionar todos</button>
                            <button class="text-button danger" type="button" data-departments-clear>Remover todos</button>
                        </span>
                    </div>
                    <ul class="chips" data-departments-chosen aria-label="Departamentos do evento"></ul>
                    <div data-departments-suggestions>
                        <p class="help">Clique para adicionar:</p>
                        <ul class="chips" data-departments-options aria-label="Sugestões de departamentos"></ul>
                    </div>
                </div>
            </div>
            <div class="new-event-actions">
                <?php if ($canCancel): ?><a class="button secondary" href="<?= e(linkTo($source ? ['evento' => $source['codigo']] : ['painel' => '1'])) ?>">Cancelar</a><?php endif; ?>
                <button class="button primary" type="submit"><?= $source ? 'Criar cópia' : 'Criar evento' ?> <span aria-hidden="true">→</span></button>
            </div>
        </form>
    </section>
    <?php
}

/** Números de página mostrados: a primeira, a última e as vizinhas da atual, ou todas se forem até 7. Null vira reticências. */
function pageNumbers(int $page, int $pages): array
{
    $numbers = [];
    for ($number = 1; $number <= $pages; $number++) {
        if ($pages <= 7 || $number === 1 || $number === $pages || abs($number - $page) <= 1) {
            $numbers[] = $number;
        } elseif (end($numbers) !== null) {
            $numbers[] = null;
        }
    }
    return $numbers;
}

function attendancePagination(array $url, int $page, int $pages, int $matches): void
{
    $first = ($page - 1) * ATTENDANCE_PAGE + 1;
    $link = static fn(int $number): string => e(linkTo($url + ['pagina' => $number]));
    ?>
    <nav class="pagination" aria-label="Páginas da lista de presença">
        <p>Mostrando <b><?= e($first) ?></b> a <b><?= e(min($matches, $first + ATTENDANCE_PAGE - 1)) ?></b> de <b><?= e($matches) ?></b></p>
        <?php if ($pages > 1): ?>
            <ul>
                <li><?php if ($page > 1): ?><a href="<?= $link($page - 1) ?>" aria-label="Página anterior">‹</a><?php else: ?><span aria-hidden="true">‹</span><?php endif; ?></li>
                <?php foreach (pageNumbers($page, $pages) as $number): ?>
                    <li><?php if ($number === null): ?><i>…</i><?php else: ?><a href="<?= $link($number) ?>" aria-label="Página <?= e($number) ?>" <?= $number === $page ? 'aria-current="page"' : '' ?>><?= e($number) ?></a><?php endif; ?></li>
                <?php endforeach; ?>
                <li><?php if ($page < $pages): ?><a href="<?= $link($page + 1) ?>" aria-label="Próxima página">›</a><?php else: ?><span aria-hidden="true">›</span><?php endif; ?></li>
            </ul>
        <?php endif; ?>
    </nav>
    <?php
}

function attendanceList(array $event, int $people, bool $visible): void
{
    $eventId = (int) $event['id'];
    $eventParams = ['evento' => $event['codigo'], 'aba' => 'presencas'];
    $filters = attendanceFilters($_GET);
    $order = attendanceOrder($_GET);
    $sort = attendanceSort($order);
    $eventParams += ['ordem' => $order];
    $eventUrl = $eventParams + $filters;
    $departments = eventDepartments($eventId);
    [$where, $parameters] = attendanceSelection($eventId, $filters);
    $matches = $filters
        ? (int) query("SELECT count(*) FROM gazin_eventos_presencas p $where", $parameters)->fetchColumn()
        : $people;
    $pages = max(1, (int) ceil($matches / ATTENDANCE_PAGE));
    $page = min($pages, max(1, (int) input($_GET, 'pagina')));
    $offset = ($page - 1) * ATTENDANCE_PAGE;
    $personId = filter_var(input($_GET, 'ficha'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $record = $personId ? query(
        'SELECT p.*, d.nome AS departamento FROM gazin_eventos_presencas p JOIN gazin_eventos_departamentos d ON d.id = p.departamento_id
         WHERE p.evento_id = ? AND p.id = ?',
        [$event['id'], $personId]
    )->fetch() : null;
    $peopleRows = query(
        "SELECT p.id, p.nome, p.registrado_em, d.nome AS departamento
           FROM gazin_eventos_presencas p JOIN gazin_eventos_departamentos d ON d.id = p.departamento_id
           $where $sort LIMIT ? OFFSET ?",
        [...$parameters, ATTENDANCE_PAGE, $offset]
    )->fetchAll();
    ?>
    <section class="panel" id="presencas" data-tab="presencas" <?= $visible ? '' : 'hidden' ?>>
        <div class="panel-heading attendance-heading">
            <div><h2>Lista de presença</h2><p data-live="attendance-total"><?= $filters ? e($matches) . ' de ' : '' ?><?= e($people) ?> <?= $people === 1 ? 'presença registrada' : 'presenças registradas' ?></p></div>
            <a class="button secondary" href="<?= e(linkTo($eventUrl + ['exportar' => 'presencas'])) ?>" download>Exportar CSV</a>
        </div>
        <form method="get" action="./" class="attendance-filters" aria-label="Filtrar lista de presença">
            <input type="hidden" name="aba" value="presencas">
            <input type="hidden" name="evento" value="<?= e($event['codigo']) ?>">
            <label>Buscar por nome<input type="search" name="busca" maxlength="140" value="<?= e($filters['busca'] ?? '') ?>"></label>
            <label>Departamento
                <select name="departamento">
                    <option value="">Todos os departamentos</option>
                    <?php foreach ($departments as $department): ?>
                        <option value="<?= e($department['id']) ?>" <?= ($filters['departamento'] ?? null) === (int) $department['id'] ? 'selected' : '' ?>><?= e($department['nome']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Ordenar por
                <select name="ordem" data-auto-submit>
                    <?php foreach (ATTENDANCE_ORDERS as $key => $label): ?><option value="<?= e($key) ?>" <?= $key === $order ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
                </select>
            </label>
            <button class="button secondary" type="submit">Filtrar</button>
            <?php if ($filters): ?><a class="button clear-filters" href="<?= e(linkTo($eventParams)) ?>"><span aria-hidden="true">×</span> Limpar filtros</a><?php endif; ?>
        </form>
        <?php if ($record): ?>
            <div class="record">
                <div class="record-heading"><h3><?= e($record['nome']) ?></h3><a class="text-button" href="<?= e(linkTo($eventUrl + ['pagina' => $page])) ?>">Fechar ficha</a></div>
                <dl>
                    <div><dt>CPF</dt><dd><?= e(preg_replace('/(\d{3})(\d{3})(\d{3})(\d{2})/', '$1.$2.$3-$4', $record['cpf'])) ?></dd></div>
                    <div><dt>Departamento</dt><dd><?= e($record['departamento']) ?></dd></div>
                </dl>
                <p class="help"><?= e($record['texto_confirmado']) ?></p>
                <canvas class="signature-preview" data-signature-preview="<?= e($record['assinatura']) ?>" aria-label="Assinatura registrada" role="img"></canvas>
            </div>
        <?php endif; ?>
        <div data-live="attendance">
        <?php if (!$peopleRows): ?>
            <p class="empty-note"><?= $filters ? 'Nenhum registro encontrado com esses filtros.' : 'Os funcionários aparecerão aqui depois de confirmar a presença.' ?></p>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Nome</th><th>Departamento</th><th>Registro</th><th><span class="visually-hidden">Ficha</span></th></tr></thead>
                    <tbody>
                        <?php foreach ($peopleRows as $person): ?>
                            <tr>
                                <th scope="row"><?= e($person['nome']) ?></th>
                                <td><?= e($person['departamento']) ?></td>
                                <td><time datetime="<?= e((new DateTimeImmutable($person['registrado_em']))->format(DATE_ATOM)) ?>"><?= e((new DateTimeImmutable($person['registrado_em']))->format('d/m · H:i')) ?></time></td>
                                <td><a href="<?= e(linkTo($eventUrl + ['pagina' => $page, 'ficha' => $person['id']])) ?>" aria-label="Ver ficha de <?= e($person['nome']) ?>">Ver ficha</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php attendancePagination($eventUrl, $page, $pages, $matches); ?>
        <?php endif; ?>
        </div>
    </section>
    <?php
}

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
    <header class="admin-heading event-heading">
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
                    <ul class="summary-list"><?php foreach ($latest as $person): ?><li><span><?= e($person['nome']) ?></span><time><?= e((new DateTimeImmutable($person['registrado_em']))->format('d/m · H:i')) ?></time></li><?php endforeach; ?></ul>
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
                'Você vai apagar "' . $event['nome'] . '" com ' . $people . ($people === 1 ? ' presença registrada' : ' presenças registradas')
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
