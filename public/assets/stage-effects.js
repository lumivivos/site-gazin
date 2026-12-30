'use strict';

// Efeitos do telão: som, confete, ajuste do tamanho da letra e saída suave.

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

    // Uma nota. delay é a espera, em segundos, antes de tocar.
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

    // Toca um ruído: fill preenche as amostras e o filtro dá o timbre.
    function noise(seconds, { type, frequency, sharpness = 1, volume = 1 }, fill) {
        if (context?.state !== 'running') {
            return;
        }
        const buffer = context.createBuffer(1, Math.floor(context.sampleRate * seconds), context.sampleRate);
        const source = context.createBufferSource();
        const filter = context.createBiquadFilter();
        const gain = context.createGain();
        fill(buffer.getChannelData(0), context.sampleRate);
        source.buffer = buffer;
        filter.type = type;
        filter.frequency.value = frequency;
        filter.Q.value = sharpness;
        gain.gain.value = volume;
        source.connect(filter).connect(gain).connect(output);
        source.start();
    }

    // Palmas: muitos estalos curtos e aleatórios que vão diminuindo.
    function applause(seconds) {
        noise(seconds, { type: 'bandpass', frequency: 1400, sharpness: .6 }, (samples, rate) => {
            const length = Math.floor(rate * .012);
            for (let clap = 0; clap < seconds * 130; clap++) {
                const time = Math.random();
                const start = Math.floor(time * (samples.length - length));
                const volume = (.2 + Math.random() * .5) * Math.min(1, time * 8) * (1 - time) ** .8;
                for (let index = 0; index < length; index++) {
                    samples[start + index] += (Math.random() * 2 - 1) * volume * Math.exp(-5 * index / length);
                }
            }
        });
    }

    // Rufar de tambor que cresce até a revelação, com batidas graves a cada segundo.
    function suspense(seconds) {
        noise(seconds, { type: 'lowpass', frequency: 900, volume: .8 }, (samples, rate) => {
            for (let index = 0; index < samples.length; index++) {
                const time = index / rate;
                const hit = Math.exp(-((time * 18) % 1) * 4);
                samples[index] = (Math.random() * 2 - 1) * hit * (.15 + .85 * (time / seconds) ** 2);
            }
        });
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
    // Um lançamento novo interrompe o anterior, que ainda pode estar na tela.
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
