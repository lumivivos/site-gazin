<?php
declare(strict_types=1);

// Regras do sorteio e dados que o telão consulta.
//
// Cada clique em "Sortear" grava um lote na tabela de resultados. O telão guarda o número do último lote
// que já mostrou e pede o seguinte, por isso nenhum sorteio se perde nem se repete na tela.
// O ganhador é sempre decidido aqui, com random_int. A roleta do telão só apresenta o resultado salvo.

/** Brindes do evento com a quantidade que já foi sorteada. */
function eventPrizes(int $id): array
{
    return query(
        'SELECT b.id, b.nome, b.quantidade, count(r.ordem) AS sorteados
           FROM gazin_eventos_brindes b
           LEFT JOIN gazin_eventos_resultados r ON r.evento_id = b.evento_id AND r.brinde_id = b.id
          WHERE b.evento_id = ? GROUP BY b.id ORDER BY b.id',
        [$id]
    )->fetchAll();
}

/** Ganhadores na ordem do sorteio, sem os suplentes (resultados sem brinde). "cor" escolhe a classe prize-0 a prize-5 do CSS. */
function winners(int $id, ?int $lastDraw = null): array
{
    return query(
        'SELECT p.nome AS pessoa, b.nome AS brinde,
                (SELECT count(*) FROM gazin_eventos_brindes x WHERE x.evento_id = b.evento_id AND x.id < b.id) % 6 AS cor
           FROM gazin_eventos_resultados r
           JOIN gazin_eventos_presencas p ON p.evento_id = r.evento_id AND p.id = r.presenca_id
           JOIN gazin_eventos_brindes b ON b.evento_id = r.evento_id AND b.id = r.brinde_id
          WHERE r.evento_id = ? AND r.lote <= ?
          ORDER BY r.ordem',
        [$id, $lastDraw ?? 2147483647]
    )->fetchAll();
}

/** Sorteia uma pessoa para cada item de $slots (id do brinde, ou null para suplente). Quem já saiu não participa. */
function drawPeople(int $eventId, array $slots, string $mode): void
{
    $people = query(
        'SELECT p.id FROM gazin_eventos_presencas p
          WHERE p.evento_id = ? AND NOT EXISTS (
                SELECT 1 FROM gazin_eventos_resultados r WHERE r.evento_id = p.evento_id AND r.presenca_id = p.id)
          ORDER BY p.id',
        [$eventId]
    )->fetchAll(PDO::FETCH_COLUMN);
    $peopleCount = count($people);
    $prizeCount = count(array_filter($slots, static fn(?int $slot): bool => $slot !== null));
    if ($prizeCount > $peopleCount) {
        throw new DomainException('Há mais brindes que participantes disponíveis. Ajuste a quantidade antes de sortear.');
    }
    if (count($slots) > $peopleCount) {
        throw new DomainException('A quantidade de suplentes supera o número de participantes restantes.');
    }

    $last = query(
        'SELECT COALESCE(max(ordem), 0) AS ordem, COALESCE(max(lote), 0) AS lote FROM gazin_eventos_resultados WHERE evento_id = ?',
        [$eventId]
    )->fetch();
    $insert = db()->prepare(
        'INSERT INTO gazin_eventos_resultados (evento_id, ordem, presenca_id, brinde_id, lote, modo) VALUES (?, ?, ?, ?, ?, ?)'
    );
    foreach ($slots as $position => $prizeId) {
        $selected = random_int($position, $peopleCount - 1);
        [$people[$position], $people[$selected]] = [$people[$selected], $people[$position]];
        $insert->execute([$eventId, $last['ordem'] + $position + 1, $people[$position], $prizeId, $last['lote'] + 1, $mode]);
    }
}

