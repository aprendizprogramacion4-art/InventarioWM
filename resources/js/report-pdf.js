import { PDFDocument, StandardFonts, rgb } from 'pdf-lib';

const button = document.querySelector('[data-pdf]');
const status = document.querySelector('.wm-pdf-message');
const brand = document.querySelector('.wm-letterhead');
const num = value => Number(value).toLocaleString('es-CO', {maximumFractionDigits: 2});
const money = value => '$ ' + num(value);
const ink = rgb(.11, .13, .15);
const orange = rgb(1, .53, .19);
const gray = rgb(.29, .34, .39);
const white = rgb(1, 1, 1);

async function create(d) {
    const pdf = await PDFDocument.create();
    const page = pdf.addPage([595, 842]);
    const regular = await pdf.embedFont(StandardFonts.Helvetica);
    const bold = await pdf.embedFont(StandardFonts.HelveticaBold);
    const supported = new Set(regular.getCharacterSet());
    const rect = (x,y,w,h,color) => page.drawRectangle({x, y, width:w, height:h, color});
    function text(value,x,y,size=11,font=regular,color=ink,maxWidth=510,right=false) {
        let s = Array.from(String(value).normalize('NFC'), ch => supported.has(ch.codePointAt(0)) ? ch : '?').join('');
        if (font.widthOfTextAtSize(s,size) > maxWidth) {
            while (s.length && font.widthOfTextAtSize(s + '...',size) > maxWidth) s = s.slice(0,-1);
            s += '...';
        }
        page.drawText(s, {x: right ? x - font.widthOfTextAtSize(s,size) : x, y, size, font, color});
    }
    const company = brand.querySelector('strong').textContent.trim();
    pdf.setTitle('Informe de inventario · ' + company);
    rect(0,715,595,127,ink);
    rect(0,710,595,5,orange);
    text('INVENTARIO WM    /    INFORME EJECUTIVO',40,809,10,bold,orange);
    text(company,40,775,21,bold,white,414);
    brand.querySelectorAll('span').forEach((line, i) => text(line.textContent.trim(),40,753-i*16,10,regular,white,410));
    const logo = brand.querySelector('img');
    if (logo) {
        try {
            await logo.decode();
            const canvas = document.createElement('canvas');
            canvas.width = logo.naturalWidth;
            canvas.height = logo.naturalHeight;
            canvas.getContext('2d').drawImage(logo,0,0);
            const image = await pdf.embedPng(canvas.toDataURL());
            const size = image.scaleToFit(68,68);
            rect(475,738,80,80,white);
            page.drawImage(image, {x:515-size.width/2, y:778-size.height/2, ...size});
        } catch { status.textContent = 'El logo no se pudo incluir en el PDF.'; }
    }
    text('Movimientos del inventario',40,667,22,bold);
    text(d.from + '   /   ' + d.to + '                                      Moneda · COP',40,644,12,regular,gray);
    function section(title,y,rows) {
        rect(40,y,515,28,ink);
        text(title,52,y+9,11,bold,white);
        rows.forEach(([label,n],i) => {
            const top = y-25*(i+1);
            if (i%2 === 0) rect(40,top,515,25,rgb(.94,.95,.96));
            text(label,52,top+8,10,regular,gray,290);
            text(n,543,top+8,11,bold,ink,205,true);
        });
    }
    section('01   /   Operación durante el período',590,[
        ['Unidades de entrada', num(d.entries)], ['Unidades de salida', num(d.exits)],
        ['Cambio neto', num(d.entries-d.exits)], ['Unidades recibidas en compras', num(d.received)],
        ['Valor de las recepciones', money(d.paid)]
    ]);
    section('02   /   Existencias al emitir el informe',412,[
        ['Productos en catálogo',num(d.products)], ['Unidades disponibles',num(d.units)],
        ['Inventario al costo',money(d.cost)], ['Venta potencial',money(d.sales)],
        ['Margen bruto potencial',money(d.sales-d.cost)]
    ]);
    section('03   /   Reposición al mínimo actual',234,[
        ['Productos en el mínimo o por debajo',num(d.low)], ['Unidades faltantes',num(d.needed)],
        ['Inversión estimada',money(d.investment)]
    ]);
    text('El margen supone vender las existencias a precios actuales. Excluye gastos e impuestos.',40,125,10,regular,gray);
    text('Las salidas incluyen movimientos distintos de las ventas.',40,109,10,regular,gray);
    rect(40,71,515,2,orange);
    text('Emitido el ' + d.date,40,48,10,regular,gray);
    text('1 / 1',530,48,10,bold);
    return pdf.save();
}

button.hidden = false;
button.addEventListener('click', async () => {
    button.disabled = true;
    status.textContent = '';
    try {
        const data = JSON.parse(button.dataset.pdf);
        const bytes = await create(data);
        const link = document.createElement('a');
        link.href = URL.createObjectURL(new Blob([bytes], {type:'application/pdf'}));
        link.download = 'Inventario-WM-' + data.from + '-' + data.to + '.pdf';
        link.click();
        setTimeout(() => URL.revokeObjectURL(link.href), 60000);
    } catch {
        status.textContent = 'No se pudo generar el PDF. Usa Imprimir / Guardar PDF.';
    } finally {
        button.disabled = false;
    }
});
