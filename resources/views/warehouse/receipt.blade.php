@extends('layouts.app')
@section('title', 'Comprobante de entrega | Inventario WM')
@section('content')
<section class="panel wm-hub" id="wm-receipt" data-event="{{ $delivery->id }}">
    <h1>Comprobante de entrega #{{ $delivery->id }}</h1>
    <p data-line>Reserva #{{ $delivery->reservation_id }} · {{ $delivery->action }} · {{ $delivery->created_at }}</p>
    <p data-line>Producto · {{ $delivery->name }} · {{ $delivery->sku }}</p>
    <p data-line>Destino · {{ $delivery->destination }}</p>
    <p data-line>Unidades recibidas · {{ $delivery->units }}</p>
    <p data-line>Entregó · {{ $delivery->actor }}</p>
    <label>Nombre de quien recibe<input class="wm-control" id="wm-recipient" maxlength="80" required></label>
    <p>Firma con el dedo o el ratón. Guarda el PDF antes de salir. La firma solo se incluye en la copia descargada.</p>
    <canvas width="960" height="300" aria-label="Firma de recibido"></canvas>
    <div class="wm-dock">
        <button class="button button-outline" id="wm-clear">Borrar firma</button>
        <button class="button button-dark" id="wm-save">Descargar PDF firmado</button>
    </div>
    <p role="status" id="wm-result"></p>
</section>
@if (is_file(public_path('build/manifest.json')) || is_file(public_path('hot')))
    @push('scripts')
        @vite('resources/js/warehouse.js')
    @endpush
@endif
@endsection
