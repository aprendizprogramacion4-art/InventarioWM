@extends('layouts.app')
@section('title', 'Kardex | Inventario WM')
@section('content')
<section class="panel wm-hub">
    <div class="wm-dock"><a href="{{ route('warehouse.index') }}">Control de bodega</a><a href="{{ route('products.show',$product) }}">Ficha</a></div>
    <h1>Kardex valorizado · {{ $product->name }}</h1>
    @if ($gap)
        <p role="alert">Hay saldos discontinuos. Concilia los movimientos antes de valorar este producto.</p>
    @else
        <p>Promedio ponderado móvil en COP. Cada entrada toma el costo de catálogo al registrarse. Los saldos y entradas anteriores a la actualización usan el costo de referencia al migrar. Un costo sin registrar se toma como cero.</p>
        <h2>{{ $product->stock }} uds. · Promedio $ {{ number_format($average/100,2,',','.') }} · Saldo $ {{ number_format($product->stock*$average/100,2,',','.') }}</h2>
        <p>{{ $missing ? 'Valor incompleto por costos faltantes' : ($estimated ? 'Valor estimado' : 'Costo de catálogo registrado') }} · Últimos 100 movimientos, del más reciente al más antiguo.</p>
        <div class="table-scroll"><table>
            <thead><tr><th>Movimiento</th><th>Unidades</th><th>Importe</th><th>Promedio</th><th>Saldo</th><th>Valor</th><th>Base</th></tr></thead>
            <tbody>
            @foreach (array_reverse($rows) as $row)
                @php
                    $m = $row['movement'];
                @endphp
                <tr><td>#{{ $m->id }} · {{ $m->created_at }}<br>{{ $m->created_by }}</td><td>{{ $m->type === 'entry' ? '+' : '-' }}{{ $m->quantity }}</td>
                <td>{{ number_format($row['amount']/100,2,',','.') }}</td><td>{{ number_format($row['average']/100,2,',','.') }}</td>
                <td>{{ $m->stock_after }}</td><td>{{ number_format($row['value']/100,2,',','.') }}</td><td>{{ $row['missing'] ? 'Incompleta' : ($row['estimated'] ? 'Estimada' : 'Catálogo') }}</td></tr>
            @endforeach
            </tbody>
        </table></div>
    @endif
</section>
@endsection
