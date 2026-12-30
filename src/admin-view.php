<?php
declare(strict_types=1);

function statusBadge(array $event): void
{
    $state = eventState($event);
    $labels = ['open' => 'Presença aberta', 'closed' => 'Presença encerrada', 'drawn' => 'Sorteio concluído'];
    ?><span class="status <?= e($state) ?>"><?= e($labels[$state]) ?></span><?php
}

function actionButton(string $action, string $label, string $class = 'secondary', string $confirmation = ''): void
{
    ?>
    <form method="post" <?= $confirmation !== '' ? 'data-confirm="' . e($confirmation) . '"' : '' ?>>
        <?php csrfField(); ?>
        <button class="button <?= e($class) ?>" name="acao" value="<?= e($action) ?>" type="submit"><?= e($label) ?></button>
    </form>
    <?php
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
        <div class="sidebar-footer"><?php actionButton('sair', 'Sair da conta', 'sidebar-logout'); ?></div>
    </aside>
    <?php
}

function newEventForm(array $draft, ?array $source): void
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
    <header class="admin-heading">
        <p class="eyebrow">Eventos</p>
        <h1><?= e($title) ?></h1>
        <?php if ($source): ?>
            <p>Escolha a data da cópia de <strong><?= e($source['nome']) ?></strong>. O novo evento terá os mesmos brindes, um QR Code próprio e uma lista de presença vazia.</p>
        <?php else: ?>
            <p>Preencha os dados para liberar a lista de presença.</p>
        <?php endif; ?>
    </header>
    <form method="post" action="<?= e(linkTo($formUrl)) ?>" class="panel form-stack new-form">
        <?php csrfField(); ?>
        <input type="hidden" name="acao" value="criar">
        <label>Nome do evento<input name="nome" maxlength="140" value="<?= e(input($draft, 'nome')) ?>" required></label>
        <label>Data do evento<input type="date" name="data" value="<?= e(input($draft, 'data')) ?>" required></label>
        <label>Departamentos
            <textarea name="departamentos" rows="5" aria-describedby="departments-help" required><?= e(input($draft, 'departamentos')) ?></textarea>
            <span class="help" id="departments-help">Informe um departamento por linha.</span>
        </label>
        <div><button class="button primary" type="submit"><?= $source ? 'Criar cópia' : 'Criar evento' ?> <span aria-hidden="true">→</span></button></div>
    </form>
    <?php
}

function prizeForm(?array $prize = null): void
{
    ?>
    <form method="post" class="prize-form" aria-label="<?= $prize ? 'Editar brinde' : 'Adicionar brinde' ?>">
        <?php csrfField(); ?>
        <input type="hidden" name="acao" value="salvar_brinde">
        <?php if ($prize): ?><input type="hidden" name="brinde_id" value="<?= e($prize['id']) ?>"><?php endif; ?>
        <label>Nome do brinde<input name="brinde" maxlength="120" value="<?= e($prize['nome'] ?? '') ?>" required></label>
        <label>Quantidade<input name="quantidade" type="number" min="1" max="2147483647" value="<?= e($prize['quantidade'] ?? '1') ?>" required></label>
        <button class="button <?= $prize ? 'secondary' : 'primary' ?>" type="submit"><?= $prize ? 'Salvar' : 'Adicionar' ?></button>
    </form>
    <?php
}

