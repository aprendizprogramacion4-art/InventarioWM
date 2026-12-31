import { PDFDocument, StandardFonts, rgb } from 'pdf-lib';
import JsBarcode from 'jsbarcode';
import qr from 'qrcode-generator';

const status = document.querySelector('#wm-result');
const ink = rgb(.06,.18,.35);
const accent = rgb(.08,.32,.76);
async function documentFor(name, draw) {
    status.textContent = 'Preparando PDF…';
    try {
        const pdf = await PDFDocument.create();
        const font = await pdf.embedFont(StandardFonts.Helvetica);
        function write(page, text, x, y, width, size = 11, color = ink) {
            const clean = text.replace(/\s+/g,' ').trim().replace(/[^\x20-\x7e\u00a0-\u00ff·]/g,'?');
            let line = '';
            for (const c of clean) {
                if (font.widthOfTextAtSize(line+c,size) > width) {
                    page.drawText(line,{x,y,size,font,color});
                    y -= size+3;
                    line = '';
                }
                line += c;
            }
            page.drawText(line,{x,y,size,font,color});
            return y-size-9;
        }
        await draw(pdf,write);
        const link = document.createElement('a');
        link.href = URL.createObjectURL(new Blob([await pdf.save()], {type:'application/pdf'}));
        link.download = name+'.pdf';
        link.click();
        setTimeout(() => URL.revokeObjectURL(link.href),60000);
        status.textContent = 'PDF generado. Revisa tus descargas.';
    } catch {
        status.textContent = 'No se pudo crear el documento. Revisa los datos e intenta de nuevo.';
    }
}

const batch = document.querySelector('#wm-label-batch');
if (batch) {
    const boxes = [...document.querySelectorAll('[data-sticker]')];
    document.querySelector('#wm-all').onchange = e => boxes.forEach(box => box.checked = e.target.checked);
    batch.onclick = () => {
        const input = document.querySelector('#wm-copies');
        if (!input.reportValidity()) return;
        const copies = input.valueAsNumber;
        const items = boxes.filter(box => box.checked);
        if (!items.length) {
            status.textContent = 'Selecciona al menos un producto.';
            return;
        }
        documentFor('Etiquetas-WM', async (pdf,write) => {
            let n = 0, page;
            for (const {dataset: item} of items) {
                const value = /^[A-Z0-9_-]{1,20}$/.test(item.sku) ? item.sku : 'WM:'+item.sticker;
                const bar = document.createElement('canvas');
                JsBarcode(bar,value,{format:'CODE128',width:4,height:190,margin:42,displayValue:false});
                const barcode = await pdf.embedPng(bar.toDataURL());
                const code = qr(0,'M');
                code.addData(value);
                code.make();
                const count = code.getModuleCount();
                const canvas = document.createElement('canvas');
                canvas.width = canvas.height = (count+8)*10;
                const ctx = canvas.getContext('2d');
                for (let r=0;r<count;r++) for (let c=0;c<count;c++) {
                    if (code.isDark(r,c)) ctx.fillRect((c+4)*10,(r+4)*10,10,10);
                }
                const matrix = await pdf.embedPng(canvas.toDataURL());
                for (let i=0;i<copies;i++,n++) {
                    if (n%10 === 0) page = pdf.addPage([595,842]);
                    const x = 24+(n%2)*277, y = 816-Math.floor(n%10/2)*158;
                    page.drawRectangle({x,y:y-151,width:270,height:151,borderWidth:.5,borderColor:rgb(.7,.76,.84)});
                    write(page,item.name.slice(0,62),x+9,y-17,250,10,accent);
                    write(page,item.sku.slice(0,40),x+9,y-46,250,9);
                    page.drawImage(barcode,{x:x+4,y:y-114,width:192,height:57});
                    page.drawImage(matrix,{x:x+196,y:y-116,width:68,height:68});
                    write(page,item.location.slice(0,88),x+9,y-127,250,7);
                }
            }
        });
    };
}

const receipt = document.querySelector('#wm-receipt');
if (receipt) {
    const pad = receipt.querySelector('canvas');
    const ctx = pad.getContext('2d');
    let pointer = null, distance = 0, last;
    function point(e) {
        const bounds = pad.getBoundingClientRect();
        return [(e.clientX-bounds.left)*pad.width/bounds.width,(e.clientY-bounds.top)*pad.height/bounds.height];
    }
    pad.onpointerdown = e => {
        if (pointer !== null) return;
        pointer = e.pointerId;
        pad.setPointerCapture(pointer);
        last = point(e);
    };
    pad.onpointermove = e => {
        if (e.pointerId !== pointer) return;
        const next = point(e);
        ctx.beginPath();
        ctx.lineWidth = 4;
        ctx.lineCap = 'round';
        ctx.moveTo(...last);
        ctx.lineTo(...next);
        ctx.stroke();
        distance += Math.hypot(next[0]-last[0],next[1]-last[1]);
        last = next;
    };
    pad.onlostpointercapture = () => pointer = null;
    document.querySelector('#wm-clear').onclick = () => {
        ctx.clearRect(0,0,pad.width,pad.height);
        distance = 0;
    };
    document.querySelector('#wm-save').onclick = () => {
        const recipient = document.querySelector('#wm-recipient').value.trim();
        if (!recipient || distance < 20) {
            status.textContent = 'Completa el nombre y la firma de recibido.';
            return;
        }
        const signature = pad.toDataURL();
        documentFor('Entrega-WM-'+receipt.dataset.event, async (pdf,write) => {
            const page = pdf.addPage([595,842]);
            write(page,'INVENTARIO WM   /   BODEGA',44,780,500,12,accent);
            let y = write(page,receipt.querySelector('h1').textContent,44,730,500,22)-20;
            for (const line of receipt.querySelectorAll('[data-line]')) y = write(page,line.textContent,44,y,500,12)-8;
            y = write(page,'Recibido por · '+recipient,44,y-20,500,13);
            page.drawImage(await pdf.embedPng(signature),{x:44,y:y-117,width:336,height:105});
            page.drawLine({start:{x:44,y:y-120},end:{x:380,y:y-120},color:ink});
            write(page,'Firma de recibido',44,y-140,500);
        });
    };
}
