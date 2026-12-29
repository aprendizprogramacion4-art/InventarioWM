@props([
    'href' => null,
    'type' => 'button',
    'variant' => 'dark',
    'size' => 'md',
])

@php
    $variants = [
        'dark' => 'button-dark',
        'orange' => 'button-orange',
        'outline' => 'button-outline',
        'quiet' => 'quiet',
        'danger' => 'button-danger',
    ];

    $sizes = [
        'sm' => 'button-sm min-h-8 px-3 py-1.5 text-xs',
        'md' => 'min-h-10 px-4 py-2 text-sm',
        'lg' => 'min-h-11 px-5 py-2.5 text-sm',
    ];

    $classes = implode(' ', [
        'button',
        'wm-action',
        $variants[$variant] ?? $variants['dark'],
        $sizes[$size] ?? $sizes['md'],
    ]);
@endphp

@if ($href !== null)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }}>{{ $slot }}</button>
@endif
