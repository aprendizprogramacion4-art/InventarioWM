@extends('layouts.app')
@section('title', 'Control de bodega | Inventario WM')
@section('content')
<section class="panel wm-hub">
    <div class="wm-dock"><h1>Control de bodega</h1><a href="{{ route('dashboard') }}">Inventario</a></div>
    <form method="get">
        <label>Comparación global<select name="days" class="wm-control">
            @foreach ([7,30,90] as $period)
                <option value="{{ $period }}" @selected($days === $period)>Últimos {{ $period }} días</option>
            @endforeach
        </select></label>
        <label>Proveedor para compras<select name="supplier" class="wm-control">
            <option value="">Todos</option>
            @foreach ($suppliers as $option)
                <option value="{{ $option->id }}" @selected($supplier == $option->id)>{{ $option->name }}</option>
            @endforeach
        </select></label>
        <label>Filtrar cobertura<input class="wm-control" placeholder="SKU, nombre o ubicación" name="term" value="{{ $term }}" maxlength="100"></label>
        <button class="button button-dark">Actualizar</button>
    </form>
    <p>Bodega completa · {{ $start->format('d/m/Y') }} a hoy (día en curso) frente a los {{ $days }} días anteriores.</p>
    <div class="wm-trends">
        @foreach (['entry'=>'Entradas','exit'=>'Salidas'] as $type => $label)
            @php
                $nowUnits = $stats[$type]->recent ?? 0;
                $prior = $stats[$type]->previous ?? 0;
            @endphp
            <article>
                <h2>{{ $label }}</h2><strong>{{ number_format($nowUnits,0,',','.') }} uds.</strong>
                <progress max="{{ max($prior,$nowUnits,1) }}" value="{{ $nowUnits }}"></progress>
                <p>Antes {{ $prior }} · Cambio {{ sprintf('%+d', $nowUnits-$prior) }} uds.</p>
            </article>
        @endforeach
    </div>
    <h2>Compra sugerida</h2>
    @if ($draft->isNotEmpty())
        <p>Hasta cinco faltantes del proveedor, priorizados por menor saldo libre. Incluye todo su catálogo y descuenta órdenes abiertas.</p>
        <form method="get" action="{{ route('purchases.create') }}">
            <input type="hidden" name="group" value="{{ $supplier }}">
            @foreach ($draft as $line)
                <label><span><input type="checkbox" checked name="products[]" value="{{ $line->id }}"> {{ $line->name }} · {{ $line->units_to_order }} uds.</span></label>
            @endforeach
            <button class="button button-dark">Preparar orden para revisar</button>
        </form>
    @else
        <p>{{ $supplier ? 'Sin faltantes por pedir para este proveedor.' : 'Elige un proveedor y actualiza para preparar una orden.' }}</p>
    @endif
    <h2>Cobertura y etiquetas</h2>
    <p>Proyección según unidades libres y salidas de los últimos 30 días, sin bajas ni devoluciones al proveedor. No cuenta entregas futuras.</p>
    <div class="wm-dock">
        <label>Copias por producto<input class="wm-control" type="number" min="1" max="10" value="1" required id="wm-copies"></label>
        <button class="button button-outline" id="wm-label-batch">PDF de etiquetas seleccionadas</button>
        <span role="status" id="wm-result"></span>
    </div>
    <div class="table-scroll"><table>
        <thead><tr><th><input type="checkbox" id="wm-all" aria-label="Seleccionar esta página"> Producto</th><th>Ubicación</th><th>Libres</th><th>Salidas</th><th>Agotamiento estimado</th></tr></thead>
        <tbody>
        @forelse ($products as $item)
            @php
                $coverage = $item->used_units ? (int) ceil(30 * $item->free_units / $item->used_units) : null;
            @endphp
            <tr><td>
                <input type="checkbox" data-sticker="{{ $item->id }}" data-name="{{ $item->name }}" data-sku="{{ $item->sku }}" data-location="{{ $item->location }}" aria-label="Etiqueta de {{ $item->name }}">
                <a href="{{ route('warehouse.ledger',$item) }}">{{ $item->name }}</a><br>{{ $item->sku }}
            </td><td>{{ $item->location ?: 'Pendiente' }}</td><td>{{ $item->free_units }}</td><td>{{ $item->used_units ?? 0 }}</td>
            <td>{{ $item->free_units <= 0 ? 'Agotado' : ($coverage === null ? 'Sin consumo' : ($coverage > 365 ? 'Más de un año' : $coverage.' días · '.today()->addDays($coverage)->format('d/m/Y'))) }}</td></tr>
        @empty
            <tr><td colspan="5">Sin productos para este filtro.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    {{ $products->links() }}
    <h2>Movimientos para revisar · Toda la bodega</h2>
    <p>Se señalan bajas y salidas de al menos cinco unidades que consumen la mitad o más del saldo anterior. Cada alerta requiere revisión.</p>
    @forelse ($alerts as $alert)
        <article><a href="{{ route('warehouse.ledger',$alert->product_id) }}">#{{ $alert->id }} · {{ $alert->name }}</a> · {{ $alert->created_at }} · {{ $alert->created_by }} · {{ $alert->quantity }} de {{ $alert->stock_before }} uds. · {{ \App\Models\InventoryMovement::REASONS[$alert->reason] ?? 'Salida' }}</article>
    @empty
        <p>Sin alertas en el periodo.</p>
    @endforelse
    {{ $alerts->links() }}
</section>
@if (is_file(public_path('build/manifest.json')) || is_file(public_path('hot')))
    @push('scripts')
        @vite('resources/js/warehouse.js')
    @endpush
@endif
@endsection
