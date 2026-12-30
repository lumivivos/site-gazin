'use strict';

// Painel do organizador: confirmações, avisos, abas e atualização sem recarregar a página.

// Modal de confirmação. Para usar, ponha os atributos de confirmation() (admin-view.php) no form ou no botão.
function askConfirmation({ confirm, confirmTitle, confirmButton, confirmDanger }) {
    return new Promise((resolve) => {
        const dialog = element('dialog', 'modal', '');
        const title = element('h2', '', confirmTitle);
        const text = element('p', '', confirm);
        const actions = element('div', 'modal-actions', '');
        const cancel = element('button', 'button secondary', 'Cancelar');
        const accept = element('button', `button ${confirmDanger === undefined ? 'primary' : 'danger-action'}`, confirmButton);
        title.id = 'modal-title';
        text.id = 'modal-text';
        dialog.setAttribute('aria-labelledby', title.id);
        dialog.setAttribute('aria-describedby', text.id);
        cancel.type = 'button';
        accept.type = 'button';
        cancel.autofocus = true;
        cancel.addEventListener('click', () => dialog.close());
        accept.addEventListener('click', () => dialog.close('sim'));
        dialog.addEventListener('mousedown', (event) => {
            const box = dialog.getBoundingClientRect();
            if (event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom) {
                dialog.close();
            }
        });
        dialog.addEventListener('close', () => {
            dialog.remove();
            resolve(dialog.returnValue === 'sim');
        });
        actions.append(cancel, accept);
        dialog.append(title, text, actions);
        document.body.append(dialog);
        dialog.showModal();
    });
}

// Avisos no canto da tela, que somem sozinhos. O tempo para enquanto o mouse está em cima.
function showToast(notice) {
    let area = document.querySelector('.toasts');
    if (!area) {
        area = element('div', 'toasts', '');
        document.body.append(area);
    }
    const isError = notice.classList.contains('error');
    const toast = element('div', isError ? 'toast error' : 'toast', '');
    const close = element('button', '', '×');
    let timer;
    const remove = () => {
        window.clearTimeout(timer);
        toast.remove();
    };
    const start = () => { timer = window.setTimeout(remove, isError ? 9000 : 5000); };
    toast.setAttribute('role', isError ? 'alert' : 'status');
    close.type = 'button';
    close.setAttribute('aria-label', 'Fechar aviso');
    close.addEventListener('click', remove);
    toast.addEventListener('mouseenter', () => window.clearTimeout(timer));
    toast.addEventListener('mouseleave', start);
    toast.append(element('p', '', notice.textContent), close);
    area.replaceChildren(toast);
    notice.remove();
    start();
}

document.querySelectorAll('.admin-main > .notice, .new-event-card > .notice:not(.error)').forEach(showToast);

// Busca uma página do painel para reaproveitar partes do HTML pronto do servidor.
async function fetchPage(url, options) {
    const response = await fetch(url, options);
    if (!response.ok) {
        throw new Error('Falha ao atualizar o painel.');
    }
    return new DOMParser().parseFromString(await response.text(), 'text/html');
}

// Mantém o brinde e o modo escolhidos para o próximo sorteio.
function keepDrawChoice(section, choice) {
    const select = section.querySelector('[data-draw-choice]');
    if (!select) {
        return;
    }
    if (choice) {
        if (select.querySelector(`[value="${choice.get('brinde_id')}"]`)) {
            select.value = choice.get('brinde_id');
        }
        select.form.elements.modo.value = choice.get('modo');
    }
    limitUnits(select);
}

function limitUnits(select) {
    const units = select.form.elements.unidades;
    const left = Number(select.selectedOptions[0].dataset.units);
    units.max = select.form.elements.modo.value === 'roleta' ? Math.min(left, 10) : left;
    if (Number(units.value) > Number(units.max)) {
        units.value = units.max;
    }
}

document.querySelectorAll('[data-draw-choice]').forEach(limitUnits);
document.addEventListener('change', (event) => {
    if (event.target.matches('[data-auto-submit]')) {
        event.target.form.requestSubmit();
        return;
    }
    const select = event.target.form?.querySelector('[data-draw-choice]');
    if (select) {
        limitUnits(select);
    }
});

// Envia a ação do evento e troca só as partes afetadas, sem recarregar a página.
async function updateEvent(form, data) {
    const section = document.querySelector('#sorteio');
    const fromDraw = section.contains(form);
    const top = section.getBoundingClientRect().top;
    const button = form.querySelector('button');
    let message;
    button.disabled = true;
    try {
        const page = await fetchPage(form.action, { method: 'POST', body: data, signal: AbortSignal.timeout(15000) });
        if (!page.querySelector('#sorteio')) {
            // Sessão expirada ou evento excluído em outra aba: mostra a situação atual.
            window.location.reload();
            return;
        }
        message = page.querySelector('.admin-main > .notice');
        if (message?.classList.contains('error') && data.get('acao') === 'salvar_brinde') {
            button.disabled = false;
        } else {
            // Atualiza a aba Telão sem perder uma mensagem que ainda está sendo escrita.
            const stagePanel = document.querySelector('#telao');
            const draft = stagePanel.querySelector('textarea').value;
            stagePanel.replaceChildren(...page.querySelector('#telao').childNodes);
            stagePanel.querySelector('textarea').value = draft;
            if (['trocar_tela', 'mostrar_mensagem'].includes(data.get('acao'))) {
                stagePanel.querySelector('.screen-choice [aria-pressed="true"]')?.focus({ preventScroll: true });
                showToast(message);
                return;
            }
            const choice = data.get('acao') === 'sortear_brinde' ? data : null;
            section.replaceChildren(...page.querySelector('#sorteio').childNodes);
            for (const part of ['.event-heading', '.metrics', '.next-step']) {
                document.querySelector(part).replaceWith(page.querySelector(part));
            }
            keepDrawChoice(section, choice);
            if (data.get('acao') === 'salvar_brinde' && !data.has('brinde_id')) {
                section.querySelector('[name="brinde"]')?.focus({ preventScroll: true });
            }
        }
    } catch {
        button.disabled = false;
        message = element('p', 'notice error', 'Não foi possível confirmar a alteração. Atualize a página antes de tentar de novo.');
    }
    if (message) {
        showToast(message);
    }
    if (fromDraw) {
        // Mantém o sorteio no mesmo ponto da tela.
        window.scrollBy(0, section.getBoundingClientRect().top - top);
    }
}

