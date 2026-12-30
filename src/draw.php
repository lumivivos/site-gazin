<?php
declare(strict_types=1);

// Regras do sorteio. O que o telão consulta está em stage.php.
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
        [$id, $lastDraw ?? MAX_INTEGER]
    )->fetchAll();
}

/** Presentes que concorrem no lote: todos os que não saíram nos anteriores. Sem $draw, quem ainda não saiu em nenhum. */
function peopleInDraw(int $eventId, ?int $draw = null): array
{
    return query(
        'SELECT p.id, p.nome FROM gazin_eventos_presencas p
          WHERE p.evento_id = ? AND NOT EXISTS (
                SELECT 1 FROM gazin_eventos_resultados r
                 WHERE r.evento_id = p.evento_id AND r.presenca_id = p.id AND r.lote < ?)
          ORDER BY p.id',
        [$eventId, $draw ?? MAX_INTEGER]
    )->fetchAll();
}

/** Sorteia uma pessoa para cada item de $slots (id do brinde, ou null para suplente). Quem já saiu não participa. */
function drawPeople(int $eventId, array $slots, string $mode): void
{
    $people = array_column(peopleInDraw($eventId), 'id');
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
    // Embaralha só o necessário: a cada vez, uma pessoa ao acaso entre as que ainda não saíram.
    foreach ($slots as $position => $prizeId) {
        $selected = random_int($position, $peopleCount - 1);
        [$people[$position], $people[$selected]] = [$people[$selected], $people[$position]];
        $insert->execute([$eventId, $last['ordem'] + $position + 1, $people[$position], $prizeId, $last['lote'] + 1, $mode]);
    }
}

/** Sorteia as unidades pedidas de um brinde. A roleta aceita até 10 por vez para não ficar longa demais. */
function drawPrize(int $eventId): string
{
    $prizeId = positiveInt($_POST, 'brinde_id');
    $prize = array_column(eventPrizes($eventId), null, 'id')[$prizeId ?? 0] ?? null;
    if (!$prize) {
        throw new DomainException('Selecione um brinde para sortear.');
    }
    $mode = input($_POST, 'modo');
    if (!in_array($mode, ['roleta', 'suspense'], true)) {
        throw new DomainException('Escolha entre roleta e suspense.');
    }
    $left = (int) $prize['quantidade'] - (int) $prize['sorteados'];
    $quantity = positiveInt($_POST, 'unidades');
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
