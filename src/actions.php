<?php
declare(strict_types=1);

function login(): void
{
    if (!validCsrf()) {
        notice('Atualize a página e tente novamente.', true);
        return;
    }
    $source = $_SERVER['REMOTE_ADDR'] ?? 'local';
    $blocked = query(
        "SELECT 1 FROM gazin_eventos_tentativas_login
          WHERE origem = ? AND quantidade >= 8 AND inicio > CURRENT_TIMESTAMP - INTERVAL '15 minutes'",
        [$source]
    )->fetchColumn();
    if ($blocked) {
        notice('Muitas tentativas. Aguarde 15 minutos e tente novamente.', true);
        return;
    }
    $user = input($_POST, 'usuario');
    $password = is_string($_POST['senha'] ?? null) ? $_POST['senha'] : '';
    $hash = query('SELECT senha_hash FROM gazin_eventos_administradores WHERE usuario = ?', [$user])->fetchColumn();
    if (strlen($password) <= 72 && password_verify($password, $hash ?: '$2y$10$N9qo8uLOickgx2ZMRZoMyeIjZAgcfl7p92ldGxad68LJZdL17lhWy') && $hash) {
        query('DELETE FROM gazin_eventos_tentativas_login WHERE origem = ?', [$source]);
        session_regenerate_id(true);
        $_SESSION = ['admin' => $user];
        return;
    }
    query(
        "INSERT INTO gazin_eventos_tentativas_login AS login (origem, quantidade) VALUES (?, 1)
         ON CONFLICT (origem) DO UPDATE
            SET quantidade = CASE WHEN login.inicio <= CURRENT_TIMESTAMP - INTERVAL '15 minutes'
                                  THEN 1 ELSE login.quantidade + 1 END,
                inicio = CASE WHEN login.inicio <= CURRENT_TIMESTAMP - INTERVAL '15 minutes'
                              THEN CURRENT_TIMESTAMP ELSE login.inicio END",
        [$source]
    );
    notice('Usuário ou senha incorretos.', true);
}

function createEvent(?int $sourceId = null): string
{
    $name = input($_POST, 'nome');
    $date = input($_POST, 'data');
    $departmentText = input($_POST, 'departamentos');
    $departments = array_values(array_unique(array_filter(
        array_map('trim', preg_split('/\R/u', $departmentText) ?: []),
        static fn(string $name): bool => $name !== ''
    )));

    if (!textLength($name, 1, 140)) {
        throw new DomainException('Informe um nome de evento de até 140 caracteres.');
    }
    if (!preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $date, $parts) || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
        throw new DomainException('Informe uma data válida para o evento.');
    }
    if (!$departments || count($departments) > 100) {
        throw new DomainException('Informe de 1 a 100 departamentos, um por linha.');
    }
    foreach ($departments as $department) {
        if (!textLength($department, 1, 100)) {
            throw new DomainException('Cada departamento deve ter até 100 caracteres.');
        }
    }

    return transaction(static function () use ($name, $date, $departments, $sourceId): string {
        if ($sourceId !== null) {
            lockEvent($sourceId);
        }
        $code = bin2hex(random_bytes(16));
        $screenCode = bin2hex(random_bytes(16));
        $consent = 'Declaro que estou presente no evento ' . $name . ', em ' . dateLabel($date) . '.';
        $id = query(
            'INSERT INTO gazin_eventos_eventos (nome, data_evento, codigo, codigo_telao, texto_presenca) VALUES (?, ?, ?, ?, ?) RETURNING id',
            [$name, $date, $code, $screenCode, $consent]
        )->fetchColumn();
        $insert = db()->prepare('INSERT INTO gazin_eventos_departamentos (evento_id, nome) VALUES (?, ?)');
        foreach ($departments as $department) {
            $insert->execute([$id, $department]);
        }
        if ($sourceId !== null) {
            query(
                'INSERT INTO gazin_eventos_brindes (evento_id, nome, quantidade)
                 SELECT ?, nome, quantidade FROM gazin_eventos_brindes WHERE evento_id = ? ORDER BY id',
                [$id, $sourceId]
            );
        }
        return $code;
    });
}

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

