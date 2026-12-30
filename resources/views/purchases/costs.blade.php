@extends('layouts.app')
@section('title', 'Costos de compra | Inventario WM')
@section('content')
<section class="page-heading"><h1>{{ $product->name }} · {{ $product->sku }}</h1><x-wm.button :href="route('products.show', $product)" variant="outline">Ficha del producto</x-wm.button></section>
<section class="panel wm-analysis">
    <h2>Evolución del costo unitario (COP)</h2>
    <p>Últimas doce recepciones de órdenes de compra, de la más antigua a la más reciente.</p>
    @foreach ($history as $point)
        <div class="wm-cost-row">
            <a class="button button-outline wm-action" href="{{ route('purchases.show', $point->id) }}">#{{ $point->id }} · {{ substr($point->received_at, 0, 10) }} · {{ $point->name }}</a>
            <meter aria-label="Costo en pesos, orden {{ $point->id }}" min="0" max="{{ max(1, $history->max('unit_cost')) }}" value="{{ $point->unit_cost }}"></meter>
            <strong>$ {{ number_format($point->unit_cost, 2, ',', '.') }}</strong>
        </div>
    @endforeach
    @if ($history->isEmpty())
        <p>Cuando recibas este producto en Compras aparecerán aquí los costos por proveedor.</p>
    @else
        <h2>Último costo recibido por proveedor (COP)</h2>
        <p>Compara las fechas antes de pedir una cotización. Los precios históricos pueden haber cambiado.</p>
        <div class="table-scroll"><table>
            <thead><tr><th>Proveedor</th><th>Recepción</th><th>Costo unitario</th></tr></thead>
            <tbody>
            @foreach ($prices as $price)
                <tr><td>{{ $price->name }}</td><td>{{ $price->received_at }}</td><td>$ {{ number_format($price->unit_cost, 2, ',', '.') }}</td></tr>
            @endforeach
            </tbody>
        </table></div>
        {{ $prices->links() }}
    @endif
</section>
@endsection
