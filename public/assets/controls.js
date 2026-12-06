/* Enhance single-select fields while preserving the original form values. */
const selectMenu = document.createElement('div');
selectMenu.id = 'gamestore-select-menu';
selectMenu.className = 'gs-select-menu';
selectMenu.setAttribute('role', 'listbox');
selectMenu.hidden = true;
document.body.append(selectMenu);

let activeSelect = null;
let highlighted = -1;
let typeBuffer = '';
let typeTimer;

function closeSelect(restoreFocus = false) {
    if (!activeSelect) return;

    const field = activeSelect;
    activeSelect = null;
    field.trigger.setAttribute('aria-expanded', 'false');
    field.trigger.removeAttribute('aria-activedescendant');
    selectMenu.hidden = true;
    clearTimeout(typeTimer);
    typeBuffer = '';
    if (restoreFocus) field.trigger.focus({preventScroll: true});
}

function positionSelect() {
    if (!activeSelect) return;

    const rect = activeSelect.trigger.getBoundingClientRect();
    if (rect.bottom < 0 || rect.top > innerHeight) {
        closeSelect();
        return;
    }
    const roomBelow = innerHeight - rect.bottom - 14;
    const roomAbove = rect.top - 14;
    const above = roomBelow < 170 && roomAbove > roomBelow;
    const available = Math.max(60, above ? roomAbove : roomBelow);

    selectMenu.style.width = Math.min(innerWidth - 20, Math.max(rect.width, 190)) + 'px';
    selectMenu.style.left = Math.max(10, Math.min(rect.left, innerWidth - selectMenu.offsetWidth - 10)) + 'px';
    selectMenu.style.maxHeight = Math.min(300, available) + 'px';
    selectMenu.style.top = (above ? Math.max(8, rect.top - selectMenu.offsetHeight - 6) : rect.bottom + 6) + 'px';
}

function setHighlight(index) {
    if (!activeSelect || index < 0) return;

    selectMenu.children[highlighted]?.classList.remove('is-highlighted');
    highlighted = index;
    const option = selectMenu.children[index];
    option.classList.add('is-highlighted');
    activeSelect.trigger.setAttribute('aria-activedescendant', option.id);
    if (option.offsetTop < selectMenu.scrollTop) {
        selectMenu.scrollTop = option.offsetTop;
    } else if (option.offsetTop + option.offsetHeight > selectMenu.scrollTop + selectMenu.clientHeight) {
        selectMenu.scrollTop = option.offsetTop + option.offsetHeight - selectMenu.clientHeight;
    }
}

function openSelect(field) {
    if (field.native.disabled) return;
    closeSelect();
    activeSelect = field;
    highlighted = -1;
    selectMenu.setAttribute('aria-label', field.label);
    selectMenu.replaceChildren();
    Array.from(field.native.options).forEach((option, index) => {
        const row = document.createElement('div');
        row.id = 'gamestore-option-' + index;
        row.className = 'gs-select-option';
        row.textContent = option.label;
        row.dataset.index = String(index);
        row.setAttribute('role', 'option');
        row.setAttribute('aria-selected', String(index === field.native.selectedIndex));
        if (option.disabled || option.closest('optgroup')?.disabled) row.setAttribute('aria-disabled', 'true');
        selectMenu.append(row);
    });

    field.trigger.setAttribute('aria-expanded', 'true');
    selectMenu.hidden = false;
    selectMenu.scrollTop = 0;
    positionSelect();
    const enabled = enabledOptions();
    setHighlight(enabled.includes(field.native.selectedIndex) ? field.native.selectedIndex : (enabled[0] ?? -1));
}

function enabledOptions() {
    return [...selectMenu.children].filter(option => option.getAttribute('aria-disabled') !== 'true')
        .map(option => Number(option.dataset.index));
}

function chooseOption(index) {
    if (!activeSelect || !enabledOptions().includes(index)) return;

    const field = activeSelect;
    const changed = field.native.selectedIndex !== index;
    field.native.selectedIndex = index;
    field.sync();
    closeSelect(true);
    if (changed) {
        field.native.dispatchEvent(new Event('input', {bubbles: true}));
        field.native.dispatchEvent(new Event('change', {bubbles: true}));
    }
}

