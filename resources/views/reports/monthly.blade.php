@extends('layouts.app')
@section('title', 'Comparativa mensual | Inventario WM')
@section('content')
<section class="page-heading">
    <div><h1>Comparativa mensual</h1></div>
    <a class="button button-outline" href="{{ route('reports.index') }}">Volver a informes</a>
</section>
<section class="panel wm-insights wm-monthly">
    <form method="GET" action="{{ route('reports.monthly') }}">
        <label>Mes de análisis <input class="wm-control" name="month" type="month" value="{{ $month }}" required max="{{ today()->format('Y-m') }}"></label>
        <label>Periodo de comparación
            <select class="wm-control" name="comparison">
                <option value="full" @selected(! $equalDays)>Mes anterior completo</option>
                <option value="equal" @selected($equalDays)>Mismo número de días</option>
            </select>
        </label>
        <button type="submit" class="button button-dark"><x-wm.icon name="chart-column" /> Comparar</button>
    </form>
    <div class="wm-date-ranges">
        <div>Mes anterior<strong>{{ $previous->format('d/m/Y') }} – {{ $previousEnd->subDay()->format('d/m/Y') }}</strong></div>
        <div>Mes seleccionado<strong>{{ $start->format('d/m/Y') }} – {{ $end->subDay()->format('d/m/Y') }}</strong></div>
    </div>
    @if ($equalDays)
        <p>Se compara {{ $end->subDay()->day === 1 ? 'el primer día' : 'el periodo del día 1 al '.$end->subDay()->day }} de cada mes.</p>
    @elseif ($end->lt($start->addMonth()))
        <p>El mes seleccionado aún está en curso. Elige «Mismo número de días» para comparar periodos de igual duración.</p>
    @endif
    @if (! array_sum($metrics['Entradas']) && ! array_sum($metrics['Salidas']))
        <p role="status">No se registraron entradas ni salidas en estos periodos.</p>
    @endif
    @foreach ($metrics as $label => [$before, $now])
        @php($delta = $now - $before)
        <article class="wm-comparison">
            <h2>{{ $label }}</h2>
            @foreach ([[$previous, $before], [$start, $now]] as [$date, $value])
                <div>
                    <span>{{ $date->format('m/Y') }}</span>
                    <meter aria-label="{{ $label }} {{ $date->format('m/Y') }}" min="0" max="{{ max(1, abs($before), abs($now)) }}" value="{{ abs($value) }}" aria-valuetext="{{ $value }} unidades"></meter>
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
