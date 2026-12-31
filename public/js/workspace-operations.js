(() => {
    'use strict';

    const dialog = document.getElementById('operation-confirm');
    const accept = dialog.querySelector('[data-accept]');
    let pending;
    let approved;
    const tracked = new Map();
    const changed = new Set();
    const snapshot = form => JSON.stringify([...new FormData(form)].filter(([key]) => key !== '_token' && !key.includes('password'))
        .map(([key, value]) => [key, value instanceof File ? [value.name, value.size, value.lastModified] : value]));
    const warn = event => {
        event.preventDefault();
        event.returnValue = true;
    };

    function syncWarning() {
        if (changed.size) window.addEventListener('beforeunload', warn);
        else window.removeEventListener('beforeunload', warn);
    }

    // Compare against the initial values, so reverting an edit clears the warning.
    document.querySelectorAll('main form[method="post" i]').forEach(form => {
        if (!form.querySelector('input:not([type="hidden"]), select, textarea:not([hidden])')) return;
        tracked.set(form, snapshot(form));
        const update = () => {
            if (snapshot(form) === tracked.get(form) && ![...form.querySelectorAll('input[type="password"]')].some(field => field.value)) changed.delete(form);
            else changed.add(form);
            syncWarning();
        };
        form.addEventListener('input', update);
        form.addEventListener('change', update);
        form.addEventListener('reset', () => queueMicrotask(update));
    });

    const receipt = document.querySelector('form[data-receipt]');
    if (receipt) {
        const lines = [...receipt.querySelectorAll('input[data-line]')];
        const output = receipt.querySelector('.receipt-summary');
        const submit = receipt.querySelector('[type="submit"]');
        const pending = lines.reduce((sum, line) => sum + Number(line.max), 0);
        const format = value => value.toLocaleString('es-CO');
        const refresh = () => {
            const units = lines.reduce((sum, line) => sum + line.valueAsNumber, 0);
            const valid = lines.every(line => line.validity.valid);
            output.textContent = valid
                ? 'Unidades a recibir: ' + format(units) + ' · Pendientes después: ' + format(pending - units)
                : 'Usa cantidades enteras entre cero y el pendiente de cada producto.';
            submit.disabled = !valid || units === 0;
        };
        receipt.addEventListener('input', refresh);
        receipt.querySelector('.receipt-tools').hidden = false;
        output.hidden = false;
        for (const action of ['fill', 'clear']) {
            receipt.querySelector('[data-' + action + ']').addEventListener('click', () => {
                for (const line of lines) line.value = action === 'fill' ? line.max : '0';
                receipt.dispatchEvent(new Event('input', { bubbles: true }));
            });
        }
        window.addEventListener('pageshow', refresh);
        refresh();
    }

    function ask(message, action, callback) {
        if (dialog.open) return;
        if (!dialog.showModal) {
            if (window.confirm(message)) callback();
            return;
        }
        dialog.querySelector('p').textContent = message;
        accept.textContent = action;
        accept.classList.toggle('operation-danger', ['Eliminar', 'Descartar', 'Desactivar'].includes(action));
        pending = callback;
        dialog.showModal();
    }

    dialog.querySelector('[data-cancel]').addEventListener('click', () => dialog.close());
    accept.addEventListener('click', () => {
        const callback = pending;
        pending = null;
        dialog.close();
        callback?.();
    });

    document.addEventListener('click', event => {
        if (!changed.size || event.defaultPrevented || event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        const link = event.target.closest('a[href]');
        if (!link || link.target || link.hasAttribute('download') || link.getAttribute('href').startsWith('#')) return;
        const url = new URL(link.href);
        if (url.origin !== location.origin || (url.hash && url.pathname === location.pathname && url.search === location.search)) return;
        event.preventDefault();
        ask('Hay cambios sin guardar. Si sales, perderás lo que escribiste.', 'Descartar', () => {
            window.removeEventListener('beforeunload', warn);
            location.assign(url.href);
        });
    });

    document.addEventListener('submit', event => {
        const form = event.target;
        if (event.defaultPrevented || form.closest('dialog') || form.target === '_blank') return;
        if (form.getAttribute('aria-busy') === 'true') {
            event.preventDefault();
            return;
        }
        const submitter = event.submitter;
        const otherChanges = [...changed].some(other => other !== form);
        if (approved !== form && (form.dataset.confirm || otherChanges)) {
            event.preventDefault();
            const messages = [form.dataset.confirm];
            if (form.elements.namedItem('request_id') && form.querySelector('#movement-type')) {
                const type = form.querySelector('#movement-type');
                messages.push(type.selectedOptions[0].textContent.trim() + ' · ' + form.elements.quantity.value + ' unidades');
                messages.push(form.querySelector('#movement-product-search').value, form.querySelector('#movement-preview').textContent);
                if (form.elements.fefo?.checked) messages.push('Salida FEFO con los lotes vigentes que vencen primero.');
                messages.push('Motivo: ' + form.elements.notes.value.trim());
                if (form.elements.reason?.value) messages.push(form.elements.reason.selectedOptions[0].textContent);
                if (!form.elements.fefo?.checked && form.elements.lot?.value) messages.push('Lote ' + form.elements.lot.value);
                if (!form.elements.fefo?.checked && form.elements.expires_on?.value) messages.push('Vence ' + form.elements.expires_on.value);
            }
            if (form.matches('[data-purchase-draft]')) {
                messages.push('Proveedor: ' + form.querySelector('#purchase-supplier').selectedOptions[0].textContent.trim());
                for (const row of form.querySelectorAll('[data-purchase-line]')) {
                    const cost = row.querySelector('.wm-line-cost');
                    if (!cost.hidden) messages.push(row.querySelector('input[type="search"]').value + ' · ' + cost.textContent);
                }
                messages.push(form.querySelector('.wm-purchase-total').textContent);
                if (form.elements.promised_on?.value) messages.push('Entrega pactada · ' + form.elements.promised_on.value);
            }
            if (form.elements.namedItem('justification') && form.elements.namedItem('returned_before')) {
                messages.push('Unidades a devolver · ' + form.elements.units.value);
                messages.push('Motivo · ' + form.elements.justification.value.trim());
            }
            if (form === receipt) {
                for (const line of receipt.querySelectorAll('input[data-line]')) {
                    if (line.valueAsNumber > 0) messages.push(line.dataset.line + ' × ' + line.value);
                }
                messages.push(receipt.querySelector('.receipt-summary').textContent);
            }
            if (otherChanges) messages.push('Se perderán los cambios sin guardar de otros formularios.');
            ask(messages.filter(Boolean).join('\n'), form.dataset.action || 'Continuar', () => {
                approved = form;
                try { form.requestSubmit(submitter || undefined); } finally { approved = null; }
            });
            return;
        }
        window.removeEventListener('beforeunload', warn);
    });

    window.addEventListener('pageshow', syncWarning);

    const errors = document.querySelector('.workspace-main > [data-error-summary]');
    let notice = document.querySelector('main > .notice[role="status"]');
    if (errors) {
        notice = document.createElement('div');
        notice.dataset.level = 'error';
        const link = document.createElement('button');
        link.type = 'button';
        link.className = 'button button-danger wm-review-errors';
        const count = errors.querySelectorAll('li').length;
        link.textContent = count === 1 ? 'Revisar 1 error' : 'Revisar ' + count + ' errores';
        link.addEventListener('click', () => {
            errors.focus();
            errors.scrollIntoView({ block: 'center' });
            notice.remove();
        });
        notice.append(link);
        errors.after(notice);
    }
    if (notice) {
        const dismiss = document.createElement('button');
        dismiss.type = 'button';
        dismiss.textContent = '×';
        dismiss.setAttribute('aria-label', 'Cerrar aviso');
        dismiss.addEventListener('click', () => notice.remove());
        notice.append(dismiss);
        notice.classList.add('wm-toast');
        // Keep registration codes available until dismissed.
        if (!errors && notice.dataset.level !== 'warning' && !notice.textContent.includes('Código:')) {
            const timeout = setTimeout(() => notice.remove(), 8000);
            for (const name of ['focusin', 'pointerenter']) notice.addEventListener(name, () => clearTimeout(timeout));
        }
    }

    const search = document.getElementById('product-search');
    if (search) {
        search.setAttribute('aria-keyshortcuts', '/');
        search.title = 'Pulsa / para buscar en el catálogo';
        document.addEventListener('keydown', event => {
            if (event.key !== '/' || event.ctrlKey || event.metaKey || event.altKey || document.querySelector('dialog[open]')) return;
            if (event.target.closest('input, textarea, select, [contenteditable]')) return;
            event.preventDefault();
            search.focus();
            search.select();
        });
    }
})();

(() => {
    const activity = document.querySelector('[data-activity]');
    if (activity) {
        const result = activity.querySelector('[data-result]');
        const buttons = activity.querySelectorAll('[data-days]');
        let request;
        async function load(button) {
            request?.abort();
            const controller = new AbortController();
            request = controller;
            buttons.forEach(item => item.setAttribute('aria-pressed', String(item === button)));
            result.setAttribute('aria-busy', 'true');
            result.textContent = 'Consultando movimientos…';
            try {
                const url = new URL(activity.dataset.activity);
                url.searchParams.set('days', button.dataset.days);
                const response = await fetch(url, { signal: controller.signal, redirect: 'error' });
                if (!response.ok) throw new Error();
                const html = await response.text();
                if (controller.signal.aborted) return;
                const fragment = new DOMParser().parseFromString(html, 'text/html').querySelector('.wm-activity-body');
                if (!fragment) throw new Error();
                result.replaceChildren(fragment);
                const picker = fragment.querySelector('[data-days-series]');
                if (picker) {
                    const series = JSON.parse(picker.dataset.daysSeries);
                    const marker = fragment.querySelector('[data-day-marker]');
                    const chart = marker.ownerSVGElement;
                    const dot = fragment.querySelector('[data-stock-marker]');
                    const show = () => {
                        const day = series[picker.value];
                        const text = day.date + ' · Entradas ' + day.in + ' · Salidas ' + day.out + ' · Neto acumulado ' + day.net + ' · Saldo estimado ' + day.stock;
                        dot.setAttribute('cx', (picker.valueAsNumber + 1) * 630 / series.length);
                        dot.setAttribute('cy', 94 - 88 * (day.net - Number(dot.dataset.min)) / Number(dot.dataset.range));
                        picker.nextElementSibling.textContent = text;
                        picker.setAttribute('aria-valuetext', text);
                        marker.setAttribute('x', picker.valueAsNumber * 630 / series.length);
                    };
                    picker.addEventListener('input', show);
                    chart.addEventListener('click', event => {
                        const box = chart.getBoundingClientRect();
                        picker.value = Math.floor((event.clientX - box.left) * series.length / box.width);
                        show();
                    });
                    const line = dot.ownerSVGElement;
                    line.addEventListener('click', event => {
                        const box = line.getBoundingClientRect();
                        picker.value = Math.round((event.clientX - box.left) * series.length / box.width) - 1;
                        show();
                    });
                    show();
                }
            } catch {
                if (!controller.signal.aborted) result.textContent = 'No se pudo cargar la actividad. Selecciona un período para reintentar.';
            } finally {
                if (!controller.signal.aborted) result.removeAttribute('aria-busy');
            }
        }
        buttons.forEach(button => button.addEventListener('click', () => load(button)));
        activity.addEventListener('toggle', () => {
            if (activity.open && !request) {
                const days = document.getElementById('profile-days')?.value;
                load([...buttons].find(button => button.dataset.days === days) || buttons[0]);
            }
        });
        activity.hidden = false;
    }

    const bell = document.querySelector('[data-alerts]');
    if (!bell) return;
    const summary = bell.querySelector('summary');
    const badge = summary.querySelector('span');
    const list = bell.querySelector('[data-list-alerts]');
    const read = bell.querySelector('[data-read]');
    const count = bell.querySelector('[data-count]');
    const history = bell.querySelector('ol');
    const key = 'wm-alerts-' + bell.dataset.owner;
    let state = {};
    let activeRequest;
    try { state = JSON.parse(localStorage.getItem(key)) || {}; } catch {}
    let notices = [];
    function redraw() {
        const unseen = notices.filter(item => state.read?.[item.key] !== item.detail).length;
        badge.textContent = String(unseen);
        badge.hidden = !unseen || !count.checked;
        read.hidden = !unseen;
        summary.setAttribute('aria-label', 'Notificaciones pendientes de leer: ' + unseen);
        state.count = count.checked;
        try { localStorage.setItem(key, JSON.stringify(state)); } catch {}
    }
    count.checked = state.count !== false;
    count.addEventListener('change', redraw);
    read.addEventListener('click', () => {
        state.read = Object.fromEntries(notices.map(item => [item.key, item.detail]));
        redraw();
        summary.focus();
    });
    bell.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            bell.open = false;
            summary.focus();
        }
    });
    document.addEventListener('click', event => {
        if (!bell.contains(event.target)) bell.open = false;
    });
    bell.hidden = false;
    async function refresh(initialAlerts) {
        activeRequest?.abort();
        const controller = new AbortController();
        activeRequest = controller;
        try {
            if (initialAlerts !== undefined) {
                notices = JSON.parse(initialAlerts);
            } else {
                const response = await fetch(bell.dataset.alerts, { headers: { Accept: 'application/json' }, signal: controller.signal });
                if (!response.ok) throw new Error();
                const data = await response.json();
                if (controller.signal.aborted) return;
                notices = data.alerts;
            }
            list.replaceChildren();
            if (!notices.length) list.textContent = 'Todo al día. No hay alertas pendientes.';
            const changes = [];
            state.read ||= {};
            for (const item of notices) {
                const link = document.createElement('a');
                const detail = document.createElement('small');
                link.className = 'button button-outline';
                link.href = item.url;
                link.textContent = item.label;
                detail.textContent = item.detail;
                link.append(detail);
                list.append(link);
                if (state.last?.[item.key] !== item.detail) {
                    delete state.read[item.key];
                    changes.push(item.label + ' · ' + item.detail);
                }
            }
            for (const [id, label] of [['stock', 'Reposición'], ['deliveries', 'Entregas'], ['expired', 'Lotes vencidos'], ['soon', 'Próximos vencimientos']]) {
                if (state.last?.[id] && !notices.some(item => item.key === id)) changes.push(label + ' sin pendientes');
            }
            state.last = Object.fromEntries(notices.map(item => [item.key, item.detail]));
            state.history = [...changes.map(text => new Date().toLocaleDateString('es-CO') + ' · ' + text), ...(state.history || [])].slice(0, 8);
            history.replaceChildren();
            for (const text of state.history) {
                const li = document.createElement('li');
                li.textContent = text;
                history.append(li);
            }
            if (!state.history.length) history.textContent = 'Sin cambios recientes.';
            redraw();
        } catch {
            if (controller.signal.aborted) return;
            list.textContent = 'No se pudieron consultar las alertas. Vuelve a abrir el panel.';
            read.hidden = badge.hidden = true;
        }
    }
    bell.addEventListener('toggle', event => {
        if (event.target === bell && bell.open) refresh();
    });
    // Reuse totals from the page when available. Recheck when the bell opens.
    refresh(bell.dataset.initialAlerts);
})();

