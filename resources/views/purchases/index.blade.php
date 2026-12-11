@extends('layouts.app')
@section('title', 'Compras | Inventario WM')
@section('content')
<section class="page-heading flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
    <div><p class="eyebrow">Abastecimiento / Proveedores</p><h1>Órdenes de compra</h1><p class="muted text-wm-muted">Consulta los pedidos y registra los artículos a medida que los recibas.</p></div>
    <a class="button button-orange wm-action" href="{{ route('purchases.create') }}">＋ Nueva compra</a>
</section>
<section class="panel filter-panel rounded-2xl border border-wm-border bg-wm-panel shadow-lg shadow-black/10 p-5 sm:p-6">
    <div class="panel-heading mb-5 flex items-center gap-3"><div class="panel-heading-icon icon-orange">⌕</div><div><p class="eyebrow">Consulta de pedidos</p><h2>Filtrar órdenes</h2></div></div>
    <form method="GET" action="{{ route('purchases.index') }}" class="purchase-order-filters grid grid-cols-1 items-start gap-4 md:grid-cols-2 xl:grid-cols-7">
        <label for="purchase-filter-supplier">Proveedor
            <select class="wm-control" id="purchase-filter-supplier" name="supplier_id">
                <option value="">Todos los proveedores</option>
                @foreach ($suppliers as $supplier)
                    <option value="{{ $supplier->id }}" @selected(($filters['supplier_id'] ?? '') == $supplier->id)>{{ $supplier->name }}</option>
                @endforeach
            </select>
        </label>
        <label for="purchase-filter-status">Estado
            <select class="wm-control" id="purchase-filter-status" name="status">
                <option value="">Todos los estados</option>
                <option value="pending" @selected(($filters['status'] ?? '') === 'pending')>Pendiente</option>
                <option value="partially_received" @selected(($filters['status'] ?? '') === 'partially_received')>Parcialmente recibida</option>
                <option value="received" @selected(($filters['status'] ?? '') === 'received')>Recibida</option>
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
</section>

<section class="panel panel-table rounded-2xl border border-wm-border bg-wm-panel shadow-lg shadow-black/10 p-5 sm:p-6">
    <div class="section-heading mb-5 flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
        <div><p class="eyebrow">Seguimiento</p><h2>Compras registradas</h2><p class="muted section-subtitle text-wm-muted">{{ $orders->total() }} órdenes encontradas</p></div>
        <a class="button button-orange wm-action" href="{{ route('purchases.export', request()->only(['supplier_id', 'status', 'reference', 'product', 'from', 'to'])) }}">Descargar compras CSV</a>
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
                <td>{{ ['pending' => 'Pendiente', 'partially_received' => 'Parcialmente recibida', 'received' => 'Recibida'][$order->status] ?? $order->status }}</td>
                <td>{{ $order->created_at?->format('d/m/Y') }}</td>
                <td><a href="{{ route('purchases.show', $order) }}">Ver detalle</a></td>
            </tr>
        @empty
            <tr><td colspan="7" class="empty">Todavía no hay órdenes de compra.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    <div class="pagination-wrap">{{ $orders->links() }}</div>
</section>
@endsection
