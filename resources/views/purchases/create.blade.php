@extends('layouts.app')
@section('title', 'Nueva compra | Inventario WM')
@section('content')
<section class="page-heading flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end"><div><p class="eyebrow font-mono tracking-[0.12em]">Abastecimiento / Nueva orden</p><h1>Registrar compra</h1><p class="muted text-wm-muted">Define el proveedor y los productos solicitados. Las existencias no cambian hasta registrar la recepción.</p></div><a class="button button-outline wm-action" href="{{ route('purchases.index') }}">Volver a compras</a></section>
<section class="panel panel-form rounded-2xl border border-wm-border bg-wm-panel shadow-lg shadow-black/10 p-5 sm:p-6">
    <form method="POST" action="{{ route('purchases.store') }}" class="form-stack grid gap-4">
        @csrf
        <div class="form-grid grid grid-cols-1 gap-4 sm:grid-cols-2">
            <x-wm.field label="Proveedor" for="purchase-supplier" :required="true" :error="$errors->first('supplier_id')">
                <select class="wm-control" id="purchase-supplier" name="supplier_id" required @if ($errors->has('supplier_id')) aria-invalid="true" aria-describedby="purchase-supplier-error" @endif>
                    <option value="">Selecciona un proveedor</option>
                    @foreach ($suppliers as $supplier)
                        <option value="{{ $supplier->id }}" @selected(old('supplier_id') == $supplier->id)>{{ $supplier->name }}</option>
                    @endforeach
                </select>
            </x-wm.field>
            <x-wm.field label="Referencia / factura (opcional)" for="purchase-reference" :error="$errors->first('reference')">
                <input class="wm-control" id="purchase-reference" name="reference" maxlength="80" value="{{ old('reference') }}" placeholder="Ej. OC-2026-015" @if ($errors->has('reference')) aria-invalid="true" aria-describedby="purchase-reference-error" @endif>
            </x-wm.field>
        </div>
        <div class="section-heading mb-5 flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end"><div><p class="eyebrow font-mono tracking-[0.12em]">Detalle del pedido</p><h2>Productos y cantidades</h2></div></div>
        <p class="muted text-wm-muted">Agrega hasta cinco líneas por orden. No repitas el mismo producto; registra el precio acordado por unidad.</p>
        @if ($errors->has('items'))
            <p class="field-error text-sm" role="alert">{{ $errors->first('items') }}</p>
        @endif
        @for ($i = 0; $i < 5; $i++)
            <div class="form-grid grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <x-wm.field :label="'Producto '.($i + 1)" :for="'purchase-item-'.$i.'-product'" :required="$i === 0" :error="$errors->first('items.'.$i.'.product_id')">
                    <select class="wm-control" id="purchase-item-{{ $i }}-product" name="items[{{ $i }}][product_id]" @required($i === 0) @if ($errors->has('items.'.$i.'.product_id')) aria-invalid="true" aria-describedby="purchase-item-{{ $i }}-product-error" @endif>
                        <option value="">Selecciona un producto</option>
                        @foreach ($products as $product)
                            <option value="{{ $product->id }}" @selected(old("items.$i.product_id") == $product->id)>{{ $product->name }} · {{ $product->sku }}</option>
                        @endforeach
                    </select>
                </x-wm.field>
                <x-wm.field label="Cantidad" :for="'purchase-item-'.$i.'-quantity'" :required="$i === 0" :error="$errors->first('items.'.$i.'.quantity')">
                    <input class="wm-control" id="purchase-item-{{ $i }}-quantity" type="number" name="items[{{ $i }}][quantity]" min="1" max="1000000" value="{{ old("items.$i.quantity") }}" @required($i === 0) @if ($errors->has('items.'.$i.'.quantity')) aria-invalid="true" aria-describedby="purchase-item-{{ $i }}-quantity-error" @endif>
                </x-wm.field>
                <x-wm.field label="Costo unitario (COP)" :for="'purchase-item-'.$i.'-unit-cost'" :required="$i === 0" :error="$errors->first('items.'.$i.'.unit_cost')">
                    <input class="wm-control" id="purchase-item-{{ $i }}-unit-cost" type="number" name="items[{{ $i }}][unit_cost]" min="0" max="99999999.99" step="0.01" value="{{ old("items.$i.unit_cost") }}" @required($i === 0) @if ($errors->has('items.'.$i.'.unit_cost')) aria-invalid="true" aria-describedby="purchase-item-{{ $i }}-unit-cost-error" @endif>
                </x-wm.field>
            </div>
        @endfor
        <x-wm.field label="Observaciones (opcional)" for="purchase-notes" :error="$errors->first('notes')">
            <textarea class="wm-control min-h-28" id="purchase-notes" name="notes" rows="3" maxlength="1000" @if ($errors->has('notes')) aria-invalid="true" aria-describedby="purchase-notes-error" @endif>{{ old('notes') }}</textarea>
        </x-wm.field>
        <div class="form-actions flex flex-wrap items-center gap-3 pt-2"><button class="button button-dark wm-action" type="submit">Crear orden de compra</button><a class="button quiet wm-action" href="{{ route('purchases.index') }}">Cancelar</a></div>
    </form>
</section>
@endsection
