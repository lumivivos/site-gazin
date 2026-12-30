<?php
declare(strict_types=1);

// Aba Sorteio do painel: escolha do brinde, modo, finalização, brindes e ganhadores.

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

/**
 * Situação do telão e escolha da tela. admin.js consulta o endereço em data-screen-check
 * e atualiza os botões com data-needs-screen.
 */
function screenBox(array $event, string $screen, bool $open, int $people, int $winners): void
{
    $state = eventState($event);
    $chosen = $event['telao_tela'];
    if (!screenAvailable($chosen, $state, $people, $winners)) {
        $chosen = 'auto';
    }
    ?>
    <div class="screen-box" data-screen-box>
        <div class="screen-status<?= $open ? ' open' : '' ?>" data-screen-check="<?= e(linkTo(['evento' => $event['codigo'], 'telao_aberto' => '1'])) ?>">
            <p role="status" data-screen-text><?= $open ? 'Telão aberto' : 'Telão fechado. Abra o telão para usar.' ?></p>
            <a class="button primary compact" href="<?= e($screen) ?>" target="_blank" rel="noopener" data-screen-link <?= $open ? 'hidden' : '' ?>>Abrir telão <span aria-hidden="true">↗</span></a>
        </div>
        <form method="post" class="screen-choice" aria-label="Tela do telão">
            <?php csrfField(); ?>
            <input type="hidden" name="acao" value="trocar_tela">
            <strong>Mostrar no telão</strong>
            <div>
                <?php foreach (SCREENS as $key => $label): ?>
                    <button name="tela" value="<?= e($key) ?>" type="submit" aria-pressed="<?= $key === $chosen ? 'true' : 'false' ?>" <?= screenAvailable($key, $state, $people, $winners) ? '' : 'disabled' ?>><?= e($label) ?></button>
                <?php endforeach; ?>
            </div>
            <p class="help">Automático acompanha o evento: QR Code, espera e ganhadores. Se um sorteio estiver na tela, a troca acontece quando ele terminar.</p>
        </form>
    </div>
    <?php
}

function drawForm(array $prizes, bool $screenOpen): void
{
    ?>
    <form method="post" class="draw-one" <?= confirmation('Sortear este brinde?', 'O sorteio vai para o telão. Confira se o som está ativado nele. Não é possível desfazer nem refazer.', 'Sim, sortear') ?>>
        <?php csrfField(); ?>
        <h3>Sortear um brinde</h3>
        <div class="draw-one-fields">
            <label>Brinde
                <select name="brinde_id" data-draw-choice required>
                    <?php foreach ($prizes as $prize): ?>
                        <?php $units = (int) $prize['quantidade'] - (int) $prize['sorteados']; ?>
                        <?php if ($units > 0): ?><option value="<?= e($prize['id']) ?>" data-units="<?= e($units) ?>"><?= e($prize['nome']) ?> (<?= $units === 1 ? 'resta 1' : 'restam ' . e($units) ?>)</option><?php endif; ?>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Quantos agora<input name="unidades" type="number" min="1" value="1" required></label>
        </div>
        <fieldset class="draw-modes">
            <legend>Como sortear</legend>
            <label><input type="radio" name="modo" value="roleta" checked><span><strong>Roleta</strong>Você gira no telão, com os nomes dos presentes. Até 10 por vez.</span></label>
            <label><input type="radio" name="modo" value="suspense"><span><strong>Suspense</strong>Contagem regressiva e revelação, sem roleta.</span></label>
        </fieldset>
        <button class="button primary wide" name="acao" value="sortear_brinde" type="submit" data-needs-screen <?= $screenOpen ? '' : 'disabled' ?>>Sortear brinde</button>
        <p class="help">No telão, clique em “Ativar som” antes de começar.</p>
    </form>
    <?php
}

/** Sorteia tudo o que resta ou finaliza, com um único campo de suplentes. */
function drawEnding(int $drawn, int $left, int $available, bool $screenOpen): void
{
    $canDrawAll = $left > 0 && $left <= $available;
    if (!$canDrawAll && $drawn === 0) {
        return;
    }
    $maxStandbys = $drawn > 0 ? $available : $available - $left;
    ?>
    <details class="draw-end" <?= $left === 0 || $available === 0 ? 'open' : '' ?>>
        <summary><?= $canDrawAll ? 'Sortear tudo de uma vez ou finalizar' : 'Finalizar o sorteio' ?></summary>
        <form method="post" class="draw-actions">
            <?php csrfField(); ?>
            <?php if ($maxStandbys > 0): ?>
                <label>Suplentes (opcional)
                    <input name="suplentes" type="number" min="0" max="<?= e($maxStandbys) ?>" value="0">
                </label>
            <?php endif; ?>
            <?php if ($canDrawAll): ?>
                <button class="button secondary" name="acao" value="sortear" type="submit" data-needs-screen <?= $screenOpen ? '' : 'disabled' ?> <?= confirmation(
                    'Sortear todos de uma vez?',
                    'Os ganhadores aparecem juntos no telão e o sorteio é finalizado. Não é possível desfazer nem refazer.',
                    'Sim, sortear todos'
                ) ?>><?= $drawn > 0 ? 'Sortear os ' . e($left) . ' restantes' : 'Sortear todos os brindes' ?></button>
            <?php endif; ?>
            <?php if ($drawn > 0): ?>
                <button class="button <?= $left > 0 ? 'secondary' : 'primary' ?>" name="acao" value="finalizar" type="submit" <?= confirmation(
                    'Finalizar o sorteio?',
                    ($left > 0 ? 'Ainda há brindes sem sortear: ' . $left . '. ' : '') . 'Depois de finalizar, não dá para sortear mais nada neste evento.',
                    'Sim, finalizar'
                ) ?>>Finalizar sorteio</button>
            <?php endif; ?>
        </form>
    </details>
    <?php
}

