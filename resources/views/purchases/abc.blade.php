@extends('layouts.app')
@section('title', 'Clasificación ABC | Inventario WM')
@section('content')
<section class="page-heading"><h1>Clasificación ABC</h1><x-wm.button :href="route('dashboard')" variant="outline">Inventario</x-wm.button></section>
<section class="panel wm-analysis">
    <h2>Valor del inventario al costo</h2>
    <p>Ordenamos de mayor a menor valor. A reúne los productos hasta alcanzar el 80 % del total, B hasta el 95 % y C el resto. El producto que cruza un límite pertenece al grupo que completa. Los artículos sin valor quedan en C.</p>
    <nav class="wm-doctor-actions" aria-label="Filtrar por clase">
        @foreach ([null, 'A', 'B', 'C'] as $key)
            <x-wm.button :href="route('inventory.abc', ['grade' => $key])" :variant="$grade === $key ? 'dark' : 'outline'" :aria-current="$grade === $key ? 'page' : null">{{ $key ?? 'Todas' }}</x-wm.button>
        @endforeach
    </nav>
    <div class="table-scroll"><table>
        <thead><tr><th>Clase</th><th>Producto</th><th>Unidades</th><th>Valor (COP)</th><th>Participación</th><th>Acumulado global</th></tr></thead>
        <tbody>
        @forelse ($products as $row)
            <tr><td><strong>{{ $row->grade }}</strong></td>
                <td><a class="button button-outline wm-action" href="{{ route('products.show', $row->id) }}">{{ $row->name }} · {{ $row->sku }}</a></td>
                <td>{{ $row->stock }}</td><td>$ {{ number_format($row->cents / 100, 2, ',', '.') }}</td>
                @foreach ([$row->cents, $row->running] as $amount)
                    <td>{{ $row->total ? number_format($amount * 100 / $row->total, 2, ',', '.').' %' : 'Sin valor' }}</td>
                @endforeach
            </tr>
        @empty
            <tr><td colspan="6">No hay productos en esta clasificación.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    {{ $products->links() }}
</section>
@endsection
