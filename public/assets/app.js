'use strict';

document.querySelectorAll('[data-cpf]').forEach((input) => {
    function formatCpf() {
        const digitPosition = input.value.slice(0, input.selectionStart).replace(/\D/g, '').length;
        const digits = input.value.replace(/\D/g, '').slice(0, 11);
        const formatted = digits
            .replace(/^(\d{3})(\d)/, '$1.$2')
            .replace(/^(\d{3}\.\d{3})(\d)/, '$1.$2')
            .replace(/(\.\d{3})(\d{1,2})$/, '$1-$2');
        if (input.value === formatted) {
            return;
        }
        input.value = formatted;
        let position = 0;
        let seen = 0;
        while (seen < digitPosition && position < input.value.length) {
            if (/\d/.test(input.value[position])) {
                seen++;
            }
            position++;
        }
        input.setSelectionRange(position, position);
    }
    formatCpf();
    input.addEventListener('input', formatCpf);
});

function signatureStrokes(value) {
    try {
        const strokes = JSON.parse(value);
        return Array.isArray(strokes) ? strokes : [];
    } catch {
        return [];
    }
}

function paintStrokes(canvas, strokes) {
    const { width, height } = canvas.getBoundingClientRect();
    if (!width || !height) {
        return;
    }
    const pixels = Math.min(window.devicePixelRatio || 1, 3);
    const pixelWidth = Math.round(width * pixels);
    const pixelHeight = Math.round(height * pixels);
    if (canvas.width !== pixelWidth || canvas.height !== pixelHeight) {
        canvas.width = pixelWidth;
        canvas.height = pixelHeight;
    }
    const context = canvas.getContext('2d');
    context.setTransform(pixels, 0, 0, pixels, 0, 0);
    context.clearRect(0, 0, width, height);
    context.strokeStyle = '#182f61';
    context.lineWidth = 2.4;
    context.lineCap = 'round';
    context.lineJoin = 'round';
    for (const stroke of strokes) {
        if (stroke.length < 2) {
            continue;
        }
        context.beginPath();
        context.moveTo(stroke[0][0] * width / 1000, stroke[0][1] * height / 1000);
        for (const [x, y] of stroke.slice(1)) {
            context.lineTo(x * width / 1000, y * height / 1000);
        }
        context.stroke();
    }
}

document.querySelectorAll('[data-signature]').forEach((field) => {
    const canvas = field.querySelector('canvas');
    const value = field.querySelector('[name="assinatura"]');
    const help = field.querySelector('.help');
    const instructions = help.textContent;
    let strokes = signatureStrokes(value.value);
    let active = null;
    let points = strokes.reduce((total, stroke) => total + stroke.length, 0);

    function redraw() {
        paintStrokes(canvas, strokes);
    }

    function point(event) {
        const rect = canvas.getBoundingClientRect();
        return [
            Math.round(Math.min(1, Math.max(0, (event.clientX - rect.left) / rect.width)) * 1000),
            Math.round(Math.min(1, Math.max(0, (event.clientY - rect.top) / rect.height)) * 1000),
        ];
    }

    function appendPoint(event) {
        if (active !== event.pointerId || points >= 3000) {
            return;
        }
        const stroke = strokes.at(-1);
        const [x, y] = point(event);
        const [lastX, lastY] = stroke.at(-1);
        if (lastX !== x || lastY !== y) {
            stroke.push([x, y]);
            points++;
            redraw();
        }
    }

    function finish(event) {
        if (active !== event.pointerId) {
            return;
        }
        if (event.type === 'pointerup') {
            appendPoint(event);
        }
        if (strokes.at(-1).length < 2) {
            points--;
            strokes.pop();
        }
        active = null;
        value.value = JSON.stringify(strokes);
    }

    canvas.addEventListener('pointerdown', (event) => {
        if (event.button !== 0 || active !== null || strokes.length >= 100 || points >= 2999) {
            return;
        }
        active = event.pointerId;
        canvas.setPointerCapture(active);
        strokes.push([point(event)]);
        points++;
        if (help.textContent !== instructions) {
            help.textContent = instructions;
            field.classList.remove('invalid');
        }
    });
    canvas.addEventListener('pointermove', appendPoint);
    canvas.addEventListener('pointerup', finish);
    canvas.addEventListener('pointercancel', finish);
    canvas.addEventListener('lostpointercapture', finish);
    field.querySelector('[data-signature-clear]').addEventListener('click', () => {
        if (active !== null) {
            canvas.releasePointerCapture(active);
            active = null;
        }
        strokes = [];
        points = 0;
        value.value = '';
        help.textContent = instructions;
        field.classList.remove('invalid');
        redraw();
        canvas.focus();
    });
    field.closest('form').addEventListener('submit', (event) => {
        if (!strokes.some((stroke) => stroke.length >= 2)) {
            event.preventDefault();
            field.classList.add('invalid');
            help.textContent = 'Faça sua assinatura para confirmar a presença.';
            canvas.focus();
            return;
        }
        value.value = JSON.stringify(strokes.filter((stroke) => stroke.length >= 2));
    });
    new ResizeObserver(redraw).observe(canvas);
});

