<?php
declare(strict_types=1);

// Login e ações do organizador sobre os eventos.

/** Confere a senha. Após 8 erros do mesmo endereço, bloqueia por 15 minutos. */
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
    // Usuário inexistente também passa por password_verify, com um hash qualquer: assim o tempo de resposta não revela quais existem.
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

/** Separa por linha, vírgula, ponto e vírgula ou ponto. O ponto de siglas como "T.I." é mantido. */
function splitDepartments(string $text): array
{
    $names = preg_split('/[\r\n,;]|(?<!(?<!\p{L})\p{L})\./u', $text) ?: [];
    return array_values(array_unique(array_filter(
        array_map('trim', $names),
        static fn(string $name): bool => $name !== ''
    )));
}

/** Cria um evento. Com $sourceId, copia também os brindes do evento original. */
function createEvent(?int $sourceId = null): string
{
    $name = input($_POST, 'nome');
    $date = input($_POST, 'data');
    $departments = splitDepartments(input($_POST, 'departamentos'));

    if (!textLength($name, 1, 140)) {
        throw new DomainException('Informe um nome de evento de até 140 caracteres.');
    }
    if (!preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $date, $parts) || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
        throw new DomainException('Informe uma data válida para o evento.');
    }
    if ($date < today()) {
        throw new DomainException('A data do evento não pode ser anterior a hoje.');
    }
    if (!$departments || count($departments) > 100) {
        throw new DomainException('Informe de 1 a 100 departamentos.');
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
        $consent = 'Eu concordo que estou presente no evento ' . $name . ', em ' . dateLabel($date) . '.';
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

/**
 * Executa uma ação do painel com o evento travado, para dois cliques simultâneos não se atropelarem.
 * Estados do evento: open (recebendo presenças) -> closed (sorteio liberado) -> drawn (finalizado).
 * Só volta de closed para open enquanto ninguém tiver sido sorteado.
 */
function updateEvent(array $event, string $action): string
{
    return transaction(static function () use ($event, $action): string {
        $id = (int) $event['id'];
        $event = lockEvent($id);
        $state = eventState($event);
        if ($action === 'trocar_tela') {
            return chooseScreen($event);
        }
        if ($action === 'mostrar_mensagem') {
            return showMessage($id);
        }
        if ($state === 'drawn') {
            if (in_array($action, ['sortear', 'finalizar'], true)) {
                return 'O sorteio já está salvo.';
            }
            throw new DomainException('Este evento já tem um resultado salvo.');
        }
        switch ($action) {
            case 'encerrar':
                query('UPDATE gazin_eventos_eventos SET encerrado_em = COALESCE(encerrado_em, CURRENT_TIMESTAMP) WHERE id = ?', [$id]);
                return 'Lista de presença encerrada.';
            case 'reabrir':
                if (winners($id)) {
                    throw new DomainException('O sorteio já começou. A lista não pode mais ser reaberta.');
                }
                query('UPDATE gazin_eventos_eventos SET encerrado_em = NULL WHERE id = ?', [$id]);
                return 'Lista de presença reaberta.';
            case 'sortear_brinde':
            case 'sortear':
            case 'finalizar':
                if ($state !== 'closed') {
                    throw new DomainException('Encerre a lista de presença antes de sortear.');
                }
                if ($action !== 'finalizar' && !screenIsOpen($id)) {
                    throw new DomainException('Abra o telão deste evento antes de sortear.');
                }
                // Depois do sorteio, o telão mostra os ganhadores.
                setScreen($id, 'auto');
                if ($action === 'sortear_brinde') {
                    return drawPrize($id);
                }
                finishDraw($id, $action === 'sortear');
                return $action === 'sortear' ? 'Sorteio concluído. Os resultados estão no telão.' : 'Sorteio finalizado.';
            case 'salvar_brinde':
                $name = input($_POST, 'brinde');
                $quantity = positiveInt($_POST, 'quantidade');
                if (!textLength($name, 1, 120) || !$quantity) {
                    throw new DomainException('Informe o nome e uma quantidade válida para o brinde.');
                }
                $prizeId = positiveInt($_POST, 'brinde_id');
                if ($prizeId) {
                    if ($quantity < drawnUnits($id, $prizeId)) {
                        throw new DomainException('A quantidade não pode ser menor que o número de unidades já sorteadas.');
                    }
                    query('UPDATE gazin_eventos_brindes SET nome = ?, quantidade = ? WHERE evento_id = ? AND id = ?', [$name, $quantity, $id, $prizeId]);
                } else {
                    query('INSERT INTO gazin_eventos_brindes (evento_id, nome, quantidade) VALUES (?, ?, ?)', [$id, $name, $quantity]);
                }
                return 'Brinde salvo.';
            case 'remover_brinde':
                $prizeId = positiveInt($_POST, 'brinde_id');
                if (!$prizeId) {
                    throw new DomainException('Brinde indisponível.');
                }
                if (drawnUnits($id, $prizeId) > 0) {
                    throw new DomainException('Este brinde já tem ganhador e não pode ser removido.');
                }
                query('DELETE FROM gazin_eventos_brindes WHERE evento_id = ? AND id = ?', [$id, $prizeId]);
                return 'Brinde removido.';
        }
        throw new DomainException('Ação indisponível.');
    });
}

/** Apaga o evento e tudo o que depende dele. Não há como recuperar. */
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

