@extends('layouts.app')
@section('title', 'Editar producto | Inventario WM')
@section('content')
<section class="page-heading flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
    <div><p class="eyebrow font-mono tracking-[0.12em]">Catálogo / Modificar artículo</p><h1>Editar producto</h1><p class="muted text-wm-muted">Actualiza la ficha comercial sin alterar el historial de existencias.</p></div>
    <a class="button button-outline wm-action" href="{{ route('dashboard') }}"><span aria-hidden="true">←</span> Volver al inventario</a>
</section>
<section class="panel form-panel edit-panel rounded-2xl border border-wm-border bg-wm-panel shadow-lg shadow-black/10 max-w-4xl p-5 sm:p-7">
    <div class="panel-heading mb-5 flex items-center gap-3"><div class="panel-heading-icon">✎</div><div><p class="eyebrow font-mono tracking-[0.12em]">Ficha del producto · <code>{{ $product->sku }}</code></p><h2>{{ $product->name }}</h2></div></div>
    <form method="POST" action="{{ route('products.update', $product) }}" class="form-grid edit-form grid grid-cols-1 gap-4 sm:grid-cols-2">
        @csrf @method('PUT')
        <label>Código SKU<input class="wm-control" name="sku" value="{{ old('sku', $product->sku) }}" required maxlength="64" pattern="[A-Za-z0-9_-]+" placeholder="Ej. WM-CAFE-500"></label>
        <label>Nombre del producto<input class="wm-control" name="name" value="{{ old('name', $product->name) }}" required maxlength="150"></label>
        <label>Categoría<select class="wm-control" name="category_id" required><option value="">Selecciona una categoría</option>@foreach ($categories as $category)<option value="{{ $category->id }}" @selected((string) old('category_id', $product->category_id) === (string) $category->id)>{{ $category->name }}</option>@endforeach</select></label>
        <label>Proveedor <span class="muted text-wm-muted">(opcional)</span><select class="wm-control" name="supplier_id"><option value="">Sin proveedor asignado</option>@foreach ($suppliers as $supplier)<option value="{{ $supplier->id }}" @selected((string) old('supplier_id', $product->supplier_id) === (string) $supplier->id)>{{ $supplier->name }}</option>@endforeach</select></label>
        <label>Stock mínimo<input class="wm-control" type="number" name="minimum_stock" value="{{ old('minimum_stock', $product->minimum_stock) }}" min="0" required></label>
        <label>Precio de compra<input class="wm-control" type="number" name="buy_price" value="{{ old('buy_price', $product->buy_price) }}" min="0" step="0.01" required></label>
        <label>Precio de venta<input class="wm-control" type="number" name="sale_price" value="{{ old('sale_price', $product->sale_price) }}" min="0" step="0.01" required></label>
        <div class="stock-note rounded-xl border border-wm-border bg-wm-panel-soft p-4"><span>Existencia actual</span><strong>{{ $product->stock }} <small>unidades</small></strong><p>Para ajustar el stock, utiliza el formulario de movimientos y conserva el historial.</p></div>
        <div class="form-actions flex flex-wrap items-center gap-3 pt-2"><button class="button button-dark wm-action" type="submit">Guardar cambios <span aria-hidden="true">↗</span></button><a class="button quiet wm-action" href="{{ route('dashboard') }}">Cancelar</a></div>
    </form>
</section>
@endsection
