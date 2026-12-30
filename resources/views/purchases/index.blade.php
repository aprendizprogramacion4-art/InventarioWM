@extends('layouts.app')
@section('title', 'Compras | Inventario WM')
@section('content')
<section class="page-heading flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
    <div><h1>Órdenes de compra</h1><p class="muted text-wm-muted">Consulta los pedidos y registra los artículos a medida que los recibas.</p></div>
    <div class="wm-doctor-actions">
        <x-wm.button :href="route('purchases.performance')" variant="outline">Evaluar proveedores</x-wm.button>
        <x-wm.button :href="route('purchases.plan')" variant="outline">Agrupar por proveedor</x-wm.button>
    <a class="button button-orange wm-action" href="{{ route('purchases.create') }}"><x-wm.icon name="plus" /> Nueva compra</a></div>
</section>
@if ($filters['late'] ?? false)
    <div class="wm-doctor-actions">Solo entregas vencidas <x-wm.button :href="route('purchases.index')" variant="outline">Ver todas</x-wm.button></div>
@endif
@if ($late)
    <div class="wm-aging"><strong>Entregas fuera de la fecha pactada · {{ $late }}</strong>
        <x-wm.button :href="route('purchases.index', ['late' => 1])" variant="outline" size="sm">Revisar vencidas</x-wm.button>
    </div>
@endif
@if ($agingCount)
    <div class="wm-aging">
        <strong>Órdenes aún por recibir con 7 días o más · {{ $agingCount }}</strong>
        <x-wm.button :href="route('purchases.index', ['age' => 7])" variant="outline" size="sm">Revisar pendientes</x-wm.button>
    </div>
@endif
<x-wm.disclosure label="Filtrar órdenes" :fields="['supplier_id', 'status', 'reference', 'product', 'from', 'to', 'age']">
    <form method="GET" action="{{ route('purchases.index') }}" class="purchase-order-filters grid grid-cols-1 items-start gap-4 md:grid-cols-2 xl:grid-cols-7">
        <label for="purchase-filter-supplier">Proveedor
            <select class="wm-control" id="purchase-filter-supplier" name="supplier_id">
                <option value="">Todos los proveedores</option>
                @foreach ($suppliers as $supplier)
                    <option value="{{ $supplier->id }}" @selected(($filters['supplier_id'] ?? '') == $supplier->id)>{{ $supplier->name }}</option>
                @endforeach
            </select>
        </label>
        @if ($filters['late'] ?? false)
            <input type="hidden" name="late" value="1">
        @endif
        <label for="purchase-filter-status">Estado
            <select class="wm-control" id="purchase-filter-status" name="status">
                <option value="">Todos los estados</option>
                <option value="cancelled" @selected(($filters['status'] ?? '') === 'cancelled')>Cancelada</option>
                <option value="pending" @selected(($filters['status'] ?? '') === 'pending')>Pendiente</option>
                <option value="partially_received" @selected(($filters['status'] ?? '') === 'partially_received')>Parcialmente recibida</option>
                <option value="received" @selected(($filters['status'] ?? '') === 'received')>Recibida</option>
            </select>
        </label>
        <label>Antigüedad de pedidos abiertos
            <select name="age" class="wm-control">
                <option value="">Sin límite de antigüedad</option>
                @foreach ([7, 15, 30] as $age)
                    <option value="{{ $age }}" @selected(($filters['age'] ?? '') == $age)>{{ $age }} días o más</option>
                @endforeach
            </select>
        </label>
        <label for="purchase-filter-reference">Referencia
            <input class="wm-control" id="purchase-filter-reference" type="search" name="reference" maxlength="80" value="{{ $filters['reference'] ?? '' }}" placeholder="Buscar referencia…">
        </label>
        <label for="purchase-filter-product">Producto o SKU
            <input class="wm-control" id="purchase-filter-product" type="search" name="product" maxlength="100" value="{{ $filters['product'] ?? '' }}" placeholder="Nombre o código SKU…">
        </label>
        <label for="purchase-filter-from">Desde
            <input class="wm-control" id="purchase-filter-from" type="date" name="from" value="{{ $filters['from'] ?? '' }}">
        </label>
        <label for="purchase-filter-to">Hasta
            <input class="wm-control" id="purchase-filter-to" type="date" name="to" value="{{ $filters['to'] ?? '' }}">
        </label>
        <div class="filter-actions flex min-w-0 flex-wrap items-center gap-2 pt-2">
            <button class="button button-dark wm-action" type="submit">Aplicar filtros</button>
            <a class="button quiet wm-action" href="{{ route('purchases.index') }}">Limpiar</a>
        </div>
    </form>
</x-wm.disclosure>

<section class="panel panel-table rounded-2xl border border-wm-border bg-wm-panel shadow-lg shadow-black/10 p-5 sm:p-6">
    <div class="section-heading mb-5 flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
        <div><h2>Compras registradas</h2><p class="muted section-subtitle text-wm-muted">{{ $orders->total() }} órdenes encontradas</p></div>
        <a class="button button-orange wm-action" href="{{ route('purchases.export', request()->only(['late', 'age', 'supplier_id', 'status', 'reference', 'product', 'from', 'to'])) }}">Descargar compras CSV</a>
    </div>
    <div class="table-scroll max-w-full overflow-x-auto rounded-xl border border-wm-border bg-wm-panel"><table>
        <thead><tr><th>Orden</th><th>Proveedor</th><th>Referencia</th><th>Productos</th><th>Estado</th><th>Fecha</th><th>Acción</th></tr></thead>
        <tbody>
        @forelse ($orders as $order)
            <tr>
                <td><strong>#{{ $order->id }}</strong></td>
                <td>{{ $order->supplier->name }}</td>
                <td>{{ $order->reference ?: '—' }}</td>
                <td>{{ $order->items_count }}</td>
                <td><x-wm.purchase-status :status="$order->cancelled_at ? 'cancelled' : $order->status" />
                    @if ($order->promised_on && ! $order->cancelled_at)
                        <small class="movement-sku">{{ $order->status !== 'received' && $order->promised_on < today()->toDateString() ? 'Vencida' : 'Pactada' }} · {{ $order->promised_on }}</small>
                    @endif</td>
                <td>{{ $order->created_at?->format('d/m/Y') }}
                    @if (! $order->cancelled_at && $order->status !== 'received' && $order->created_at)
                        @php($ageDays = (int) $order->created_at->startOfDay()->diffInDays(today()))
                        <small class="movement-sku">{{ $ageDays === 0 ? 'Creada hoy' : ($ageDays === 1 ? 'Hace 1 día' : 'Hace '.$ageDays.' días') }}</small>
                    @endif
                </td>
                <td><x-wm.button :href="route('purchases.show', $order)" variant="outline" size="sm">Ver detalle</x-wm.button></td>
            </tr>
        @empty
            <tr><td colspan="7" class="empty">No hay órdenes que coincidan con la consulta.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    <div class="pagination-wrap">{{ $orders->links() }}</div>
</section>
@endsection
