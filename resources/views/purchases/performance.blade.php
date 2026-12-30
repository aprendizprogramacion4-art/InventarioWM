@extends('layouts.app')
@section('title', 'Evaluación de proveedores | Inventario WM')
@section('content')
<section class="page-heading"><h1>Evaluación de proveedores</h1><x-wm.button :href="route('purchases.index')" variant="outline">Compras</x-wm.button></section>
<section class="panel wm-analysis">
    <h2>Tiempo hasta la recepción completa</h2>
    <p>Histórico de todas las órdenes. El plazo de referencia mide días desde la creación hasta la última recepción. La columna de fecha pactada compara por separado la fecha registrada en la orden con la última recepción. Se excluyen las compras canceladas.</p>
    <nav class="wm-doctor-actions" aria-label="Plazo de referencia">
        @foreach ([7, 15, 30] as $n)
            <x-wm.button :href="route('purchases.performance', ['days' => $n])" :variant="$days === $n ? 'dark' : 'outline'" :aria-current="$days === $n ? 'page' : null">{{ $n }} días</x-wm.button>
        @endforeach
    </nav>
    <p>El porcentaje solo incluye las órdenes completadas con fecha de recepción. Las parciales cuentan como abiertas.</p>
    <div class="table-scroll"><table>
        <thead><tr><th>Proveedor</th><th>Órdenes</th><th>Completadas con fecha</th><th>En {{ $days }} días o menos</th><th>En fecha pactada / con fecha</th><th>Promedio</th><th>Abiertas</th><th>Abiertas fuera de plazo</th></tr></thead>
        <tbody>
        @forelse ($suppliers as $row)
            <tr><td><a class="button button-outline wm-action" href="{{ route('purchases.index', ['supplier_id' => $row->id]) }}">{{ $row->name }}</a></td>
                <td>{{ $row->orders_count }}</td><td>{{ $row->completed }}</td>
                <td>{{ $row->completed ? number_format(100 * $row->timely / $row->completed, 1, ',', '.').' %' : 'Sin datos' }}</td>
                <td>{{ $row->dated_count ? $row->met_count.' de '.$row->dated_count : 'Sin fecha pactada' }}</td>
                <td>{{ $row->completed ? number_format($row->average_days, 1, ',', '.').' días' : 'Sin datos' }}</td>
                <td>{{ $row->open_count }}</td><td>{{ $row->late_count }}</td></tr>
        @empty
            <tr><td colspan="8">Aquí verás el desempeño al registrar tu primera orden.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    {{ $suppliers->links() }}
</section>
@endsection
