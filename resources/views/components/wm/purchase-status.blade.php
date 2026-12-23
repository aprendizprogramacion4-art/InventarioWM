@props(['status'])
@php
    [$tone, $label] = match ($status) {
        'pending' => ['badge-warning', 'Pendiente'],
        'partially_received' => ['badge-warning', 'Parcialmente recibida'],
        'received' => ['badge-good', 'Recibida'],
        default => ['', $status],
    };
@endphp
<span class="badge {{ $tone }}">{{ $label }}</span>