(() => {
    const form = document.querySelector('[data-draft]');
    if (!form) return;
    const key = 'wm-new-product-' + form.dataset.draft;
    const fields = ['sku', 'name', 'category_id', 'supplier_id', 'stock', 'minimum_stock', 'buy_price', 'sale_price', 'location', 'unit_label'];
    const controls = document.createElement('div');
    controls.className = 'wm-draft-controls';
    const message = document.createElement('small');
    message.setAttribute('role', 'status');
    function action(label, handler) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'button button-outline';
        button.textContent = label;
        button.addEventListener('click', handler);
        controls.append(button);
        return button;
    }
    let draft;
    try { draft = JSON.parse(sessionStorage.getItem(key)); } catch { return; }
    const field = name => form.elements.namedItem(name);
    action('Guardar borrador', () => {
        try {
            const data = Object.fromEntries(fields.map(name => [name, field(name).value]));
            sessionStorage.setItem(key, JSON.stringify(data));
            draft = data;
            restore.hidden = discard.hidden = false;
            message.textContent = 'Guardado en esta pestaña, sin foto.';
        } catch {
            message.textContent = 'No se pudo guardar el borrador en esta pestaña.';
        }
    });
    const restore = action('Recuperar borrador', () => {
        for (const name of fields) {
            if (typeof draft?.[name] === 'string') field(name).value = draft[name];
        }
        field('photo').value = '';
        field('sku').dispatchEvent(new Event('input', { bubbles: true }));
        field('sku').focus();
        message.textContent = 'Revisa los datos y vuelve a seleccionar la foto si corresponde.';
    });
    const discard = action('Borrar borrador', () => {
        try {
            sessionStorage.removeItem(key);
            draft = null;
            restore.hidden = discard.hidden = true;
            message.textContent = 'Borrador eliminado.';
        } catch { message.textContent = 'No se pudo borrar el borrador.'; }
    });
    restore.hidden = discard.hidden = !draft;
    controls.append(message);
    form.prepend(controls);
    const photo = field('photo');
    form.querySelector('.wm-extra')?.addEventListener('invalid', event => {
        event.currentTarget.open = true;
    }, true);
    photo.addEventListener('change', () => {
        photo.setCustomValidity(photo.files[0]?.size > 524288 ? 'La imagen supera los 512 KB.' : '');
        photo.reportValidity();
    });
})();

