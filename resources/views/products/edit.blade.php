@extends('layouts.app')
@section('title', 'Editar producto | Inventario WM')
@section('content')
<section class="page-heading flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
    <div><p class="eyebrow font-mono tracking-[0.12em]">Catálogo / Modificar artículo</p><h1>Editar producto</h1><p class="muted text-wm-muted">Actualiza los datos del artículo. Para cambiar las unidades disponibles, registra un movimiento.</p></div>
    <a class="button button-outline wm-action" href="{{ route('dashboard', $catalogFilters) }}#productos"><x-wm.icon name="arrow-left" /> Volver al inventario</a>
</section>
<section class="panel form-panel edit-panel rounded-2xl border border-wm-border bg-wm-panel shadow-lg shadow-black/10 max-w-4xl p-5 sm:p-7">
    <div class="panel-heading mb-5 flex items-center gap-3"><div><p class="eyebrow font-mono tracking-[0.12em]">Ficha del producto · <code>{{ $product->sku }}</code></p><h2>{{ $product->name }}</h2></div></div>
    <form method="POST" enctype="multipart/form-data" action="{{ route('products.update', ['product' => $product] + $catalogFilters) }}" class="form-grid edit-form grid grid-cols-1 gap-4 sm:grid-cols-2">
        @csrf @method('PUT')
        <input type="hidden" name="revision" value="{{ old('revision', $revision) }}">
        @if ($errors->has('revision'))
            <x-wm.button :href="route('products.edit', ['product' => $product] + $catalogFilters)" variant="outline">Recargar la versión actual</x-wm.button>
        @endif
        <x-wm.field label="Código del producto (SKU)" for="edit-product-sku" :required="true" hint="Identificador único que permite reconocer este producto." :error="$errors->first('sku')">
            <input class="wm-control" id="edit-product-sku" name="sku" value="{{ old('sku', $product->sku) }}" required maxlength="64" @if ($errors->has('sku')) aria-invalid="true" aria-describedby="edit-product-sku-hint edit-product-sku-error" @else aria-describedby="edit-product-sku-hint" @endif>
        </x-wm.field>
        <x-wm.field label="Nombre del producto" for="edit-product-name" :required="true" hint="Escribe el nombre que reconocerán las personas en el catálogo." :error="$errors->first('name')">
            <input class="wm-control" id="edit-product-name" name="name" value="{{ old('name', $product->name) }}" required maxlength="150" @if ($errors->has('name')) aria-invalid="true" aria-describedby="edit-product-name-hint edit-product-name-error" @else aria-describedby="edit-product-name-hint" @endif>
        </x-wm.field>
        <x-wm.field label="Categoría" for="edit-product-category" :required="true" hint="Clasifica el producto para encontrarlo más fácilmente." :error="$errors->first('category_id')">
            <select class="wm-control" id="edit-product-category" name="category_id" required @if ($errors->has('category_id')) aria-invalid="true" aria-describedby="edit-product-category-hint edit-product-category-error" @else aria-describedby="edit-product-category-hint" @endif>
                <option value="">Selecciona una categoría</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected((string) old('category_id', $product->category_id) === (string) $category->id)>{{ $category->name }}</option>
                @endforeach
            </select>
        </x-wm.field>
        <x-wm.field label="Proveedor (opcional)" for="edit-product-supplier" hint="Selecciona quién suministra este artículo." :error="$errors->first('supplier_id')">
            <select class="wm-control" id="edit-product-supplier" name="supplier_id" @if ($errors->has('supplier_id')) aria-invalid="true" aria-describedby="edit-product-supplier-hint edit-product-supplier-error" @else aria-describedby="edit-product-supplier-hint" @endif>
                <option value="">Sin proveedor asignado</option>
                @foreach ($suppliers as $supplier)
                    <option value="{{ $supplier->id }}" @selected((string) old('supplier_id', $product->supplier_id) === (string) $supplier->id)>{{ $supplier->name }}</option>
                @endforeach
            </select>
        </x-wm.field>
        <x-wm.field label="Nivel mínimo de existencias" for="edit-product-minimum-stock" :required="true" hint="El sistema avisará cuando las unidades disponibles lleguen a esta cantidad." :error="$errors->first('minimum_stock')">
            <input class="wm-control" id="edit-product-minimum-stock" type="number" name="minimum_stock" value="{{ old('minimum_stock', $product->minimum_stock) }}" min="0" required @if ($errors->has('minimum_stock')) aria-invalid="true" aria-describedby="edit-product-minimum-stock-hint edit-product-minimum-stock-error" @else aria-describedby="edit-product-minimum-stock-hint" @endif>
        </x-wm.field>
        <x-wm.field label="Costo unitario (opcional)" for="edit-product-buy-price" hint="Borra el importe si dejas de registrar el costo de este artículo." :error="$errors->first('buy_price')">
            <input class="wm-control" id="edit-product-buy-price" type="number" name="buy_price" value="{{ old('buy_price', $product->buy_price) }}" min="0" step="0.01" @if ($errors->has('buy_price')) aria-invalid="true" aria-describedby="edit-product-buy-price-hint edit-product-buy-price-error" @else aria-describedby="edit-product-buy-price-hint" @endif>
        </x-wm.field>
        <x-wm.field label="Precio de venta (opcional)" for="edit-product-sale-price" hint="Borra el importe si este artículo es de uso interno." :error="$errors->first('sale_price')">
            <input class="wm-control" id="edit-product-sale-price" type="number" name="sale_price" value="{{ old('sale_price', $product->sale_price) }}" min="0" step="0.01" @if ($errors->has('sale_price')) aria-invalid="true" aria-describedby="edit-product-sale-price-hint edit-product-sale-price-error" @else aria-describedby="edit-product-sale-price-hint" @endif>
        </x-wm.field>
        @include('products.organization', ['record' => $product])
        <div class="stock-note rounded-xl border border-wm-border bg-wm-panel-soft p-4"><span>Unidades disponibles actualmente</span><strong>{{ $product->stock }} <small>unidades</small></strong><p>Para cambiar esta cantidad, registra una entrada o salida. Así se conserva el historial de movimientos.</p></div>
        <div class="form-actions flex flex-wrap items-center gap-3 pt-2"><button class="button button-dark wm-action" type="submit">Guardar cambios</button><a class="button quiet wm-action" href="{{ route('dashboard', $catalogFilters) }}#productos">Cancelar</a></div>
    </form>
</section>
@endsection
