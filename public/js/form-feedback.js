(() => {
    'use strict';

    const summary = document.querySelector('[data-error-summary]');
    if (summary) {
        const invalid = [...document.querySelectorAll('main [aria-invalid="true"][id]')];
        for (const item of summary.querySelectorAll('li')) {
            const matches = invalid.filter(field => field.getAttribute('aria-describedby')?.split(/\s+/)
                .some(id => document.getElementById(id)?.textContent.trim() === item.textContent.trim()));
            if (matches.length !== 1 || !matches[0].getClientRects().length) continue;
            const link = document.createElement('a');
            link.href = '#' + encodeURIComponent(matches[0].id);
            link.textContent = item.textContent;
            link.addEventListener('click', () => matches[0].focus());
            item.replaceChildren(link);
        }
        summary.focus();
    }

    // Only add a keyboard stop where the table actually scrolls.
    const tables = document.querySelectorAll('main .table-scroll:not([tabindex])');
    const syncTable = box => {
        if (!box) return;
        if (box.scrollWidth > box.clientWidth + 1) {
            box.tabIndex = 0;
        } else {
            box.removeAttribute('tabindex');
        }
    };
    if ('ResizeObserver' in window) {
        const observer = new ResizeObserver(entries => {
            for (const { target } of entries) syncTable(target.closest('.table-scroll'));
        });
        for (const box of tables) {
            observer.observe(box);
            const table = box.querySelector('table');
            if (table) observer.observe(table);
        }
    } else {
        tables.forEach(syncTable);
    }

    const message = document.querySelector('[data-progress-message]');
    const pending = new Set();
    // Run after the confirmation dialog and synchronous validators.
    document.addEventListener('submit', event => {
        const form = event.target;
        if (event.defaultPrevented || form.method !== 'post' || form.closest('dialog') ||
            form.target === '_blank' || event.submitter?.formTarget === '_blank') return;
        if (pending.has(form)) {
            event.preventDefault();
            return;
        }
        pending.add(form);
        form.setAttribute('aria-busy', 'true');
        event.submitter?.setAttribute('data-sending', '');
        message.textContent = form.closest('.public-form') ? 'Verificando acceso…' : 'Procesando solicitud…';
    });

    window.addEventListener('pageshow', () => {
        for (const form of pending) {
            form.removeAttribute('aria-busy');
            form.querySelector('[data-sending]')?.removeAttribute('data-sending');
        }
        pending.clear();
        message.textContent = '';
    });
})();
