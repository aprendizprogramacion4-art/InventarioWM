@props(['label', 'fields' => [], 'open' => false])
@php
    $active = count(array_filter(request()->only($fields), filled(...)));
@endphp
<details {{ $attributes->class(['panel', 'wm-disclosure', 'filter-panel' => $fields, 'panel-form' => ! $fields]) }}
    @if ($open || $active || $errors->any()) open @endif>
    <summary>
        <x-wm.icon :name="$fields ? 'search' : 'plus'" />
        {{ $label }}
        @if ($active)
            <span>{{ $active }} {{ $active === 1 ? 'filtro activo' : 'filtros activos' }}</span>
        @endif
        <x-wm.icon name="chevron-down" />
    </summary>
    <div class="disclosure-content">{{ $slot }}</div>
</details>
