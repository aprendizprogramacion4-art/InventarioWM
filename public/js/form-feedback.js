(() => {
    'use strict';

    const toggle = document.querySelector('[data-password-toggle]');
    if (toggle) {
        const password = document.getElementById(toggle.getAttribute('aria-controls'));
        toggle.hidden = false;
        toggle.addEventListener('click', () => {
            const show = password.type === 'password';
            password.type = show ? 'text' : 'password';
            toggle.setAttribute('aria-pressed', String(show));
            toggle.setAttribute('aria-label', show ? 'Ocultar contraseña' : 'Mostrar contraseña');
        });
        window.addEventListener('pagehide', () => {
            password.type = 'password';
            toggle.setAttribute('aria-pressed', 'false');
            toggle.setAttribute('aria-label', 'Mostrar contraseña');
        });
    }

    const logo = document.querySelector('[data-logo-upload]');
    if (logo) {
        const remove = logo.form.elements.namedItem('remove_logo');
        const checkLogo = () => {
            const file = logo.files[0];
            logo.setCustomValidity(!file ? ''
                : remove?.checked ? 'Elige entre subir un logotipo o quitar el actual.'
                : file.size > 256 * 1024 ? 'El logotipo no debe superar 256 KB.'
                : file.type && !['image/png', 'image/jpeg', 'image/webp'].includes(file.type)
                    ? 'Usa una imagen PNG, JPG o WebP.' : '');
        };
        logo.addEventListener('change', checkLogo);
        remove?.addEventListener('change', () => {
            checkLogo();
            review(logo, true);
        });
        logo.form.addEventListener('reset', () => setTimeout(checkLogo, 0));
    }

    const summary = document.querySelector('[data-error-summary]');
    if (summary) {
        const invalid = [...document.querySelectorAll('main [aria-invalid="true"][id]')];
        for (const item of summary.querySelectorAll('li')) {
            const matches = invalid.filter(field => field.getAttribute('aria-describedby')?.split(/\s+/)
                .some(id => document.getElementById(id)?.textContent.trim() === item.textContent.trim()));
            if (matches.length !== 1 || !matches[0].getClientRects().length) continue;
            const link = document.createElement('a');
            link.className = 'button button-outline button-sm';
            link.href = '#' + encodeURIComponent(matches[0].id);
            link.textContent = item.textContent;
            link.addEventListener('click', () => matches[0].focus());
            item.replaceChildren(link);
        }
        summary.focus();
    }

    // Preserve server descriptions. The browser remains responsible for validity.
    const selector = 'main.workspace-main form :is(input, select, textarea).wm-control';
    const feedback = new WeakMap();
    let counter = 0;
    function review(field, force = false) {
        if (!field.matches(selector) || !field.willValidate || field.form?.noValidate) return;
        let note = feedback.get(field);
        if (!note && (!force || field.validity.valid || field.getAttribute('aria-invalid') === 'true')) return;
        if (!note) {
            note = document.createElement('small');
            note.id = 'wm-validation-' + (++counter);
            note.className = 'wm-validation';
            note.setAttribute('aria-live', 'polite');
            field.insertAdjacentElement('afterend', note);
            feedback.set(field, note);
        }
        const state = field.validity;
        const descriptions = (field.getAttribute('aria-describedby') || '').split(/\s+/).filter(id => id && id !== note.id);
        if (state.valid) {
            field.removeAttribute('aria-invalid');
            note.textContent = '';
        } else {
            const hint = state.badInput ? 'Introduce un valor válido.'
                : state.valueMissing ? 'Completa este campo.'
                : state.rangeUnderflow ? 'El mínimo permitido es ' + field.min + '.'
                : state.rangeOverflow ? 'El máximo permitido es ' + field.max + '.'
                : state.tooShort ? 'Usa al menos ' + field.minLength + ' caracteres.'
                : state.typeMismatch && field.type === 'email' ? 'Escribe un correo válido.'
                : state.stepMismatch && field.step !== 'any' ? 'Usa incrementos de ' + (field.step || '1') + '.'
                : field.validationMessage;
            if (note.textContent !== hint) note.textContent = hint;
            field.setAttribute('aria-invalid', 'true');
            descriptions.push(note.id);
        }
        if (descriptions.length) field.setAttribute('aria-describedby', descriptions.join(' '));
        else field.removeAttribute('aria-describedby');
    }
    for (const type of ['invalid', 'focusout', 'input', 'change']) {
        document.addEventListener(type, event => {
            const field = event.target;
            if (field instanceof Element && field.matches(selector)) {
                review(field, type !== 'input' || field.type === 'number' || field.value === '');
            }
        }, type === 'invalid');
    }
    document.addEventListener('reset', event => {
        setTimeout(() => event.target.querySelectorAll('.wm-control').forEach(field => {
            const note = feedback.get(field);
            if (!note) return;
            field.removeAttribute('aria-invalid');
            const ids = field.getAttribute('aria-describedby')?.split(/\s+/).filter(id => id !== note.id);
            if (ids?.length) field.setAttribute('aria-describedby', ids.join(' '));
            else field.removeAttribute('aria-describedby');
            note.remove();
            feedback.delete(field);
        }), 0);
    });

    // Only add a keyboard stop where the table actually scrolls.
    const tables = document.querySelectorAll('main .table-scroll:not([tabindex])');
    const syncTable = box => {
        if (!box) return;
        if (box.scrollWidth > box.clientWidth + 1 || box.scrollHeight > box.clientHeight + 1) {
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
