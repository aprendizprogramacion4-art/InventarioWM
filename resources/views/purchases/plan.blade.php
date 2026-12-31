@extends('layouts.app')
@section('title', 'Agrupar por proveedor | Inventario WM')
@section('content')
<section class="page-heading"><h1>Agrupar por proveedor</h1><x-wm.button :href="route('purchases.index')" variant="outline">Volver a compras</x-wm.button></section>
<section class="panel wm-analysis">
    @if ($suppliers->isEmpty())
        <p>Registra un proveedor y asígnalo a los productos del catálogo para empezar.</p>
    @else
        <form method="get" class="wm-doctor-actions">
            <label>Proveedor
                <select class="wm-control" name="supplier" required>
                    <option value="">Elige un proveedor</option>
                    @foreach ($suppliers as $option)
                        <option value="{{ $option->id }}" @selected($supplier == $option->id)>{{ $option->name }}</option>
                    @endforeach
                </select>
            </label>
            <button class="button button-dark">Buscar faltantes</button>
        </form>
    @endif
    @if ($products)
        <p>Marca hasta cinco productos de esta página. Descontamos las unidades libres y las compras por recibir del objetivo a siete días o del mínimo, el mayor de los dos.</p>
        <form data-plan action="{{ route('purchases.create') }}" method="get">
            <input type="hidden" name="group" value="{{ $supplier }}">
            <div class="table-scroll"><table>
                <thead><tr><th>Producto</th><th>Disponible</th><th>Por recibir</th><th>Falta por pedir</th></tr></thead>
                <tbody>
                @forelse ($products as $item)
                    <tr><td><label><input type="checkbox" name="products[]" value="{{ $item->id }}"> {{ $item->name }} · {{ $item->sku }}</label></td>
                        <td>{{ $item->free_units }} libres de {{ $item->stock }}</td><td>{{ $item->incoming_units }}</td><td><strong>{{ $item->units_to_order }}</strong></td></tr>
                @empty
                    <tr><td colspan="4">No hay faltantes para este proveedor en esta página.</td></tr>
                @endforelse
                </tbody>
            </table></div>
            @if ($products->isNotEmpty())
                <output aria-live="polite"></output>
                <button class="button button-dark">Revisar pedido</button>
            @endif
        </form>
        {{ $products->links() }}
    @endif
</section>
@endsection