function adminDraw(array $event, array $prizes, int $people, int $quantity): void
{
    $state = eventState($event);
    $screen = linkTo(['telao' => $event['codigo_telao']]);
    ?>
    <section class="panel" id="sorteio">
        <div class="panel-heading"><h2>Sorteio</h2><p>Uma chance por participante. Cada pessoa pode ganhar um brinde.</p></div>
        <?php if ($state === 'drawn'): ?>
            <ul class="winners-grid admin-winners" aria-label="Ganhadores"><?php winnerCards(winners((int) $event['id'])); ?></ul>
            <?php
            $standbys = query(
                'SELECT p.nome FROM gazin_eventos_resultados r
                   JOIN gazin_eventos_presencas p ON p.evento_id = r.evento_id AND p.id = r.presenca_id
                  WHERE r.evento_id = ? AND r.brinde_id IS NULL ORDER BY r.ordem',
                [$event['id']]
            )->fetchAll(PDO::FETCH_COLUMN);
            ?>
            <?php if ($standbys): ?>
                <div class="draw-standbys">
                    <h3>Suplentes</h3>
                    <p class="help">Consulte esta ordem se algum ganhador não puder receber o brinde. A lista fica no painel.</p>
                    <ol><?php foreach ($standbys as $name): ?><li><?= e($name) ?></li><?php endforeach; ?></ol>
                </div>
            <?php endif; ?>
            <a class="button primary" href="<?= e($screen) ?>" target="_blank" rel="noopener">Ver resultado no telão <span aria-hidden="true">↗</span></a>
        <?php else: ?>
            <?php prizeForm(); ?>
            <?php if ($prizes): ?>
                <ul class="prizes">
                    <?php foreach ($prizes as $prize): ?>
                        <li>
                            <details>
                                <summary><strong><?= e($prize['nome']) ?></strong><span><?= e($prize['quantidade']) ?> un. · Editar</span></summary>
                                <div class="prize-edit">
                                    <?php prizeForm($prize); ?>
                                    <form method="post" data-confirm="Remover este brinde do evento?">
                                        <?php csrfField(); ?>
                                        <input type="hidden" name="brinde_id" value="<?= e($prize['id']) ?>">
                                        <button class="text-button danger" name="acao" value="remover_brinde" type="submit">Remover brinde</button>
                                    </form>
                                </div>
                            </details>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p class="empty-note">Nenhum brinde cadastrado.</p>
            <?php endif; ?>
            <div class="draw-footer">
                <?php if ($quantity > $people): ?>
                    <p class="muted">Há <?= e($quantity) ?> brindes e <?= e($people) ?> participantes. O sorteio precisa de uma pessoa por brinde.</p>
                <?php elseif ($state === 'open'): ?>
                    <p class="muted">Encerre a lista de presença para liberar o sorteio.</p>
                <?php elseif ($quantity === 0): ?>
                    <p class="muted">Adicione um brinde para liberar o sorteio.</p>
                <?php else: ?>
                    <p class="muted">Tudo pronto para sortear <?= e($quantity) ?> <?= $quantity === 1 ? 'brinde' : 'brindes' ?>.</p>
                <?php endif; ?>
                <?php if ($state === 'closed' && $quantity > 0 && $quantity <= $people): ?>
                    <form method="post" class="draw-actions" data-confirm="Sortear os brindes e publicar os ganhadores no telão?">
                        <?php csrfField(); ?>
                        <?php if ($people > $quantity): ?>
                            <label>Suplentes (opcional)
                                <input name="suplentes" type="number" min="0" max="<?= e($people - $quantity) ?>" value="0">
                            </label>
                        <?php endif; ?>
                        <button class="button primary" name="acao" value="sortear" type="submit">Sortear todos os brindes</button>
                    </form>
                <?php else: ?>
                    <button class="button primary" type="button" disabled>Sortear todos os brindes</button>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </section>
    <?php
}

