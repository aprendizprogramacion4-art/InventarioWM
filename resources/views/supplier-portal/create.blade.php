@extends('layouts.app')
@section('title', 'Registrar entrega | Portal de proveedor')
@section('content')
<section class="page-heading flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
    <div>
        <p class="eyebrow">Portal de proveedor / Nueva entrega</p>
        <h1>Registrar entrega</h1>
        <p class="muted text-wm-muted">Incluye varios productos en un solo envío. La información quedará bloqueada para edición después de enviarla, salvo devolución para corrección.</p>
    </div>
    <a class="button button-outline wm-action" href="{{ route('supplier.dashboard') }}">Volver a mis entregas</a>
</section>

<section class="panel panel-form rounded-2xl border border-wm-border bg-wm-panel p-5 shadow-lg shadow-black/10 sm:p-6">
    <div class="mb-5 rounded-xl border border-amber-500/20 bg-amber-950/20 p-4 text-sm text-amber-100">
        <strong>Importante:</strong> registrar una entrega no modifica las existencias. El stock solo se actualizará cuando el administrador apruebe las unidades recibidas.
    </div>
    <form method="POST" action="{{ route('supplier.deliveries.store') }}" class="form-stack grid gap-5">
        @csrf
        <div class="form-grid grid grid-cols-1 gap-4 sm:grid-cols-2">
            <x-wm.field label="Referencia de entrega / remisión" for="delivery-reference" :error="$errors->first('reference')">
                <input class="wm-control" id="delivery-reference" name="reference" maxlength="80" value="{{ old('reference') }}" placeholder="Ej. REM-2026-024">
            </x-wm.field>
            <x-wm.field label="Observaciones generales" for="delivery-notes" :error="$errors->first('notes')">
                <input class="wm-control" id="delivery-notes" name="notes" maxlength="1000" value="{{ old('notes') }}" placeholder="Información del envío, transporte, etc.">
            </x-wm.field>
        </div>

        <div class="section-heading">
            <p class="eyebrow">Detalle del envío</p>
            <h2>Productos y cantidades entregadas</h2>
            <p class="muted text-wm-muted">Puedes registrar hasta cinco líneas por entrega. Para un producto nuevo, completa los campos de propuesta en lugar de seleccionar un producto del catálogo.</p>
        </div>

        @if ($errors->has('items'))
            <p class="field-error" role="alert">{{ $errors->first('items') }}</p>
        @endif

        @for ($i = 0; $i < 5; $i++)
            @php $selectedProduct = $selectedProducts->get(old("items.$i.product_id")); @endphp
            <div class="rounded-xl border border-wm-border bg-wm-panel-soft p-4 sm:p-5">
                <div class="mb-4 flex items-center justify-between gap-3">
                    <h3 class="font-semibold text-wm-text">Línea {{ $i + 1 }}</h3>
                    <span class="text-xs text-wm-muted">Producto existente o propuesta nueva</span>
                </div>
                <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                    <x-wm.field
                        label="Buscar producto del catálogo"
                        :for="'delivery-item-'.$i.'-product-search'"
                        hint="Escribe al menos dos caracteres del nombre o SKU. Déjalo vacío para proponer un producto nuevo o usar una entrega complementaria."
                        :error="$errors->first('items.'.$i.'.product_id')"
                    >
                        <input
                            class="wm-control"
                            id="delivery-item-{{ $i }}-product-search"
                            type="search"
                            list="delivery-item-{{ $i }}-product-options"
                            data-product-autocomplete
                            data-endpoint="{{ route('supplier.products.lookup') }}"
                            data-target="#delivery-item-{{ $i }}-product-id"
                            data-list="#delivery-item-{{ $i }}-product-options"
                            data-hint="#delivery-item-{{ $i }}-product-search-hint"
                            data-require-selection="true"
                            value="{{ $selectedProduct ? $selectedProduct->name.' · '.($selectedProduct->sku ?: 'Sin SKU') : old("items.$i.product_search") }}"
                            placeholder="Buscar nombre o SKU…"
                            autocomplete="off"
                        >
                        <input type="hidden" id="delivery-item-{{ $i }}-product-id" name="items[{{ $i }}][product_id]" value="{{ $selectedProduct?->id ?? old("items.$i.product_id") }}">
                        <datalist id="delivery-item-{{ $i }}-product-options"></datalist>
                    </x-wm.field>

                    <x-wm.field label="Completar faltantes de una entrega anterior (opcional)" :for="'delivery-item-'.$i.'-complements'">
                        <select class="wm-control" id="delivery-item-{{ $i }}-complements" name="items[{{ $i }}][complements_item_id]">
                            <option value="">No corresponde a una entrega anterior</option>
                            @foreach ($pendingItems as $pendingItem)
                                <option value="{{ $pendingItem->id }}" @selected(old("items.$i.complements_item_id") == $pendingItem->id)>
                                    {{ $pendingItem->product->name }} · {{ $pendingItem->product->sku }} · faltan {{ $pendingItem->quantityToDeliver() }} · {{ $pendingItem->delivery->reference ?: 'Entrega #'.$pendingItem->delivery->id }}
                                </option>
                            @endforeach
                        </select>
                    </x-wm.field>

                    <x-wm.field label="Nombre del producto propuesto" :for="'delivery-item-'.$i.'-proposed-name'" hint="Úsalo cuando el producto todavía no exista en el catálogo." :error="$errors->first('items.'.$i.'.proposed_name')">
                        <input class="wm-control" id="delivery-item-{{ $i }}-proposed-name" name="items[{{ $i }}][proposed_name]" value="{{ old("items.$i.proposed_name") }}" maxlength="150" placeholder="Nombre del producto nuevo">
                    </x-wm.field>
                    <x-wm.field label="SKU propuesto (opcional)" :for="'delivery-item-'.$i.'-proposed-sku'" :error="$errors->first('items.'.$i.'.proposed_sku')">
                        <input class="wm-control" id="delivery-item-{{ $i }}-proposed-sku" name="items[{{ $i }}][proposed_sku]" value="{{ old("items.$i.proposed_sku") }}" maxlength="64" placeholder="Ej. WM-REF-250">
                    </x-wm.field>
                    <x-wm.field label="Categoría propuesta" :for="'delivery-item-'.$i.'-proposed-category'" :error="$errors->first('items.'.$i.'.proposed_category')">
                        <input class="wm-control" id="delivery-item-{{ $i }}-proposed-category" name="items[{{ $i }}][proposed_category]" value="{{ old("items.$i.proposed_category") }}" maxlength="100" placeholder="Ej. Aseo, bebidas, alimentos">
                    </x-wm.field>
                    <x-wm.field label="Cantidad entregada" :for="'delivery-item-'.$i.'-quantity'" :error="$errors->first('items.'.$i.'.quantity_delivered')">
                        <input class="wm-control" id="delivery-item-{{ $i }}-quantity" type="number" min="1" max="1000000" name="items[{{ $i }}][quantity_delivered]" value="{{ old("items.$i.quantity_delivered") }}" placeholder="Ej. 20">
                    </x-wm.field>
                    <x-wm.field label="Costo unitario (COP)" :for="'delivery-item-'.$i.'-cost'" :error="$errors->first('items.'.$i.'.unit_cost')">
                        <input class="wm-control" id="delivery-item-{{ $i }}-cost" type="number" min="0" max="99999999.99" step="0.01" name="items[{{ $i }}][unit_cost]" value="{{ old("items.$i.unit_cost") }}" placeholder="Ej. 2500">
                    </x-wm.field>
                </div>
            </div>
        @endfor

        <div class="form-actions flex flex-wrap items-center gap-3">
            <button class="button button-orange wm-action" type="submit">Enviar entrega para revisión <span aria-hidden="true">↗</span></button>
            <a class="button quiet wm-action" href="{{ route('supplier.dashboard') }}">Cancelar</a>
        </div>
    </form>
</section>
@endsection
