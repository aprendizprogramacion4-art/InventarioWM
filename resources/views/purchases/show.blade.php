@extends('layouts.app')
@section('title', 'Orden #'.$order->id.' | Inventario WM')
@section('content')
<section class="page-heading"><div><p class="eyebrow">Abastecimiento / Orden #{{ $order->id }}</p><h1>{{ $order->supplier->name }}</h1><p class="muted">Creada por {{ $order->created_by }} · {{ $order->created_at?->format('d/m/Y H:i') }} · Referencia: {{ $order->reference ?: '—' }}</p></div><a class="button button-outline" href="{{ route('purchases.index') }}">Volver a compras</a></section>
<section class="panel panel-table">
    <div class="section-heading"><div><p class="eyebrow">Detalle de mercancía</p><h2>Productos solicitados</h2><p class="muted section-subtitle">Estado: {{ ['pending' => 'Pendiente', 'partially_received' => 'Parcialmente recibida', 'received' => 'Recibida'][$order->status] ?? $order->status }}</p></div></div>
    <div class="table-scroll"><table>
        <thead><tr><th>Producto</th><th>Solicitado</th><th>Recibido</th><th>Pendiente</th><th>Costo unitario</th><th>Subtotal</th></tr></thead>
        <tbody>
        @foreach ($order->items as $item)
            <tr><td><strong>{{ $item->product->name }}</strong><small class="muted">{{ $item->product->sku }}</small></td><td>{{ number_format($item->quantity, 0, ',', '.') }}</td><td>{{ number_format($item->quantity_received, 0, ',', '.') }}</td><td>{{ number_format($item->quantity - $item->quantity_received, 0, ',', '.') }}</td><td>&#36;{{ number_format((float) $item->unit_cost, 2, ',', '.') }}</td><td>&#36;{{ number_format($item->quantity * (float) $item->unit_cost, 2, ',', '.') }}</td></tr>
        @endforeach
        </tbody>
    </table></div>
    <div class="section-heading"><div><p class="eyebrow">Total solicitado</p><h2>&#36;{{ number_format($order->items->sum(fn ($item) => $item->quantity * (float) $item->unit_cost), 2, ',', '.') }} COP</h2></div></div>
</section>

<section class="panel panel-table purchase-history-panel">
    <div class="section-heading">
        <div>
            <p class="eyebrow">Trazabilidad / Recepciones</p>
            <h2>Historial de mercancía recibida</h2>
            <p class="muted section-subtitle">Cada recepción conserva su fecha, responsable, cantidades y costo acordado.</p>
        </div>
    </div>
    <div class="table-scroll">
        <table>
            <thead>
                <tr><th>Fecha y hora</th><th>Responsable</th><th>Productos recibidos</th><th>Unidades</th><th>Valor recibido (COP)</th></tr>
            </thead>
            <tbody>
                @forelse ($order->receipts as $receipt)
                    <tr>
                        <td>{{ $receipt->received_at?->format('d/m/Y H:i') }}</td>
                        <td>{{ $receipt->received_by }}</td>
                        <td>
                            @foreach ($receipt->items as $receivedItem)
                                <div>{{ $receivedItem->purchaseOrderItem->product->name }} · {{ number_format($receivedItem->quantity, 0, ',', '.') }}</div>
                            @endforeach
                        </td>
                        <td>{{ number_format((int) $receipt->items->sum('quantity'), 0, ',', '.') }}</td>
                        <td>&#36;{{ number_format((float) $receipt->items->sum(fn ($line) => $line->quantity * (float) $line->unit_cost), 0, ',', '.') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="empty">Todavía no se han registrado recepciones para esta orden.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

@if ($order->status !== 'received')
<section class="panel panel-form">
    <div class="panel-heading"><div class="panel-heading-icon icon-orange">＋</div><div><p class="eyebrow">Entrada de mercancía</p><h2>Registrar recepción</h2></div></div>
    <p class="muted">Escribe las unidades que llegaron ahora. Puedes recibir parcialmente; cada recepción actualiza el stock y crea su movimiento.</p>
    <form method="POST" action="{{ route('purchases.receive', $order) }}" class="form-stack">
        @csrf
        @foreach ($order->items as $item)
            <label>{{ $item->product->name }} · Pendientes: {{ $item->quantity - $item->quantity_received }}
                <input type="number" name="received[{{ $item->id }}]" min="0" max="{{ $item->quantity - $item->quantity_received }}" value="0" required>
            </label>
        @endforeach
        <button class="button button-dark" type="submit">Confirmar recepción</button>
    </form>
</section>
@endif
@endsection
