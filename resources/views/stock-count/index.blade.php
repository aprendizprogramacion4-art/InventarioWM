@extends('layouts.app')
@section('title', 'Conteo físico | Inventario WM')
@section('content')
<section class="page-heading flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
    <div>
        <p class="eyebrow">Control de existencias / 04</p>
        <h1>Conteo físico</h1>
        <p class="muted text-wm-muted">Compara el stock del sistema con las unidades que realmente encuentras en la tienda.</p>
    </div>
    <a class="button button-outline wm-action" href="{{ route('movements.index') }}"><span aria-hidden="true">↕</span> Ver movimientos</a>
</section>

<section class="panel stock-count-panel rounded-2xl border border-wm-border bg-wm-panel shadow-lg shadow-black/10">
    <div class="panel-heading mb-5 flex items-center gap-3">
        <div class="panel-heading-icon icon-orange">▣</div>
        <div>
            <p class="eyebrow">Registrar verificación</p>
            <h2>Nuevo conteo</h2>
        </div>
    </div>
    <p class="panel-description">Selecciona el producto, cuenta las unidades físicas y registra el resultado. El sistema calculará la diferencia de forma automática.</p>

    <form method="POST" action="{{ route('stock-count.store') }}" class="form-grid stock-count-form grid grid-cols-1 gap-4 sm:grid-cols-2">
        @csrf
        <x-wm.field class="field-wide" label="Producto" for="stock-count-product-search" :required="true" hint="Escribe al menos 2 caracteres y selecciona una sugerencia." :error="$errors->first('product_id')">
            <input class="wm-control"
                id="stock-count-product-search"
                name="product_search"
                type="search"
                list="stock-count-product-options"
                data-product-autocomplete
                data-endpoint="{{ route('products.lookup') }}"
                data-target="#stock-count-product-id"
                data-list="#stock-count-product-options"
                data-hint="#stock-count-product-search-hint"
                data-require-selection="true"
                value="{{ $selectedProduct ? $selectedProduct->name.' · '.($selectedProduct->sku ?: 'Sin SKU').' ('.$selectedProduct->stock.' disponibles)' : old('product_search') }}"
                placeholder="Busca por nombre o SKU…"
                autocomplete="off"
                required
                @if ($errors->has('product_id')) aria-invalid="true" aria-describedby="stock-count-product-search-hint stock-count-product-search-error" @else aria-describedby="stock-count-product-search-hint" @endif
            >
            <input type="hidden" id="stock-count-product-id" name="product_id" value="{{ $selectedProduct?->id ?? old('product_id') }}">
            <datalist id="stock-count-product-options"></datalist>
        </x-wm.field>

        @if ($selectedProduct)
            <div class="stock-count-current field-wide rounded-xl border border-wm-border bg-wm-panel-soft p-4">
                <span>Stock actual mostrado</span>
                <strong>{{ number_format($selectedProduct->stock, 0, ',', '.') }} unidades</strong>
                <small>El ajuste utilizará el saldo vigente al guardar el conteo.</small>
            </div>
        @endif

        <x-wm.field label="Cantidad física contada" for="stock-count-quantity" :required="true" :error="$errors->first('stock_counted')">
            <input class="wm-control" id="stock-count-quantity" type="number" name="stock_counted" value="{{ old('stock_counted') }}" min="0" max="1000000" step="1" required placeholder="Ej. 18" @if ($errors->has('stock_counted')) aria-invalid="true" aria-describedby="stock-count-quantity-error" @endif>
        </x-wm.field>

        <x-wm.field label="Observación (opcional)" for="stock-count-notes" :error="$errors->first('notes')">
            <input class="wm-control" id="stock-count-notes" name="notes" value="{{ old('notes') }}" maxlength="450" placeholder="Ej. Conteo realizado en estantería" @if ($errors->has('notes')) aria-invalid="true" aria-describedby="stock-count-notes-error" @endif>
        </x-wm.field>

        <button class="button button-orange wm-action" type="submit">Registrar conteo físico <span aria-hidden="true">↗</span></button>
    </form>

    <div class="stock-count-guidance mt-5 rounded-xl border border-wm-border bg-wm-panel-soft p-4">
        <p><strong>¿Qué sucede al guardar?</strong></p>
        <ul>
            <li>Si el conteo coincide, se guarda la verificación sin crear una entrada o salida.</li>
            <li>Si hay más unidades físicas, se registra una entrada por la diferencia.</li>
            <li>Si hay menos unidades físicas, se registra una salida por la diferencia.</li>
        </ul>
        <p class="muted text-wm-muted">Cada conteo queda guardado con el responsable y los saldos comparados. Los ajustes también aparecen en el historial de movimientos.</p>
    </div>