function prizeList(array $prizes): void
{
    ?>
    <div class="prize-box">
        <h3>Brindes</h3>
        <?php prizeForm(); ?>
        <?php if ($prizes): ?>
            <ul class="prizes">
                <?php foreach ($prizes as $prize): ?>
                    <li>
                        <details>
                            <summary>
                                <strong><?= e($prize['nome']) ?></strong>
                                <span class="prize-quantity"><?php if ((int) $prize['sorteados'] > 0): ?><b><?= e($prize['sorteados']) ?></b> de <?= e($prize['quantidade']) ?> <?= (int) $prize['quantidade'] === 1 ? 'sorteada' : 'sorteadas' ?><?php else: ?><b><?= e($prize['quantidade']) ?></b> <?= (int) $prize['quantidade'] === 1 ? 'unidade' : 'unidades' ?><?php endif; ?></span>
                                <span class="button secondary prize-toggle"><span class="when-closed">Editar</span><span class="when-open">Fechar</span></span>
                            </summary>
                            <div class="prize-edit">
                                <?php prizeForm($prize); ?>
                                <form method="post" <?= confirmation('Remover este brinde?', 'O brinde "' . $prize['nome'] . '" sai do sorteio deste evento.', 'Sim, remover', true) ?>>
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
    </div>
    <?php
}

function adminDraw(array $event, array $prizes, int $people, bool $visible): void
{
    $state = eventState($event);
    $screen = linkTo(['telao' => $event['codigo_telao']]);
    $winners = winners((int) $event['id']);
    $drawn = count($winners);
    $left = (int) array_sum(array_column($prizes, 'quantidade')) - $drawn;
    $available = $people - $drawn;
    $screenOpen = screenIsOpen((int) $event['id']);
    ?>
    <section class="panel" id="sorteio" data-tab="sorteio" <?= $visible ? '' : 'hidden' ?>>
        <div class="panel-heading"><h2>Sorteio</h2><p>Uma chance por participante. Cada pessoa pode ganhar um brinde.</p></div>
        <?php screenBox($event, $screen, $screenOpen, $people, $drawn); ?>
        <?php if ($state !== 'drawn'): ?>
            <div class="draw-layout">
                <div class="draw-main">
                    <?php if ($state === 'open'): ?>
                        <div class="draw-wait">
                            <h3>A lista ainda está aberta</h3>
                            <p class="muted">Quando todos tiverem assinado, encerre a lista de presença para liberar o sorteio.</p>
                            <?php closeAttendanceButton(); ?>
                        </div>
                    <?php elseif ($left > 0 && $available > 0): ?>
                        <?php drawForm($prizes, $screenOpen); ?>
                        <?php if ($left > $available): ?><p class="help">Restam <?= e($left) ?> brindes para <?= e($available) ?> participantes sem prêmio.</p><?php endif; ?>
                    <?php else: ?>
                        <div class="draw-wait">
                            <?php if ($drawn > 0): ?>
                                <h3><?= $left > 0 ? 'Todos os presentes já ganharam' : 'Todos os brindes foram sorteados' ?></h3>
                                <p class="muted">Finalize o sorteio para concluir o evento.</p>
                            <?php elseif ($left === 0): ?>
                                <h3>Falta cadastrar os brindes</h3>
                                <p class="muted">Adicione um brinde para liberar o sorteio.</p>
                            <?php else: ?>
                                <h3>Nenhuma presença registrada</h3>
                                <p class="muted">Reabra a lista no Dashboard para receber presenças.</p>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <?php if ($state === 'closed') { drawEnding($drawn, $left, $available, $screenOpen); } ?>
                </div>
                <?php prizeList($prizes); ?>
            </div>
        <?php endif; ?>
        <?php if ($winners): ?>
            <div class="draw-results">
                <h3><?= $state === 'drawn' ? 'Ganhadores' : 'Já sorteados' ?></h3>
                <ul class="winners-grid admin-winners"><?php winnerCards($winners); ?></ul>
            </div>
        <?php endif; ?>
        <?php if ($state === 'drawn'): ?>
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
        <?php endif; ?>
    </section>
    <?php
}
