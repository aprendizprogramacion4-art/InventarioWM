@extends('layouts.app')
@section('title', 'Nueva compra | Inventario WM')
@section('content')
<section class="page-heading flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end"><div><h1>Registrar compra</h1><p class="muted text-wm-muted">Define el proveedor y los productos solicitados. Las existencias no cambian hasta registrar la recepción.</p></div><a class="button button-outline wm-action" href="{{ route('purchases.index') }}">Volver a compras</a></section>
<section class="panel panel-form rounded-2xl border border-wm-border bg-wm-panel shadow-lg shadow-black/10 p-5 sm:p-6">
    @if ($restock)
        <section class="wm-restock" aria-labelledby="restock-title">
            <h2 id="restock-title">Reposición de {{ $restock->name }} · {{ $restock->sku }}</h2>
            <dl>
                <div><dt>En inventario</dt><dd>{{ $restock->stock }} @if ($restock->free_units < $restock->stock) · {{ $restock->free_units }} libres @endif</dd></div>
                <div><dt>Reposición sugerida</dt><dd>{{ $restock->suggested_units }}</dd></div>
                <div><dt>Por recibir</dt><dd>{{ $restock->incoming_units }}</dd></div>
                <div><dt>Falta por pedir</dt><dd>{{ $restock->units_to_order }}</dd></div>
            </dl>
            <p>Revisa la cantidad y el costo del catálogo antes de confirmar. Puedes ajustarlos y añadir otros productos.</p>
            @if ($restock->units_to_order > 1000000)
                <p>La sugerencia supera el máximo de un millón de unidades por línea. Revisa la cantidad antes de continuar.</p>
            @endif
            @if ($pendingOrders->isNotEmpty())
                <p>Compras pendientes de este producto (hasta cinco, de la más antigua a la más reciente)</p>
                <div class="wm-doctor-actions">
                    @foreach ($pendingOrders as $pending)
                        <x-wm.button :href="route('purchases.show', $pending)" variant="outline" size="sm">#{{ $pending->id }} · {{ $pending->supplier->name }}</x-wm.button>
                    @endforeach
                </div>
            @endif
        </section>
    @endif
    <form data-purchase-draft data-confirm="Verifica los datos de la compra. Las existencias cambiarán cuando recibas la mercancía." data-action="Crear orden" method="POST" action="{{ route('purchases.store') }}" class="form-stack grid gap-4">
        @csrf
        @if ($group)
            <input type="hidden" name="group" value="{{ $group }}">
            <input type="hidden" name="supplier_id" value="{{ $group }}">
            <p>Pedido agrupado · Ajusta las cantidades y los costos. El máximo por línea es de 1.000.000 de unidades.</p>
            <x-wm.button :href="route('purchases.plan', ['supplier' => $group])" variant="outline">Cambiar selección</x-wm.button>
        @endif
        @if ($restock)
            <input type="hidden" name="restock" value="{{ $restock->id }}">
            <input type="hidden" name="expected_units" value="{{ $restock->units_to_order }}">
        @endif
        <div class="form-grid grid grid-cols-1 gap-4 sm:grid-cols-2">
            <x-wm.field label="Proveedor" for="purchase-supplier" :required="true" :hint="$group ? 'Proveedor de los productos elegidos.' : 'Selecciona la empresa o persona a la que realizarás el pedido.'" :error="$errors->first('supplier_id')">
                <select class="wm-control" id="purchase-supplier" @if (! $group) name="supplier_id" @endif @disabled($group) required @if ($errors->has('supplier_id')) aria-invalid="true" aria-describedby="purchase-supplier-hint purchase-supplier-error" @else aria-describedby="purchase-supplier-hint" @endif>
                    <option value="">Selecciona un proveedor</option>
                    @foreach ($suppliers as $supplier)
                        <option value="{{ $supplier->id }}" @selected(($group ?: old('supplier_id', $restock?->supplier_id)) == $supplier->id)>{{ $supplier->name }}</option>
                    @endforeach
                </select>
            </x-wm.field>
            <x-wm.field label="Referencia o número de factura (opcional)" for="purchase-reference" hint="Escribe el número que identifica el pedido o documento del proveedor." :error="$errors->first('reference')">
                <input class="wm-control" id="purchase-reference" name="reference" maxlength="80" value="{{ is_string(old('reference')) ? old('reference') : '' }}" placeholder="Ej. OC-2026-015" @if ($errors->has('reference')) aria-invalid="true" aria-describedby="purchase-reference-hint purchase-reference-error" @else aria-describedby="purchase-reference-hint" @endif>
            </x-wm.field>
        </div>
        <div class="section-heading mb-5 flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end"><div><p class="eyebrow font-mono tracking-[0.12em]">Detalle del pedido</p><h2>Productos y cantidades</h2></div></div>
        <p class="muted text-wm-muted">{{ $group ? 'Revisa cada línea seleccionada.' : 'Agrega hasta cinco líneas por orden.' }} Usa una línea por producto e indica el costo acordado por unidad.</p>
        @if ($errors->has('items'))
            <p class="field-error text-sm" role="alert">{{ $errors->first('items') }}</p>
        @endif
        @for ($i = 0; $i < ($group ? $lines->count() : 5); $i++)
            <div data-purchase-line class="form-grid grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @php
                    $line = $lines->get($i, []);
                    $selectedProduct = $selectedProducts->get($line['product_id'] ?? null);
                @endphp
                @if ($group)
                    <input type="hidden" name="items[{{ $i }}][expected]" value="{{ $line['expected'] }}" data-expected>
                @endif
                <x-wm.field
                    :label="'Producto '.($i + 1)"
                    :for="'purchase-item-'.$i.'-product-search'"
                    :required="$i === 0"
                    :hint="$group ? 'Faltante actual · '.$line['expected'].' uds.' : ($restock && $i === 0 ? 'Producto de la alerta seleccionada.' : 'Escribe al menos 2 caracteres del nombre o del SKU y selecciona una sugerencia.')"
                    :error="$errors->first('items.'.$i.'.product_id')"
                >
                    <input
                        class="wm-control"
                        id="purchase-item-{{ $i }}-product-search"
                        type="search"
                        list="purchase-item-{{ $i }}-product-options"
                        @if ($group || ($restock && $i === 0)) readonly @else data-product-autocomplete @endif
                        data-endpoint="{{ route('products.lookup') }}"
                        data-target="#purchase-item-{{ $i }}-product-id"
                        data-list="#purchase-item-{{ $i }}-product-options"
                        data-hint="#purchase-item-{{ $i }}-product-search-hint"
                        data-require-selection="true"
                        value="{{ $selectedProduct ? $selectedProduct->name.' · '.($selectedProduct->sku ?: 'Sin SKU').' ('.$selectedProduct->stock.' disponibles)' : '' }}"
                        placeholder="Buscar por nombre o SKU…"
                        autocomplete="off"
                        @required($i === 0)
                        @if ($errors->has('items.'.$i.'.product_id')) aria-invalid="true" aria-describedby="purchase-item-{{ $i }}-product-search-hint purchase-item-{{ $i }}-product-search-error" @else aria-describedby="purchase-item-{{ $i }}-product-search-hint" @endif
                    >
                    <input
                        type="hidden"
                        id="purchase-item-{{ $i }}-product-id"
                        name="items[{{ $i }}][product_id]"
                        value="{{ $selectedProduct?->id ?? '' }}"
                    >
                    <datalist id="purchase-item-{{ $i }}-product-options"></datalist>
                </x-wm.field>
                <x-wm.field label="Unidades solicitadas" :for="'purchase-item-'.$i.'-quantity'" :required="$i === 0" hint="Cuántas unidades necesitas pedir de este producto." :error="$errors->first('items.'.$i.'.quantity')">
                    <input class="wm-control" id="purchase-item-{{ $i }}-quantity" type="number" name="items[{{ $i }}][quantity]" min="1" max="1000000" value="{{ $line['quantity'] ?? '' }}" @required($i === 0) @if ($errors->has('items.'.$i.'.quantity')) aria-invalid="true" aria-describedby="purchase-item-{{ $i }}-quantity-hint purchase-item-{{ $i }}-quantity-error" @else aria-describedby="purchase-item-{{ $i }}-quantity-hint" @endif>
                </x-wm.field>
                <x-wm.field label="Costo por unidad (COP)" :for="'purchase-item-'.$i.'-unit-cost'" :required="$i === 0" hint="Precio acordado con el proveedor por cada unidad." :error="$errors->first('items.'.$i.'.unit_cost')">
                    <input class="wm-control" id="purchase-item-{{ $i }}-unit-cost" type="number" name="items[{{ $i }}][unit_cost]" min="0" max="99999999.99" step="0.01" value="{{ $line['unit_cost'] ?? '' }}" @required($i === 0) @if ($errors->has('items.'.$i.'.unit_cost')) aria-invalid="true" aria-describedby="purchase-item-{{ $i }}-unit-cost-hint purchase-item-{{ $i }}-unit-cost-error" @else aria-describedby="purchase-item-{{ $i }}-unit-cost-hint" @endif>
                </x-wm.field>
                <output class="wm-line-cost" hidden></output>
            </div>
        @endfor
        <label>Entrega pactada (opcional)
            <input class="wm-control" type="date" name="promised_on" min="{{ today()->toDateString() }}" value="{{ is_string(old('promised_on')) ? old('promised_on') : '' }}">
        </label>
        <x-wm.field label="Observaciones (opcional)" for="purchase-notes" hint="Añade fechas acordadas, condiciones de entrega u otros detalles del pedido." :error="$errors->first('notes')">
            <textarea class="wm-control min-h-28" id="purchase-notes" name="notes" rows="3" maxlength="1000" @if ($errors->has('notes')) aria-invalid="true" aria-describedby="purchase-notes-hint purchase-notes-error" @else aria-describedby="purchase-notes-hint" @endif>{{ is_string(old('notes')) ? old('notes') : '' }}</textarea>
        </x-wm.field>
        <output class="wm-purchase-total" aria-live="polite" hidden></output>
        <div class="form-actions flex flex-wrap items-center gap-3 pt-2"><button class="button button-dark wm-action" type="submit">Crear orden de compra</button><a class="button quiet wm-action" href="{{ $group ? route('purchases.plan', ['supplier' => $group]) : ($restock ? route('workspace.notifications') : route('purchases.index')) }}">Cancelar</a></div>
    </form>
</section>
@push('scripts')
    <script src="{{ asset('js/purchase-draft.js') }}?v={{ hash_file('crc32b', public_path('js/purchase-draft.js')) }}" defer></script>
@endpush
@endsection
