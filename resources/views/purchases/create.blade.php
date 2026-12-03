@extends('layouts.app')
@section('title', 'Nueva compra | Inventario WM')
@section('content')
<section class="page-heading"><div><p class="eyebrow">Abastecimiento / Nueva orden</p><h1>Registrar compra</h1><p class="muted">Define el proveedor y los productos solicitados. Las existencias no cambian hasta registrar la recepción.</p></div><a class="button button-outline" href="{{ route('purchases.index') }}">Volver a compras</a></section>
<section class="panel panel-form">
    <form method="POST" action="{{ route('purchases.store') }}" class="form-stack">
        @csrf
        <div class="form-grid">
            <label>Proveedor<select name="supplier_id" required><option value="">Selecciona un proveedor</option>@foreach ($suppliers as $supplier)<option value="{{ $supplier->id }}" @selected(old('supplier_id') == $supplier->id)>{{ $supplier->name }}</option>@endforeach</select></label>
            <label>Referencia / factura (opcional)<input name="reference" maxlength="80" value="{{ old('reference') }}" placeholder="Ej. OC-2026-015"></label>
        </div>
        <div class="section-heading"><div><p class="eyebrow">Detalle del pedido</p><h2>Productos y cantidades</h2></div></div>
        <p class="muted">Agrega hasta cinco líneas por orden. No repitas el mismo producto; registra el precio acordado por unidad.</p>
        @for ($i = 0; $i < 5; $i++)
            <div class="form-grid">
                <label>Producto {{ $i + 1 }}<select name="items[{{ $i }}][product_id]" @required($i === 0)><option value="">Selecciona un producto</option>@foreach ($products as $product)<option value="{{ $product->id }}" @selected(old("items.$i.product_id") == $product->id)>{{ $product->name }} · {{ $product->sku }}</option>@endforeach</select></label>
                <label>Cantidad<input type="number" name="items[{{ $i }}][quantity]" min="1" max="1000000" value="{{ old("items.$i.quantity") }}" @required($i === 0)></label>
                <label>Costo unitario (COP)<input type="number" name="items[{{ $i }}][unit_cost]" min="0" max="999999999.99" step="0.01" value="{{ old("items.$i.unit_cost") }}" @required($i === 0)></label>
            </div>
        @endfor
        <label>Observaciones (opcional)<textarea name="notes" rows="3" maxlength="1000">{{ old('notes') }}</textarea></label>
        <div class="form-actions"><button class="button button-dark" type="submit">Crear orden de compra</button><a class="button quiet" href="{{ route('purchases.index') }}">Cancelar</a></div>
    </form>
</section>
@endsection
