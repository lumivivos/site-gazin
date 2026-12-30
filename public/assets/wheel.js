'use strict';

// Desenho da roleta do telão. Com poucos nomes ela aparece inteira. Com muitos, cresce e passa das bordas
// da tela: assim todos continuam na roleta e as letras não diminuem até ficar ilegíveis.

const FULL_TURN = 2 * Math.PI;
const WHEEL_FONT = '"Segoe UI", system-ui, sans-serif';
const WHEEL_COLORS = [['#ffffff', '#070a5f'], ['#4952c3', '#ffffff'], ['#d1d6ff', '#070a5f'], ['#070a5f', '#ffffff']];
const WINNER_COLOR = ['#ffd23f', '#070a5f'];

// Uso: set(nomes) e depois draw(ângulo) a cada quadro. O ponteiro fica à direita, no ângulo zero.
function createWheel(canvas) {
    const context = canvas.getContext('2d');
    let names = [];
    let labels = [];
    let longest = 0;
    let layout = null;
    let resized = true;
    new ResizeObserver(() => { resized = true; }).observe(canvas);

    // Nomes muito longos são cortados só na fatia. O nome completo aparece ao lado da roleta.
    function shorten(name) {
        const limit = 1000;
        let label = name;
        while (label.length > 1 && context.measureText(label).width > limit) {
            label = `${label.slice(0, -2).trimEnd()}…`;
        }
        return label;
    }

    function set(list) {
        names = list;
        context.font = `700 100px ${WHEEL_FONT}`;
        labels = names.map(shorten);
        // Largura do maior nome para cada pixel de altura da letra.
        longest = Math.max(1, ...labels.map((label) => context.measureText(label).width)) / 100;
        layout = null;
    }

    // Escrever letras giradas a cada quadro deixa a animação lenta. Cada nome é escrito uma vez só,
    // em uma imagem de apoio, e a roleta apenas gira esses recortes.
    function writeLabels(size) {
        const sheet = document.createElement('canvas');
        const width = Math.ceil(longest * size) + 4;
        const height = Math.ceil(size * 1.4);
        const columns = Math.max(1, Math.ceil(Math.sqrt(labels.length * height / width)));
        sheet.width = columns * width;
        sheet.height = Math.ceil(labels.length / columns) * height;
        const pen = sheet.getContext('2d');
        pen.font = `700 ${size}px ${WHEEL_FONT}`;
        pen.textAlign = 'right';
        pen.textBaseline = 'middle';
        const spots = labels.map((label, index) => {
            const left = (index % columns) * width;
            const top = Math.floor(index / columns) * height;
            pen.fillStyle = WHEEL_COLORS[colorIndex(index)][1];
            pen.fillText(label, left + width - 2, top + height / 2);
            return [left, top];
        });
        return { sheet, width, height, spots };
    }

    // Calcula raio e letra para o maior nome caber dentro da fatia, que afina em direção ao centro.
    function measure() {
        if (layout && !resized) {
            return;
        }
        resized = false;
        const ratio = Math.min(1.5, window.devicePixelRatio || 1);
        const width = Math.round(canvas.clientWidth * ratio);
        const height = Math.round(canvas.clientHeight * ratio);
        if (layout && canvas.width === width && canvas.height === height) {
            return;
        }
        canvas.width = width;
        canvas.height = height;
        const base = Math.min(width, height);
        const pointer = base * .055;
        const margin = base * .04;
        const smallest = base * .036;
        const room = longest + 1.2 * names.length / FULL_TURN;
        const whole = Math.min(width - 2.4 * pointer, height * .94) / 2;
        const radius = Math.max(whole, margin + smallest * room, (margin + smallest * longest) / .82);
        layout = {
            radius,
            pointer,
            margin,
            size: Math.min(base * .058, (radius - margin) / room, (radius * .82 - margin) / longest),
            x: radius > whole ? width - 1.4 * pointer - radius : width / 2,
            y: height / 2,
        };
        // Com a roleta maior que a tela, só as fatias perto do ponteiro aparecem.
        layout.reach = layout.x < 0 ? Math.atan2(height / 2, -layout.x) : Math.PI;
        // O dobro do tamanho deixa as letras nítidas depois de giradas.
        layout.text = writeLabels(layout.size * 2);
    }

    // A última fatia não repete a cor da primeira, que fica ao lado dela.
    function colorIndex(index) {
        return index === names.length - 1 && index % 4 === 0 ? 1 : index % 4;
    }

    function addSlice(start, slice) {
        const { x, y, radius } = layout;
        context.moveTo(x, y);
        context.arc(x, y, radius, start, start + slice);
        context.closePath();
    }

    function draw(angle, winner = -1) {
        if (names.length === 0) {
            return;
        }
        measure();
        if (canvas.width === 0) {
            return;
        }
        const { radius, pointer, margin, size, x, y, reach, text } = layout;
        const slice = FULL_TURN / names.length;
        const border = Math.max(3, pointer * .16);
        context.clearRect(0, 0, canvas.width, canvas.height);
        const visible = [];
        names.forEach((name, index) => {
            const middle = angle + (index + .5) * slice;
            const turned = Math.abs(Math.atan2(Math.sin(middle), Math.cos(middle)));
            if (turned <= reach + slice) {
                visible.push([index, middle]);
            }
        });
        // Uma pintura por cor, em vez de uma por fatia.
        WHEEL_COLORS.forEach(([background], color) => {
            context.fillStyle = background;
            context.beginPath();
            for (const [index, middle] of visible) {
                if (colorIndex(index) === color && index !== winner) {
                    addSlice(middle - slice / 2, slice);
                }
            }
            context.fill();
        });
        const width = text.width / 2;
        const height = text.height / 2;
        for (const [index, middle] of visible) {
            const cos = Math.cos(middle);
            const sin = Math.sin(middle);
            const textX = x + cos * (radius - margin - width / 2);
            const textY = y + sin * (radius - margin - width / 2);
            const half = width / 2 + height;
            if (index === winner || textX < -half || textY < -half || textY > canvas.height + half) {
                continue;
            }
            const [left, top] = text.spots[index];
            context.setTransform(cos, sin, -sin, cos, x, y);
            context.drawImage(text.sheet, left, top, text.width, text.height,
                radius - margin - width, -height / 2, width, height);
        }
        context.resetTransform();
        if (winner >= 0) {
            const middle = angle + (winner + .5) * slice;
            context.fillStyle = WINNER_COLOR[0];
            context.beginPath();
            addSlice(middle - slice / 2, slice);
            context.fill();
            context.translate(x, y);
            context.rotate(middle);
            context.textAlign = 'right';
            context.textBaseline = 'middle';
            context.font = `700 ${size}px ${WHEEL_FONT}`;
            context.fillStyle = WINNER_COLOR[1];
            context.fillText(labels[winner], radius - margin, 0);
            context.resetTransform();
        }
        context.lineWidth = border;
        context.strokeStyle = '#ffffff';
        context.beginPath();
        context.arc(x, y, radius, 0, FULL_TURN);
        context.stroke();
        context.fillStyle = '#0b109f';
        context.beginPath();
        context.arc(x, y, radius * .12, 0, FULL_TURN);
        context.fill();
        context.stroke();
        context.fillStyle = WINNER_COLOR[0];
        context.strokeStyle = '#070a5f';
        context.lineJoin = 'round';
        context.beginPath();
        context.moveTo(x + radius - pointer * .5, y);
        context.lineTo(x + radius + pointer, y - pointer * .7);
        context.lineTo(x + radius + pointer, y + pointer * .7);
        context.closePath();
        context.stroke();
        context.fill();
    }

    return {
        set,
        draw,
        slice: () => FULL_TURN / names.length,
        // Posição do nome que está no ponteiro.
        indexAt: (angle) => Math.floor((((-angle % FULL_TURN) + FULL_TURN) % FULL_TURN) / FULL_TURN * names.length) % names.length,
    };
}
