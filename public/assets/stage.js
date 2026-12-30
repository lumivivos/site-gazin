'use strict';

// Telão: consulta o servidor a cada segundo e apresenta os sorteios.
// Quem decide o ganhador é o servidor (src/draw.php). Aqui só há animação e som.

const wait = (milliseconds) => new Promise((resolve) => { window.setTimeout(resolve, milliseconds); });

// Sons gerados no navegador, sem arquivos externos. O navegador só libera o áudio depois de um clique na página.
function createSound(button) {
    let context = null;
    let output = null;
    let muted = false;

    function refresh() {
        const ready = context?.state === 'running';
        button.textContent = !ready ? 'Ativar som' : muted ? 'Som desligado' : 'Som ligado';
        if (ready) {
            button.setAttribute('aria-pressed', String(!muted));
        } else {
            button.removeAttribute('aria-pressed');
        }
    }

    async function enable() {
        if (!context) {
            context = new AudioContext();
            output = context.createGain();
            output.connect(context.destination);
            context.addEventListener('statechange', refresh);
        }
        await context.resume();
        refresh();
    }

    function tone(frequency, delay, duration, volume, type = 'triangle') {
        if (context?.state !== 'running') {
            return;
        }
        const start = context.currentTime + delay;
        const oscillator = context.createOscillator();
        const gain = context.createGain();
        oscillator.type = type;
        oscillator.frequency.value = frequency;
        gain.gain.setValueAtTime(volume, start);
        gain.gain.exponentialRampToValueAtTime(.001, start + duration);
        oscillator.connect(gain).connect(output);
        oscillator.start(start);
        oscillator.stop(start + duration);
    }

    function fanfare() {
        [523, 659, 784].forEach((note, index) => tone(note, index * .13, .3, .3));
        [523, 659, 784, 1047].forEach((note) => tone(note, .42, 1.6, .22));
    }

    // Palmas: muitos estalos curtos e aleatórios que vão diminuindo.
    function applause(seconds) {
        if (context?.state !== 'running') {
            return;
        }
        const rate = context.sampleRate;
        const buffer = context.createBuffer(1, Math.floor(rate * seconds), rate);
        const samples = buffer.getChannelData(0);
        const length = Math.floor(rate * .012);
        for (let clap = 0; clap < seconds * 130; clap++) {
            const time = Math.random();
            const start = Math.floor(time * (samples.length - length));
            const volume = (.2 + Math.random() * .5) * Math.min(1, time * 8) * (1 - time) ** .8;
            for (let index = 0; index < length; index++) {
                samples[start + index] += (Math.random() * 2 - 1) * volume * Math.exp(-5 * index / length);
            }
        }
        const source = context.createBufferSource();
        const filter = context.createBiquadFilter();
        source.buffer = buffer;
        filter.type = 'bandpass';
        filter.frequency.value = 1400;
        filter.Q.value = .6;
        source.connect(filter).connect(output);
        source.start();
    }

    // Rufar de tambor que cresce até a revelação, com batidas graves a cada segundo.
    function suspense(seconds) {
        if (context?.state !== 'running') {
            return;
        }
        const rate = context.sampleRate;
        const buffer = context.createBuffer(1, Math.floor(rate * seconds), rate);
        const samples = buffer.getChannelData(0);
        for (let index = 0; index < samples.length; index++) {
            const time = index / rate;
            const hit = Math.exp(-((time * 18) % 1) * 4);
            samples[index] = (Math.random() * 2 - 1) * hit * (.15 + .85 * (time / seconds) ** 2);
        }
        const source = context.createBufferSource();
        const filter = context.createBiquadFilter();
        const gain = context.createGain();
        source.buffer = buffer;
        filter.type = 'lowpass';
        filter.frequency.value = 900;
        gain.gain.value = .8;
        source.connect(filter).connect(gain).connect(output);
        source.start();
        for (let second = 0; second < seconds; second++) {
            tone(70, second, .35, .8, 'sine');
            tone(62, second + .22, .3, .5, 'sine');
        }
    }

    button.addEventListener('click', async () => {
        if (context?.state !== 'running') {
            await enable();
            fanfare();
            return;
        }
        muted = !muted;
        output.gain.value = muted ? 0 : 1;
        refresh();
    });
    for (const type of ['pointerdown', 'keydown']) {
        document.addEventListener(type, (event) => {
            if (!button.contains(event.target) && context?.state !== 'running') {
                enable();
            }
        });
    }
    return { tick: () => tone(1500, 0, .04, .25, 'square'), fanfare, suspense, applause };
}

