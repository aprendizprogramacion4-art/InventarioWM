@extends('layouts.app')
@section('title', 'Historial de movimientos | Inventario WM')
@section('content')
<section class="page-heading flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
    <div><h1>Historial de movimientos</h1><p class="muted text-wm-muted">Cada entrada y salida, con su fecha, motivo y responsable.</p></div>
    <a class="button button-outline wm-action" href="{{ route('dashboard') }}"><x-wm.icon name="arrow-left" /> Volver al inventario</a>
</section>

<x-wm.disclosure label="Filtrar movimientos" :fields="['product_id', 'type', 'reason', 'lot', 'from', 'to']">
    <form method="GET" action="{{ route('movements.index') }}" class="movement-filters grid grid-cols-1 items-start gap-4 md:grid-cols-2 xl:grid-cols-5">
        <label for="movement-filter-product">Producto
            <input class="wm-control"
                id="movement-filter-product"
                type="search"
                list="movement-filter-options"
                data-product-autocomplete
                data-require-selection="true"
                data-endpoint="{{ route('products.lookup') }}"
                data-target="#movement-filter-product-id"
                data-list="#movement-filter-options"
                data-hint="#movement-filter-hint"
                value="{{ $selectedProduct ? $selectedProduct->name.' · '.($selectedProduct->sku ?: 'Sin SKU').' ('.$selectedProduct->stock.' disponibles)' : '' }}"
                placeholder="Todos los productos"
                autocomplete="off"
            >
            <input type="hidden" id="movement-filter-product-id" name="product_id" value="{{ $selectedProduct?->id }}">
            <datalist id="movement-filter-options"></datalist>
            <small class="muted text-wm-muted" id="movement-filter-hint" aria-live="polite">Busca y selecciona un producto o deja el campo vacío para verlos todos.</small>
        </label>
        <x-wm.field label="Tipo de movimiento" for="movement-filter-type" hint="Elige qué movimientos quieres consultar.">
            <select class="wm-control" id="movement-filter-type" name="type" aria-describedby="movement-filter-type-hint">
                <option value="">Entradas y salidas</option>
                <option value="entry" @selected(($filters['type'] ?? '') === 'entry')>Entrada</option>
                <option value="exit" @selected(($filters['type'] ?? '') === 'exit')>Salida</option>
            </select>
        </x-wm.field>
        <label>Causa
            <select name="reason" class="wm-control">
                <option value="">Todas</option>
                @foreach (App\Models\InventoryMovement::REASONS as $code => $label)
                    <option value="{{ $code }}" @selected(($filters['reason'] ?? '') === $code)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label>Lote
            <input name="lot" class="wm-control" maxlength="64" value="{{ $filters['lot'] ?? '' }}">
        </label>
        <x-wm.field label="Desde" for="movement-filter-from" hint="Fecha inicial de la consulta.">
            <input class="wm-control" id="movement-filter-from" type="date" name="from" value="{{ $filters['from'] ?? '' }}" aria-describedby="movement-filter-from-hint">
        </x-wm.field>
        <x-wm.field label="Hasta" for="movement-filter-to" hint="Fecha final de la consulta.">
            <input class="wm-control" id="movement-filter-to" type="date" name="to" value="{{ $filters['to'] ?? '' }}" aria-describedby="movement-filter-to-hint">
        </x-wm.field>
        <div class="filter-actions flex flex-wrap items-center gap-2 pt-2 min-w-0"><button class="button button-dark wm-action" type="submit">Aplicar filtros</button><a class="button quiet wm-action" href="{{ route('movements.index') }}">Limpiar</a></div>
    </form>
</x-wm.disclosure>

@php
    $net = $incoming - $outgoing;
    $today = today()->toImmutable();
    $scope = array_filter($filters, fn ($value) => $value !== null && $value !== '');
