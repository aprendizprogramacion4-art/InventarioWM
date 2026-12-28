@extends('layouts.app')
@section('title', 'Comparativa mensual | Inventario WM')
@section('content')
<section class="page-heading">
    <div><p class="eyebrow">Informes / Movimientos</p><h1>Comparativa mensual</h1></div>
    <a class="button button-outline" href="{{ route('reports.index') }}">Volver a informes</a>
</section>
<section class="panel wm-insights">
    <form method="GET" action="{{ route('reports.monthly') }}">
        <label>Mes de análisis <input class="wm-control" name="month" type="month" value="{{ $month }}" required max="{{ today()->format('Y-m') }}"></label>
        <button class="button button-dark">Comparar</button>
    </form>
    <p>Unidades del {{ $start->format('d/m/Y') }} al {{ $end->subDay()->format('d/m/Y') }} frente al mes anterior completo.
        @if ($end->lt($start->addMonth())) El mes seleccionado aún está en curso. @endif
    </p>
    @foreach ($metrics as $label => [$before, $now])
        @php($delta = $now - $before)
        <article class="wm-comparison">
            <h2>{{ $label }}</h2>
            @foreach ([[$previous, $before], [$start, $now]] as [$date, $value])
                <div>
                    <span>{{ $date->format('m/Y') }}</span>
                    <meter aria-label="{{ $label }} {{ $date->format('m/Y') }}" min="0" max="{{ max(1, abs($before), abs($now)) }}" value="{{ abs($value) }}"></meter>
                    <b>{{ number_format($value, 0, ',', '.') }}</b>
                </div>
            @endforeach
            <p>Diferencia <strong>{{ $delta > 0 ? '+' : '' }}{{ number_format($delta, 0, ',', '.') }}</strong>
                @if ($label === 'Cambio neto') · Barras en valor absoluto
                @elseif ($before > 0) · {{ number_format(100 * $delta / $before, 1, ',', '.') }} %
                @else · Sin base porcentual @endif
            </p>
        </article>
    @endforeach
</section>
@endsection