// Usa a maior letra em que o texto cabe, sem quebrar palavras.
function fitText(node, size, maxHeight) {
    let current = size;
    do {
        node.style.fontSize = `${current}px`;
        current *= .94;
    } while (current > 18 && (node.scrollWidth > node.clientWidth || node.offsetHeight > maxHeight));
}

// Confete saindo dos dois cantos de baixo do telão. Lança por alguns segundos e termina quando a última peça sai da tela.
function throwConfetti(canvas, duration) {
    const context = canvas.getContext('2d');
    const colors = ['#ffffff', '#d1d6ff', '#6b7aff', '#ffd23f', '#ff5d8f', '#87ce2c'];
    let pieces = [];
    canvas.width = window.innerWidth;
    canvas.height = window.innerHeight;
    canvas.hidden = false;
    const { width, height } = canvas;
    const run = (canvas.run ?? 0) + 1;
    canvas.run = run;
    const start = performance.now();
    let last = start;
    let nextBurst = 0;

    function burst() {
        for (let index = 0; index < 120; index++) {
            const left = index % 2 === 0;
            const angle = (50 + Math.random() * 35) * Math.PI / 180;
            const speed = height * (.9 + Math.random() * .9);
            pieces.push({
                x: left ? 0 : width,
                y: height,
                speedX: Math.cos(angle) * speed * (left ? 1 : -1) * width / height * .75,
                speedY: -Math.sin(angle) * speed,
                size: height * (.010 + Math.random() * .014),
                color: colors[Math.floor(Math.random() * colors.length)],
                turn: Math.random() * 6,
                spin: (Math.random() - .5) * 14,
            });
        }
    }

    let resolve;
    const finished = new Promise((done) => { resolve = done; });

    function frame(now) {
        if (canvas.run !== run) {
            resolve();
            return;
        }
        const elapsed = now - start;
        const step = Math.min(.05, Math.max(0, now - last) / 1000);
        last = now;
        if (elapsed >= nextBurst && elapsed < duration) {
            burst();
            nextBurst += 700;
        }
        context.clearRect(0, 0, width, height);
        for (const piece of pieces) {
            piece.speedY += height * 1.1 * step;
            piece.speedX *= 1 - .9 * step;
            piece.speedY = Math.min(piece.speedY, height * .45);
            piece.x += piece.speedX * step;
            piece.y += piece.speedY * step;
            piece.turn += piece.spin * step;
            context.save();
            context.translate(piece.x, piece.y);
            context.rotate(piece.turn);
            context.scale(1, Math.cos(piece.turn * 1.7));
            context.fillStyle = piece.color;
            context.fillRect(-piece.size / 2, -piece.size / 3, piece.size, piece.size * .66);
            context.restore();
        }
        pieces = pieces.filter((piece) => piece.speedY < 0
            || (piece.y < height + piece.size && piece.x > -piece.size && piece.x < width + piece.size));
        if (elapsed < duration || pieces.length > 0) {
            window.requestAnimationFrame(frame);
        } else {
            canvas.hidden = true;
            resolve();
        }
    }
    window.requestAnimationFrame(frame);
    return finished;
}

// Some aos poucos antes de esconder. O tempo acompanha a animação .leaving do CSS.
async function leave(node) {
    node.classList.add('leaving');
    await wait(500);
    node.hidden = true;
    node.classList.remove('leaving');
}

