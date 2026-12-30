'use strict';

// Tela de novo evento: calendário e escolha dos departamentos.

// Calendário próprio. O campo original do navegador continua no formulário e guarda o valor enviado.
document.querySelectorAll('[data-date]').forEach((field) => {
    const value = field.querySelector('[type="date"]');
    const entry = field.querySelector('[data-date-entry]');
    const text = entry.querySelector('input');
    const toggle = entry.querySelector('[data-date-open]');
    const calendar = field.querySelector('[data-date-calendar]');
    const monthName = new Intl.DateTimeFormat('pt-BR', { month: 'long', year: 'numeric' });
    const fullDate = new Intl.DateTimeFormat('pt-BR', { dateStyle: 'full' });
    // Primeiro dia permitido: hoje, informado pelo servidor. createEvent(), em src/actions.php, confere de novo.
    const minimum = value.min;
    let focused = new Date();

    const two = (number) => String(number).padStart(2, '0');
    const iso = (date) => `${String(date.getFullYear()).padStart(4, '0')}-${two(date.getMonth() + 1)}-${two(date.getDate())}`;
    const isPast = (date) => iso(date) < minimum;
    const firstDay = () => makeDate(...minimum.split('-').map(Number));
    const sameDay = (one, other) => one !== null && iso(one) === iso(other);

    function makeDate(year, month, day) {
        const date = new Date(year, month - 1, day);
        return year >= 1900 && date.getMonth() === month - 1 && date.getDate() === day ? date : null;
    }

    function selected() {
        const parts = value.value.split('-').map(Number);
        return parts.length === 3 ? makeDate(...parts) : null;
    }

    function showText() {
        const date = selected();
        text.value = date ? `${two(date.getDate())}/${two(date.getMonth() + 1)}/${date.getFullYear()}` : '';
    }

    // Soma meses sem pular o mês seguinte quando o dia não existe nele.
    function addMonths(date, amount) {
        const last = new Date(date.getFullYear(), date.getMonth() + amount + 1, 0);
        return new Date(last.getFullYear(), last.getMonth(), Math.min(date.getDate(), last.getDate()));
    }

    function control(label, className, name, onClick) {
        const button = element('button', className, label);
        button.type = 'button';
        button.setAttribute('aria-label', name);
        button.addEventListener('click', onClick);
        return button;
    }

    // O calendário é redesenhado a cada troca de mês, por isso o foco precisa voltar para a seta.
    function monthArrow(label, name, amount) {
        return control(label, 'calendar-arrow', name, () => {
            focused = addMonths(focused, amount);
            render();
            const arrow = calendar.querySelector(`[aria-label="${name}"]`);
            (arrow.disabled ? calendar.querySelector('.calendar-day[tabindex="0"]') : arrow).focus();
        });
    }

    // Desenha o mês de focused. Com moveFocus, o teclado vai para o dia em destaque.
    function render(moveFocus = false) {
        if (isPast(focused)) {
            focused = firstDay();
        }
        const head = element('div', 'calendar-head', '');
        const title = element('strong', '', monthName.format(focused));
        const grid = element('div', 'calendar-grid', '');
        const today = firstDay();
        const chosen = selected();
        title.setAttribute('aria-live', 'polite');
        const previous = monthArrow('‹', 'Mês anterior', -1);
        previous.disabled = iso(focused).slice(0, 7) === minimum.slice(0, 7);
        head.append(
            previous,
            title,
            monthArrow('›', 'Próximo mês', 1),
        );
        for (const name of ['D', 'S', 'T', 'Q', 'Q', 'S', 'S']) {
            const weekday = element('span', 'calendar-weekday', name);
            weekday.setAttribute('aria-hidden', 'true');
            grid.append(weekday);
        }
        const first = new Date(focused.getFullYear(), focused.getMonth(), 1);
        const days = new Date(focused.getFullYear(), focused.getMonth() + 1, 0).getDate();
        for (let blank = 0; blank < first.getDay(); blank++) {
            grid.append(document.createElement('span'));
        }
        for (let day = 1; day <= days; day++) {
            const date = new Date(focused.getFullYear(), focused.getMonth(), day);
            const button = control(String(day), 'calendar-day', fullDate.format(date), () => choose(date));
            button.disabled = isPast(date);
            button.tabIndex = sameDay(date, focused) ? 0 : -1;
            button.setAttribute('aria-pressed', String(sameDay(chosen, date)));
            if (sameDay(date, today)) {
                button.classList.add('today');
                button.setAttribute('aria-current', 'date');
            }
            grid.append(button);
        }
        calendar.replaceChildren(head, grid, control('Hoje', 'text-button calendar-today', 'Escolher hoje', () => choose(firstDay())));
        if (moveFocus) {
            calendar.querySelector('.calendar-day[tabindex="0"]').focus();
        }
    }

    function open(moveFocus) {
        focused = selected() ?? firstDay();
        calendar.hidden = false;
        toggle.setAttribute('aria-expanded', 'true');
        render(moveFocus);
    }

    function close() {
        calendar.hidden = true;
        toggle.setAttribute('aria-expanded', 'false');
    }

    function choose(date) {
        value.value = iso(date);
        text.setCustomValidity('');
        showText();
        close();
        toggle.focus();
    }

    text.addEventListener('click', () => {
        if (calendar.hidden) {
            open(false);
        }
    });
    text.addEventListener('input', (event) => {
        const digits = text.value.replace(/\D/g, '').slice(0, 8);
        if (!event.inputType?.startsWith('delete')) {
            text.value = [digits.slice(0, 2), digits.slice(2, 4), digits.slice(4)].filter(Boolean).join('/');
        }
        const date = digits.length === 8
            ? makeDate(Number(digits.slice(4)), Number(digits.slice(2, 4)), Number(digits.slice(0, 2)))
            : null;
        value.value = date ? iso(date) : '';
        text.setCustomValidity('');
        if (!calendar.hidden) {
            focused = date ?? focused;
            render();
        }
    });
    text.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            open(true);
        }
    });
    toggle.addEventListener('click', () => (calendar.hidden ? open(true) : close()));
    calendar.addEventListener('keydown', (event) => {
        if (!event.target.classList.contains('calendar-day')) {
            return;
        }
        const steps = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 };
        const months = { PageUp: -1, PageDown: 1 };
        if (event.key in steps) {
            focused = new Date(focused.getFullYear(), focused.getMonth(), focused.getDate() + steps[event.key]);
        } else if (event.key in months) {
            focused = addMonths(focused, months[event.key]);
        } else {
            return;
        }
        event.preventDefault();
        render(true);
    });
    field.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !calendar.hidden) {
            close();
            toggle.focus();
        }
    });
    // Fecha ao clicar ou ao ir com o teclado para fora do campo.
    for (const type of ['pointerdown', 'focusin']) {
        document.addEventListener(type, (event) => {
            if (!field.contains(event.target)) {
                close();
            }
        });
    }
    field.closest('form').querySelector('[type="submit"]').addEventListener('click', () => {
        const date = selected();
        text.setCustomValidity(!date ? 'Informe uma data válida, como 18/01/2027.'
            : isPast(date) ? 'A data do evento não pode ser anterior a hoje.' : '');
    });

    // Escondido, o campo original não consegue mostrar erros. Quem valida é o campo de texto.
    value.required = false;
    value.removeAttribute('min');
    value.hidden = true;
    entry.hidden = false;
    field.querySelector('[data-date-label]').htmlFor = text.id;
    showText();
});

