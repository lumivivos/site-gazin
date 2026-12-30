'use strict';

// Telão: consulta o servidor a cada segundo, troca de tela e chama a apresentação dos sorteios (stage-draw.js).

// A partir deste número de ganhadores, o modo compacto começa ligado.
const COMPACT_FROM = 10;

// Espera a aba aparecer, pois o navegador pausa animações em segundo plano.
function pageVisible() {
    return new Promise((resolve) => {
        function check() {
            if (!document.hidden) {
                document.removeEventListener('visibilitychange', check);
                resolve();
            }
        }
        document.addEventListener('visibilitychange', check);
        check();
    });
}

// QR Code ampliado, em tela cheia quando o navegador permite. Devolve a função que o fecha.
function createBigCode(stage) {
    const panel = stage.querySelector('[data-qr-full]');
    const openButton = stage.querySelector('[data-qr-open]');
    const closeButton = panel.querySelector('[data-qr-close]');
    let enteredFullscreen = false;

    function close() {
        if (panel.hidden) {
            return;
        }
        panel.hidden = true;
        openButton.focus();
        // Só sai da tela cheia se foi o QR Code que entrou nela.
        if (enteredFullscreen && document.fullscreenElement) {
            document.exitFullscreen();
        }
        enteredFullscreen = false;
    }

    openButton.addEventListener('click', async () => {
        panel.hidden = false;
        closeButton.focus();
        if (document.fullscreenEnabled && !document.fullscreenElement) {
            try {
                await document.documentElement.requestFullscreen();
                enteredFullscreen = true;
            } catch {
                // Sem permissão para tela cheia, o QR Code ocupa a janela.
            }
        }
    });
    closeButton.addEventListener('click', close);
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            close();
        }
    });
    document.addEventListener('fullscreenchange', () => {
        if (!document.fullscreenElement && enteredFullscreen) {
            close();
        }
    });
    return close;
}

