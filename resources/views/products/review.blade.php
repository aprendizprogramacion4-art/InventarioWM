@extends('layouts.app')
@section('title', 'Revisión del catálogo | Inventario WM')
@section('content')
<section class="page-heading">
    <div><h1>Revisión del catálogo</h1><p class="muted">Consulta los artículos que requieren revisión sin modificar sus existencias.</p></div>
    <x-wm.button :href="route('dashboard').'#productos'" variant="outline">Volver al catálogo</x-wm.button>
</section>
<nav class="movement-period" aria-label="Revisar productos">
    @foreach ([30, 60, 90] as $period)
        @php($active = $mode === 'idle' && $days === $period)
        <x-wm.button :href="route('products.review', ['days' => $period])" :variant="$active ? 'dark' : 'outline'" :aria-current="$active ? 'page' : null">Sin movimiento · {{ $period }} días</x-wm.button>
    @endforeach
    <x-wm.button :href="route('products.review', ['mode' => 'duplicates'])" :variant="$mode === 'duplicates' ? 'dark' : 'outline'" :aria-current="$mode === 'duplicates' ? 'page' : null">Posibles duplicados</x-wm.button>
</nav>
<section class="panel wm-insights wm-review">
    <h2>{{ $mode === 'idle' ? 'Sin movimiento' : 'Posibles duplicados' }} · Página {{ $products->currentPage() }}</h2>
    @if ($mode === 'idle')
        @if (request()->boolean('stocked'))
            <p>Solo se muestran productos con existencias positivas. Selecciona otro período para quitar este filtro.</p>
        @endif
        <p>Productos creados antes del {{ $start->format('d/m/Y') }} sin entradas ni salidas desde esa fecha. Incluye los que nunca tuvieron movimientos.</p>
    @else
        <p>Se agrupan nombres iguales al ignorar mayúsculas y espacios repetidos. Compara el SKU y la categoría antes de decidir si son artículos distintos.</p>
    @endif
    <div class="table-scroll"><table>
        <thead><tr><th>Producto</th><th>SKU</th><th>Categoría</th><th>Existencias</th><th>{{ $mode === 'idle' ? 'Último movimiento' : 'Con el mismo nombre' }}</th><th>Acción</th></tr></thead>
        <tbody>
        @forelse ($products as $item)
            <tr>
                <td><x-wm.button :href="route('products.show', $item)" size="sm" variant="outline">{{ $item->name }}</x-wm.button></td>
                <td>{{ $item->sku }}</td><td>{{ $item->category }}</td><td>{{ $item->stock }}</td>
                <td>{{ $mode === 'duplicates' ? $item->copies : ($item->movements_max_created_at ? \Carbon\Carbon::parse($item->movements_max_created_at)->format('d/m/Y') : 'Sin registros') }}</td>
                <td><x-wm.button :href="route('movements.index', ['product_id' => $item->id])" variant="outline" size="sm">Ver historial</x-wm.button></td>
            </tr>
        @empty
            <tr><td colspan="6">No se encontraron productos para esta revisión.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    @if ($products->hasPages())
        <nav aria-label="Páginas del catálogo">
            @if ($products->previousPageUrl())<x-wm.button :href="$products->previousPageUrl()" variant="outline" size="sm">Anterior</x-wm.button>@endif
            @if ($products->nextPageUrl())<x-wm.button :href="$products->nextPageUrl()" variant="outline" size="sm">Siguiente</x-wm.button>@endif
        </nav>
    @endif
</section>
@endsection
