'use strict';

// Apresentação do sorteio no telão: roleta (um giro por ganhador, iniciado por clique) ou suspense (contagem e revelação).
// O ganhador já vem decidido pelo servidor (src/draw.php).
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