// Apresentação do sorteio: roleta (um giro por ganhador, iniciado por clique) ou suspense (contagem e revelação).
function createDrawShow(root, confetti, sound) {
    const find = (name) => root.querySelector(`[data-draw-${name}]`);
    const prize = find('prize');
    const wheelBox = find('wheel');
    const countdown = find('count');
    const nameLine = find('name');
    const status = find('status');
    const wheel = createWheel(wheelBox.querySelector('canvas'));
    const intro = find('intro');
    const body = find('body');
    const spinButton = find('spin');

    function reveal(text, prizeName) {
        nameLine.textContent = text;
        nameLine.classList.add('won');
        status.textContent = `${prizeName}: ${text}`;
        return celebrate();
    }

    // Termina quando o último confete sai da tela.
    function celebrate() {
        sound.fanfare();
        sound.applause(4);
        return throwConfetti(confetti, 3500);
    }

    function enlargeName() {
        nameLine.classList.add('grand');
        fitText(nameLine, Math.min(window.innerWidth * .15, window.innerHeight * .34), window.innerHeight * .62);
    }

    // A roleta gira devagar até alguém clicar nela ou no botão. Devolve o ângulo em que ela estava.
    function waitForSpin(from) {
        return new Promise((resolve) => {
            const start = performance.now();
            const clicks = new AbortController();
            let angle = from;
            let waiting = true;
            function frame(now) {
                if (waiting) {
                    angle = from + Math.max(0, now - start) * .0004 * wheel.slice();
                    wheel.draw(angle);
                    window.requestAnimationFrame(frame);
                }
            }
            function begin() {
                waiting = false;
                clicks.abort();
                wheelBox.classList.remove('ready');
                spinButton.hidden = true;
                resolve(angle);
            }
            spinButton.addEventListener('click', begin, { signal: clicks.signal });
            wheelBox.addEventListener('click', begin, { signal: clicks.signal });
            wheelBox.classList.add('ready');
            spinButton.hidden = false;
            spinButton.focus({ preventScroll: true });
            window.requestAnimationFrame(frame);
        });
    }

    // Acelera no começo e freia aos poucos até parar.
    function ease(progress) {
        const rise = .12;
        const total = rise / 2 + (1 - rise) / 4;
        const distance = progress < rise
            ? progress ** 2 / (2 * rise)
            : rise / 2 + (1 - rise) / 4 * (1 - (1 - (progress - rise) / (1 - rise)) ** 4);
        return distance / total;
    }

    function spin(names, from, target, duration) {
        const start = performance.now();
        let current = -1;
        let lastTick = 0;
        return new Promise((resolve) => {
            function frame(now) {
                const progress = Math.min(1, Math.max(0, (now - start) / duration));
                const angle = from + (target - from) * ease(progress);
                wheel.draw(angle);
                const index = wheel.indexAt(angle);
                if (index !== current) {
                    current = index;
                    nameLine.textContent = names[index];
                    if (now - lastTick > 45) {
                        lastTick = now;
                        sound.tick();
                    }
                }
                if (progress < 1) {
                    window.requestAnimationFrame(frame);
                } else {
                    resolve();
                }
            }
            window.requestAnimationFrame(frame);
        });
    }

    async function roulette(draw) {
        const people = draw.names.map((name, index) => ({ name, index }));
        for (const [turn, winner] of draw.winners.entries()) {
            if (turn > 0) {
                await leave(wheelBox);
            }
            const position = people.findIndex((person) => person.index === winner.index);
            const names = people.map((person) => person.name);
            wheel.set(names);
            prize.textContent = draw.winners.length > 1 ? `${winner.prize} · ${turn + 1} de ${draw.winners.length}` : winner.prize;
            nameLine.textContent = '';
            nameLine.classList.remove('won');
            wheelBox.hidden = false;
            // A fatia sorteada para no ângulo zero. A distância é contada em nomes, e não em voltas,
            // para a roleta não passar rápido demais quando há muita gente.
            const slice = wheel.slice();
            const target = -(position + .2 + Math.random() * .6) * slice;
            const distance = Math.min(80 + Math.random() * 30, names.length * 7);
            const from = await waitForSpin(target - distance * slice);
            const stop = target + FULL_TURN * Math.max(0, Math.ceil((from + distance * .6 * slice - target) / FULL_TURN));
            await spin(names, from, stop, turn === 0 ? 7500 : 6000);
            wheel.draw(stop, position);
            await wait(350);
            await reveal(names[position], winner.prize);
            await wait(500);
            people.splice(position, 1);
        }
    }

    function prizeNames(draw) {
        const prizes = [...new Set(draw.winners.map((winner) => winner.prize))];
        return prizes.length === 1 ? prizes[0] : 'Todos os brindes';
    }

    async function suspense(draw) {
        const seconds = 5;
        prize.textContent = prizeNames(draw);
        nameLine.classList.remove('won');
        nameLine.textContent = 'E quem ganhou foi…';
        countdown.hidden = false;
        sound.suspense(seconds);
        for (let second = seconds; second > 0; second--) {
            countdown.textContent = second;
            await wait(1000);
        }
        countdown.hidden = true;
        if (draw.winners.length === 1) {
            const prizeName = prize.textContent;
            prize.textContent = `Parabéns! Você ganhou: ${prizeName}`;
            const finished = reveal(draw.names[draw.winners[0].index], prizeName);
            enlargeName();
            await finished;
            await wait(500);
        } else {
            // Vários ganhadores aparecem juntos na grade do telão.
            celebrate();
        }
    }

    // showResult atualiza a tela de trás enquanto a apresentação ainda a cobre.
    return async (draw, showResult) => {
        root.classList.toggle('with-wheel', draw.mode === 'roleta');
        nameLine.textContent = '';
        nameLine.classList.remove('grand', 'won');
        nameLine.style.fontSize = '';
        prize.textContent = '';
        wheelBox.hidden = true;
        countdown.hidden = true;
        spinButton.hidden = true;
        body.hidden = true;
        find('intro-prize').textContent = prizeNames(draw);
        intro.hidden = false;
        root.hidden = false;
        await wait(3000);
        await leave(intro);
        body.hidden = false;
        await (draw.mode === 'roleta' ? roulette : suspense)(draw);
        showResult();
        await leave(root);
    };
}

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

