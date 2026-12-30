<?php
declare(strict_types=1);

function eventDepartments(int $eventId): array
{
    return query(
        'SELECT id, nome FROM gazin_eventos_departamentos WHERE evento_id = ? ORDER BY id',
        [$eventId]
    )->fetchAll();
}

function attendanceFilters(array $source): array
{
    $name = input($source, 'busca');
    $department = filter_var(input($source, 'departamento'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $filters = [];
    if (textLength($name, 1, 140)) {
        $filters['busca'] = $name;
    }
    if ($department) {
        $filters['departamento'] = $department;
    }
    return $filters;
}

function attendanceSelection(int $eventId, array $filters): array
{
    $conditions = ['p.evento_id = ?'];
    $parameters = [$eventId];
    if (isset($filters['busca'])) {
        $accents = 'áàâãäéèêëíìîïóòôõöúùûüçñ';
        $letters = 'aaaaaeeeeiiiiooooouuuucn';
        $conditions[] = "strpos(translate(lower(p.nome), '$accents', '$letters'),
                                translate(lower(?), '$accents', '$letters')) > 0";
        $parameters[] = $filters['busca'];
    }
    if (isset($filters['departamento'])) {
        $conditions[] = 'p.departamento_id = ?';
        $parameters[] = $filters['departamento'];
    }
    return ['WHERE ' . implode(' AND ', $conditions), $parameters];
}

function csvText(string $value): string
{
    return preg_match('/\A(?:[\t\r\n]|[\p{Z}\x00-\x20]*[=+\-@＝＋－＠])/u', $value) ? "'" . $value : $value;
}

function exportAttendance(array $event, array $filters): void
{
    [$where, $parameters] = attendanceSelection((int) $event['id'], $filters);
    $records = query(
        "SELECT p.nome, d.nome AS departamento, p.registrado_em
           FROM gazin_eventos_presencas p
           JOIN gazin_eventos_departamentos d ON d.id = p.departamento_id
           $where ORDER BY p.id DESC",
        $parameters
    );
    $output = fopen('php://output', 'w');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="presencas-' . $event['data_evento'] . '.csv"');
    fwrite($output, "\xEF\xBB\xBF");
    fputcsv($output, ['Nome', 'Departamento', 'Registrado em'], ';', '"', '');
    while ($record = $records->fetch()) {
        fputcsv($output, [
            csvText($record['nome']),
            csvText($record['departamento']),
            (new DateTimeImmutable($record['registrado_em']))->format('d/m/Y H:i:s'),
        ], ';', '"', '');
    }
    fclose($output);
}