document.querySelectorAll('[data-signature-preview]').forEach((canvas) => {
    const strokes = signatureStrokes(canvas.dataset.signaturePreview);
    new ResizeObserver(() => paintStrokes(canvas, strokes)).observe(canvas);
});

document.querySelectorAll('[data-qr]').forEach((canvas) => {
    const code = qrcode(0, 'M');
    code.addData(canvas.dataset.qr);
    code.make();
    const modules = code.getModuleCount();
    const unit = 8;
    const quietZone = 4;
    canvas.width = (modules + 2 * quietZone) * unit;
    canvas.height = canvas.width;
    const context = canvas.getContext('2d');
    context.fillStyle = '#ffffff';
    context.fillRect(0, 0, canvas.width, canvas.height);
    context.fillStyle = '#151c28';
    for (let row = 0; row < modules; row++) {
        for (let column = 0; column < modules; column++) {
            if (code.isDark(row, column)) {
                context.fillRect((column + quietZone) * unit, (row + quietZone) * unit, unit, unit);
            }
        }
    }
});

document.querySelectorAll('[data-copy]').forEach((button) => {
    button.addEventListener('click', async () => {
        const url = button.dataset.copy;
        try {
            await navigator.clipboard.writeText(url);
            button.textContent = 'Link copiado';
        } catch {
            window.prompt('Copie o link do formulário.', url);
        }
    });
});

document.querySelectorAll('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        if (!window.confirm(form.dataset.confirm)) {
            event.preventDefault();
        }
    });
});

document.querySelector('[data-print]')?.addEventListener('click', () => window.print());

const fullscreen = document.querySelector('[data-fullscreen]');
if (fullscreen) {
    fullscreen.hidden = !document.fullscreenEnabled;
    fullscreen.addEventListener('click', async () => {
        if (document.fullscreenElement) {
            await document.exitFullscreen();
        } else {
            await document.documentElement.requestFullscreen();
        }
    });
    document.addEventListener('fullscreenchange', () => {
        fullscreen.textContent = document.fullscreenElement ? 'Sair da tela cheia' : 'Tela cheia';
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

    function setCompact(active) {
        stage.classList.toggle('stage-compact', active);
        compact.setAttribute('aria-pressed', String(active));
    }

    function enableResultControls() {
        compact.hidden = false;
        setCompact(result.children.length >= 10);
    }

    compact.addEventListener('click', () => {
        setCompact(!stage.classList.contains('stage-compact'));
    });

    async function updateStage() {
        try {
            const response = await fetch(stage.dataset.stage, {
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
            stage.dataset.state = data.state;
            const drawn = data.state === 'drawn';
            open.hidden = data.state !== 'open';
            closed.hidden = data.state !== 'closed';
            countLine.hidden = drawn;
            count.textContent = data.count;
            error.hidden = true;
            if (drawn) {
                const cards = document.createDocumentFragment();
                for (const winner of data.winners) {
                    const card = document.createElement('li');
                    const prize = document.createElement('span');
                    const name = document.createElement('strong');
                    card.className = 'winner';
                    prize.textContent = winner.brinde;
                    name.textContent = winner.pessoa;
                    card.append(prize, name);
                    cards.append(card);
                }
                result.replaceChildren(cards);
                label.textContent = 'Resultado do sorteio';
                result.hidden = false;
                enableResultControls();
                return;
            }
        } catch {
            error.hidden = false;
        }
        window.setTimeout(updateStage, 2000);
    }

    if (stage.dataset.state === 'drawn') {
        enableResultControls();
    } else {
        window.setTimeout(updateStage, 2000);
    }
}
