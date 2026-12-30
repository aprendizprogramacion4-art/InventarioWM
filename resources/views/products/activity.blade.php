@php
    $scale = max(1, max(array_column($series, 'in')), max(array_column($series, 'out')));
    $format = fn ($value) => number_format($value, 0, ',', '.');
    $min = min(0, min(array_column($series, 'net')));
    $max = max(0, max(array_column($series, 'net')));
    $y = fn ($n) => 94 - 88 * ($n - $min) / max(1, $max - $min);
    $step = 630 / $days;
@endphp
<div class="wm-activity-body">
    <div class="wm-stats">
        @foreach ([['Entradas', $incoming, $previousIn], ['Salidas', $outgoing, $previousOut], ['Cambio neto', $incoming - $outgoing, $previousIn - $previousOut]] as [$label, $total, $previous])
            <div><span>{{ $label }}</span><strong>{{ $format($total) }}</strong><small>Antes {{ $format($previous) }}</small>
                <small class="wm-change">{{ $total > $previous ? 'Subió' : ($total < $previous ? 'Bajó' : 'Sin cambio') }}
                    @if ($total !== $previous)
                        {{ $format(abs($total - $previous)) }} uds.
                        @if ($label !== 'Cambio neto' && $previous > 0)
                            ({{ number_format(100 * abs($total - $previous) / $previous, 1, ',', '.') }} %)
                        @endif
                    @endif
                </small></div>
        @endforeach
    </div>
    <p>Unidades del {{ $start->format('d/m/Y') }} al {{ $today->format('d/m/Y') }} frente a los {{ $days }} días anteriores.</p>
    @if ($incoming || $outgoing || $closing)
        <div class="wm-plot">
            <label class="wm-day-picker">Explorar por día
                <input type="range" min="0" max="{{ $days - 1 }}" value="{{ $days - 1 }}" data-days-series="{{ json_encode($series) }}">
                <output aria-live="polite"></output>
            </label>
            <div class="wm-legend"><span>Entradas</span><span>Salidas</span> · Máximo diario {{ $format($scale) }}</div>
            <svg viewBox="0 0 630 112" aria-hidden="true">
                <rect data-day-marker x="0" y="0" width="{{ $step }}" height="112" fill="currentColor" opacity=".12"/>
                @foreach ($series as $i => $point)
                    @foreach (['in', 'out'] as $offset => $field)
                        @php($height = 104 * $point[$field] / $scale)
                        <rect x="{{ ($i + .08 + .44 * $offset) * $step }}" y="{{ 108 - $height }}" width="{{ .39 * $step }}" height="{{ $height }}" class="wm-{{ $field }}">
                            <title>{{ $point['date'] }} · {{ $field === 'in' ? 'Entradas' : 'Salidas' }} {{ $point[$field] }}</title>
                        </rect>
                    @endforeach
                @endforeach
            </svg>
            <div class="wm-axis"><span>{{ $series[0]['date'] }}</span><span>{{ $series[intdiv($days, 2)]['date'] }}</span><span>{{ $series[$days - 1]['date'] }}</span></div>
            <strong>Existencias estimadas al cierre de cada día</strong>
            @if ($opening < 0 || min(array_column($series, 'stock')) < 0)
                <p role="status">El historial no permite reconstruir todos los saldos. Verifica los datos antes de usar esta estimación.</p>
            @endif
            <p>Se reconstruyen desde el saldo actual y los movimientos registrados. No equivalen a un conteo físico.</p>
            <svg viewBox="0 0 630 100" aria-hidden="true">
                <line x1="0" x2="630" y1="{{ $y(0) }}" y2="{{ $y(0) }}" stroke="currentColor" stroke-dasharray="4 4" opacity=".5"/>
                <circle data-min="{{ $min }}" data-range="{{ max(1, $max - $min) }}" data-stock-marker cx="630" cy="{{ $y($incoming - $outgoing) }}" r="4" fill="var(--ui-accent)"/>
                <polyline points="0,{{ $y(0) }} @foreach ($series as $i => $point){{ ($i + 1) * $step }},{{ $y($point['net']) }} @endforeach" fill="none" stroke="var(--ui-accent)" stroke-width="3"/>
            </svg>
            <div class="wm-axis"><span>Inicio {{ $format($opening) }}</span><span>Final {{ $format($closing) }}</span></div>
        </div>
        <details>
            <summary>Ver cifras por día</summary>
            <div class="table-scroll wm-days" tabindex="0">
                <table><thead><tr><th>Fecha</th><th>Entradas</th><th>Salidas</th><th>Neto acumulado</th><th>Saldo estimado</th></tr></thead>
                    <tbody>
                        @foreach (array_reverse($series) as $point)
                            <tr><td>{{ $point['date'] }}</td><td>{{ $format($point['in']) }}</td><td>{{ $format($point['out']) }}</td><td>{{ $format($point['net']) }}</td><td>{{ $format($point['stock']) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    @else
        <p>No hubo movimientos durante estos días. Prueba con otro período.</p>
    @endif
    @if ($top->isNotEmpty())
        <h3>Productos con más unidades de salida</h3>
        @foreach ($top as $item)
            <x-wm.button class="wm-rank" variant="outline" size="sm" :href="route('movements.index', ['product_id' => $item->product_id, 'from' => $start->toDateString(), 'to' => $today->toDateString(), 'type' => 'exit'])">
                <span>{{ $item->product?->name }} · {{ $item->product?->sku }}</span><strong>{{ $format($item->units) }}</strong>
            </x-wm.button>
        @endforeach
    @endif
    <p>Productos registrados antes del período sin movimientos durante estos días <strong>{{ $format($idle) }}</strong></p>
</div>
