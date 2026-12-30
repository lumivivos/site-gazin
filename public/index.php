<?php
declare(strict_types=1);

// Entrada única do site. O parâmetro da URL escolhe a página: ?telao, ?presenca, ?participar ou as do painel.
foreach (['bootstrap', 'actions', 'attendance', 'draw', 'views', 'stage-view', 'admin-view', 'admin-draw-view', 'admin-stage-view'] as $file) {
    require dirname(__DIR__) . '/src/' . $file . '.php';
}

ini_set('display_errors', '0');
ob_start();
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
// Só arquivos do próprio site: nada de script ou style dentro do HTML, nem de outros endereços.
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");

$post = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$action = input($_POST, 'acao');

try {
    if (isset($_GET['telao'])) {
        $event = eventByCode(input($_GET, 'telao'), true);
        if (!$event) {
            messagePage('Link indisponível', 'Abra o link do telão enviado pela organização.', 404);
            return;
        }
        if (isset($_GET['sinal'])) {
            markScreen((int) $event['id'], input($_GET, 'sinal') === 'aberto');
            http_response_code(204);
            return;
        }
        if (input($_GET, 'estado') === '1') {
            $data = screenData($event, max(0, (int) input($_GET, 'lote')));
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            return;
        }
        // stage.js põe o lote na URL durante a apresentação. Assim, atualizar a página não pula o sorteio.
        $seen = isset($_GET['lote']) ? max(0, (int) input($_GET, 'lote')) : lastDraw((int) $event['id']);
        screenPage($event, screenData($event, $seen, false), $seen);
        return;
    }

    if (isset($_GET['presenca'])) {
        $event = eventByCode(input($_GET, 'presenca'));
        if (!$event) {
            messagePage('Evento indisponível', 'Confira o link com a organização do evento.', 404);
            return;
        }
        beginSession();
        $error = null;
        if ($post) {
            try {
                registerAttendance($event);
                $_SESSION['recebido'] = $event['codigo'];
                redirectTo(linkTo(['presenca' => $event['codigo']]));
            } catch (DomainException $failure) {
                $event = eventByCode($event['codigo']);
                if (!$event) {
                    messagePage('Evento indisponível', 'Esta lista de presença não está mais disponível.', 404);
                    return;
                }
                $error = $failure->getMessage();
                http_response_code(422);
            }
        }
        $received = ($_SESSION['recebido'] ?? null) === $event['codigo'];
        if ($received) {
            unset($_SESSION['recebido']);
        }
        $showForm = $post || input($_GET, 'formulario') === '1';
        $departments = $showForm && eventState($event) === 'open' && !$received
            ? eventDepartments((int) $event['id'])
            : [];
        attendancePage($event, $departments, $received, $showForm, $error);
        return;
    }

    if (isset($_GET['participar'])) {
        $available = query(
            'SELECT codigo, nome, data_evento FROM gazin_eventos_eventos
              WHERE encerrado_em IS NULL ORDER BY data_evento DESC, id DESC'
        )->fetchAll();
        if (count($available) === 1) {
            redirectTo(linkTo(['presenca' => $available[0]['codigo'], 'formulario' => '1']));
        }
        availableEventsPage($available);
        return;
    }

    if (!isset($_GET['painel']) && !isset($_GET['evento']) && !isset($_GET['novo']) && !isset($_GET['imprimir'])) {
        landingPage();
        return;
    }

    beginSession();
    if (empty($_SESSION['admin'])) {
        if ($post && $action === 'entrar') {
            login();
            redirectTo(linkTo(['painel' => '1']));
        }
        loginPage(takeNotice());
        return;
    }

    if ($post && $action === 'sair') {
        if (validCsrf()) {
            $_SESSION = [];
            session_regenerate_id(true);
        }
        redirectTo(linkTo());
    }

    if (isset($_GET['imprimir'])) {
        $event = eventByCode(input($_GET, 'imprimir'));
        if (!$event) {
            messagePage('Evento indisponível', 'Selecione o evento novamente no painel.', 404);
            return;
        }
        posterPage($event);
        return;
    }

    // Consultado pelo painel a cada 2 segundos: libera os botões do sorteio e avisa quando há presença nova.
    if (isset($_GET['situacao'])) {
        $event = eventByCode(input($_GET, 'evento'));
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'open' => $event !== null && screenIsOpen((int) $event['id']),
            'attendance' => $event ? attendanceVersion((int) $event['id']) : '',
        ], JSON_THROW_ON_ERROR);
        return;
    }

    if (!$post && input($_GET, 'exportar') === 'presencas') {
        $event = eventByCode(input($_GET, 'evento'));
        if (!$event) {
            messagePage('Evento indisponível', 'Selecione o evento novamente no painel.', 404);
            return;
        }
        exportAttendance($event, attendanceFilters($_GET), attendanceOrder($_GET));
        return;
    }

    $events = query('SELECT * FROM gazin_eventos_eventos ORDER BY criado_em DESC, id DESC')->fetchAll();
    $event = isset($_GET['evento']) ? eventByCode(input($_GET, 'evento')) : ($events[0] ?? null);
    $creating = isset($_GET['novo']) || !$event;
    $source = null;
    if (isset($_GET['novo'], $_GET['duplicar'])) {
        $source = eventByCode(input($_GET, 'duplicar'));
        if (!$source) {
            adminPage($events, null, true, ['text' => 'O evento original não está mais disponível.', 'error' => true], $_POST);
            return;
        }
    }
    if ($post) {
        $target = $creating ? linkTo(['novo' => '1']) : linkTo(['evento' => $event['codigo']]);
        try {
            if (!validCsrf()) {
                throw new DomainException('A sessão expirou. Tente novamente.');
            }
            if ($action === 'criar') {
                $code = createEvent($source ? (int) $source['id'] : null);
                notice($source ? 'Evento duplicado. O novo link de presença já está disponível.' : 'Evento criado. O link de presença já está disponível.');
                redirectTo(linkTo(['evento' => $code]));
            }
            if ($action === 'excluir_evento') {
                if (!isset($_GET['evento']) || $creating || !$event) {
                    throw new DomainException('Selecione um evento para excluir.');
                }
                deleteEvent((int) $event['id']);
                notice('Evento excluído.');
                redirectTo(linkTo(['painel' => '1']));
            }
            if (!$event || $creating) {
                throw new DomainException('Selecione um evento para continuar.');
            }
            notice(updateEvent($event, $action));
            if (in_array($action, ['salvar_brinde', 'remover_brinde', 'sortear_brinde', 'sortear', 'finalizar'], true)) {
                $target = linkTo(['evento' => $event['codigo'], 'aba' => 'sorteio']);
            } elseif (in_array($action, ['trocar_tela', 'mostrar_mensagem'], true)) {
                $target = linkTo(['evento' => $event['codigo'], 'aba' => 'telao']);
            }
        } catch (DomainException $failure) {
            notice($failure->getMessage(), true);
            if ($action === 'criar') {
                adminPage($events, null, true, takeNotice(), $_POST, $source);
                return;
            }
        }
        redirectTo($target);
    }
    // A atualização automática não consome o aviso, que pertence à ação feita pela pessoa.
    $notice = isset($_GET['atualizar']) ? null : takeNotice();
    adminPage($events, $event, $creating, $notice, [], $source);
} catch (Throwable $error) {
    ob_clean();
    error_log('Gazin Eventos: ' . get_class($error) . ' (' . $error->getCode() . ') em '
        . basename($error->getFile()) . ':' . $error->getLine());
    if (isset($_GET['estado'])) {
        http_response_code(503);
        header('Content-Type: application/json; charset=utf-8');
        echo '{"error":"Não foi possível atualizar o telão."}';
        return;
    }
    messagePage('Serviço indisponível', 'Tente novamente em instantes ou entre em contato com a organização.', 503);
}