// Departamentos: cada um vira um botão. A lista final vai no textarea original, um por linha.
document.querySelectorAll('[data-departments]').forEach((field) => {
    const find = (name) => field.querySelector(`[data-departments-${name}]`);
    const options = JSON.parse(field.dataset.departments);
    const value = field.querySelector('textarea');
    const entry = field.querySelector('#novo-departamento');
    const count = find('count');
    // Mesma regra de splitDepartments() em src/actions.php.
    const separator = /[\r\n,;]|(?<!(?<!\p{L})\p{L})\./u;
    const key = (name) => name.toLocaleLowerCase('pt-BR');
    let chosen = [];

    function has(name) {
        return chosen.some((item) => key(item) === key(name));
    }

    function chip(name, label, className, onClick) {
        const item = document.createElement('li');
        const button = element('button', `chip ${className}`, label);
        button.type = 'button';
        button.addEventListener('click', onClick);
        item.append(button);
        return [item, button];
    }

    function render() {
        value.value = chosen.join('\n');
        count.textContent = chosen.length === 0
            ? 'Nenhum departamento adicionado'
            : `${chosen.length} ${chosen.length === 1 ? 'departamento' : 'departamentos'}`;
        find('chosen').replaceChildren(...chosen.map((name) => {
            const [item, button] = chip(name, `${name} ×`, 'chosen', () => {
                chosen = chosen.filter((other) => other !== name);
                render();
                entry.focus();
            });
            button.setAttribute('aria-label', `Remover ${name}`);
            return item;
        }));
        const missing = options.filter((name) => !has(name));
        find('options').replaceChildren(...missing.map((name) => {
            const [item, button] = chip(name, `+ ${name}`, 'option', () => add([name]));
            button.setAttribute('aria-label', `Adicionar ${name}`);
            return item;
        }));
        find('suggestions').hidden = missing.length === 0;
        find('all').hidden = missing.length === 0;
        find('clear').hidden = chosen.length === 0;
    }

    function add(names) {
        for (const name of names.map((item) => item.trim())) {
            if (name && !has(name)) {
                chosen.push(name);
            }
        }
        entry.setCustomValidity('');
        render();
    }

    function addEntry() {
        add(entry.value.split(separator));
        entry.value = '';
    }

    entry.addEventListener('input', () => {
        entry.setCustomValidity('');
        const names = entry.value.split(separator);
        if (names.length > 1) {
            entry.value = names.pop().trimStart();
            add(names);
        }
    });
    entry.addEventListener('paste', (event) => {
        const text = event.clipboardData.getData('text');
        if (separator.test(text)) {
            event.preventDefault();
            add((entry.value + text).split(separator));
            entry.value = '';
        }
    });
    entry.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && !event.isComposing) {
            event.preventDefault();
            addEntry();
        }
    });
    find('add').addEventListener('click', () => {
        addEntry();
        entry.focus();
    });
    find('all').addEventListener('click', () => add(options));
    find('clear').addEventListener('click', () => {
        chosen = [];
        render();
        entry.focus();
    });
    // No clique, e não no submit, para que o aviso apareça antes da validação do navegador.
    field.closest('form').querySelector('[type="submit"]').addEventListener('click', () => {
        addEntry();
        entry.setCustomValidity(chosen.length ? '' : 'Adicione pelo menos um departamento.');
    });

    value.required = false;
    value.hidden = true;
    find('label').htmlFor = entry.id;
    field.querySelectorAll('[data-departments-ui]').forEach((part) => { part.hidden = false; });
    add(value.value.split(separator));
});
