import JsBarcode from 'jsbarcode';
import qr from 'qrcode-generator';

const panel = document.querySelector('[data-label-code]');
const value = panel.dataset.labelCode;
const [barcode, matrix] = panel.querySelectorAll('canvas');
const button = panel.querySelector('button');
const copies = panel.querySelector('input');
const status = panel.querySelector('[role="status"]');
let sheet;

function prepare() {
    if (!panel.open || !button.disabled) return;
    try {
        JsBarcode(barcode, value, {format: 'CODE128', width: 4, height: 180, margin: 44, displayValue: false});
        const code = qr(0, 'M');
        code.addData(value);
        code.make();
        const count = code.getModuleCount();
        matrix.width = matrix.height = (count + 8) * 10;
        const ctx = matrix.getContext('2d');
        ctx.fillStyle = '#fff';
        ctx.fillRect(0, 0, matrix.width, matrix.height);
        ctx.fillStyle = '#000';
        for (let r = 0; r < count; r++) {
            for (let c = 0; c < count; c++) {
                if (code.isDark(r, c)) ctx.fillRect((c + 4) * 10, (r + 4) * 10, 10, 10);
            }
        }
        status.textContent = '';
        button.disabled = false;
    } catch {
        status.textContent = 'No se pudieron generar los códigos. Revisa la ficha del producto.';
    }
}

function cleanup() {
    sheet?.remove();
    document.body.classList.remove('wm-print-labels');
}
window.addEventListener('afterprint', cleanup);
panel.addEventListener('toggle', prepare);
prepare();
button.addEventListener('click', () => {
    if (!copies.reportValidity()) return;
    cleanup();
    sheet = document.createElement('section');
    sheet.className = 'wm-print-sheet';
    const template = panel.querySelector('.wm-sticker');
    for (let n = 0; n < copies.valueAsNumber; n++) {
        const sticker = template.cloneNode(true);
        sticker.querySelectorAll('canvas').forEach((target, i) => {
            target.getContext('2d').drawImage(i ? matrix : barcode, 0, 0);
        });
        sheet.append(sticker);
    }
    document.body.append(sheet);
    document.body.classList.add('wm-print-labels');
    window.print();
});