document.querySelectorAll('[data-print]').forEach(button => {
    button.hidden = false;
    button.addEventListener('click', () => window.print());
});

(() => {
    const search = document.getElementById('product-search');
    if (!search || !window.BarcodeDetector || !window.createImageBitmap) return;
    const file = document.createElement('input');
    file.type = 'file';
    file.accept = 'image/*';
    file.setAttribute('capture', 'environment');
    file.hidden = true;
    const scan = document.createElement('button');
    scan.type = 'button';
    scan.className = 'button button-outline wm-scan';
    scan.title = 'Leer un código de barras o QR con el SKU';
    scan.setAttribute('aria-label', scan.title);
    scan.innerHTML = '<svg viewBox="0 0 24 24" width="22" height="22" stroke="currentColor" fill="none" aria-hidden="true"><path d="M3 8V3h5m8 0h5v5m0 8v5h-5M8 21H3v-5M7 7v10m3-10v10m3-10v10m4-10v10" stroke-width="1.8"/></svg>';
    const message = document.createElement('p');
    message.className = 'catalog-note';
    message.hidden = true;
    message.setAttribute('role', 'status');
    search.form.append(scan, file);
    search.form.after(message);
    scan.addEventListener('click', () => file.click());
    file.addEventListener('change', async () => {
        const photo = file.files[0];
        if (!photo) return;
        let bitmap;
        message.hidden = false;
        message.textContent = 'Leyendo el código en tu dispositivo…';
        scan.disabled = true;
        try {
            if (photo.size > 12000000) throw new Error();
            bitmap = await createImageBitmap(photo);
            const results = await new BarcodeDetector().detect(bitmap);
            const codes = [...new Set(results.map(item => item.rawValue.trim()).filter(code => /^[\p{L}\p{N}_-]{1,64}$/u.test(code)))];
            if (codes.length !== 1) throw new Error();
            search.value = codes[0];
            search.focus();
            message.textContent = 'Código leído. Pulsa Buscar para consultar el inventario.';
        } catch {
            message.textContent = 'Usa una foto de hasta 12 MB con un solo SKU legible o escríbelo en el buscador.';
        } finally {
            bitmap?.close();
            file.value = '';
            scan.disabled = false;
        }
    });
})();

