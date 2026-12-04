@props([
    'label' => null,
    'for' => null,
    'hint' => null,
    'error' => null,
    'required' => false,
])

<div {{ $attributes->class('wm-field grid min-w-0 gap-2') }}>
    @if ($label !== null && $label !== '')
        <label @if ($for) for="{{ $for }}" @endif class="field-label">
            {{ $label }}
            @if ($required)
                <span class="field-required" aria-hidden="true">*</span>
            @endif
        </label>
    @endif

    {{ $slot }}

    @if ($hint !== null && $hint !== '')
        <p @if ($for) id="{{ $for }}-hint" @endif class="field-hint">{{ $hint }}</p>
    @endif

    @if ($error !== null && $error !== '')
        <p @if ($for) id="{{ $for }}-error" @endif class="field-error" role="alert">{{ $error }}</p>
    @endif
</div>
