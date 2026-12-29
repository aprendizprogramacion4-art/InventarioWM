@props(['name'])
<svg class="wm-icon" aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
    <use href="{{ asset('images/icons.svg') }}?v={{ once(fn () => hash_file('crc32b', public_path('images/icons.svg'))) }}#{{ $name }}"></use>
</svg>
