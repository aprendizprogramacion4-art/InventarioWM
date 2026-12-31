(() => {
    const video = document.querySelector('#wm-video');
    const start = document.querySelector('#wm-start');
    const stop = document.querySelector('#wm-stop');
    const info = document.querySelector('#wm-message');
    const field = document.querySelector('#wm-manual');
    let generation = 0;
    function close() {
        generation++;
        video.srcObject?.getTracks().forEach(track => track.stop());
        video.srcObject = null;
        video.hidden = stop.disabled = true;
        start.disabled = false;
        info.textContent = 'Cámara apagada.';
    }
    stop.onclick = close;
    window.addEventListener('pagehide', close);
    document.addEventListener('visibilitychange', () => { if (document.hidden) close(); });
    start.onclick = async () => {
        const id = ++generation;
        start.disabled = true;
        stop.disabled = false;
        try {
            const formats = (await BarcodeDetector.getSupportedFormats()).filter(f => ['qr_code','code_128','ean_13','ean_8','upc_a'].includes(f));
            if (!formats.length) throw Error();
            const reader = new BarcodeDetector({ formats });
            if (id !== generation) return;
            const stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: {ideal:'environment'} }, audio:false });
            if (id !== generation) return stream.getTracks().forEach(t => t.stop());
            video.srcObject = stream;
            video.hidden = false;
            await video.play();
            while (id === generation) {
                info.textContent = 'Buscando código…';
                const codes = await reader.detect(video);
                if (id !== generation) return;
                const match = codes.find(c => /^(WM:[0-9]+|[a-z0-9_-]{1,100})$/i.test(c.rawValue));
                if (match) {
                    close();
                    field.value = match.rawValue;
                    field.form.requestSubmit();
                    return;
                }
                await new Promise(resolve => setTimeout(resolve, 220));
            }
        } catch {
            if (id !== generation) return;
            close();
            info.textContent = 'No se pudo escanear. Revisa HTTPS, los permisos y la compatibilidad del navegador o escribe el SKU.';
            field.focus();
        }
    };
})();
