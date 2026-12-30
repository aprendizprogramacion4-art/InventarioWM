(() => {
    'use strict';

    // Sin JavaScript, ambos formularios siguen accesibles mediante sus anclas.
    const panels = [...document.querySelectorAll('[data-entry-panel]')];
    function showEntry(panel, focus) {
        for (const item of panels) item.hidden = item !== panel;
        if (panel && focus) {
            panel.scrollIntoView({ block: 'start' });
            focus.focus({ preventScroll: true });
        }
    }

    function followFragment() {
        const target = document.getElementById(location.hash.slice(1));
        const panel = target?.closest('[data-entry-panel]');
        showEntry(panel, target === panel ? panel?.querySelector('h2') : target);
    }

    const errorPanel = panels.find(panel => panel.hasAttribute('data-entry-error'));
    if (errorPanel) showEntry(errorPanel);
    else followFragment();
    window.addEventListener('hashchange', followFragment);

    const density = document.querySelector('.catalog-density');
    if (density) {
        const key = 'inventariowm-compact';
        const catalog = density.closest('.inventory-catalog');
        const setCompact = (compact) => {
            catalog.classList.toggle('is-compact', compact);
            density.setAttribute('aria-checked', String(compact));
        };

        try {
            setCompact(localStorage.getItem(key) === 'true');
        } catch {
            // The control still works if the browser blocks storage.
        }
        density.hidden = false;
        density.addEventListener('click', () => {
            const compact = density.getAttribute('aria-checked') !== 'true';
            setCompact(compact);
            try {
                localStorage.setItem(key, String(compact));
            } catch {
                // Keep the current page usable without persistence.
            }
        });
    }

    // Without JavaScript the additional columns and actions stay visible.
    document.querySelectorAll('.catalog-toggle button').forEach((button) => {
        const row = document.getElementById(button.getAttribute('aria-controls'));
        row.hidden = true;
        button.hidden = false;
        button.addEventListener('click', () => {
            row.hidden = !row.hidden;
            button.setAttribute('aria-expanded', String(!row.hidden));
        });
    });

    const product = document.getElementById('movement-product-search');
    if (!product) {
        return;
    }

    const quantity = document.getElementById('movement-quantity');
    const type = document.getElementById('movement-type');
    const preview = document.getElementById('movement-preview');
    const expected = document.getElementById('movement-expected-stock');
    const formatter = new Intl.NumberFormat('es-CO');

    document.querySelectorAll('[data-movement-product]').forEach((button) => {
        button.hidden = false;
        button.addEventListener('click', () => {
            const { movementProduct, label, stock, minimum } = button.dataset;
            product.dispatchEvent(new CustomEvent('product:select', {
                detail: { productId: movementProduct, label, stock, minimum },
            }));
            const panel = product.closest('[data-entry-panel]');
            if (location.hash !== '#' + panel.id) history.pushState(null, '', '#' + panel.id);
            showEntry(panel, type);
        });
    });

    // The balance is an estimate. The server checks current stock when saving.
    function updatePreview() {
        expected.value = product.dataset.stock ?? '';
        quantity.setCustomValidity('');
        const stock = Number(expected.value);
        const minimum = Number(product.dataset.minimum);
        preview.classList.remove('stock-attention');
        const units = quantity.valueAsNumber;
        preview.hidden = !product.dataset.stock || !quantity.validity.valid;
        if (preview.hidden) {
            preview.textContent = '';
            return;
        }

        const balance = type.value === 'entry' ? stock + units : stock - units;
        preview.classList.toggle('out-of-range', balance < 0 || balance > Number(quantity.max));
        if (balance < 0) {
            preview.textContent = 'Stock insuficiente. Unidades disponibles: ' + formatter.format(stock) + '.';
        } else if (balance > Number(quantity.max)) {
            preview.textContent = 'La entrada superaría el límite de ' + formatter.format(quantity.max) + ' unidades.';
        } else {
            const attention = balance === 0 ? 'El producto quedará agotado.'
                : product.dataset.minimum && balance <= minimum ? 'Stock bajo. Mínimo: ' + formatter.format(minimum) + '.' : '';
            preview.classList.toggle('stock-attention', !!attention);
            preview.textContent = 'Saldo actual: ' + formatter.format(stock) + ' · Saldo previsto: ' + formatter.format(balance)
                + (attention ? ' · ' + attention : '');
        }
        if (balance < 0 || balance > Number(quantity.max)) quantity.setCustomValidity(preview.textContent);
    }

    function refreshLimits() {
        updatePreview();
        // Refresh the shared inline error when a different product or type resolves it.
        if (quantity.hasAttribute('aria-invalid')) quantity.dispatchEvent(new Event('input', { bubbles: true }));
    }
    product.addEventListener('input', refreshLimits);
    product.addEventListener('change', refreshLimits);
    type.addEventListener('change', refreshLimits);
    quantity.addEventListener('change', updatePreview);
    quantity.addEventListener('input', updatePreview);
    updatePreview();
})();

(() => {
    const output = document.getElementById('initial-stock-preview');
    if (!output) return;
    const stock = document.getElementById('product-stock');
    const minimum = document.getElementById('product-minimum-stock');
    const refresh = () => {
        output.hidden = !stock.validity.valid || !minimum.validity.valid;
        if (output.hidden) return;
        const count = stock.valueAsNumber;
        const gap = minimum.valueAsNumber - count;
        const state = count === 0 ? 'Agotado' : gap >= 0 ? 'Stock bajo' : 'Disponible';
        output.dataset.level = count === 0 ? 'danger' : gap >= 0 ? 'warning' : 'good';
        output.textContent = 'Estado inicial · ' + state + (gap > 0
            ? (gap === 1 ? ' · Falta ' : ' · Faltan ') + gap.toLocaleString('es-CO') + ' para el mínimo'
            : gap === 0 ? ' · En el mínimo' : ' · Por encima del mínimo');
    };
    stock.form.addEventListener('input', refresh);
    stock.form.addEventListener('change', refresh);
    stock.form.addEventListener('reset', () => setTimeout(refresh, 0));
    window.addEventListener('pageshow', refresh);
    refresh();
})();
