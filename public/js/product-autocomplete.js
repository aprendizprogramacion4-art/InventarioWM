(() => {
    'use strict';

    document.querySelectorAll('[data-product-autocomplete]').forEach((input) => {
        const form = input.closest('form');
        const hidden = document.querySelector(input.dataset.target);
        const source = document.querySelector(input.dataset.list);
        const hint = document.querySelector(input.dataset.hint);
        const endpoint = input.dataset.endpoint;

        if (!form || !hidden || !source || !endpoint) {
            return;
        }

        const list = document.createElement('ul');
        list.id = source.id;
        list.className = 'product-options';
        list.setAttribute('role', 'listbox');
        list.setAttribute('aria-label', 'Productos encontrados');
        list.hidden = true;
        source.replaceWith(list);

        input.removeAttribute('list');
        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('aria-controls', list.id);
        input.setAttribute('aria-expanded', 'false');
        hint?.setAttribute('role', 'status');

        let timer;
        let controller;
        let activeIndex = -1;

        function highlight(index) {
            const previous = list.children[activeIndex];
            previous?.setAttribute('aria-selected', 'false');
            activeIndex = index;
            const option = list.children[index];

            if (option) {
                option.setAttribute('aria-selected', 'true');
                input.setAttribute('aria-activedescendant', option.id);
                option.scrollIntoView({ block: 'nearest' });
            } else {
                input.removeAttribute('aria-activedescendant');
            }
        }

        function setOpen(open) {
            list.hidden = !open;
            input.setAttribute('aria-expanded', String(open));
            if (!open) {
                highlight(-1);
            }
        }

        function updateHint(message) {
            if (hint) {
                hint.textContent = message;
            }
        }

        function choose({ productId, stock, minimum, label }) {
            clearTimeout(timer);
            controller?.abort();
            input.value = label;
            hidden.value = productId;
            input.dataset.stock = stock ?? '';
            input.dataset.minimum = minimum ?? '';
            input.setCustomValidity('');
            setOpen(false);
            updateHint('Producto seleccionado.');
            input.dispatchEvent(new Event('change', { bubbles: true }));
        }

        function chooseOption(option) {
            choose({ ...option.dataset, label: option.textContent });
            input.focus();
        }

        input.addEventListener('product:select', (event) => choose(event.detail));

        input.addEventListener('input', () => {
            hidden.value = '';
            input.dataset.stock = '';
            input.dataset.minimum = '';
            input.setCustomValidity('');
            clearTimeout(timer);
            controller?.abort();
            setOpen(false);
            list.replaceChildren();

            const term = input.value.trim();
            if (term.length < 2) {
                updateHint('Escribe al menos dos caracteres del nombre o código.');
                return;
            }

            const request = new AbortController();
            controller = request;

            timer = window.setTimeout(async () => {
                try {
                    const url = new URL(endpoint, window.location.origin);
                    url.searchParams.set('q', term);

                    const response = await fetch(url, {
                        credentials: 'same-origin',
                        headers: { Accept: 'application/json' },
                        signal: request.signal,
                    });

                    if (!response.ok) {
                        throw new Error('No fue posible consultar el catálogo.');
                    }

                    const { data } = await response.json();
                    if (request.signal.aborted) {
                        return;
                    }

                    data.forEach((product, index) => {
                        const option = document.createElement('li');
                        option.id = list.id + '-' + index;
                        option.dataset.productId = String(product.id);
                        option.dataset.stock = product.stock ?? '';
                        option.dataset.minimum = product.minimum_stock ?? '';
                        option.setAttribute('role', 'option');
                        option.setAttribute('aria-selected', 'false');

                        const sku = product.sku || 'Sin código';
                        const availability = product.stock == null ? '' : ' · ' + (product.available ?? product.stock) + ' disponibles';
                        option.textContent = product.name + ' · ' + sku + availability;
                        list.append(option);
                    });

                    if (data.length === 0) {
                        updateHint('No hay coincidencias. Prueba con otro nombre o código.');
                        return;
                    }

                    setOpen(document.activeElement === input);
                    updateHint(data.length + (data.length === 1 ? ' producto encontrado.' : ' productos encontrados.') + ' Elige una opción.');
                } catch (error) {
                    if (!request.signal.aborted) {
                        updateHint('No se pudo consultar el catálogo. Intenta nuevamente.');
                    }
                }
            }, 250);
        });

        input.addEventListener('keydown', (event) => {
            const count = list.children.length;
            if (event.key === 'Escape' && !list.hidden) {
                event.preventDefault();
                setOpen(false);
            } else if (count && !hidden.value && ['ArrowDown', 'ArrowUp'].includes(event.key)) {
                event.preventDefault();
                setOpen(true);
                const next = event.key === 'ArrowDown'
                    ? Math.min(activeIndex + 1, count - 1)
                    : (activeIndex < 0 ? count - 1 : Math.max(activeIndex - 1, 0));
                highlight(next);
            } else if (event.key === 'Enter' && !list.hidden && activeIndex >= 0) {
                event.preventDefault();
                chooseOption(list.children[activeIndex]);
            }
        });

        input.addEventListener('blur', () => setOpen(false));
        input.addEventListener('focus', () => {
            if (!hidden.value && list.children.length) {
                setOpen(true);
            }
        });

        // Keep focus on the combobox until a pointer selection is handled.
        list.addEventListener('pointerdown', (event) => {
            if (event.target.closest('[role="option"]')) {
                event.preventDefault();
            }
        });
        list.addEventListener('click', (event) => {
            const option = event.target.closest('[role="option"]');
            if (option) {
                chooseOption(option);
            }
        });

        if (input.dataset.requireSelection === 'true') {
            form.addEventListener('submit', (event) => {
                if (event.defaultPrevented || hidden.value || input.value.trim() === '') {
                    return;
                }

                event.preventDefault();
                input.setCustomValidity('Elige un producto de la lista de resultados.');
                input.reportValidity();
                input.focus();
            });
        }
    });
})();