const stage = document.querySelector('[data-stage]');
if (stage) {
    const find = (name) => stage.querySelector(`[data-stage-${name}]`);
    const title = stage.querySelector('.stage-hero h1');
    const label = find('label');
    const open = find('open');
    const closed = find('closed');
    const message = find('message');
    const ending = find('end');
    const result = find('winners');
    const count = find('count');
    const countLine = find('count-wrap');
    const error = find('error');
    const compact = find('compact');
    const idleWheel = find('wheel');
    const idle = createWheel(idleWheel.querySelector('canvas'));
    const closeBigCode = createBigCode(stage);
    const drawShow = stage.querySelector('[data-draw]');
    const showDraw = createDrawShow(drawShow, stage.querySelector('[data-confetti]'), createSound(find('sound')));
    let seen = Number(stage.dataset.seen); // Último lote apresentado neste telão.
    let compactChosen = false;
    let idleNames = '';

    function showCompact() {
        const winnersOnScreen = stage.dataset.view === 'ganhadores';
        compact.hidden = !winnersOnScreen;
        compact.setAttribute('aria-pressed', String(compactChosen));
        stage.classList.toggle('stage-compact', winnersOnScreen && compactChosen);
    }

    compact.addEventListener('click', () => {
        compactChosen = !compactChosen;
        showCompact();
    });

    // Gira devagar a roleta de exibição, só enquanto ela está na tela.
    let idleRunning = false;
    function turnIdle(now) {
        idleRunning = stage.dataset.view === 'roleta';
        if (idleRunning) {
            if (drawShow.hidden) {
                idle.draw(now * .0004 * idle.slice());
            }
            window.requestAnimationFrame(turnIdle);
        }
    }

    // Ajusta os textos grandes ao tamanho da tela.
    function fitScreen() {
        const { innerWidth: width, innerHeight: height } = window;
        // Texto, maior letra pela largura, maior letra pela altura e altura máxima do bloco.
        const limits = {
            inicio: [title, .16, .34, .46],
            espera: [closed.querySelector('h2'), .11, .24, .4],
            mensagem: [message, .11, .28, .6],
            encerramento: [ending.querySelector('h2'), .12, .3, .5],
        }[stage.dataset.view];
        title.style.fontSize = '';
        if (limits) {
            const [node, byWidth, byHeight, maxHeight] = limits;
            fitText(node, Math.min(width * byWidth, height * byHeight), height * maxHeight);
        }
    }
    window.addEventListener('resize', fitScreen);

    // Mostra a tela escolhida no painel (data.screen, definida em screenData(), em src/stage.php).
    function render(data) {
        const view = data.screen;
        stage.dataset.view = view;
        open.hidden = view !== 'qr';
        closed.hidden = view !== 'espera';
        idleWheel.hidden = view !== 'roleta';
        message.hidden = view !== 'mensagem';
        message.textContent = data.message;
        ending.hidden = view !== 'encerramento';
        result.hidden = view !== 'ganhadores';
        label.hidden = view !== 'ganhadores';
        countLine.hidden = !['qr', 'espera', 'inicio'].includes(view);
        if (view !== 'qr') {
            closeBigCode();
        }
        if (count.textContent !== String(data.count)) {
            count.textContent = data.count;
            find('count-label').textContent = data.count === 1 ? 'presença registrada' : 'presenças registradas';
            popNumber(count);
        }
        label.textContent = data.state === 'drawn' ? 'Resultado do sorteio' : 'Sorteio em andamento';
        const names = data.names.join('\n');
        if (view === 'roleta' && names !== idleNames) {
            idleNames = names;
            idle.set(data.names);
        }
        if (view === 'roleta' && !idleRunning) {
            idleRunning = true;
            window.requestAnimationFrame(turnIdle);
        }
        // Os cards são iguais aos de winnerCards(), em stage-view.php. Os novos entram com animação.
        const shown = result.children.length;
        if (data.winners.length !== shown) {
            result.replaceChildren(...data.winners.map((winner, index) => {
                const card = element('li', `winner ${index >= shown ? 'fresh ' : ''}prize-${winner.cor}`, '');
                card.append(element('span', '', winner.brinde), element('strong', '', winner.pessoa));
                return card;
            }));
            compactChosen = data.winners.length >= COMPACT_FROM;
        }
        showCompact();
        fitScreen();
    }

    // Ao trocar de tela, a atual some aos poucos antes de a próxima aparecer.
    async function changeScreen(data) {
        const sameMessage = data.screen !== 'mensagem' || data.message === message.textContent;
        if (data.screen === stage.dataset.view && sameMessage) {
            render(data);
            return;
        }
        stage.classList.add('changing');
        await wait(450);
        render(data);
        stage.classList.remove('changing');
    }

    // Guarda na URL o último lote apresentado: atualizar a página no meio do sorteio recomeça a apresentação.
    const address = stage.dataset.stage.replace('&estado=1', '');
    function rememberDraw(draw) {
        window.history.replaceState(null, '', draw === null ? address : `${address}&lote=${draw}`);
    }

    async function updateStage() {
        let delay = 1000;
        try {
            const response = await fetch(`${stage.dataset.stage}&lote=${seen}`, {
                cache: 'no-store',
                signal: AbortSignal.timeout(8000),
            });
            if (response.status === 404) {
                window.location.reload();
                return;
            }
            if (!response.ok) {
                throw new Error('Falha ao atualizar o telão.');
            }
            const data = await response.json();
            error.hidden = true;
            if (data.draw) {
                // Com o telão em segundo plano, o sorteio espera a janela aparecer.
                await pageVisible();
                rememberDraw(seen);
                await showDraw(data.draw, () => render(data));
                seen = data.draw.id;
                rememberDraw(seen);
                delay = 300;
            } else {
                rememberDraw(null);
                await changeScreen(data);
            }
        } catch {
            error.hidden = false;
        }
        window.setTimeout(updateStage, delay);
    }

    // Avisa ao painel que este telão está aberto. Fica separado da consulta acima, que para durante a roleta.
    const signal = (state) => stage.dataset.stage.replace('estado=1', `sinal=${state}`);
    const reportOpen = () => { fetch(signal('aberto'), { cache: 'no-store' }).catch(() => {}); };
    reportOpen();
    window.setInterval(reportOpen, 5000);
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) {
            reportOpen();
        }
    });
    window.addEventListener('pagehide', () => navigator.sendBeacon(signal('fechado')));

    compactChosen = result.children.length >= COMPACT_FROM;
    showCompact();
    fitScreen();
    updateStage();
}
