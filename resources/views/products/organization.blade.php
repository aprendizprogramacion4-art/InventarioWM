<details class="wm-extra" @if ($errors->hasAny(['aisle','rack','level'])) open @endif>
    <summary>Ubicación, presentación y foto</summary>
    <label for="product-location">Ubicación física</label>
    <input id="product-location" class="wm-control" name="location" value="{{ old('location', $record?->location) }}" maxlength="100" placeholder="Ej. Pasillo 2 · Estante B">
    <p>Completa los tres campos para reemplazar el texto de ubicación al guardar.</p>
    @foreach (['aisle' => 'Pasillo', 'rack' => 'Estantería', 'level' => 'Nivel'] as $key => $caption)
        <label>{{ $caption }}<input class="wm-control" name="{{ $key }}" value="{{ old($key) }}" maxlength="16" pattern="[A-Za-z0-9_\-]+"></label>
        @error($key)
            <small role="alert">{{ $message }}</small>
        @enderror
    @endforeach
    <label for="unit-label">Presentación por unidad de inventario</label>
    <select class="wm-control" id="unit-label" name="unit_label">
        <option value="">Sin especificar</option>
        @foreach (['Unidad', 'Caja', 'Paquete', 'Par', 'Metro', 'Kilo', 'Litro'] as $unit)
            <option @selected(old('unit_label', $record?->unit_label) === $unit)>{{ $unit }}</option>
        @endforeach
    </select>
    <small>Se cuentan unidades enteras. Cambiar la presentación no convierte las existencias.</small>
    <label for="product-photo">Foto del producto</label>
    <input type="file" id="product-photo" name="photo" accept="image/png,image/jpeg,image/webp" aria-describedby="photo-limit">
    <small id="photo-limit">JPG, PNG o WebP de hasta 512 KB y 1600 × 1600 píxeles.</small>
    @if ($hasPhoto ?? false)
        <label><input type="checkbox" name="remove_photo" value="1"> Quitar foto actual</label>
    @endif
</details>
