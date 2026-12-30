<?php
declare(strict_types=1);

// Registro, busca e exportação das presenças.

/** Pessoas por página na lista do painel. */
const ATTENDANCE_PAGE = 18;

/** Ordens da lista. A primeira é a padrão. */
const ATTENDANCE_ORDERS = [
    'recentes' => 'Registro: mais recentes',
    'registro' => 'Registro: mais antigos',
    'nome' => 'Ordem alfabética',
];

function eventDepartments(int $eventId): array
{
    return query(
        'SELECT id, nome FROM gazin_eventos_departamentos WHERE evento_id = ? ORDER BY id',
        [$eventId]
    )->fetchAll();
}

/** Lista padrão somada aos departamentos já usados em outros eventos. */
function departmentOptions(): array
{
    $used = query('SELECT DISTINCT nome FROM gazin_eventos_departamentos ORDER BY nome')->fetchAll(PDO::FETCH_COLUMN);
    return array_values(array_unique([...require __DIR__ . '/departamentos.php', ...splitDepartments(implode("\n", $used))]));
}

/** Muda sempre que alguém registra presença. O painel usa para saber quando se atualizar. */
function attendanceVersion(int $eventId): string
{
    return implode('-', query(
        'SELECT count(*), COALESCE(max(id), 0) FROM gazin_eventos_presencas WHERE evento_id = ?',
        [$eventId]
    )->fetch(PDO::FETCH_NUM));
}

/** Filtros válidos da URL. Os inválidos são ignorados. */
function attendanceFilters(array $source): array
{
    $name = input($source, 'busca');
    $department = positiveInt($source, 'departamento');
    $filters = [];
    if (textLength($name, 1, 140)) {
        $filters['busca'] = $name;
    }
    if ($department) {
        $filters['departamento'] = $department;
    }
    return $filters;
}

function attendanceOrder(array $source): string
{
    $order = input($source, 'ordem');
    return isset(ATTENDANCE_ORDERS[$order]) ? $order : 'recentes';
}

/** ORDER BY da lista e do CSV. */
function attendanceSort(string $order): string
{
    return 'ORDER BY ' . match ($order) {
        'nome' => withoutAccents('p.nome') . ', p.id',
        'registro' => 'p.id',
        default => 'p.id DESC',
    };
}

/** Trecho de SQL que ignora acentos e maiúsculas. $value é uma coluna ou "?", nunca um texto digitado. */
function withoutAccents(string $value): string
{
    return "translate(lower($value), 'áàâãäéèêëíìîïóòôõöúùûüçñ', 'aaaaaeeeeiiiiooooouuuucn')";
}

/** Monta o WHERE da lista. A mesma seleção vale para a tela e para o CSV. */
function attendanceSelection(int $eventId, array $filters): array
{
    $conditions = ['p.evento_id = ?'];
    $parameters = [$eventId];
    if (isset($filters['busca'])) {
        $conditions[] = 'strpos(' . withoutAccents('p.nome') . ', ' . withoutAccents('?') . ') > 0';
        $parameters[] = $filters['busca'];
    }
    if (isset($filters['departamento'])) {
        $conditions[] = 'p.departamento_id = ?';
        $parameters[] = $filters['departamento'];
    }
    return ['WHERE ' . implode(' AND ', $conditions), $parameters];
}

/** Neutraliza textos que o Excel executaria como fórmula. */
function csvText(string $value): string
{
    return preg_match('/\A(?:[\t\r\n]|[\p{Z}\x00-\x20]*[=+\-@＝＋－＠])/u', $value) ? "'" . $value : $value;
}

/** Texto da contagem, usado no painel e no telão. stage.js repete a regra ao atualizar o número. */
function attendanceLabel(int $people): string
{
    return $people === 1 ? 'presença registrada' : 'presenças registradas';
}