function attendanceList(array $event, int $people): void
{
    $eventId = (int) $event['id'];
    $eventParams = ['evento' => $event['codigo']];
    $filters = attendanceFilters($_GET);
    $eventUrl = $eventParams + $filters;
    $departments = eventDepartments($eventId);
    [$where, $parameters] = attendanceSelection($eventId, $filters);
    $matches = $filters
        ? (int) query("SELECT count(*) FROM gazin_eventos_presencas p $where", $parameters)->fetchColumn()
        : $people;
    $pages = max(1, (int) ceil($matches / 25));
    $page = min($pages, max(1, (int) input($_GET, 'pagina')));
    $offset = ($page - 1) * 25;
    $personId = filter_var(input($_GET, 'ficha'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $record = $personId ? query(
        'SELECT p.*, d.nome AS departamento FROM gazin_eventos_presencas p JOIN gazin_eventos_departamentos d ON d.id = p.departamento_id
         WHERE p.evento_id = ? AND p.id = ?',
        [$event['id'], $personId]
    )->fetch() : null;
    $peopleRows = query(
        "SELECT p.id, p.nome, p.registrado_em, d.nome AS departamento
           FROM gazin_eventos_presencas p JOIN gazin_eventos_departamentos d ON d.id = p.departamento_id
           $where ORDER BY p.id DESC LIMIT 25 OFFSET ?",
        [...$parameters, $offset]
    )->fetchAll();
    ?>
    <section class="panel" id="presencas">
        <div class="panel-heading attendance-heading">
            <div><h2>Lista de presença</h2><p><?= $filters ? e($matches) . ' de ' : '' ?><?= e($people) ?> <?= $people === 1 ? 'presença registrada' : 'presenças registradas' ?></p></div>
            <a class="button secondary" href="<?= e(linkTo($eventUrl + ['exportar' => 'presencas'])) ?>" download>Exportar CSV</a>
        </div>
        <form method="get" action="./#presencas" class="attendance-filters" aria-label="Filtrar lista de presença">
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
            <button class="button secondary" type="submit">Filtrar</button>
            <?php if ($filters): ?><a class="text-button" href="<?= e(linkTo($eventParams)) ?>#presencas">Limpar filtros</a><?php endif; ?>
        </form>
        <?php if ($record): ?>
            <div class="record">
                <div class="record-heading"><h3><?= e($record['nome']) ?></h3><a class="text-button" href="<?= e(linkTo($eventUrl + ['pagina' => $page])) ?>#presencas">Fechar ficha</a></div>
                <dl>
                    <div><dt>CPF</dt><dd><?= e(preg_replace('/(\d{3})(\d{3})(\d{3})(\d{2})/', '$1.$2.$3-$4', $record['cpf'])) ?></dd></div>
                    <div><dt>Departamento</dt><dd><?= e($record['departamento']) ?></dd></div>
                </dl>
                <p class="help"><?= e($record['texto_confirmado']) ?></p>
                <canvas class="signature-preview" data-signature-preview="<?= e($record['assinatura']) ?>" aria-label="Assinatura registrada" role="img"></canvas>
            </div>
        <?php endif; ?>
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
                                <td><a href="<?= e(linkTo($eventUrl + ['pagina' => $page, 'ficha' => $person['id']])) ?>#presencas" aria-label="Ver ficha de <?= e($person['nome']) ?>">Ver ficha</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($pages > 1): ?>
                <nav class="pagination" aria-label="Páginas da lista de presença">
                    <?php if ($page > 1): ?><a href="<?= e(linkTo($eventUrl + ['pagina' => $page - 1])) ?>#presencas">Anterior</a><?php endif; ?>
                    <span>Página <?= e($page) ?> de <?= e($pages) ?></span>
                    <?php if ($page < $pages): ?><a href="<?= e(linkTo($eventUrl + ['pagina' => $page + 1])) ?>#presencas">Próxima</a><?php endif; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </section>
    <?php
}

function eventOverview(array $event, ?array $notice): void
{
    $state = eventState($event);
    $people = attendanceCount((int) $event['id']);
    $prizes = query('SELECT * FROM gazin_eventos_brindes WHERE evento_id = ? ORDER BY id', [$event['id']])->fetchAll();
    $quantity = (int) array_sum(array_column($prizes, 'quantidade'));
    $publicUrl = publicLink(['presenca' => $event['codigo']]);
    ?>
    <header class="admin-heading event-heading">
        <div>
            <p class="eyebrow"><time datetime="<?= e($event['data_evento']) ?>"><?= e(dateLabel($event['data_evento'])) ?></time></p>
            <h1><?= e($event['nome']) ?></h1>
            <?php statusBadge($event); ?>
        </div>
        <div class="event-actions"><a class="button secondary" target="_blank" rel="noopener" href="<?= e(linkTo(['telao' => $event['codigo_telao']])) ?>">Abrir telão <span aria-hidden="true">↗</span></a>
            <a class="button secondary" href="<?= e(linkTo(['novo' => '1', 'duplicar' => $event['codigo']])) ?>">Duplicar evento</a>
            <?php if ($state === 'open'): ?>
                <?php actionButton('encerrar', 'Encerrar presença', 'secondary'); ?>
            <?php elseif ($state === 'closed'): ?>
                <?php actionButton('reabrir', 'Reabrir presença', 'secondary'); ?>
            <?php endif; ?>
        </div>
    </header>
    <?php alertBox($notice); ?>
    <div class="overview">
        <div class="metrics">
            <a class="metric panel" href="#presencas"><strong><?= e($people) ?></strong><span>Presenças</span><i aria-hidden="true">↘</i></a>
            <a class="metric panel" href="#sorteio"><strong><?= e($quantity) ?></strong><span>Brindes</span><i aria-hidden="true">↘</i></a>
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
    </div>
    <?php adminDraw($event, $prizes, $people, $quantity); ?>
    <?php attendanceList($event, $people); ?>
    <details class="panel event-deletion">
        <summary>Excluir evento</summary>
        <p>Ao excluir este evento, você apaga também a lista de presença, as assinaturas, os brindes e o resultado do sorteio. A exclusão é permanente.</p>
        <form method="post" action="<?= e(linkTo(['evento' => $event['codigo']])) ?>">
            <?php csrfField(); ?>
            <button class="button danger-action" name="acao" value="excluir_evento" type="submit">Excluir definitivamente</button>
        </form>
    </details>
    <?php
}

function adminPage(array $events, ?array $event, bool $creating, ?array $notice, array $draft = [], ?array $source = null): void
{
    pageStart($creating ? ($source ? 'Duplicar evento' : 'Novo evento') : $event['nome'], 'admin');
    ?>
    <div class="admin-shell">
        <?php adminSidebar($events, $event, $creating); ?>
        <main class="admin-main">
            <?php if ($creating): ?>
                <?php alertBox($notice); ?>
                <?php newEventForm($draft, $source); ?>
            <?php else: ?>
                <?php eventOverview($event, $notice); ?>
            <?php endif; ?>
        </main>
    </div>
    <?php
    pageEnd();
}
