@extends('layouts.app')
@section('title', $product->name.' | Inventario WM')
@section('content')
<nav class="wm-crumb" aria-label="Ruta de navegación">
    <a href="{{ route('dashboard', $catalogFilters) }}#productos">Inventario</a> / <span aria-current="page">Ficha del producto</span>
</nav>
<section class="panel wm-sheet">
    <div class="wm-facts">
        @if ($photo)
            <img width="144" height="144" src="data:{{ $photo->mime }};base64,{{ $photo->content }}" alt="Foto de {{ $product->name }}">
        @endif
        <div>
            <code>{{ $product->sku }}</code>
            <h1>{{ $product->name }}</h1>
            <p>{{ $product->category }} · {{ $product->supplier?->name ?? 'Sin proveedor' }}</p>
            <p>{{ $product->location ?: 'Sin ubicación asignada' }} · {{ $product->unit_label ?: 'Unidad' }}</p>
        </div>
        @if ($orders !== null)
            <a class="button button-outline" href="{{ route('products.edit', ['product' => $product] + $catalogFilters) }}">Editar producto</a>
        @endif
    </div>
    <div class="wm-stats">
        <div><span>Existencias</span><strong>{{ $product->stock }}</strong><small>Mínimo {{ $product->minimum_stock }}</small></div>
        <div><span>Entradas</span><strong>{{ $incoming }}</strong><small>Últimos 30 días</small></div>
        <div><span>Salidas</span><strong>{{ $outgoing }}</strong><small>Últimos 30 días</small></div>
    </div>
    <h2>Reposición sugerida para 7 días</h2>
    <p><strong>{{ $reorder }} unidades</strong> para conservar el mínimo si se mantiene el promedio de salidas de los últimos 30 días. Revisa las compras pendientes antes de pedir.</p>
    <h2>Últimos movimientos</h2>
    @forelse ($recent as $movement)
        <div class="wm-rank"><span>{{ $movement->created_at->format('d/m/Y H:i') }} · {{ $movement->type === 'entry' ? 'Entrada' : 'Salida' }}</span><strong>{{ $movement->quantity }}</strong></div>
    @empty
        <p>Sin movimientos registrados.</p>
    @endforelse
    <a href="{{ route('movements.index', ['product_id' => $product->id]) }}">Ver historial completo</a>
    @if ($orders !== null)
        <h2>Últimas órdenes de compra</h2>
        @forelse ($orders as $line)
            <a class="wm-rank" href="{{ route('purchases.show', $line->purchase_order_id) }}">
                <span>{{ $line->order->reference ?: 'Orden #'.$line->purchase_order_id }}</span>
                <span>{{ $line->quantity_received }} de {{ $line->quantity }} recibidas</span>
            </a>
        @empty
            <p>Sin órdenes de compra.</p>
        @endforelse
    @endif
</section>
@endsection