</section>

<section class="panel panel-table rounded-2xl border border-wm-border bg-wm-panel shadow-lg shadow-black/10 p-5 sm:p-6">
    <div class="section-heading mb-5 flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
        <div>
            <p class="eyebrow">Trazabilidad de verificaciones</p>
            <h2>Conteos registrados</h2>
            <p class="muted section-subtitle text-wm-muted">{{ $counts->total() }} conteos encontrados</p>
        </div>
    </div>

    <form method="GET" action="{{ route('stock-count.index') }}" class="stock-count-filters grid grid-cols-1 items-end gap-4 md:grid-cols-2 xl:grid-cols-4">
        <label for="stock-count-search">Producto o responsable
            <input class="wm-control" id="stock-count-search" type="search" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="100" placeholder="Nombre, SKU o usuario…">
        </label>
        <label for="stock-count-from">Desde
            <input class="wm-control" id="stock-count-from" type="date" name="from" value="{{ $filters['from'] ?? '' }}">
        </label>
        <label for="stock-count-to">Hasta
            <input class="wm-control" id="stock-count-to" type="date" name="to" value="{{ $filters['to'] ?? '' }}">
        </label>
        <div class="filter-actions flex min-w-0 flex-wrap items-center gap-2 pt-2">
            <button class="button button-dark wm-action" type="submit">Filtrar</button>
            <a class="button quiet wm-action" href="{{ route('stock-count.index') }}">Limpiar</a>
        </div>
    </form>

    <div class="table-scroll max-w-full overflow-x-auto rounded-xl border border-wm-border bg-wm-panel">
        <table>
            <thead>
                <tr>
                    <th scope="col">Fecha y hora</th>
                    <th scope="col">Producto</th>
                    <th scope="col">Stock del sistema</th>
                    <th scope="col">Conteo físico</th>
                    <th scope="col">Diferencia</th>
                    <th scope="col">Responsable</th>
                    <th scope="col">Observación</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($counts as $count)
                    <tr>
                        <td>{{ $count->created_at->format('d/m/Y H:i') }}</td>
                        <td><strong>{{ $count->product_name }}</strong><br><span class="muted text-wm-muted">{{ $count->sku }}</span></td>
                        <td>{{ number_format($count->stock_before, 0, ',', '.') }}</td>
                        <td><strong>{{ number_format($count->stock_counted, 0, ',', '.') }}</strong></td>
                        <td>
                            @if ($count->difference > 0)
                                <span class="movement-type entry">+{{ number_format($count->difference, 0, ',', '.') }} unidades</span>
                            @elseif ($count->difference < 0)
                                <span class="movement-type exit">−{{ number_format(abs($count->difference), 0, ',', '.') }} unidades</span>
                            @else
                                <span class="badge badge-good">Coincide</span>
                            @endif
                        </td>
                        <td>{{ $count->counted_by }}</td>
                        <td>{{ $count->notes ?: '—' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="empty">
                            <span class="empty-mark">▣</span>
                            <strong>No hay conteos registrados.</strong>
                            <span>Cuando verifiques las existencias de un producto, el resultado aparecerá aquí.</span>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $counts->links() }}
</section>
@endsection
