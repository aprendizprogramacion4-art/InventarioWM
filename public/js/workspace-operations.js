(() => {
    'use strict';

    const dialog = document.getElementById('operation-confirm');
    const accept = dialog.querySelector('[data-accept]');
    let pending;
    let approved;
    const busy = new Set();
    const tracked = new Map();
    const changed = new Set();
    const snapshot = form => JSON.stringify([...new FormData(form)].filter(([key]) => key !== '_token')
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
        if (!form.querySelector('input:not([type="hidden"]), select, textarea')) return;
        tracked.set(form, snapshot(form));
        const update = () => {
            if (snapshot(form) === tracked.get(form)) changed.delete(form);
            else changed.add(form);
            syncWarning();
        };
        form.addEventListener('input', update);
        form.addEventListener('change', update);
        form.addEventListener('reset', () => queueMicrotask(update));
    });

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
        if (busy.has(form)) {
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
            }
            if (otherChanges) messages.push('Se perderán los cambios sin guardar de otros formularios.');
            ask(messages.filter(Boolean).join('\n'), form.dataset.action || 'Continuar', () => {
                approved = form;
                try { form.requestSubmit(submitter || undefined); } finally { approved = null; }
            });
            return;
        }
        window.removeEventListener('beforeunload', warn);
        if (form.method !== 'post') return;
        busy.add(form);
        form.setAttribute('aria-busy', 'true');
        if (submitter) submitter.setAttribute('data-sending', '');
    });

    window.addEventListener('pageshow', () => {
        busy.forEach(form => {
            form.removeAttribute('aria-busy');
            form.querySelector('[data-sending]')?.removeAttribute('data-sending');
        });
        busy.clear();
        syncWarning();
    });

    const notice = document.querySelector('main > .notice[role="status"]');
    if (notice) {
        const dismiss = document.createElement('button');
        dismiss.type = 'button';
        dismiss.textContent = '×';
        dismiss.setAttribute('aria-label', 'Cerrar aviso');
        dismiss.addEventListener('click', () => notice.remove());
        notice.append(dismiss);
        notice.classList.add('wm-toast');
        // Keep registration codes available until dismissed.
        if (!notice.textContent.includes('Código:')) {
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
