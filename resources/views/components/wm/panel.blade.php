@props([
    'padding' => 'md',
])

@php
    $paddings = [
        'none' => '',
        'sm' => 'p-4 sm:p-5',
        'md' => 'p-5 sm:p-6',
        'lg' => 'p-6 sm:p-8',
    ];

    $classes = implode(' ', array_filter([
        'panel',
        'rounded-2xl',
        'border',
        'border-wm-border',
        'bg-wm-panel',
        'shadow-lg',
        'shadow-black/10',
        $paddings[$padding] ?? $paddings['md'],
    ]));
@endphp

<section {{ $attributes->class($classes) }}>
    {{ $slot }}
</section>
