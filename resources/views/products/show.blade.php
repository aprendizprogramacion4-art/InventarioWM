@extends('layouts.app')
@section('title', $product->name.' | Inventario WM')
@section('content')
<nav class="wm-crumb" aria-label="Ruta de navegación">
    <x-wm.button :href="route('dashboard', $catalogFilters).'#productos'" variant="outline" size="sm"><x-wm.icon name="arrow-left" /> Inventario</x-wm.button> / <span aria-current="page">Ficha del producto</span>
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
            <a class="button button-outline" href="{{ route('warehouse.ledger', $product) }}">Kardex valorizado</a>
            <a class="button button-outline" href="{{ route('products.edit', ['product' => $product] + $catalogFilters) }}">Editar producto</a>
        @endif
    </div>
    <div class="wm-stats">
        <div><span>Existencias</span><strong>{{ $product->stock }}</strong><small>Mínimo {{ $product->minimum_stock }}</small></div>
        <div><span>Entradas</span><strong>{{ $incoming }}</strong><small>Últimos 30 días</small></div>
        <div><span>Salidas</span><strong>{{ $outgoing }}</strong><small>Últimos 30 días</small></div>
    </div>
    <div class="wm-doctor-actions">
        <strong>{{ $product->stock - $heldUnits }} libres · {{ $heldUnits }} reservadas</strong>
        @if (\App\Services\EmployeeModules::allows('reservations.store'))
            <x-wm.button :href="route('reservations.index', ['product' => $product->id]).'#solicitar'" variant="outline">Solicitar unidades</x-wm.button>
        @endif
    </div>
    @php
        $labelCode = preg_match('/^[A-Z0-9_-]{1,20}$/D', (string) $product->sku) ? $product->sku : 'WM:'.$product->id;
    @endphp
    <details class="wm-labels" data-label-code="{{ $labelCode }}">
        <summary>Códigos de barras, QR y etiquetas</summary>
        <p>Los dos códigos abren esta ficha al leerlos en el campo del inventario. Imprime a escala real en papel A4.</p>
        <div class="wm-label-actions">
            <label>Copias <input class="wm-control" type="number" min="1" max="60" value="1" required></label>
            <button type="button" class="button button-dark" disabled>Imprimir etiquetas</button>
        </div>
        <p role="status">Para activar las etiquetas, carga los recursos compilados del aplicativo.</p>
        <div class="wm-sticker">
            <strong>{{ $product->name }}</strong>
            <canvas aria-label="Código de barras Code 128"></canvas>
            <canvas aria-label="Código QR"></canvas>
            <span>{{ $product->sku }} @if ($labelCode !== $product->sku) · {{ $labelCode }} @endif</span>
        </div>
    </details>
    @if (is_file(public_path('build/manifest.json')) || is_file(public_path('hot')))
        @push('scripts')
            @vite('resources/js/labels.js')
        @endpush
    @endif
    <h2>Reposición sugerida para 7 días</h2>
    <p><strong>{{ $reorder }} unidades</strong> para conservar el mínimo si se mantiene el promedio de salidas de los últimos 30 días. Revisa las compras pendientes antes de pedir.</p>
    <h2>Últimos movimientos</h2>
    @forelse ($recent as $movement)
        <div class="wm-rank"><span>{{ $movement->created_at->format('d/m/Y H:i') }} · {{ $movement->type === 'entry' ? 'Entrada' : 'Salida' }}</span><strong>{{ $movement->quantity }}</strong></div>
    @empty
        <p>Sin movimientos registrados.</p>
    @endforelse
    <x-wm.button :href="route('movements.index', ['product_id' => $product->id])" variant="outline">Ver historial completo</x-wm.button>
    @if ($orders !== null)
        <x-wm.button :href="route('purchases.costs', $product)" variant="outline">Historial y comparación de costos</x-wm.button>
        <details>
            <summary>Historial de costo del catálogo · últimos 20 registros</summary>
            @foreach ($costHistory as $cost)
                <p>{{ $cost->created_at }} · $ {{ number_format($cost->cents / 100, 2, ',', '.') }} COP</p>
            @endforeach
        </details>
        <h2>Últimas órdenes de compra</h2>
        @forelse ($orders as $line)
            <x-wm.button class="wm-rank" variant="outline" size="sm" :href="route('purchases.show', $line->purchase_order_id)">
                <span>{{ $line->order->reference ?: 'Orden #'.$line->purchase_order_id }}</span>
                <span>{{ $line->order->cancelled_at ? 'Cancelada' : $line->quantity_received.' de '.$line->quantity.' recibidas' }}</span>
            </x-wm.button>
        @empty
            <p>Sin órdenes de compra.</p>
        @endforelse
    @endif
</section>
@endsection
