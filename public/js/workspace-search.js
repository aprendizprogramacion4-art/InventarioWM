(() => {
    const dialog = document.getElementById('wm-find');
    if (!dialog?.showModal) return;
    const button = document.querySelector('.wm-find-button');
    const input = dialog.querySelector('input');
    const modules = dialog.querySelector('[data-modules]');
    const products = dialog.querySelector('[data-products]');
    const status = dialog.querySelector('[role="status"]');
    const fold = text => text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    let timer, request;

    function link(parent, url, label) {
        const a = document.createElement('a');
        a.className = 'button button-outline';
        a.href = url;
        a.textContent = label;
        parent.append(a);
    }
    function stop() {
        clearTimeout(timer);
        request?.abort();
    }
    function update() {
        stop();
        const term = input.value.trim();
        modules.replaceChildren();
        products.replaceChildren();
        for (const item of document.querySelectorAll('#workspace-navigation a.workspace-nav-link')) {
            const label = item.getAttribute('title') || item.textContent.trim();
            if (fold(label).includes(fold(term))) link(modules, item.href, label);
        }
        status.textContent = 'Escribe al menos dos caracteres para buscar productos.';
        if (term.length < 2) return;
        status.textContent = 'Buscando productos…';
        request = new AbortController();
        const { signal } = request;
        timer = setTimeout(async () => {
            try {
                const url = new URL(dialog.dataset.lookup);
                url.searchParams.set('q', term);
                const result = await fetch(url, { signal, headers: { Accept: 'application/json' } });
                if (!result.ok) throw new Error();
                const { data } = await result.json();
                if (signal.aborted) return;
                status.textContent = data.length ? 'Productos · hasta 20 coincidencias' : 'Sin productos coincidentes.';
                for (const item of data) {
                    link(products, dialog.dataset.product.replace(/0$/, String(item.id)), item.name + ' · ' + item.sku + ' · ' + item.stock + ' uds.');
                }
            } catch {
                if (!signal.aborted) status.textContent = 'No se pudo consultar el catálogo. Vuelve a intentarlo.';
            }
        }, 280);
    }
    function open() {
        if (document.querySelector('dialog[open]')) return;
        input.value = '';
        update();
        dialog.showModal();
        input.focus();
    }
    button.hidden = false;
    button.addEventListener('click', open);
    dialog.querySelector('.wm-close').addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', stop);
    input.addEventListener('input', update);
    input.addEventListener('keydown', event => {
        if (event.key === 'Enter' && !event.isComposing) {
            event.preventDefault();
            dialog.querySelector('a')?.click();
        }
    });
    document.addEventListener('keydown', event => {
        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
            event.preventDefault();
            open();
        }
    });
})();
