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

    // Calcula raio e letra para o maior nome caber dentro da fatia, que afina em direção ao centro.
    function measure() {
        const ratio = Math.min(2, window.devicePixelRatio || 1);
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
    }

    function sliceColor(index, winner) {
        if (index === winner) {
            return WINNER_COLOR;
        }
        // A última fatia não repete a cor da primeira, que fica ao lado dela.
        return WHEEL_COLORS[index === names.length - 1 && index % 4 === 0 ? 1 : index % 4];
    }

    function draw(angle, winner = -1) {
        if (names.length === 0 || canvas.clientWidth === 0) {
            return;
        }
        measure();
        const { radius, pointer, margin, size, x, y } = layout;
        const slice = FULL_TURN / names.length;
        const border = Math.max(3, pointer * .16);
        context.clearRect(0, 0, canvas.width, canvas.height);
        context.textAlign = 'right';
        context.textBaseline = 'middle';
        context.font = `700 ${size}px ${WHEEL_FONT}`;
        labels.forEach((label, index) => {
            const [background, color] = sliceColor(index, winner);
            const start = angle + index * slice;
            const middle = start + slice / 2;
            context.fillStyle = background;
            context.beginPath();
            context.moveTo(x, y);
            context.arc(x, y, radius, start, start + slice);
            context.fill();
            // Só escreve os nomes que aparecem na tela.
            const textX = x + Math.cos(middle) * radius * .7;
            const textY = y + Math.sin(middle) * radius * .7;
            if (textX > -radius * .4 && textY > -radius * .4 && textY < canvas.height + radius * .4) {
                context.save();
                context.translate(x, y);
                context.rotate(middle);
                context.fillStyle = color;
                context.fillText(label, radius - margin, 0);
                context.restore();
            }
        });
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
