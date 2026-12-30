'use strict';

// Telão: consulta o servidor a cada 2 segundos e apresenta os sorteios.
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

// Desenha a roleta uma vez só. A animação apenas gira essa imagem.
function paintWheel(names) {
    const size = 1400;
    const center = size / 2;
    const wheel = document.createElement('canvas');
    wheel.width = size;
    wheel.height = size;
    const context = wheel.getContext('2d');
    const slice = 2 * Math.PI / names.length;
    const colors = [['#ffffff', '#070a5f'], ['#4952c3', '#ffffff'], ['#d1d6ff', '#070a5f'], ['#070a5f', '#ffffff']];
    const fontSize = Math.max(9, Math.min(46, slice * center * .62));
    context.translate(center, center);
    context.textAlign = 'right';
    context.textBaseline = 'middle';
    context.font = `700 ${fontSize}px "Segoe UI", system-ui, sans-serif`;
    names.forEach((name, index) => {
        // A última fatia não repete a cor da primeira, que fica ao lado dela.
        const color = index === names.length - 1 && index % 4 === 0 ? 1 : index % 4;
        context.fillStyle = colors[color][0];
        context.beginPath();
        context.moveTo(0, 0);
        context.arc(0, 0, center - 14, index * slice, (index + 1) * slice);
        context.fill();
        context.save();
        context.rotate((index + .5) * slice);
        context.fillStyle = colors[color][1];
        let label = name;
        while (label.length > 1 && context.measureText(label).width > center * .72) {
            label = `${label.slice(0, -2).trimEnd()}…`;
        }
        context.fillText(label, center - 40, 0);
        context.restore();
    });
    context.lineWidth = 14;
    context.strokeStyle = '#ffffff';
    context.beginPath();
    context.arc(0, 0, center - 10, 0, 2 * Math.PI);
    context.stroke();
    context.fillStyle = '#0b109f';
    context.beginPath();
    context.arc(0, 0, center * .13, 0, 2 * Math.PI);
    context.fill();
    context.stroke();
    return wheel;
}