/** Sorteia as unidades pedidas de um brinde. A roleta aceita até 10 por vez para não ficar longa demais. */
function drawPrize(int $eventId): string
{
    $prizeId = filter_var(input($_POST, 'brinde_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $prize = array_column(eventPrizes($eventId), null, 'id')[$prizeId ?: 0] ?? null;
    if (!$prize) {
        throw new DomainException('Selecione um brinde para sortear.');
    }
    $mode = input($_POST, 'modo');
    if (!in_array($mode, ['roleta', 'suspense'], true)) {
        throw new DomainException('Escolha entre roleta e suspense.');
    }
    $left = (int) $prize['quantidade'] - (int) $prize['sorteados'];
    $quantity = filter_var(input($_POST, 'unidades'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$quantity || $quantity > $left) {
        throw new DomainException($left > 0 ? 'Informe de 1 a ' . $left . ' para este brinde.' : 'Este brinde já foi todo sorteado.');
    }
    if ($mode === 'roleta' && $quantity > 10) {
        throw new DomainException('Na roleta, sorteie até 10 unidades por vez.');
    }
    drawPeople($eventId, array_fill(0, $quantity, $prizeId), $mode);
    return $mode === 'roleta'
        ? 'Roleta pronta. No telão, clique em “Girar a roleta”.'
        : 'Sorteio de ' . $prize['nome'] . ' feito. O resultado aparece no telão.';
}

/** Encerra o sorteio do evento, com suplentes opcionais. Com $drawRemaining, antes sorteia tudo o que resta. */
function finishDraw(int $eventId, bool $drawRemaining): void
{
    $standbyInput = input($_POST, 'suplentes');
    $standbyCount = $standbyInput === '' ? 0 : filter_var($standbyInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
    if ($standbyCount === false || $standbyCount > attendanceCount($eventId)) {
        throw new DomainException('Informe uma quantidade válida de suplentes.');
    }
    $slots = [];
    if ($drawRemaining) {
        $prizes = eventPrizes($eventId);
        $left = array_sum(array_column($prizes, 'quantidade')) - array_sum(array_column($prizes, 'sorteados'));
        if ($left === 0) {
            throw new DomainException('Cadastre pelo menos um brinde antes de sortear.');
        }
        if ($left > attendanceCount($eventId)) {
            throw new DomainException('Há mais brindes que participantes. Ajuste as quantidades antes de sortear.');
        }
        foreach ($prizes as $prize) {
            for ($unit = (int) $prize['sorteados']; $unit < (int) $prize['quantidade']; $unit++) {
                $slots[] = (int) $prize['id'];
            }
        }
    } elseif (!winners($eventId)) {
        throw new DomainException('Sorteie pelo menos um brinde antes de finalizar.');
    }
    for ($standby = 0; $standby < $standbyCount; $standby++) {
        $slots[] = null;
    }
    drawPeople($eventId, $slots, 'suspense');
    query('UPDATE gazin_eventos_eventos SET sorteado_em = CURRENT_TIMESTAMP WHERE id = ?', [$eventId]);
}

/** Unidades de um brinde que já têm ganhador. Impede reduzir ou remover o que já saiu. */
function drawnUnits(int $eventId, int $prizeId): int
{
    return (int) query(
        'SELECT count(*) FROM gazin_eventos_resultados WHERE evento_id = ? AND brinde_id = ?',
        [$eventId, $prizeId]
    )->fetchColumn();
}

/** Número do último lote com ganhadores, ou 0. */
function lastDraw(int $eventId): int
{
    return (int) query(
        'SELECT COALESCE(max(lote), 0) FROM gazin_eventos_resultados WHERE evento_id = ? AND brinde_id IS NOT NULL',
        [$eventId]
    )->fetchColumn();
}

/** Telas do telão: nome, descrição e, quando a tela não está disponível, o motivo. */
const SCREENS = [
    'inicio' => ['Abertura', 'Nome do evento e total de presenças', ''],
    'qr' => ['QR Code', 'Para registrar presença', 'Só com a lista aberta'],
    'espera' => ['Espera', 'Aviso de que o sorteio vai começar', 'Só com a lista encerrada, antes de finalizar'],
    'roleta' => ['Roleta', 'Nomes de quem concorre, só para exibir', 'Só com a lista encerrada e o sorteio em aberto'],
    'ganhadores' => ['Ganhadores', 'Quem já ganhou e qual brinde', 'Depois do primeiro sorteio'],
    'mensagem' => ['Mensagem', 'O texto que você escreveu', 'Escreva a mensagem abaixo'],
    'encerramento' => ['Encerramento', 'Agradecimento pela participação', ''],
];

/** Diz se a tela faz sentido agora: não há QR Code com a lista encerrada, nem ganhadores antes do sorteio. */
function screenAvailable(string $screen, array $event, int $people, int $winners): bool
{
    $state = eventState($event);
    return match ($screen) {
        'inicio', 'encerramento' => true,
        'qr' => $state === 'open',
        'espera' => $state === 'closed',
        'roleta' => $state === 'closed' && $people > $winners,
        'ganhadores' => $winners > 0,
        'mensagem' => $event['telao_mensagem'] !== '',
        default => false,
    };
}

/**
 * Tela que o telão mostra agora. Sem uma escolha válida do organizador (telao_tela = 'auto'),
 * acompanha o evento: QR Code, espera e ganhadores.
 */
function currentScreen(array $event, int $people, int $winners): string
{
    if (screenAvailable($event['telao_tela'], $event, $people, $winners)) {
        return $event['telao_tela'];
    }
    return eventState($event) === 'open' ? 'qr' : ($winners > 0 ? 'ganhadores' : 'espera');
}

/** Salva a tela escolhida. O telão troca na próxima consulta. */
function chooseScreen(array $event): string
{
    $id = (int) $event['id'];
    $screen = input($_POST, 'tela');
    if (!screenAvailable($screen, $event, attendanceCount($id), count(winners($id)))) {
        throw new DomainException('Esta tela não está disponível agora.');
    }
    setScreen($id, $screen);
    return 'No telão: ' . SCREENS[$screen][0] . '.';
}

/** Salva a mensagem do organizador e já a coloca no telão. */
function showMessage(int $eventId): string
{
    $message = str_replace("\r\n", "\n", input($_POST, 'mensagem'));
    if (!textLength($message, 1, 200)) {
        throw new DomainException('Escreva uma mensagem de até 200 caracteres.');
    }
    query('UPDATE gazin_eventos_eventos SET telao_mensagem = ? WHERE id = ?', [$message, $eventId]);
    setScreen($eventId, 'mensagem');
    return 'Mensagem enviada ao telão.';
}

function setScreen(int $eventId, string $screen): void
{
    query('UPDATE gazin_eventos_eventos SET telao_tela = ? WHERE id = ?', [$screen, $eventId]);
}

/**
 * Dados do telão. $seen é o último lote já apresentado; o seguinte vai em "draw" para ser animado.
 * Com $revealNext falso, os ganhadores do lote que ainda vai ser apresentado ficam de fora.
 */
function screenData(array $event, int $seen, bool $revealNext = true): array
{
    $id = (int) $event['id'];
    $next = query(
        'SELECT lote, modo FROM gazin_eventos_resultados
          WHERE evento_id = ? AND brinde_id IS NOT NULL AND lote > ? ORDER BY lote LIMIT 1',
        [$id, $seen]
    )->fetch();
    $count = attendanceCount($id);
    $winners = winners($id, $next ? ($revealNext ? (int) $next['lote'] : $seen) : null);
    $screen = currentScreen($event, $count, count($winners));
    return [
        'state' => eventState($event),
        'screen' => $screen,
        'message' => $event['telao_mensagem'],
        'count' => $count,
        'winners' => $winners,
        'names' => $screen === 'roleta' ? array_column(peopleInDraw($id, $seen + 1), 'nome') : [],
        'draw' => $next ? drawForScreen($id, (int) $next['lote'], $next['modo']) : null,
    ];
}

/** Presentes que concorrem no lote: todos os que não ganharam nos lotes anteriores. */
function peopleInDraw(int $eventId, int $draw): array
{
    return query(
        'SELECT p.id, p.nome FROM gazin_eventos_presencas p
          WHERE p.evento_id = ? AND NOT EXISTS (
                SELECT 1 FROM gazin_eventos_resultados r
                 WHERE r.evento_id = p.evento_id AND r.presenca_id = p.id AND r.lote < ?)
          ORDER BY p.id',
        [$eventId, $draw]
    )->fetchAll();
}

/** Nomes que entram na roleta e a posição de cada ganhador na lista. Usa posição porque pode haver nomes iguais. */
function drawForScreen(int $eventId, int $draw, string $mode): array
{
    $people = peopleInDraw($eventId, $draw);
    $positions = array_flip(array_column($people, 'id'));
    $results = query(
        'SELECT r.presenca_id, b.nome AS brinde FROM gazin_eventos_resultados r
           JOIN gazin_eventos_brindes b ON b.evento_id = r.evento_id AND b.id = r.brinde_id
          WHERE r.evento_id = ? AND r.lote = ? ORDER BY r.ordem',
        [$eventId, $draw]
    )->fetchAll();
    return [
        'id' => $draw,
        'mode' => $mode,
        'names' => array_column($people, 'nome'),
        'winners' => array_map(
            static fn(array $result): array => ['index' => $positions[$result['presenca_id']], 'prize' => $result['brinde']],
            $results
        ),
    ];
}

/**
 * Registra que o telão está aberto ou acabou de fechar.
 * stage.js avisa a cada 5 segundos e também ao fechar a página.
 */
function markScreen(int $eventId, bool $open): void
{
    query(
        'UPDATE gazin_eventos_eventos SET telao_visto_em = ' . ($open ? 'CURRENT_TIMESTAMP' : 'NULL') . ' WHERE id = ?',
        [$eventId]
    );
}

/** A folga de 70 segundos existe porque o navegador atrasa abas escondidas para até um aviso por minuto. */
function screenIsOpen(int $eventId): bool
{
    return (bool) query(
        "SELECT 1 FROM gazin_eventos_eventos WHERE id = ? AND telao_visto_em > CURRENT_TIMESTAMP - INTERVAL '70 seconds'",
        [$eventId]
    )->fetchColumn();
}