function registerAttendance(array $event): void
{
    if (!validCsrf()) {
        throw new DomainException('A sessão expirou. Atualize a página e envie o formulário novamente.');
    }
    $name = input($_POST, 'nome');
    $cpf = preg_replace('/[.\-\s]/', '', input($_POST, 'cpf'));
    $department = filter_var(input($_POST, 'departamento'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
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

function drawAll(int $eventId, int $standbyCount): void
{
    $prizes = query('SELECT id, quantidade FROM gazin_eventos_brindes WHERE evento_id = ? ORDER BY id', [$eventId])->fetchAll();
    $quantity = (int) array_sum(array_column($prizes, 'quantidade'));
    if ($quantity === 0) {
        throw new DomainException('Cadastre pelo menos um brinde antes de sortear.');
    }
    $people = query('SELECT id FROM gazin_eventos_presencas WHERE evento_id = ?', [$eventId])->fetchAll(PDO::FETCH_COLUMN);
    $peopleCount = count($people);
    if ($quantity > $peopleCount) {
        throw new DomainException('Há mais brindes que participantes. Ajuste as quantidades antes de sortear.');
    }
    if ($standbyCount > $peopleCount - $quantity) {
        throw new DomainException('A quantidade de suplentes supera o número de participantes restantes.');
    }

    $drawCount = $quantity + $standbyCount;
    for ($position = 0; $position < $drawCount; $position++) {
        $selected = random_int($position, $peopleCount - 1);
        [$people[$position], $people[$selected]] = [$people[$selected], $people[$position]];
    }

    $position = 0;
    $insert = db()->prepare('INSERT INTO gazin_eventos_resultados (evento_id, ordem, presenca_id, brinde_id) VALUES (?, ?, ?, ?)');
    foreach ($prizes as $prize) {
        for ($unit = 0; $unit < (int) $prize['quantidade']; $unit++) {
            $insert->execute([$eventId, $position + 1, $people[$position], $prize['id']]);
            $position++;
        }
    }
    for (; $position < $drawCount; $position++) {
        $insert->execute([$eventId, $position + 1, $people[$position], null]);
    }
    query('UPDATE gazin_eventos_eventos SET sorteado_em = CURRENT_TIMESTAMP WHERE id = ?', [$eventId]);
}

function updateEvent(array $event, string $action): string
{
    return transaction(static function () use ($event, $action): string {
        $id = (int) $event['id'];
        $state = eventState(lockEvent($id));
        if ($state === 'drawn') {
            if ($action === 'sortear') {
                return 'O sorteio já está salvo.';
            }
            throw new DomainException('Este evento já tem um resultado salvo.');
        }
        switch ($action) {
            case 'encerrar':
                query('UPDATE gazin_eventos_eventos SET encerrado_em = COALESCE(encerrado_em, CURRENT_TIMESTAMP) WHERE id = ?', [$id]);
                return 'Lista de presença encerrada.';
            case 'reabrir':
                query('UPDATE gazin_eventos_eventos SET encerrado_em = NULL WHERE id = ?', [$id]);
                return 'Lista de presença reaberta.';
            case 'sortear':
                if ($state !== 'closed') {
                    throw new DomainException('Encerre a lista de presença antes de sortear.');
                }
                $standbyInput = input($_POST, 'suplentes');
                $standbyCount = $standbyInput === '' ? 0 : filter_var($standbyInput, FILTER_VALIDATE_INT, [
                    'options' => ['min_range' => 0],
                ]);
                if ($standbyCount === false) {
                    throw new DomainException('Informe uma quantidade válida de suplentes.');
                }
                drawAll($id, $standbyCount);
                return 'Sorteio concluído. Os resultados estão no telão.';
            case 'salvar_brinde':
                $name = input($_POST, 'brinde');
                $quantity = filter_var(input($_POST, 'quantidade'), FILTER_VALIDATE_INT, [
                    'options' => ['min_range' => 1, 'max_range' => 2147483647],
                ]);
                if (!textLength($name, 1, 120) || !$quantity) {
                    throw new DomainException('Informe o nome e uma quantidade válida para o brinde.');
                }
                $prizeId = filter_var(input($_POST, 'brinde_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($prizeId) {
                    query('UPDATE gazin_eventos_brindes SET nome = ?, quantidade = ? WHERE evento_id = ? AND id = ?', [$name, $quantity, $id, $prizeId]);
                } else {
                    query('INSERT INTO gazin_eventos_brindes (evento_id, nome, quantidade) VALUES (?, ?, ?)', [$id, $name, $quantity]);
                }
                return 'Brinde salvo.';
            case 'remover_brinde':
                $prizeId = filter_var(input($_POST, 'brinde_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if (!$prizeId) {
                    throw new DomainException('Brinde indisponível.');
                }
                query('DELETE FROM gazin_eventos_brindes WHERE evento_id = ? AND id = ?', [$id, $prizeId]);
                return 'Brinde removido.';
        }
        throw new DomainException('Ação indisponível.');
    });
}

function deleteEvent(int $id): void
{
    transaction(static function () use ($id): void {
        lockEvent($id);
        foreach (['resultados', 'presencas', 'brindes', 'departamentos'] as $table) {
            query("DELETE FROM gazin_eventos_$table WHERE evento_id = ?", [$id]);
        }
        query('DELETE FROM gazin_eventos_eventos WHERE id = ?', [$id]);
    });
}

function screenData(array $event): array
{
    $state = eventState($event);
    return [
        'state' => $state,
        'count' => attendanceCount((int) $event['id']),
        'winners' => $state === 'drawn' ? winners((int) $event['id']) : [],
    ];
}
