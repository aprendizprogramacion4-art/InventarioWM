(() => {
    const form = document.querySelector('[data-purchase-draft]');
    if (!form) return;

    const lines = [...form.querySelectorAll('[data-purchase-line]')].map(row => {
        const [quantity, cost] = row.querySelectorAll('input[type="number"]');
        return {
            quantity, cost,
            product: row.querySelector('input[type="search"]'),
            id: row.querySelector('input[type="hidden"]:not([data-expected])'),
            output: row.querySelector('output'),
        };
    });
    const total = form.querySelector('.wm-purchase-total');
    const format = new Intl.NumberFormat('es-CO');
    // The largest possible order exceeds Number.MAX_SAFE_INTEGER in cents.
    const money = cents => '$ ' + format.format(cents / 100n) + ',' + String(cents % 100n).padStart(2, '0') + ' COP';

    function calculate() {
        let amount = 0n, units = 0, count = 0, incomplete = false;
        const seen = new Set();
        for (const [index, { quantity, cost, product, id, output }] of lines.entries()) {
            const used = !!(id.value || product.value.trim() || quantity.value || cost.value);
            quantity.required = cost.required = index === 0 || used;
            product.required = index === 0 || used;
            const duplicate = id.value && seen.has(id.value);
            product.setCustomValidity(duplicate ? 'Este producto ya está en la orden. Suma las cantidades en una sola línea.' : '');
            if (id.value) seen.add(id.value);
            output.hidden = !used;
            if (!used) continue;
            if (duplicate || !id.value || !quantity.validity.valid || !cost.validity.valid) {
                output.textContent = duplicate ? 'Producto repetido' : 'Completa el producto, la cantidad y el costo.';
                incomplete = true;
                continue;
            }
            const price = BigInt(Math.round(cost.valueAsNumber * 100));
            const cents = price * BigInt(quantity.valueAsNumber);
            amount += cents;
            units += quantity.valueAsNumber;
            count++;
            output.textContent = format.format(quantity.valueAsNumber) + ' × ' + money(price) + ' = ' + money(cents);
        }
        total.hidden = false;
        total.textContent = incomplete ? 'Revisa las líneas incompletas o repetidas para calcular el total.'
            : count + (count === 1 ? ' producto' : ' productos') + ' · ' + format.format(units) + ' uds. · Total ' + money(amount);
    }

    form.addEventListener('input', calculate);
    form.addEventListener('change', calculate);
    window.addEventListener('pageshow', calculate);
    calculate();
})();