selectMenu.addEventListener('pointerdown', event => event.preventDefault());
selectMenu.addEventListener('click', event => {
    const option = event.target.closest('[data-index]');
    if (option) chooseOption(Number(option.dataset.index));
});
document.addEventListener('pointerdown', event => {
    if (activeSelect && !activeSelect.trigger.contains(event.target) && !selectMenu.contains(event.target)) closeSelect();
});
window.addEventListener('resize', positionSelect);
window.addEventListener('scroll', event => {
    if (event.target !== selectMenu) positionSelect();
}, {capture: true, passive: true});

for (const [index, native] of [...document.querySelectorAll('select:not([multiple])')].entries()) {
    if (native.size > 1) continue;

    const labelElement = native.labels?.[0];
    const label = native.getAttribute('aria-label') || [...(labelElement?.childNodes ?? [])]
        .filter(node => node.nodeType === Node.TEXT_NODE).map(node => node.textContent.trim()).join(' ').trim() || native.name;
    const trigger = document.createElement('button');
    trigger.type = 'button';
    trigger.id = 'gamestore-select-' + index;
    trigger.className = 'gs-select-trigger';
    trigger.setAttribute('role', 'combobox');
    trigger.setAttribute('aria-expanded', 'false');
    trigger.setAttribute('aria-controls', selectMenu.id);
    if (native.required) trigger.setAttribute('aria-required', 'true');

    const value = document.createElement('span');
    value.className = 'gs-select-value';
    trigger.append(value);
    native.after(trigger);
    native.classList.add('gs-select-native');
    native.tabIndex = -1;
    native.setAttribute('aria-hidden', 'true');
    if (labelElement) labelElement.htmlFor = trigger.id;

    function sync() {
        value.textContent = native.selectedOptions[0]?.label || 'Izaberite opciju';
        trigger.dataset.value = native.value;
        trigger.disabled = native.disabled;
        trigger.setAttribute('aria-label', label + ': ' + value.textContent);
        if (native.validity.valid) {
            trigger.removeAttribute('aria-invalid');
            trigger.classList.remove('is-invalid');
        }
    }

    const field = {native, trigger, label, sync};
    sync();
    native.addEventListener('change', sync);
    native.form?.addEventListener('reset', () => setTimeout(() => {
        if (activeSelect === field) closeSelect();
        sync();
    }));
    native.addEventListener('invalid', event => {
        event.preventDefault();
        trigger.setAttribute('aria-invalid', 'true');
        trigger.classList.add('is-invalid');
        if (!activeSelect) {
            trigger.focus();
            openSelect(field);
        }
    });
    trigger.addEventListener('click', () => {
        if (activeSelect === field) closeSelect();
        else openSelect(field);
    });
    trigger.addEventListener('blur', () => {
        if (activeSelect === field) closeSelect();
    });
    trigger.addEventListener('keydown', event => {
        if (event.key === 'Tab') {
            if (activeSelect === field) closeSelect();
            return;
        }
        if (event.key === 'Escape' && activeSelect === field) {
            event.preventDefault();
            event.stopPropagation();
            closeSelect();
            return;
        }

        const navigation = ['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key);
        const typing = event.key.length === 1 && event.key !== ' ' && !event.ctrlKey && !event.metaKey && !event.altKey;
        const confirm = ['Enter', ' '].includes(event.key) && activeSelect === field;
        if (!navigation && !typing && !confirm) return;

        event.preventDefault();
        if (activeSelect !== field) openSelect(field);
        const enabled = enabledOptions();
        if (!enabled.length) return;
        if (confirm) {
            chooseOption(highlighted);
        } else if (typing) {
            clearTimeout(typeTimer);
            typeBuffer += event.key.toLocaleLowerCase('sr-Latn');
            const match = enabled.find(option => native.options[option].label.toLocaleLowerCase('sr-Latn').startsWith(typeBuffer));
            if (match !== undefined) setHighlight(match);
            typeTimer = setTimeout(() => { typeBuffer = ''; }, 650);
        } else {
            const position = enabled.indexOf(highlighted);
            if (event.key === 'Home') setHighlight(enabled[0]);
            else if (event.key === 'End') setHighlight(enabled[enabled.length - 1]);
            else setHighlight(enabled[Math.max(0, Math.min(enabled.length - 1, position + (event.key === 'ArrowDown' ? 1 : -1)))]);
        }
    });
}

for (const [index, native] of [...document.querySelectorAll('input[type=date]')].entries()) {
    const label = native.labels?.[0];
    const labelText = label?.textContent.trim() || native.name;
    const wrap = document.createElement('span');
    wrap.className = 'gs-date';
    const trigger = document.createElement('button');
    trigger.type = 'button';
    trigger.id = 'gamestore-date-' + index;
    trigger.className = 'gs-select-trigger';
    trigger.setAttribute('aria-expanded', 'false');
    trigger.setAttribute('aria-label', labelText);
    const calendar = document.createElement('div');
    calendar.className = 'gs-calendar';
    calendar.id = trigger.id + '-calendar';
    calendar.setAttribute('role', 'group');
    calendar.setAttribute('aria-label', 'Kalendar: ' + labelText);
    calendar.hidden = true;
    trigger.setAttribute('aria-controls', calendar.id);
    wrap.append(trigger, calendar);
    native.after(wrap);
    native.classList.add('gs-select-native');
    native.tabIndex = -1;
    native.setAttribute('aria-hidden', 'true');
    if (label) label.htmlFor = trigger.id;

    const formatting = new Intl.DateTimeFormat('sr-Latn-RS', {month: 'long', year: 'numeric'});
    let month;
    let year;

    function sync() {
        const [y, m, d] = native.value.split('-');
        trigger.textContent = y ? d + '.' + m + '.' + y + '.' : 'Izaberite datum';
        trigger.setAttribute('aria-label', labelText + ': ' + trigger.textContent);
    }

    function close(focus = false) {
        calendar.hidden = true;
        trigger.setAttribute('aria-expanded', 'false');
        if (focus) trigger.focus({preventScroll: true});
    }

    function choose(date) {
        native.value = date;
        sync();
        close(true);
        native.dispatchEvent(new Event('change', {bubbles: true}));
    }

    function render() {
        const nav = document.createElement('div');
        nav.className = 'gs-calendar-nav';
        const heading = document.createElement('strong');
        heading.textContent = formatting.format(new Date(year, month, 1));
        const previous = document.createElement('button');
        const next = document.createElement('button');
        for (const [button, delta, text, name] of [[previous, -1, '‹', 'Prethodni mesec'], [next, 1, '›', 'Sledeći mesec']]) {
            button.type = 'button';
            button.textContent = text;
            button.setAttribute('aria-label', name);
            button.addEventListener('click', () => {
                const date = new Date(year, month + delta, 1);
                year = date.getFullYear();
                month = date.getMonth();
                render();
                calendar.querySelector('[aria-label="' + name + '"]')?.focus();
            });
        }
        nav.append(previous, heading, next);

        const days = document.createElement('div');
        days.className = 'gs-calendar-days';
        for (const name of ['Po', 'Ut', 'Sr', 'Če', 'Pe', 'Su', 'Ne']) {
            const title = document.createElement('small');
            title.textContent = name;
            days.append(title);
        }
        const offset = (new Date(year, month, 1).getDay() + 6) % 7;
        for (let blank = 0; blank < offset; blank++) days.append(document.createElement('span'));

        const count = new Date(year, month + 1, 0).getDate();
        for (let day = 1; day <= count; day++) {
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = String(day);
            const date = [year, String(month + 1).padStart(2, '0'), String(day).padStart(2, '0')].join('-');
            button.setAttribute('aria-label', day + '. ' + formatting.format(new Date(year, month, day)));
            button.setAttribute('aria-pressed', String(date === native.value));
            button.disabled = Boolean((native.min && date < native.min) || (native.max && date > native.max));
            button.addEventListener('click', () => choose(date));
            days.append(button);
        }

        const clear = document.createElement('button');
        clear.type = 'button';
        clear.className = 'gs-calendar-clear';
        clear.textContent = 'Obriši datum';
        clear.disabled = !native.value || native.required;
        clear.addEventListener('click', () => choose(''));
        calendar.replaceChildren(nav, days, clear);
    }

    trigger.addEventListener('click', () => {
        if (!calendar.hidden) {
            close();
            return;
        }
        const date = native.value ? new Date(native.value + 'T12:00:00') : new Date();
        month = date.getMonth();
        year = date.getFullYear();
        calendar.hidden = false;
        trigger.setAttribute('aria-expanded', 'true');
        render();
        calendar.querySelector('[aria-pressed=true]')?.focus();
    });
    wrap.addEventListener('keydown', event => {
        if (event.key === 'Escape' && !calendar.hidden) {
            event.preventDefault();
            close(true);
        }
    });
    wrap.addEventListener('focusout', event => {
        if (!wrap.contains(event.relatedTarget)) close();
    });
    document.addEventListener('pointerdown', event => {
        if (!wrap.contains(event.target)) close();
    });
    native.form?.addEventListener('reset', () => setTimeout(() => { close(); sync(); }));
    native.addEventListener('change', sync);
    sync();
}
