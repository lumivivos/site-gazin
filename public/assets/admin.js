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

// Limita a quantidade ao que resta do brinde e, na roleta, a 10 por vez (mesma regra de drawPrize(), em src/draw.php).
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

// Ações que atualizam a tela sem recarregar (veja updateEvent() em src/actions.php). As outras abrem a página de novo.
const LIVE_ACTIONS = [
    'encerrar', 'reabrir',
    'salvar_brinde', 'remover_brinde', 'sortear_brinde', 'sortear', 'finalizar',
    'trocar_tela', 'mostrar_mensagem',
];

// Ações em andamento. Enquanto houver uma, a atualização automática espera.
let runningActions = 0;

// Envia a ação do evento e troca só as partes afetadas, sem recarregar a página.
async function updateEvent(form, data) {
    const section = document.querySelector('#sorteio');
    const fromDraw = section.contains(form);
    const top = section.getBoundingClientRect().top;
    const button = form.querySelector('button');
    const action = data.get('acao');
    let message;
    button.disabled = true;
    runningActions++;
    try {
        const page = await fetchPage(form.action, { method: 'POST', body: data, signal: AbortSignal.timeout(15000) });
        if (!page.querySelector('#sorteio')) {
            // Sessão expirada ou evento excluído em outra aba: mostra a situação atual.
            window.location.reload();
            return;
        }
        message = page.querySelector('.admin-main > .notice');
        if (message?.classList.contains('error') && action === 'salvar_brinde') {
            button.disabled = false;
        } else {
            // Atualiza a aba Telão sem perder uma mensagem que ainda está sendo escrita.
            const stagePanel = document.querySelector('#telao');
            const draft = stagePanel.querySelector('textarea').value;
            stagePanel.replaceChildren(...page.querySelector('#telao').childNodes);
            stagePanel.querySelector('textarea').value = draft;
            if (['trocar_tela', 'mostrar_mensagem'].includes(action)) {
                stagePanel.querySelector('.screen-choice [aria-pressed="true"]')?.focus({ preventScroll: true });
                showToast(message);
                return;
            }
            const choice = action === 'sortear_brinde' ? data : null;
            section.replaceChildren(...page.querySelector('#sorteio').childNodes);
            for (const part of ['.event-heading', '.metrics', '.next-step']) {
                document.querySelector(part).replaceWith(page.querySelector(part));
            }
            keepDrawChoice(section, choice);
            if (action === 'salvar_brinde' && !data.has('brinde_id')) {
                section.querySelector('[name="brinde"]')?.focus({ preventScroll: true });
            }
        }
    } catch {
        button.disabled = false;
        message = element('p', 'notice error', 'Não foi possível confirmar a alteração. Atualize a página antes de tentar de novo.');
    } finally {
        runningActions--;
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

// Clique comum. Com Ctrl, Shift ou o botão do meio, o navegador abre em outra aba, como sempre.
function plainClick(event) {
    return event.button === 0 && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey;
}

document.addEventListener('click', (event) => {
    const link = event.target.closest('[data-tab-link]');
    if (link && plainClick(event)) {
        event.preventDefault();
        window.history.pushState(null, '', link.href);
        showTab(link.dataset.tabLink);
        checkEvent();
        window.scrollTo(0, 0);
    }
});
window.addEventListener('popstate', () => {
    if (document.querySelector('.event-tabs')) {
        showTab(new URLSearchParams(window.location.search).get('aba') ?? 'painel');
    }
});

// O sorteio só é liberado com o telão aberto. O servidor confere de novo ao sortear.
function showScreenStatus(open) {
    for (const box of document.querySelectorAll('[data-screen-status]')) {
        if (box.classList.contains('open') !== open) {
            box.classList.toggle('open', open);
            box.querySelector('[data-screen-text]').textContent = open
                ? 'Telão aberto'
                : 'Telão fechado. Abra o telão para usar.';
            box.querySelector('[data-screen-link]').hidden = open;
        }
    }
    document.querySelectorAll('[data-needs-screen]').forEach((button) => { button.disabled = !open; });
}

// Troca uma parte da página mantendo a rolagem e o foco do teclado.
function replaceLive(current, fresh) {
    const controls = (node) => [...node.querySelectorAll('a, button')];
    const focused = controls(current).indexOf(document.activeElement);
    const { scrollTop } = current;
    const numbers = [...current.querySelectorAll('.metric strong')].map((node) => node.textContent);
    current.replaceWith(fresh);
    fresh.scrollTop = scrollTop;
    controls(fresh)[focused]?.focus({ preventScroll: true });
    fresh.querySelectorAll('.metric strong').forEach((node, index) => {
        if (node.textContent !== numbers[index]) {
            popNumber(node);
        }
    });
}

const isBusy = () => runningActions > 0 || document.querySelector('dialog[open], #presencas[aria-busy]') !== null;

// Busca a página atual e troca só as partes com data-live que mudaram. Devolve false para tentar de novo depois.
async function refreshAttendance() {
    const address = window.location.href;
    const url = new URL(address);
    url.searchParams.set('atualizar', '1');
    const page = await fetchPage(url, { cache: 'no-store', signal: AbortSignal.timeout(8000) });
    // Se a pessoa agiu enquanto a página era buscada, o que chegou já está velho.
    if (isBusy() || window.location.href !== address) {
        return false;
    }
    for (const current of document.querySelectorAll('[data-live]')) {
        const fresh = page.querySelector(`[data-live="${current.dataset.live}"]`);
        if (fresh && !fresh.isEqualNode(current)) {
            replaceLive(current, fresh);
        }
    }
    return true;
}

// Consulta o servidor a cada 2 segundos: situação do telão e presenças novas.
let checking = false;
async function checkEvent() {
    const tabs = document.querySelector('[data-event-check]');
    if (!tabs || document.hidden || checking || isBusy()) {
        return;
    }
    checking = true;
    try {
        const response = await fetch(tabs.dataset.eventCheck, { cache: 'no-store', signal: AbortSignal.timeout(5000) });
        const { open, attendance } = await response.json();
        if (!isBusy()) {
            showScreenStatus(open);
            if (attendance !== tabs.dataset.attendance && await refreshAttendance()) {
                tabs.dataset.attendance = attendance;
            }
        }
    } catch {
        // Sem resposta agora: mantém a situação e tenta na próxima consulta.
    } finally {
        checking = false;
    }
}
window.setInterval(checkEvent, 2000);
document.addEventListener('visibilitychange', checkEvent);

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
    } else if (LIVE_ACTIONS.includes(data.get('acao'))) {
        event.preventDefault();
        updateEvent(form, data);
    }
});