/** Baixa a lista em CSV, com os filtros e a ordem da tela. */
function exportAttendance(array $event, array $filters, string $order): void
{
    $sort = attendanceSort($order);
    [$where, $parameters] = attendanceSelection((int) $event['id'], $filters);
    $records = query(
        "SELECT p.nome, d.nome AS departamento, p.registrado_em
           FROM gazin_eventos_presencas p
           JOIN gazin_eventos_departamentos d ON d.id = p.departamento_id
           $where $sort",
        $parameters
    );
    $output = fopen('php://output', 'w');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="presencas-' . $event['data_evento'] . '.csv"');
    // Marca de UTF-8, para o Excel mostrar os acentos.
    fwrite($output, "\xEF\xBB\xBF");
    fputcsv($output, ['Nome', 'Departamento', 'Registrado em'], ';', '"', '');
    while ($record = $records->fetch()) {
        fputcsv($output, [
            csvText($record['nome']),
            csvText($record['departamento']),
            formatDate($record['registrado_em'], 'd/m/Y H:i:s'),
        ], ';', '"', '');
    }
    fclose($output);
}

/** Confere os dois dígitos verificadores do CPF. */
function validCpf(string $cpf): bool
{
    if (!preg_match('/\A[0-9]{11}\z/', $cpf) || count(array_unique(str_split($cpf))) === 1) {
        return false;
    }
    for ($length = 9; $length <= 10; $length++) {
        $sum = 0;
        for ($index = 0; $index < $length; $index++) {
            $sum += (int) $cpf[$index] * ($length + 1 - $index);
        }
        if (((10 * $sum) % 11) % 10 !== (int) $cpf[$length]) {
            return false;
        }
    }
    return true;
}

/** Valida os traços da assinatura: listas de pontos [x, y] de 0 a 1000, com limite de tamanho. */
function signatureJson(string $value): ?string
{
    if (strlen($value) > 40000) {
        return null;
    }
    $strokes = json_decode($value, true, 8);
    if (!is_array($strokes) || !array_is_list($strokes) || count($strokes) > 100) {
        return null;
    }
    $points = 0;
    $movement = false;
    foreach ($strokes as $stroke) {
        if (!is_array($stroke) || !array_is_list($stroke) || !$stroke) {
            return null;
        }
        foreach ($stroke as $point) {
            $points++;
            if ($points > 3000 || !is_array($point) || !array_is_list($point) || count($point) !== 2) {
                return null;
            }
            foreach ($point as $position) {
                if (!is_int($position) || $position < 0 || $position > 1000) {
                    return null;
                }
            }
            $movement = $movement || $point !== $stroke[0];
        }
    }
    return $movement ? json_encode($strokes, JSON_THROW_ON_ERROR) : null;
}

/** Grava a presença. CPF repetido no mesmo evento não cria outro registro, e a pessoa vê a mesma confirmação. */
function registerAttendance(array $event): void
{
    if (!validCsrf()) {
        throw new DomainException('A sessão expirou. Atualize a página e envie o formulário novamente.');
    }
    $name = input($_POST, 'nome');
    $cpf = preg_replace('/[.\-\s]/', '', input($_POST, 'cpf'));
    $department = positiveInt($_POST, 'departamento');
    $signature = signatureJson(input($_POST, 'assinatura'));
    if (!textLength($name, 2, 140)) {
        throw new DomainException('Informe o seu nome completo.');
    }
    if (!validCpf($cpf)) {
        throw new DomainException('Confira o CPF e tente novamente.');
    }
    if (!$department || !query('SELECT 1 FROM gazin_eventos_departamentos WHERE evento_id = ? AND id = ?', [$event['id'], $department])->fetchColumn()) {
        throw new DomainException('Selecione um departamento da lista.');
    }
    if ($signature === null) {
        throw new DomainException('Faça sua assinatura no campo indicado.');
    }
    if (input($_POST, 'confirmacao') !== 'sim') {
        throw new DomainException('Marque a caixa para confirmar que você está presente.');
    }

    transaction(static function () use ($event, $department, $name, $cpf, $signature): void {
        $id = (int) $event['id'];
        $current = lockEvent($id);
        if (eventState($current) !== 'open') {
            throw new DomainException('A lista de presença deste evento foi encerrada.');
        }
        query(
            'INSERT INTO gazin_eventos_presencas (evento_id, departamento_id, nome, cpf, assinatura, texto_confirmado)
             VALUES (?, ?, ?, ?, CAST(? AS jsonb), ?)
             ON CONFLICT (evento_id, cpf) DO NOTHING',
            [$id, $department, $name, $cpf, $signature, $current['texto_presenca']]
        );
    });
}