@endphp
<nav class="movement-period" aria-label="Periodos rápidos del historial">
    <strong>Consultar</strong>
    @foreach ([1 => 'Hoy', 7 => 'Últimos 7 días', 30 => 'Últimos 30 días'] as $days => $caption)
        @php($since = $today->subDays($days - 1)->toDateString())
        @php($active = ($scope['from'] ?? null) === $since && ($scope['to'] ?? null) === $today->toDateString())
        <x-wm.button :href="route('movements.index', ['from' => $since, 'to' => $today->toDateString()] + $scope)"
            :variant="$active ? 'dark' : 'outline'" :aria-current="$active ? 'page' : null" size="sm">{{ $caption }}</x-wm.button>
    @endforeach
    @if (isset($scope['from']) || isset($scope['to']))
        <x-wm.button :href="route('movements.index', array_diff_key($scope, ['from' => true, 'to' => true]))" variant="outline" size="sm">Quitar fechas</x-wm.button>
    @endif
</nav>
<dl class="movement-totals" aria-label="Unidades de todas las páginas del historial filtrado">
    <div><dt>Unidades recibidas</dt><dd>{{ number_format($incoming, 0, ',', '.') }}</dd></div>
    <div><dt>Unidades retiradas</dt><dd>{{ number_format($outgoing, 0, ',', '.') }}</dd></div>
    <div><dt>Cambio neto</dt><dd>{{ $net > 0 ? '+' : '' }}{{ number_format($net, 0, ',', '.') }}</dd></div>
</dl>
<section class="panel panel-table rounded-2xl border border-wm-border bg-wm-panel shadow-lg shadow-black/10 p-5 sm:p-6">
    <div class="section-heading mb-5 flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
        <div><h2>Movimientos registrados</h2><p class="muted result-count text-wm-muted">{{ $movements->total() }} {{ $movements->total() === 1 ? 'registro encontrado' : 'registros encontrados' }} · Los totales incluyen todas las páginas.</p></div>
        @if (\App\Services\EmployeeModules::allows('movements.export'))
            <a class="button button-orange wm-action" href="{{ route('movements.export', request()->only(['product_id', 'type', 'from', 'to', 'reason', 'lot'])) }}"><x-wm.icon name="download" /> Descargar CSV para Excel</a>
        @endif
    </div>
    <div class="table-scroll movement-history max-w-full overflow-x-auto rounded-xl border border-wm-border bg-wm-panel"><table>
        <thead><tr><th scope="col">Fecha y hora</th><th scope="col">Producto</th><th scope="col">Tipo</th><th scope="col">Cantidad</th><th scope="col">Saldo anterior</th><th scope="col">Saldo posterior</th><th scope="col">Motivo / observación</th><th scope="col">Responsable</th></tr></thead>
        <tbody>
            @forelse ($movements as $movement)
                <tr><td>{{ $movement->created_at->format('d/m/Y H:i') }}</td><td><strong>{{ $movement->product?->name ?? 'Producto no disponible' }}</strong>@if ($movement->product?->sku)<small class="movement-sku">{{ $movement->product->sku }}</small>@endif</td><td><span class="movement-type {{ $movement->type === 'entry' ? 'entry' : 'exit' }}">{{ $movement->type === 'entry' ? 'Entrada' : 'Salida' }}</span></td><td><strong>{{ $movement->quantity }}</strong></td><td>{{ $movement->stock_before ?? 'No disponible' }}</td><td>{{ $movement->stock_after ?? 'No disponible' }}</td><td>{{ App\Models\InventoryMovement::description($movement) ?: '—' }}</td><td>{{ $movement->created_by ?: 'Histórico anterior' }}</td></tr>
            @empty
                <tr><td colspan="8" class="empty"><strong>No hay movimientos que coincidan.</strong><span>Modifica los filtros para consultar otros registros.</span></td></tr>
            @endforelse
        </tbody>
    </table></div>
    {{ $movements->links() }}
</section>
@endsection