// Confete saindo dos dois cantos de baixo do telão.
function throwConfetti(canvas, duration) {
    const context = canvas.getContext('2d');
    const colors = ['#ffffff', '#d1d6ff', '#6b7aff', '#ffd23f', '#ff5d8f', '#87ce2c'];
    const pieces = [];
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

    function frame(now) {
        if (canvas.run !== run) {
            return;
        }
        const elapsed = now - start;
        const step = Math.min(.05, Math.max(0, now - last) / 1000);
        last = now;
        if (elapsed >= nextBurst && elapsed < duration * .55) {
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
        if (elapsed < duration) {
            window.requestAnimationFrame(frame);
        } else {
            canvas.hidden = true;
        }
    }
    window.requestAnimationFrame(frame);
}

// Apresentação do sorteio: roleta (um giro por ganhador) ou suspense (contagem e revelação).
function createDrawShow(root, confetti, sound) {
    const find = (name) => root.querySelector(`[data-draw-${name}]`);
    const prize = find('prize');
    const wheelBox = find('wheel');
    const countdown = find('count');
    const nameLine = find('name');
    const status = find('status');
    const canvas = wheelBox.querySelector('canvas');

    function reveal(text, prizeName) {
        nameLine.textContent = text;
        nameLine.classList.add('won');
        status.textContent = `${prizeName}: ${text}`;
        celebrate();
    }

    function celebrate() {
        sound.fanfare();
        sound.applause(4);
        throwConfetti(confetti, 6500);
    }

    // Usa o maior tamanho em que o nome cabe na tela sem quebrar palavras.
    function enlargeName() {
        let size = Math.min(window.innerWidth * .15, window.innerHeight * .34);
        nameLine.classList.add('grand');
        do {
            nameLine.style.fontSize = `${size}px`;
            size *= .93;
        } while (size > 24 && (nameLine.scrollWidth > nameLine.clientWidth || nameLine.offsetHeight > window.innerHeight * .62));
    }

    // O ponteiro fica à direita: a fatia sorteada para no ângulo zero.
    function spin(names, winner, duration) {
        const image = paintWheel(names);
        const context = canvas.getContext('2d');
        const slice = 2 * Math.PI / names.length;
        const offset = .5 + (Math.random() - .5) * .7;
        const turns = Math.max(4, Math.round(duration / 1000));
        const target = turns * 2 * Math.PI - (winner + offset) * slice;
        const start = performance.now();
        let current = -1;
        let lastTick = 0;
        nameLine.classList.remove('won');
        return new Promise((resolve) => {
            function frame(now) {
                const progress = Math.min(1, Math.max(0, (now - start) / duration));
                const angle = target * (1 - (1 - progress) ** 4);
                context.clearRect(0, 0, canvas.width, canvas.height);
                context.save();
                context.translate(canvas.width / 2, canvas.height / 2);
                context.rotate(angle);
                context.drawImage(image, -canvas.width / 2, -canvas.height / 2);
                context.restore();
                const full = 2 * Math.PI;
                const index = Math.floor((((-angle % full) + full) % full) / slice) % names.length;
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
        wheelBox.hidden = false;
        for (const [turn, winner] of draw.winners.entries()) {
            const position = people.findIndex((person) => person.index === winner.index);
            prize.textContent = draw.winners.length > 1 ? `${winner.prize} · ${turn + 1} de ${draw.winners.length}` : winner.prize;
            await spin(people.map((person) => person.name), position, turn === 0 ? 7500 : 5000);
            await wait(350);
            reveal(people[position].name, winner.prize);
            await wait(turn === draw.winners.length - 1 ? 5000 : 2800);
            people.splice(position, 1);
        }
    }

    async function suspense(draw) {
        const seconds = 5;
        const prizes = [...new Set(draw.winners.map((winner) => winner.prize))];
        prize.textContent = prizes.length === 1 ? prizes[0] : 'Todos os brindes';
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
            reveal(draw.names[draw.winners[0].index], prizeName);
            enlargeName();
            await wait(7000);
        } else {
            // Vários ganhadores aparecem juntos na grade do telão.
            celebrate();
        }
    }

    return async (draw) => {
        nameLine.textContent = '';
        nameLine.classList.remove('grand');
        nameLine.style.fontSize = '';
        wheelBox.hidden = true;
        countdown.hidden = true;
        root.hidden = false;
        try {
            await (draw.mode === 'roleta' ? roulette : suspense)(draw);
        } finally {
            root.hidden = true;
        }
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
    const result = stage.querySelector('[data-stage-winners]');
    const error = stage.querySelector('[data-stage-error]');
    const compact = stage.querySelector('[data-stage-compact]');
    const showDraw = createDrawShow(
        stage.querySelector('[data-draw]'),
        stage.querySelector('[data-confetti]'),
        createSound(stage.querySelector('[data-stage-sound]')),
    );
    let seen = Number(stage.dataset.seen);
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

    function setCompact(active) {
        stage.classList.toggle('stage-compact', active);
        compact.setAttribute('aria-pressed', String(active));
    }

    function enableResultControls() {
        compact.hidden = result.children.length === 0;
        setCompact(result.children.length >= 10);
    }

    compact.addEventListener('click', () => {
        setCompact(!stage.classList.contains('stage-compact'));
    });

    function render(data) {
        const drawn = data.state === 'drawn';
        const hasWinners = data.winners.length > 0;
        stage.dataset.state = data.state;
        open.hidden = data.state !== 'open';
        label.hidden = !drawn && !hasWinners;
        if (open.hidden) {
            closeBigCode();
        }
        closed.hidden = data.state !== 'closed' || hasWinners;
        countLine.hidden = drawn || hasWinners;
        count.textContent = data.count;
        label.textContent = drawn ? 'Resultado do sorteio' : 'Sorteio em andamento';
        result.hidden = !hasWinners;
        const shown = result.children.length;
        if (data.winners.length !== shown) {
            result.replaceChildren(...data.winners.map((winner, index) => {
                const card = element('li', index >= shown ? 'winner fresh' : 'winner', '');
                card.append(element('span', '', winner.brinde), element('strong', '', winner.pessoa));
                return card;
            }));
            enableResultControls();
        }
    }

    async function updateStage() {
        let delay = 2000;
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
                seen = data.draw.id;
                await showDraw(data.draw);
                delay = 300;
            }
            render(data);
            if (data.state === 'drawn' && !data.draw) {
                return;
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

    enableResultControls();
    if (stage.dataset.state !== 'drawn') {
        window.setTimeout(updateStage, 1000);
    }
}
