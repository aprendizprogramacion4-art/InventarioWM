@extends('layouts.app')
@section('title', 'Compras | Inventario WM')
@section('content')
<section class="page-heading">
    <div><p class="eyebrow">Abastecimiento / Proveedores</p><h1>Órdenes de compra</h1><p class="muted">Controla los pedidos y registra la mercancía cuando llegue a tu tienda.</p></div>
    <a class="button button-orange" href="{{ route('purchases.create') }}">＋ Nueva compra</a>
</section>
<section class="panel filter-panel">
    <div class="panel-heading"><div class="panel-heading-icon icon-orange">⌕</div><div><p class="eyebrow">Consulta de pedidos</p><h2>Filtrar órdenes</h2></div></div>
    <form method="GET" action="{{ route('purchases.index') }}" class="purchase-order-filters">
        <label for="purchase-filter-supplier">Proveedor
            <select id="purchase-filter-supplier" name="supplier_id">
                <option value="">Todos los proveedores</option>
                @foreach ($suppliers as $supplier)
                    <option value="{{ $supplier->id }}" @selected(($filters['supplier_id'] ?? '') == $supplier->id)>{{ $supplier->name }}</option>
                @endforeach
            </select>
        </label>
        <label for="purchase-filter-status">Estado
            <select id="purchase-filter-status" name="status">
                <option value="">Todos los estados</option>
                <option value="pending" @selected(($filters['status'] ?? '') === 'pending')>Pendiente</option>
                <option value="partially_received" @selected(($filters['status'] ?? '') === 'partially_received')>Parcialmente recibida</option>
                <option value="received" @selected(($filters['status'] ?? '') === 'received')>Recibida</option>
            </select>
        </label>
        <label for="purchase-filter-reference">Referencia
            <input id="purchase-filter-reference" type="search" name="reference" maxlength="80" value="{{ $filters['reference'] ?? '' }}" placeholder="Buscar referencia…">
        </label>
        <label for="purchase-filter-from">Desde
            <input id="purchase-filter-from" type="date" name="from" value="{{ $filters['from'] ?? '' }}">
        </label>
        <label for="purchase-filter-to">Hasta
            <input id="purchase-filter-to" type="date" name="to" value="{{ $filters['to'] ?? '' }}">
        </label>
        <div class="filter-actions">
            <button class="button button-dark" type="submit">Aplicar filtros</button>
            <a class="button quiet" href="{{ route('purchases.index') }}">Limpiar</a>
        </div>
    </form>
</section>

<section class="panel panel-table">
    <div class="section-heading">
        <div><p class="eyebrow">Seguimiento</p><h2>Compras registradas</h2><p class="muted section-subtitle">{{ $orders->total() }} órdenes encontradas</p></div>
        <a class="button button-orange" href="{{ route('purchases.export', request()->only(['supplier_id', 'status', 'reference', 'from', 'to'])) }}">Descargar compras CSV</a>
    </div>
    <div class="table-scroll"><table>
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
