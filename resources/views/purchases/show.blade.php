@extends('layouts.app')
@section('title', 'Orden #'.$order->id.' | Inventario WM')
@section('content')
<section class="page-heading flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end"><div><p class="eyebrow">Orden #{{ $order->id }}</p><h1>{{ $order->supplier->name }}</h1><p class="muted text-wm-muted">Creada por {{ $order->created_by }} · {{ $order->created_at?->format('d/m/Y H:i') }} · Referencia: {{ $order->reference ?: '—' }}</p></div><a class="button button-outline wm-action" href="{{ route('purchases.index') }}">Volver a compras</a></section>
<div class="wm-doctor-actions">
    @php
        $document = [
            'order' => $order->id,
            'company' => $company ?: 'Inventario WM',
            'supplier' => $order->supplier->name,
            'reference' => $order->reference ?: 'Sin referencia',
            'date' => $order->created_at?->format('d/m/Y'),
            'lines' => $order->items->map(fn ($line) => [
                'sku' => $line->product->sku,
                'name' => $line->product->name,
                'quantity' => $line->quantity,
                'cost' => $line->unit_cost,
            ]),
        ];
    @endphp
    <button type="button" class="button button-dark" data-pdf="{{ json_encode($document) }}" hidden>Descargar orden en PDF</button>
    <span class="wm-pdf-message" role="status">La descarga requiere JavaScript y los recursos compilados.</span>
    @if (is_file(public_path('build/manifest.json')) || is_file(public_path('hot')))
        @push('scripts')
            @vite('resources/js/report-pdf.js')
        @endpush
    @endif
</div>
<section class="panel panel-table rounded-2xl border border-wm-border bg-wm-panel shadow-lg shadow-black/10 p-5 sm:p-6">
    <div class="section-heading mb-5 flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end"><div><p class="eyebrow">Detalle de mercancía</p><h2>Productos solicitados</h2><p class="muted section-subtitle text-wm-muted">Estado: <x-wm.purchase-status :status="$order->status" /></p></div></div>
    <div class="table-scroll max-w-full overflow-x-auto rounded-xl border border-wm-border bg-wm-panel"><table>
        <thead><tr><th>Producto</th><th>Solicitado</th><th>Recibido</th><th>Pendiente</th><th>Costo unitario</th><th>Subtotal</th></tr></thead>
        <tbody>
        @foreach ($order->items as $item)
            <tr><td><strong>{{ $item->product->name }}</strong><small class="muted text-wm-muted">{{ $item->product->sku }}</small></td><td>{{ number_format($item->quantity, 0, ',', '.') }}</td><td>{{ number_format($item->quantity_received, 0, ',', '.') }}</td><td>{{ number_format($item->quantity - $item->quantity_received, 0, ',', '.') }}</td><td>&#36;{{ number_format((float) $item->unit_cost, 2, ',', '.') }}</td><td>&#36;{{ number_format($item->quantity * (float) $item->unit_cost, 2, ',', '.') }}</td></tr>
        @endforeach
        </tbody>
    </table></div>
    <div class="section-heading mb-5 flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end"><div><p class="eyebrow">Total solicitado</p><h2>&#36;{{ number_format($order->items->sum(fn ($item) => $item->quantity * (float) $item->unit_cost), 2, ',', '.') }} COP</h2></div></div>
</section>

<section class="panel panel-table purchase-history-panel rounded-2xl border border-wm-border bg-wm-panel shadow-lg shadow-black/10 p-5 sm:p-6">
    <div class="section-heading mb-5 flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
        <div>
            <h2>Historial de mercancía recibida</h2>
            <p class="muted section-subtitle text-wm-muted">Cada recepción conserva su fecha, responsable, cantidades y costo acordado.</p>
        </div>
    </div>
    <div class="table-scroll max-w-full overflow-x-auto rounded-xl border border-wm-border bg-wm-panel">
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
                        <td>&#36;{{ number_format((float) $receipt->items->sum(fn ($line) => $line->quantity * (float) $line->unit_cost), 2, ',', '.') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="empty">Todavía no se han registrado recepciones para esta orden.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

@if ($order->status !== 'received')
<section class="panel panel-form rounded-2xl border border-wm-border bg-wm-panel shadow-lg shadow-black/10 p-5 sm:p-6">
    <div class="panel-heading mb-5 flex items-center gap-3"><h2>Registrar recepción</h2></div>
    <p class="muted text-wm-muted">Escribe las unidades que llegaron ahora. Puedes recibir una parte del pedido. Cada recepción actualiza las existencias.</p>
    <form method="POST" action="{{ route('purchases.receive', $order) }}" data-receipt data-confirm="Se sumarán al inventario las siguientes unidades de la orden #{{ $order->id }}." data-action="Recibir compra" class="form-stack grid gap-4">
        @csrf
        <input type="hidden" name="received_before" value="{{ $order->items->sum('quantity_received') }}">
        <div class="receipt-tools" hidden>
            <button type="button" class="button button-outline" data-fill>Completar pendientes</button>
            <button type="button" class="button button-outline" data-clear>Limpiar cantidades</button>
        </div>
        @if ($errors->has('received'))
            <p class="field-error text-sm" role="alert">{{ $errors->first('received') }}</p>
        @endif
        @foreach ($order->items as $item)
            @continue($item->quantity_received >= $item->quantity)
            <x-wm.field :label="$item->product->name.' · '.$item->product->sku.' · Pendientes: '.($item->quantity - $item->quantity_received)" :for="'purchase-received-'.$item->id" :required="true" :error="$errors->first('received.'.$item->id)">
                <input class="wm-control" id="purchase-received-{{ $item->id }}" type="number" inputmode="numeric" data-line="{{ $item->product->name }} ({{ $item->product->sku }})" name="received[{{ $item->id }}]" min="0" max="{{ $item->quantity - $item->quantity_received }}" value="{{ $errors->has('received_before') ? 0 : old('received.'.$item->id, 0) }}" required @if ($errors->has('received.'.$item->id)) aria-invalid="true" aria-describedby="purchase-received-{{ $item->id }}-error" @endif>
            </x-wm.field>
        @endforeach
        <output class="receipt-summary" aria-live="polite" hidden></output>
        <button class="button button-dark wm-action" type="submit">Confirmar recepción</button>
    </form>
</section>
@endif
@endsection