document.getElementById('sheet')?.addEventListener('input', () => {
    document.querySelector('[data-preview]')?.remove();
});

(() => {
    const cause = document.getElementById('movement-reason');
    if (!cause) return;
    const type = document.getElementById('movement-type');
    const lot = document.getElementById('movement-lot');
    const expiry = document.getElementById('movement-expiry');
    const details = cause.closest('details');
    const fefo = type.form.elements.fefo;
    function syncFefo() {
        if (!fefo) return;
        const allowed = type.value === 'exit' && !['damage', 'expired', 'loss'].includes(cause.value);
        if (!allowed) fefo.checked = false;
        fefo.disabled = !allowed;
        lot.disabled = expiry.disabled = fefo.checked;
    }
    fefo?.addEventListener('change', syncFefo);
    type.addEventListener('change', syncFefo);
    cause.addEventListener('change', syncFefo);
    syncFefo();
    const validateCause = () => {
        const mismatch = cause.value && (cause.value === 'customer_return') !== (type.value === 'entry');
        cause.setCustomValidity(mismatch ? 'Revisa la causa y el tipo de movimiento.' : '');
    };
    cause.addEventListener('change', () => {
        if (!cause.value) {
            validateCause();
            return;
        }
        type.value = cause.value === 'customer_return' ? 'entry' : 'exit';
        type.dispatchEvent(new Event('change', { bubbles: true }));
    });
    type.addEventListener('change', validateCause);
    validateCause();
    const requireLot = () => { lot.required = !!expiry.value; };
    expiry.addEventListener('change', requireLot);
    requireLot();
    details.addEventListener('invalid', () => { details.open = true; }, true);
})();

