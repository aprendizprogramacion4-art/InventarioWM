@extends('layouts.app')
@section('title', 'Centro de notificaciones | Inventario WM')
@section('content')
<section class="page-heading">
    <div><h1>Centro de notificaciones</h1></div>
    <a href="{{ route('dashboard') }}" class="button button-outline">Volver al inventario</a>
</section>
<section class="panel wm-insights">
    <h2>Prioridades de reposición</h2>
    <p>Las unidades reservadas se excluyen del saldo libre. La reposición sugerida cubre 7 días según las salidas de los últimos 30 días o alcanza el mínimo, lo que sea mayor.
        @if ($admin)
            Para calcular cuánto falta por pedir, descontamos las unidades pendientes de recibir. Confirma la fecha de entrega antes de comprar.
        @endif
    </p>
    <nav aria-label="Prioridad de reposición">
        @foreach (['' => 'Todas', 'empty' => 'Agotados', 'low' => 'Stock bajo', 'risk' => 'Riesgo en 7 días'] as $key => $label)
            <x-wm.button :href="route('workspace.notifications', ['priority' => $key])"
                :variant="$priority === $key ? 'dark' : 'outline'"
                :aria-current="$priority === $key ? 'page' : null">{{ $label }}</x-wm.button>
        @endforeach
    </nav>
    @if ($priority === 'risk')
        <p class="wm-risk-note">Estos productos superan el mínimo, pero podrían agotarse en 7 días o menos. Los de menor cobertura aparecen primero.</p>
    @endif
    @forelse ($products as $item)
        @php($units = (int) $item->units)
        <article class="wm-priority" data-level="{{ $item->priority }}">
            <div>
                <strong>{{ ['empty' => 'Agotado', 'low' => 'Stock bajo', 'risk' => 'Riesgo en 7 días'][$item->priority] }}</strong>
                <h3><x-wm.button :href="route('products.show', $item)" variant="outline" size="sm">{{ $item->name }}</x-wm.button></h3>
                <small>{{ $item->sku }} · {{ $item->unit_label ?: 'Unidad' }}</small>
            </div>
            <div>Existencias <b>{{ $item->stock }}</b> · Libres <b>{{ $item->free_units }}</b> · Mínimo {{ $item->minimum_stock }}<br>Salidas en 30 días <b>{{ $units }}</b></div>
            <div>Cobertura estimada <b>{{ $item->free_units === 0 ? '0 días' : ($units ? number_format($item->free_units * 30 / $units, 1, ',', '.').' días' : 'Sin salidas') }}</b><br>
                <strong>Reposición sugerida · {{ $item->suggested_units }}</strong>
                @if ($admin)
                    <div class="wm-order-balance">
                        <span>Por recibir · {{ $item->incoming_units }}</span>
                        <strong>Falta por pedir · {{ $item->units_to_order }}</strong>
                        @if ($item->units_to_order > 0)
                            <x-wm.button :href="route('purchases.create', ['restock' => $item->id])" size="sm">
                                <x-wm.icon name="clipboard-list" /> Preparar compra
                            </x-wm.button>
                        @elseif ($item->incoming_units > 0)
                            <span>Las compras pendientes cubren la sugerencia.</span>
                        @else
                            <span>Sin unidades adicionales sugeridas.</span>
                        @endif
                    </div>
                @endif
            </div>
        </article>
    @empty
        @if ($products->currentPage() > 1)
            <p>Esta página ya no tiene productos.</p>
            <x-wm.button :href="$products->url(1)" variant="outline">Ir a la primera página</x-wm.button>
        @else
            <p>No hay productos con esta prioridad.</p>
        @endif
    @endforelse
    @if ($products->hasPages())
        <nav aria-label="Páginas de notificaciones">
            @if ($products->previousPageUrl())<x-wm.button rel="prev" :href="$products->previousPageUrl()" variant="outline" size="sm">Anterior</x-wm.button>@endif
            <span>Página {{ $products->currentPage() }}</span>
            @if ($products->nextPageUrl())<x-wm.button rel="next" :href="$products->nextPageUrl()" variant="outline" size="sm">Siguiente</x-wm.button>@endif
        </nav>
    @endif
</section>
@endsection
