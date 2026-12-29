@extends('layouts.app')
@section('title', 'Centro de notificaciones | Inventario WM')
@section('content')
<section class="page-heading">
    <div><p class="eyebrow">Inventario / Reposición</p><h1>Centro de notificaciones</h1></div>
    <a href="{{ route('dashboard') }}" class="button button-outline">Volver al inventario</a>
</section>
<section class="panel wm-insights">
    <h2>Prioridades de reposición</h2>
    <p>Estimación basada en las salidas de los últimos 30 días, incluido hoy. La sugerencia busca cubrir 7 días de salidas o alcanzar el mínimo, lo que sea mayor. Revisa las compras en camino antes de pedir.</p>
    <nav aria-label="Prioridad de reposición">
        @foreach (['' => 'Todas', 'empty' => 'Agotados', 'low' => 'Stock bajo', 'risk' => 'Riesgo en 7 días'] as $key => $label)
            <x-wm.button :href="route('workspace.notifications', ['priority' => $key])"
                :variant="$priority === $key ? 'dark' : 'outline'"
                :aria-current="$priority === $key ? 'page' : null">{{ $label }}</x-wm.button>
        @endforeach
    </nav>
    @forelse ($products as $item)
        @php
            $units = (int) $item->units;
            $order = max(0, max($item->minimum_stock, (int) ceil($units * 7 / 30)) - $item->stock);
        @endphp
        <article class="wm-priority" data-level="{{ $item->priority }}">
            <div>
                <strong>{{ ['empty' => 'Agotado', 'low' => 'Stock bajo', 'risk' => 'Riesgo en 7 días'][$item->priority] }}</strong>
                <h3><x-wm.button :href="route('products.show', $item)" variant="outline" size="sm">{{ $item->name }}</x-wm.button></h3>
                <small>{{ $item->sku }} · {{ $item->unit_label ?: 'Unidad' }}</small>
            </div>
            <div>Existencias <b>{{ $item->stock }}</b> · Mínimo {{ $item->minimum_stock }}<br>Salidas en 30 días <b>{{ $units }}</b></div>
            <div>Cobertura estimada <b>{{ $item->stock === 0 ? '0 días' : ($units ? number_format($item->stock * 30 / $units, 1, ',', '.').' días' : 'Sin salidas') }}</b><br>
                <strong>Reposición sugerida · {{ $order }}</strong>
            </div>
        </article>
    @empty
        <p>No hay productos con esta prioridad.</p>
    @endforelse
    <nav aria-label="Páginas de notificaciones">
        @if ($products->previousPageUrl())<x-wm.button rel="prev" :href="$products->previousPageUrl()" variant="outline" size="sm">Anterior</x-wm.button>@endif
        <span>Página {{ $products->currentPage() }}</span>
        @if ($products->nextPageUrl())<x-wm.button rel="next" :href="$products->nextPageUrl()" variant="outline" size="sm">Siguiente</x-wm.button>@endif
    </nav>
</section>
@endsection
