@extends('layouts.app')
@section('title', 'Escanear producto | Inventario WM')
@section('content')
<section class="panel wm-hub">
    <h1>Escanear producto</h1>
    <p>Centra el QR o código de barras en la cámara. El video se procesa en este dispositivo.</p>
    <video muted playsinline hidden id="wm-video" style="width:100%;max-height:45vh"></video>
    <div class="wm-dock">
        <button class="button button-dark" id="wm-start">Activar cámara</button>
        <button class="button button-outline" id="wm-stop" disabled>Detener</button>
    </div>
    <p role="status" id="wm-message"></p>
    <form action="{{ route('products.scan') }}" method="get">
        <label>SKU o código WM<input class="wm-control" name="code" id="wm-manual" required maxlength="100"></label>
        <button class="button button-dark">Abrir ficha</button>
    </form>
</section>
<script src="{{ asset('js/warehouse-camera.js') }}" defer></script>
@endsection