const stage = document.querySelector('[data-stage]');
if (stage) {
    const open = stage.querySelector('[data-stage-open]');
    const closed = stage.querySelector('[data-stage-closed]');
    const count = stage.querySelector('[data-stage-count]');
    const countLine = stage.querySelector('[data-stage-count-wrap]');
    const label = stage.querySelector('[data-stage-label]');
    const idleWheel = stage.querySelector('[data-stage-wheel]');
    const result = stage.querySelector('[data-stage-winners]');
    const error = stage.querySelector('[data-stage-error]');
    const compact = stage.querySelector('[data-stage-compact]');
    const showDraw = createDrawShow(
        stage.querySelector('[data-draw]'),
        stage.querySelector('[data-confetti]'),
        createSound(stage.querySelector('[data-stage-sound]')),
    );
    let seen = Number(stage.dataset.seen);
    let compactChosen = false;
    let idleNames = '';
    const idle = createWheel(idleWheel.querySelector('canvas'));
    const title = stage.querySelector('.stage-hero h1');
    const message = stage.querySelector('[data-stage-message]');
    const ending = stage.querySelector('[data-stage-end]');
    const drawShow = stage.querySelector('[data-draw]');
    const bigCode = stage.querySelector('[data-qr-full]');
    const bigCodeOpen = stage.querySelector('[data-qr-open]');
    let bigCodeFullscreen = false;

    function closeBigCode() {
        if (bigCode.hidden) {
            return;
        }
        bigCode.hidden = true;
        bigCodeOpen.focus();
        // Só sai da tela cheia se foi o QR Code que entrou nela.
        if (bigCodeFullscreen && document.fullscreenElement) {
            document.exitFullscreen();
        }
        bigCodeFullscreen = false;
    }

    bigCodeOpen.addEventListener('click', async () => {
        bigCode.hidden = false;
        bigCode.querySelector('[data-qr-close]').focus();
        if (document.fullscreenEnabled && !document.fullscreenElement) {
            try {
                await document.documentElement.requestFullscreen();
                bigCodeFullscreen = true;
            } catch {
                // Sem permissão para tela cheia, o QR Code ocupa a janela.
            }
        }
    });
    bigCode.querySelector('[data-qr-close]').addEventListener('click', closeBigCode);
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            closeBigCode();
        }
    });
    document.addEventListener('fullscreenchange', () => {
        if (!document.fullscreenElement && bigCodeFullscreen) {
            closeBigCode();
        }
    });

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
        title.style.fontSize = '';
        if (stage.dataset.view === 'inicio') {
            fitText(title, Math.min(width * .16, height * .34), height * .46);
        } else if (stage.dataset.view === 'espera') {
            fitText(closed.querySelector('h2'), Math.min(width * .11, height * .24), height * .4);
        } else if (stage.dataset.view === 'mensagem') {
            fitText(message, Math.min(width * .11, height * .28), height * .6);
        } else if (stage.dataset.view === 'encerramento') {
            fitText(ending.querySelector('h2'), Math.min(width * .12, height * .3), height * .5);
        }
    }
    window.addEventListener('resize', fitScreen);

    // Mostra a tela escolhida no painel (data.screen, definida em screenData, no PHP).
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
            stage.querySelector('[data-stage-count-label]').textContent = data.count === 1 ? 'presença registrada' : 'presenças registradas';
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
        const shown = result.children.length;
        if (data.winners.length !== shown) {
            result.replaceChildren(...data.winners.map((winner, index) => {
                const card = element('li', index >= shown ? `winner fresh prize-${winner.cor}` : `winner prize-${winner.cor}`, '');
                card.append(element('span', '', winner.brinde), element('strong', '', winner.pessoa));
                return card;
            }));
            compactChosen = data.winners.length >= 10;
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

    compactChosen = result.children.length >= 10;
    showCompact();
    fitScreen();
    updateStage();
}
