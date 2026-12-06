for (const form of document.querySelectorAll('[data-variants]')) {
    const variants = JSON.parse(form.dataset.variants);
    const dimensions = [...new Set(variants.flatMap(variant => Object.keys(variant.options)))];
    const fields = form.querySelector('.variant-fields');
    const purchase = form.querySelector('.purchase');
    const button = purchase.querySelector('button');
    const output = purchase.querySelector('output');
    const input = document.createElement('input');
    input.type = 'hidden';
    input.name = 'variant';
    form.append(input);
    purchase.hidden = false;

    const initial = variants.find(variant => String(variant.id) === new URLSearchParams(location.search).get('varijanta'));
    const choices = new Map(Object.entries(initial?.options ?? {}));
    const groups = dimensions.map(dimension => {
        const group = document.createElement('fieldset');
        const name = document.createElement('legend');
        name.textContent = dimension;
        const options = document.createElement('div');
        options.className = 'variant-choices';
        group.append(name, options);
        fields.append(group);
        return options;
    });

    function render(focus = null) {
        let remaining = variants;
        dimensions.forEach((dimension, index) => {
            const group = groups[index];
            const values = [...new Set(remaining.map(variant => variant.options[dimension] ?? ''))];
            const available = value => remaining.some(variant => (variant.options[dimension] ?? '') === value && variant.selectable);
            let value = choices.get(dimension);
            if (!values.includes(value) || !available(value)) {
                const usable = values.filter(available);
                value = usable.length === 1 ? usable[0] : undefined;
                choices.set(dimension, value);
            }

            group.replaceChildren();
            for (const option of values) {
                const card = document.createElement('button');
                card.type = 'button';
                card.className = 'variant-choice';
                card.textContent = option || 'Osnovna opcija';
                card.disabled = !available(option);
                card.setAttribute('aria-pressed', String(option === value));
                const variantsForOption = remaining.filter(variant => (variant.options[dimension] ?? '') === option);
                if (variantsForOption.length === 1) {
                    const price = document.createElement('small');
                    price.textContent = variantsForOption[0].selectable ? variantsForOption[0].price : 'Nedostupno';
                    card.append(price);
                }
                card.addEventListener('click', () => {
                    choices.set(dimension, option);
                    render([index, option]);
                });
                group.append(card);
                if (focus?.[0] === index && focus[1] === option) card.focus({preventScroll: true});
            }

            remaining = value !== undefined
                ? remaining.filter(variant => (variant.options[dimension] ?? '') === value)
                : [];
        });

        const selected = remaining.length === 1 ? remaining[0] : null;
        input.value = selected?.id ?? '';
        button.disabled = !selected?.available;
        output.textContent = selected?.price ?? form.dataset.fromPrice ?? 'Trenutno nedostupno';
    }

    render();
}

for (const form of document.querySelectorAll('.search')) {
    const input = form.querySelector('input');
    const list = form.querySelector('.suggest');
    let timer;
    let pending;

    function close() {
        clearTimeout(timer);
        pending?.abort();
        list.hidden = true;
    }

    input.addEventListener('input', () => {
        close();
        const value = input.value.trim();
        if (value.length < 2) return;

        timer = setTimeout(async () => {
            const request = new AbortController();
            pending = request;
            const url = new URL(form.action);
            url.searchParams.set('q', value);

            try {
                const response = await fetch(url, {headers: {Accept: 'application/json'}, signal: request.signal});
                if (!response.ok) return;
                const rows = await response.json();
                if (request.signal.aborted || pending !== request || !form.contains(document.activeElement)) return;

                list.replaceChildren();
                for (const row of rows) {
                    const link = document.createElement('a');
                    const name = document.createElement('strong');
                    const meta = document.createElement('small');
                    link.href = row.url;
                    name.textContent = row.name;
                    meta.textContent = [row.platform, row.price].join(' · ');
                    link.append(name, meta);
                    list.append(link);
                }
                list.hidden = !rows.length;
            } catch {
                if (pending === request && !request.signal.aborted) list.hidden = true;
            }
        }, 230);
    });

    form.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            close();
            input.focus();
            return;
        }

        if (list.hidden || !['ArrowDown', 'ArrowUp'].includes(event.key)) return;
        const links = [...list.querySelectorAll('a')];
        const index = links.indexOf(document.activeElement);
        const direction = event.key === 'ArrowDown' ? 1 : -1;
        event.preventDefault();
        if (index === 0 && direction < 0) {
            input.focus();
        } else {
            links[Math.min(links.length - 1, Math.max(0, index + direction))]?.focus();
        }
    });
    form.addEventListener('focusout', event => {
        if (!form.contains(event.relatedTarget)) close();
    });
    document.addEventListener('click', event => {
        if (!form.contains(event.target)) close();
    });
}

