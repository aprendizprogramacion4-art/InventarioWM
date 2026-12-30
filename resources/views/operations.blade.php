@extends('layouts.app')
@section('title', 'Control operativo | Inventario WM')
@section('content')
<section class="page-heading"><h1>Control operativo</h1><x-wm.button :href="route('dashboard')" variant="outline">Inventario</x-wm.button></section>
<section class="panel wm-analysis">
    <nav class="wm-doctor-actions" aria-label="Revisar operaciones">
        @foreach (['lots' => 'Lotes y vencimientos', 'losses' => 'Bajas justificadas', 'history' => 'Línea de tiempo'] as $key => $label)
            <x-wm.button :href="route('operations', ['tab' => $key])" :variant="$tab === $key ? 'dark' : 'outline'" :aria-current="$tab === $key ? 'page' : null">{{ $label }}</x-wm.button>
        @endforeach
    </nav>
    @if ($tab === 'lots')
        <p>El saldo por lote usa solo movimientos etiquetados. Una salida sin lote o un ajuste por conteo puede generar diferencias. Verifica físicamente los saldos negativos o superiores a las existencias.</p>
    @elseif ($tab === 'losses')
        <p>Para registrar una baja elige Salida y selecciona Daño, Pérdida o Vencimiento. Explica el motivo y confirma la cantidad.</p>
        <x-wm.button :href="route('dashboard').'#registrar-movimiento'">Registrar movimiento</x-wm.button>
    @else
        <p>Movimientos, cambios de catálogo, creación y cancelación de órdenes, del más reciente al más antiguo.</p>
    @endif
    @forelse ($rows as $row)
        <article class="wm-event">
            @if ($tab === 'lots')
                <div><strong>{{ $row->name }} · {{ $row->sku }}</strong><p>Lote {{ $row->lot }} · Saldo {{ $row->balance }} · Existencias totales {{ $row->stock }}</p></div>
                <div>
                    @if ($row->balance < 0 || $row->balance > $row->stock)
                        <strong>Revisar saldo</strong>
                    @endif
                    @if (! $row->expiry)
                        Sin fecha
                    @elseif ($row->expiry < today()->toDateString())
                        <strong>Vencido · {{ $row->expiry }}</strong>
                    @elseif ($row->expiry <= today()->addDays(30)->toDateString())
                        <strong>Vence en 30 días o menos · {{ $row->expiry }}</strong>
                    @else
                        Vence el {{ $row->expiry }}
                    @endif
                </div>
                <x-wm.button :href="route('movements.index', ['product_id' => $row->id, 'lot' => $row->lot])" size="sm" variant="outline">Ver movimientos</x-wm.button>
            @elseif ($tab === 'losses')
                <div><strong>{{ $row->product->name }} · −{{ $row->quantity }}</strong><p>{{ App\Models\InventoryMovement::description($row) }}</p></div>
                <small>{{ $row->created_at }} · {{ $row->created_by }}</small>
            @else
                <div><strong>{{ ['movement' => 'Movimiento', 'audit' => 'Catálogo', 'order' => 'Compra', 'cancel' => 'Cancelación'][$row->kind] }}</strong>
                    <p>{{ $row->detail }}</p></div>
                <small>{{ $row->stamp }} · {{ $row->actor }}</small>
                @if (in_array($row->kind, ['order', 'cancel']))
                    <x-wm.button :href="route('purchases.show', $row->id)" size="sm" variant="outline">Ver orden</x-wm.button>
                @endif
            @endif
        </article>
    @empty
        <p>No hay registros para esta consulta.</p>
    @endforelse
    {{ $rows->links() }}
</section>
@endsection
