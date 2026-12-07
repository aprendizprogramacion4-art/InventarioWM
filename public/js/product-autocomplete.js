(() => {
    'use strict';

    const inputs = document.querySelectorAll('[data-product-autocomplete]');

    inputs.forEach((input) => {
        const form = input.closest('form');
        const hidden = document.querySelector(input.dataset.target);
        const list = document.querySelector(input.dataset.list);
        const hint = document.querySelector(input.dataset.hint);
        const endpoint = input.dataset.endpoint;

        if (!form || !hidden || !list || !endpoint) {
            return;
        }

        let timer = null;
        let controller = null;
        let requestSequence = 0;

        const clearResults = () => {
            list.replaceChildren();
        };

        const updateHint = (message) => {
            if (hint) {
                hint.textContent = message;
            }
        };

        input.addEventListener('input', () => {
            hidden.value = '';
            input.setCustomValidity('');

            if (timer) {
                window.clearTimeout(timer);
            }

            if (controller) {
                controller.abort();
                controller = null;
            }

            const term = input.value.trim();

            if (term.length < 2) {
                clearResults();
                updateHint('Escribe al menos 2 caracteres del nombre o del SKU.');
                return;
            }

            updateHint('Buscando productos…');
            const sequence = ++requestSequence;

            timer = window.setTimeout(async () => {
                controller = new AbortController();

                try {
                    const url = new URL(endpoint, window.location.origin);
                    url.searchParams.set('q', term);

                    const response = await window.fetch(url.toString(), {
                        method: 'GET',
                        credentials: 'same-origin',
                        headers: { Accept: 'application/json' },
                        signal: controller.signal,
                    });

                    if (!response.ok) {
                        throw new Error('No fue posible consultar el catálogo.');
                    }

                    const payload = await response.json();

                    if (sequence !== requestSequence) {
                        return;
                    }

                    clearResults();

                    const products = Array.isArray(payload.data) ? payload.data : [];
                    products.forEach((product) => {
                        const option = document.createElement('option');
                        const sku = product.sku ? product.sku : 'Sin SKU';
                        const availability = product.stock === undefined || product.stock === null ? '' : ` (${product.stock} disponibles)`;
                        option.value = `${product.name} · ${sku}${availability}`;
                        option.dataset.productId = String(product.id);
                        list.append(option);
                    });

                    if (products.length === 0) {
                        updateHint('No se encontraron coincidencias. Prueba con otro nombre o SKU.');
                    } else {
                        updateHint(
                            products.length === 20
                                ? 'Se muestran 20 coincidencias como máximo. Refina la búsqueda para encontrar otros productos.'
                                : `${products.length} producto(s) encontrado(s). Selecciona uno de la lista.`
                        );
                    }
                } catch (error) {
                    if (error.name !== 'AbortError') {
                        updateHint('No se pudo consultar el catálogo. Intenta nuevamente.');
                    }
                }
            }, 250);
        });

        input.addEventListener('change', () => {
            const option = Array.from(list.options).find((item) => item.value === input.value);
            hidden.value = option ? option.dataset.productId : '';

            if (option) {
                input.setCustomValidity('');
                updateHint('Producto seleccionado correctamente.');
            } else if (input.dataset.requireSelection === 'true') {
                updateHint('Selecciona un producto de las sugerencias para continuar.');
            }
        });

        if (input.dataset.requireSelection === 'true') {
            form.addEventListener('submit', (event) => {
                // Optional rows may remain empty, but typed text must resolve to a catalog result.
                if (!hidden.value && input.value.trim() !== '') {
                    event.preventDefault();
                    input.setCustomValidity('Selecciona un producto de las sugerencias de búsqueda.');
                    input.reportValidity();
                    input.focus();
                }
            });
        }
    });
})();