for (const form of document.querySelectorAll('[data-pricing]')) {
    const money = new Intl.NumberFormat('sr-Latn-RS', {style: 'currency', currency: 'RSD'});
    const output = form.querySelector('output');
    const amount = name => Number(form.elements[name]?.value.replace(',', '.') ?? '');
    if (!output || !form.elements.cost || !form.elements.markup_bps) continue;
    function recalculate() {
        const cost = amount('cost');
        const price = form.elements.markup_bps.value && form.elements.cost.value
            ? Math.round((cost + cost * amount('markup_bps') / 10000 + amount('markup_fixed')) * 100) / 100
            : amount('price');
        const margin = price - cost;
        output.textContent = form.elements.cost.value && price > 0 && Number.isFinite(margin)
            ? `Prodajna cena ${money.format(price)}\nRazlika ${money.format(margin)}\nBruto marža ${(margin / price * 100).toFixed(2)}%${cost > 0 ? `\nMarkup ${(margin / cost * 100).toFixed(2)}%` : ''}`
            : '';
    }
    form.addEventListener('input', recalculate);
    recalculate();
}

for (const sort of document.querySelectorAll('[data-submit-filter]')) {
    sort.addEventListener('change', () => sort.form?.requestSubmit());
}
for (const filters of document.querySelectorAll('[data-responsive-filters]')) {
    if (window.matchMedia('(max-width: 860px)').matches) filters.open = false;
}


const motionReduced = window.matchMedia('(prefers-reduced-motion: reduce)');

for (const gallery of document.querySelectorAll('[data-product-gallery]')) {
    const main = gallery.querySelector('[data-gallery-main]');
    const thumbs = [...gallery.querySelectorAll('.supplier-gallery a')];
    if (!main || thumbs.length === 0) continue;

    let revision = 0;
    for (const thumb of thumbs) {
        thumb.addEventListener('click', async event => {
            if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0) return;
            event.preventDefault();
            const nextRevision = ++revision;
            const preview = new Image();
            preview.src = thumb.href;
            try {
                await preview.decode();
            } catch {
                return;
            }
            if (nextRevision !== revision) return;

            main.src = preview.src;
            main.alt = thumb.querySelector('img')?.alt || main.alt;
            thumbs.forEach(link => {
                if (link === thumb) link.setAttribute('aria-current', 'true');
                else link.removeAttribute('aria-current');
            });
            if (!motionReduced.matches && typeof main.animate === 'function') {
                main.getAnimations().forEach(animation => animation.cancel());
                main.animate([{opacity: .65}, {opacity: 1}], {duration: 190, easing: 'ease-out'});
            }
        });
    }
}

if (!motionReduced.matches && 'IntersectionObserver' in window) {
    const sections = document.querySelectorAll('.home-featured, .platforms, .service-banner, .product-facts, .product-details, .product-contact');
    const observer = new IntersectionObserver(entries => {
        for (const entry of entries) {
            if (!entry.isIntersecting) continue;
            entry.target.classList.add('motion-arrive');
            observer.unobserve(entry.target);
        }
    }, {threshold: .08});
    sections.forEach(section => observer.observe(section));
}

for (const field of document.querySelectorAll('[data-autosave]')) {
    const feedback = field.closest('label')?.querySelector('.quick-feedback');
    const csrf = document.querySelector('meta[name=csrf-token]')?.content;
    if (!feedback || !csrf) continue;

    let saved = field.value.trim();
    let pending = false;
    let timer;

    async function save() {
        const value = field.value.trim();
        if (pending || value === saved) return;
        if (!field.checkValidity()) {
            feedback.textContent = 'Proveri unos.';
            feedback.dataset.state = 'error';
            return;
        }
        pending = true;
        feedback.textContent = 'Čuvanje…';
        feedback.dataset.state = 'working';
        try {
            const response = await fetch(field.dataset.endpoint, {
                method: 'POST',
                headers: {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf},
                body: JSON.stringify({id: field.dataset.id, field: field.dataset.field, value: value || null}),
            });
            const data = await response.json();
            if (!response.ok) throw new Error(Object.values(data.errors ?? {}).flat()[0] || 'Izmena nije sačuvana.');
            saved = value;
            feedback.textContent = 'Sačuvano';
            feedback.dataset.state = 'done';
        } catch (error) {
            feedback.textContent = error.message || 'Izmena nije sačuvana.';
            feedback.dataset.state = 'error';
        } finally {
            pending = false;
            if (field.value.trim() !== value) schedule();
        }
    }

    function schedule() {
        clearTimeout(timer);
        timer = setTimeout(save, 450);
    }

    field.addEventListener('input', schedule);
    field.addEventListener('change', schedule);
    field.addEventListener('blur', () => {
        clearTimeout(timer);
        void save();
    });
}
