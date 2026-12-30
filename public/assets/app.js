'use strict';

// Funções comuns a todas as páginas: QR Code, copiar link, imprimir e tela cheia.

// Cria um elemento só com texto. Nunca monte HTML com dados digitados pelas pessoas.
function element(tag, className, text) {
    const node = document.createElement(tag);
    node.className = className;
    node.textContent = text;
    return node;
}

// Destaca um número que acabou de mudar.
function popNumber(node) {
    node.animate([{ transform: 'scale(1.3)' }, { transform: 'none' }], { duration: 500, easing: 'ease-out' });
}

document.querySelectorAll('[data-qr]').forEach((canvas) => {
    const code = qrcode(0, 'M');
    code.addData(canvas.dataset.qr);
    code.make();
    const modules = code.getModuleCount();
    const unit = 20;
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
