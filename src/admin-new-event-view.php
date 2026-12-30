<?php
declare(strict_types=1);

// Tela de novo evento e de duplicar evento. O calendário e os departamentos funcionam em public/assets/new-event.js.

/** Formulário de novo evento. $draft repõe o que foi digitado quando há erro; $source é o evento que está sendo duplicado. */
function newEventForm(array $draft, ?array $source, ?array $notice, bool $canCancel): void
{
    $formUrl = ['novo' => '1'];
    if ($source) {
        $formUrl['duplicar'] = $source['codigo'];
        if (!$draft) {
            $draft = [
                'nome' => $source['nome'],
                'departamentos' => implode("\n", array_column(eventDepartments((int) $source['id']), 'nome')),
            ];
        }
    }
    $title = $source ? 'Duplicar evento' : 'Novo evento';
    ?>
    <section class="new-event-card">
        <header class="new-event-heading">
            <p class="eyebrow">Eventos</p>
            <h1><?= e($title) ?></h1>
            <?php if ($source): ?>
                <p>Escolha a data da cópia de <strong><?= e($source['nome']) ?></strong>. O novo evento terá os mesmos brindes, um QR Code próprio e uma lista de presença vazia.</p>
            <?php else: ?>
                <p>Preencha os dados para liberar a lista de presença.</p>
            <?php endif; ?>
        </header>
        <?php alertBox($notice); ?>
        <form method="post" action="<?= e(linkTo($formUrl)) ?>" class="form-stack">
            <?php csrfField(); ?>
            <input type="hidden" name="acao" value="criar">
            <div class="new-event-columns">
                <label>Nome do evento<input name="nome" maxlength="140" placeholder="Ex.: SIPAT 2027" value="<?= e(input($draft, 'nome')) ?>" required></label>
                <div class="field date-field" data-date>
                    <label for="data" data-date-label>Data do evento</label>
                    <input id="data" type="date" name="data" min="<?= e(today()) ?>" value="<?= e(input($draft, 'data')) ?>" required>
                    <div class="date-entry" data-date-entry hidden>
                        <input id="data-texto" type="text" inputmode="numeric" placeholder="dd/mm/aaaa" maxlength="10" autocomplete="off">
                        <button type="button" data-date-open aria-label="Abrir calendário" aria-expanded="false">
                            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="3"/><path d="M8 3v4M16 3v4M3 10h18"/></svg>
                        </button>
                    </div>
                    <div class="calendar" data-date-calendar role="dialog" aria-label="Escolher data" hidden></div>
                </div>
            </div>
            <div class="departments" data-departments="<?= e(json_encode(departmentOptions(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)) ?>">
                <label for="departamentos" data-departments-label>Departamentos</label>
                <textarea id="departamentos" name="departamentos" rows="5" aria-describedby="departments-help" required><?= e(input($draft, 'departamentos')) ?></textarea>
                <div class="departments-entry" data-departments-ui hidden>
                    <input id="novo-departamento" type="text" placeholder="Ex.: TI, RH, Financeiro" autocomplete="off" aria-describedby="departments-help">
                    <button class="button secondary" type="button" data-departments-add>Adicionar</button>
                </div>
                <p class="help" id="departments-help">Separe por vírgula, ponto, ponto e vírgula ou quebra de linha.</p>
                <div class="departments-box" data-departments-ui hidden>
                    <div class="departments-bar">
                        <strong data-departments-count aria-live="polite"></strong>
                        <span>
                            <button class="text-button" type="button" data-departments-all>Adicionar todos</button>
                            <button class="text-button danger" type="button" data-departments-clear>Remover todos</button>
                        </span>
                    </div>
                    <ul class="chips" data-departments-chosen aria-label="Departamentos do evento"></ul>
                    <div data-departments-suggestions>
                        <p class="help">Clique para adicionar:</p>
                        <ul class="chips" data-departments-options aria-label="Sugestões de departamentos"></ul>
                    </div>
                </div>
            </div>
            <div class="new-event-actions">
                <?php if ($canCancel): ?><a class="button secondary" href="<?= e(linkTo($source ? ['evento' => $source['codigo']] : ['painel' => '1'])) ?>">Cancelar</a><?php endif; ?>
                <button class="button primary" type="submit"><?= $source ? 'Criar cópia' : 'Criar evento' ?> <span aria-hidden="true">→</span></button>
            </div>
        </form>
    </section>
    <?php
}
