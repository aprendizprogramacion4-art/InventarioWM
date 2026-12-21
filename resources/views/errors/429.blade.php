@extends('layouts.app')
@section('title', 'Demasiadas solicitudes | Inventario WM')
@section('content')
@php
    $seconds = (int) ($exception->getHeaders()['Retry-After'] ?? 0);
@endphp
<x-wm.panel class="mx-auto max-w-xl">
    <h1>Demasiadas solicitudes</h1>
    <p class="my-4 text-wm-muted" role="alert">
        @if ($seconds > 0)
            Espera {{ $seconds }} {{ $seconds === 1 ? 'segundo' : 'segundos' }} antes de volver a intentarlo.
        @else
            Espera un momento antes de volver a intentarlo.
        @endif
    </p>
    <x-wm.button href="{{ route('login') }}">Volver al inicio</x-wm.button>
</x-wm.panel>
@endsection
