<?php
declare(strict_types=1);

// Aba Lista de presença do painel. As consultas e filtros estão em attendance.php.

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

/** Aba Lista de presença: filtros, ficha da pessoa, tabela e páginas. */
function attendanceList(array $event, int $people, bool $visible): void
{
    $eventId = (int) $event['id'];
    $filters = attendanceFilters($_GET);
    $order = attendanceOrder($_GET);
    $sort = attendanceSort($order);
    $unfilteredUrl = ['evento' => $event['codigo'], 'aba' => 'presencas', 'ordem' => $order];
    $eventUrl = $unfilteredUrl + $filters;
    $departments = eventDepartments($eventId);
    [$where, $parameters] = attendanceSelection($eventId, $filters);
    $matches = $filters
        ? (int) query("SELECT count(*) FROM gazin_eventos_presencas p $where", $parameters)->fetchColumn()
        : $people;
    $pages = max(1, (int) ceil($matches / ATTENDANCE_PAGE));
    $page = min($pages, max(1, (int) input($_GET, 'pagina')));
    $offset = ($page - 1) * ATTENDANCE_PAGE;
    $personId = positiveInt($_GET, 'ficha');
    $record = $personId ? query(
        'SELECT p.*, d.nome AS departamento FROM gazin_eventos_presencas p JOIN gazin_eventos_departamentos d ON d.id = p.departamento_id
         WHERE p.evento_id = ? AND p.id = ?',
        [$eventId, $personId]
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
            <div><h2>Lista de presença</h2><p data-live="attendance-total"><?= $filters ? e($matches) . ' de ' : '' ?><?= e($people) ?> <?= e(attendanceLabel($people)) ?></p></div>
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
            <?php if ($filters): ?><a class="button clear-filters" href="<?= e(linkTo($unfilteredUrl)) ?>"><span aria-hidden="true">×</span> Limpar filtros</a><?php endif; ?>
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
                                <td><time datetime="<?= e(formatDate($person['registrado_em'], DATE_ATOM)) ?>"><?= e(formatDate($person['registrado_em'])) ?></time></td>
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
