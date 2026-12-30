<?php
declare(strict_types=1);

// Telão: qual tela aparece, dados que ele consulta e aviso de que está aberto.
// O HTML fica em stage-view.php e o comportamento em public/assets/stage.js.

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

/** Grava a tela sem conferir se está disponível. 'auto' faz o telão acompanhar o evento. */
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

/** Número do último lote com ganhadores, ou 0. */
function lastDraw(int $eventId): int
{
    return (int) query(
        'SELECT COALESCE(max(lote), 0) FROM gazin_eventos_resultados WHERE evento_id = ? AND brinde_id IS NOT NULL',
        [$eventId]
    )->fetchColumn();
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