// Abas do evento: Dashboard, Sorteio, Telão e Lista de presença.
function showTab(name) {
    document.querySelectorAll('[data-tab]').forEach((panel) => { panel.hidden = panel.dataset.tab !== name; });
    document.querySelectorAll('.event-tabs a').forEach((link) => {
        if (link.dataset.tabLink === name) {
            link.setAttribute('aria-current', 'page');
        } else {
            link.removeAttribute('aria-current');
        }
    });
}

function plainClick(event) {
    return event.button === 0 && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey;
}

document.addEventListener('click', (event) => {
    const link = event.target.closest('[data-tab-link]');
    if (link && plainClick(event)) {
        event.preventDefault();
        window.history.pushState(null, '', link.href);
        showTab(link.dataset.tabLink);
        checkScreen();
        window.scrollTo(0, 0);
    }
});
window.addEventListener('popstate', () => {
    if (document.querySelector('.event-tabs')) {
        showTab(new URLSearchParams(window.location.search).get('aba') ?? 'painel');
    }
});

// O sorteio só é liberado com o telão aberto. O servidor confere de novo ao sortear.
async function checkScreen() {
    const boxes = [...document.querySelectorAll('[data-screen-check]')];
    const box = boxes.find((item) => item.offsetParent);
    if (!box || document.hidden) {
        return;
    }
    try {
        const response = await fetch(box.dataset.screenCheck, { cache: 'no-store', signal: AbortSignal.timeout(5000) });
        const { open } = await response.json();
        if (!box.isConnected || box.classList.contains('open') === open) {
            return;
        }
        for (const item of boxes) {
            item.classList.toggle('open', open);
            item.querySelector('[data-screen-text]').textContent = open
                ? 'Telão aberto'
                : 'Telão fechado. Abra o telão para usar.';
            item.querySelector('[data-screen-link]').hidden = open;
        }
        document.querySelectorAll('[data-needs-screen]').forEach((button) => { button.disabled = !open; });
    } catch {
        // Sem resposta agora: mantém a situação e tenta na próxima consulta.
    }
}
window.setInterval(checkScreen, 2000);
document.addEventListener('visibilitychange', checkScreen);

// Filtros, páginas e fichas da lista de presença, também sem recarregar.
let listRequest;
async function updateList(url) {
    const section = document.querySelector('#presencas');
    const focused = section.contains(document.activeElement) ? document.activeElement.name : '';
    listRequest?.abort();
    const request = new AbortController();
    listRequest = request;
    section.setAttribute('aria-busy', 'true');
    try {
        const page = await fetchPage(url, { signal: AbortSignal.any([request.signal, AbortSignal.timeout(15000)]) });
        section.replaceChildren(...page.querySelector('#presencas').childNodes);
    } catch {
        if (!request.signal.aborted) {
            window.location.assign(url);
        }
        return;
    }
    section.removeAttribute('aria-busy');
    showSignatures(section);
    window.history.replaceState(null, '', url);
    if (focused) {
        section.querySelector(`[name="${focused}"]`)?.focus({ preventScroll: true });
    }
    if (section.getBoundingClientRect().top < 0) {
        section.scrollIntoView();
    }
}

document.addEventListener('click', (event) => {
    const link = event.target.closest('#presencas a:not([download])');
    if (link && plainClick(event)) {
        event.preventDefault();
        updateList(link.href);
    }
});

// Todos os formulários do painel passam por aqui: confirmação, filtros e ações sem recarregar.
const confirmedForms = new WeakSet();
document.addEventListener('submit', async (event) => {
    const form = event.target;
    const button = event.submitter;
    if (event.defaultPrevented) {
        return;
    }
    const question = button?.dataset.confirm === undefined ? form.dataset : button.dataset;
    if (question.confirm !== undefined && !confirmedForms.delete(form)) {
        event.preventDefault();
        if (await askConfirmation(question)) {
            confirmedForms.add(form);
            form.requestSubmit(button);
        }
        return;
    }
    const data = new FormData(form, button);
    if (form.matches('.attendance-filters')) {
        event.preventDefault();
        const filters = new URLSearchParams([...data].filter(([, value]) => value !== ''));
        updateList(new URL(`./?${filters}`, window.location.href).href);
    } else if (['salvar_brinde', 'remover_brinde', 'encerrar', 'reabrir', 'sortear_brinde', 'sortear', 'finalizar', 'trocar_tela', 'mostrar_mensagem'].includes(data.get('acao'))) {
        event.preventDefault();
        updateEvent(form, data);
    }
});
