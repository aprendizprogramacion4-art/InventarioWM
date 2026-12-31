(() => {
    const trigger = document.querySelector('.profile-trigger');
    const summary = document.querySelector('.profile-summary');
    const editor = document.getElementById('profile-editor');
    if (!trigger || !summary || !editor?.showModal) return;

    const form = editor.querySelector('form');
    const name = form.elements.display_name;
    const file = form.querySelector('input[type="file"]');
    const choose = form.querySelector('[data-choose-photo]');
    const remove = form.querySelector('[data-remove-photo]');
    const submit = form.querySelector('[type="submit"]');
    const error = form.querySelector('[role="alert"]');
    const headerName = summary.querySelector('.profile-name');
    const headerPhoto = summary.querySelector('img');
    let photo;
    let preview;
    let saving = false;

    function renderAvatar(container, source, initials) {
        const image = container.querySelector('img');
        const letters = container.querySelector('.profile-avatar > span');
        if (source) image.src = source;
        else image.removeAttribute('src');
        image.hidden = !source;
        letters.textContent = initials;
        letters.hidden = !!source;
    }

    function refreshPreview() {
        const value = name.value.trim() || name.placeholder;
        const initials = value.split(/[\s_.-]+/u).filter(Boolean).slice(0, 2)
            .map(part => Array.from(part)[0]).join('').toUpperCase();
        renderAvatar(editor, preview, initials || value[0]);
        remove.hidden = !preview;
        choose.textContent = preview ? 'Cambiar foto' : 'Elegir foto';
    }

    function setPhoto(source = null) {
        if (photo) URL.revokeObjectURL(preview);
        photo = source instanceof Blob ? source : null;
        preview = photo ? URL.createObjectURL(photo) : source;
        file.value = '';
        error.hidden = true;
        refreshPreview();
    }

    function showError(message) {
        error.textContent = message;
        error.hidden = false;
    }

    trigger.disabled = false;
    trigger.addEventListener('click', () => {
        form.elements.reading.value = document.querySelector('main').dataset.reading || 'standard';
        form.elements.area.value = form.elements.area.defaultValue;
        for (const box of form.querySelectorAll('[name="hidden_columns[]"]')) box.checked = box.defaultChecked;
        if (form.elements.expiry_days) form.elements.expiry_days.value = form.elements.expiry_days.defaultValue;
        if (form.elements.indicators) form.elements.indicators.value = document.querySelector('main').dataset.indicators || 'all';
        if (form.elements.days) form.elements.days.value = form.elements.days.dataset.saved || form.elements.days.querySelector('[selected]').value;
        name.value = headerName.textContent;
        setPhoto(headerPhoto.getAttribute('src'));
        summary.closest('details').open = false;
        editor.showModal();
    });

    editor.querySelectorAll('.wm-close, [data-cancel-profile]').forEach(button => {
        button.addEventListener('click', () => editor.close());
    });
    editor.addEventListener('cancel', event => {
        if (saving) event.preventDefault();
    });
    editor.addEventListener('close', () => { setPhoto(); summary.focus(); });
    name.addEventListener('input', refreshPreview);
    remove.addEventListener('click', () => setPhoto());
    choose.addEventListener('click', () => file.click());

    // Center the crop and send only the thumbnail, without the original file or its metadata.
    async function thumbnail(selected) {
        const image = new Image();
        image.src = URL.createObjectURL(selected);
        try {
            await image.decode();
            const side = Math.min(image.naturalWidth, image.naturalHeight);
            const canvas = document.createElement('canvas');
            canvas.width = canvas.height = 256;
            const context = canvas.getContext('2d');
            context.fillStyle = '#e4ecf4';
            context.fillRect(0, 0, 256, 256);
            context.drawImage(image, (image.naturalWidth - side) / 2, (image.naturalHeight - side) / 2,
                side, side, 0, 0, 256, 256);
            return await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', 0.9));
        } finally {
            URL.revokeObjectURL(image.src);
        }
    }

    file.addEventListener('change', async () => {
        const selected = file.files[0];
        if (!selected) return;
        if (!['image/jpeg', 'image/png', 'image/webp'].includes(selected.type) || selected.size > 10 * 1024 * 1024) {
            file.value = '';
            showError('Elige una imagen JPG, PNG o WebP de hasta 10 MB.');
            return;
        }

        submit.disabled = choose.disabled = remove.disabled = true;
        try {
            const blob = await thumbnail(selected);
            if (selected !== file.files[0]) return;
            if (!blob) throw new Error();
            setPhoto(blob);
        } catch {
            showError('No se pudo leer la foto. Prueba con otra imagen.');
        } finally {
            submit.disabled = choose.disabled = remove.disabled = false;
        }
    });

    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (saving || submit.disabled) return;
        const data = new FormData(form);
        if (photo) data.set('photo', photo, 'perfil.jpg');
        else if (!preview && !headerPhoto.hidden) data.set('remove_photo', '1');

        saving = true;
        error.hidden = true;
        form.inert = true;
        submit.textContent = 'Guardando…';
        try {
            const response = await fetch(form.action, {
                method: 'POST', body: data, headers: { Accept: 'application/json' },
            });
            if (response.redirected || response.status === 419) {
                showError('Tu sesión venció. Vuelve a iniciar sesión.');
                return;
            }
            if (response.status === 429) {
                showError('Espera un minuto antes de volver a guardar.');
                return;
            }
            const result = await response.json();
            if (!response.ok) {
                showError(Object.values(result.errors ?? {}).flat()[0] || 'No se pudo guardar el perfil.');
                return;
            }
            document.querySelector('main').dataset.reading = result.reading;
            headerName.textContent = result.name;
            form.elements.area.defaultValue = result.area;
            summary.querySelector('[data-profile-area]').textContent = result.area ? ' · ' + result.area : '';
            document.querySelector('main').dataset.indicators = result.indicators;
            if (form.elements.days) form.elements.days.dataset.saved = result.days;
            renderAvatar(summary, result.photo ? 'data:image/jpeg;base64,' + result.photo : null, result.initials);
            if (form.elements.expiry_days) form.elements.expiry_days.defaultValue = result.expiry_days;
            for (const box of form.querySelectorAll('[name="hidden_columns[]"]')) {
                box.defaultChecked = result.hidden_columns.includes(box.value);
            }
            const table = document.querySelector('.catalog-table');
            if (table) table.dataset.hide = result.hidden_columns.join(' ');
            editor.close();
        } catch {
            showError('No se pudo guardar el perfil. Verifica la conexión y vuelve a intentarlo.');
        } finally {
            saving = false;
            form.inert = false;
            submit.textContent = 'Guardar cambios';
        }
    });
})();
