@extends('layouts.app')
@section('title', 'Compras | Inventario WM')
@section('content')
<section class="page-heading">
    <div><p class="eyebrow">Abastecimiento / Proveedores</p><h1>Órdenes de compra</h1><p class="muted">Controla los pedidos y registra la mercancía cuando llegue a tu tienda.</p></div>
    <a class="button button-orange" href="{{ route('purchases.create') }}">＋ Nueva compra</a>
</section>
<section class="panel panel-table">
    <div class="section-heading"><div><p class="eyebrow">Seguimiento</p><h2>Compras registradas</h2><p class="muted section-subtitle">{{ $orders->total() }} órdenes en el sistema</p></div></div>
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