(() => {
    const tour = document.getElementById('wm-tour');
    const start = document.querySelector('[data-start-tour]');
    if (!start || !tour?.showModal) return;
    const steps = [...tour.querySelectorAll('section')];
    const prev = tour.querySelector('[data-prev]');
    const next = tour.querySelector('[data-next]');
    let index = 0;
    function render(n) {
        index = n;
        steps.forEach((step, i) => { step.hidden = i !== n; });
        tour.querySelector('[data-tour-counter]').textContent = 'Paso ' + (n + 1) + ' de ' + steps.length;
        prev.disabled = n === 0;
        next.textContent = n === steps.length - 1 ? 'Finalizar' : 'Siguiente';
    }
    start.addEventListener('click', () => { render(0); tour.showModal(); });
    prev.addEventListener('click', () => { render(index - 1); if (!index) next.focus(); });
    next.addEventListener('click', () => index === steps.length - 1 ? tour.close() : render(index + 1));
    tour.querySelector('[data-tour-close]').addEventListener('click', () => tour.close());
    tour.querySelectorAll('a').forEach(link => link.addEventListener('click', () => tour.close()));
    // The disabled trigger occupies its final space from the first render.
    start.disabled = false;
})();

(() => {
    const form = document.querySelector('[data-plan]');
    const output = form?.querySelector('output');
    if (!output) return;
    const fields = [...form.querySelectorAll('input[type="checkbox"]')];
    const submit = form.querySelector('button');
    function update() {
        const count = fields.filter(field => field.checked).length;
        for (const field of fields) field.disabled = !field.checked && count >= 5;
        submit.disabled = count < 1 || count > 5;
        output.textContent = count + ' de 5 seleccionados' + (count === 5 ? ' · Desmarca uno para cambiar la selección.' : '');
    }
    form.addEventListener('change', update);
    window.addEventListener('pageshow', update);
    update();
})();
