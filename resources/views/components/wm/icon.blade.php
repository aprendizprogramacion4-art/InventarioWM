@props(['name'])
<svg class="wm-icon" aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
    @switch($name)
        @case('inventory')
            <path d="m12 2 9 5v10l-9 5-9-5V7l9-5ZM3 7l9 5 9-5M12 12v10M7.5 4.5l9 5V13"/>
            @break
        @case('movements')
            <path d="M3 7h17l-4-4M21 17H4l4 4"/>
            @break
        @case('count')
            <rect x="5" y="4" width="14" height="18" rx="2"/><rect x="9" y="2" width="6" height="4" rx="1" fill="currentColor"/><path d="m9 13 2 2 4-5"/>
            @break
        @case('reports')
            <path d="M3 3v18h18M8 16v-5m5 5V5m5 11V8"/>
            @break
        @case('categories')
            <rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>
            @break
        @case('suppliers')
            <path d="M3 21h18M5 21V3h10v18m0-13h5v13M9 7h2m-2 4h2m-2 4h2"/>
            @break
        @case('purchases')
            <path d="M2 3h3l3 13h11l3-9H6"/><circle cx="9" cy="20" r="1.3"/><circle cx="18" cy="20" r="1.3"/>
            @break
        @case('deliveries')
            <path d="M4 17H2V5h13v12H8m7-9h4l3 5v4h-2m-4 0h-1"/><circle cx="6" cy="17" r="2.3"/><circle cx="18" cy="17" r="2.3"/>
            @break
        @case('history')
            <path d="M3 5v5h5M3 10a9 9 0 1 1 1 7m8-10v5l3 2"/>
            @break
        @case('users')
            <circle cx="9" cy="8" r="4"/><path d="M2 21v-2a4 4 0 0 1 4-4h6a4 4 0 0 1 4 4v2m0-17a4 4 0 0 1 0 8m3 3a4 4 0 0 1 3 4v2"/>
            @break
        @case('edit')
            <path d="m16 4 4 4M4 16 17 3a2.8 2.8 0 0 1 4 4L8 20l-5 1 1-5Z"/>
            @break
        @case('logout')
            <path d="M10 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h5m6-14 5 5-5 5M9 12h12"/>
            @break
        @case('close')
            <path d="m6 6 12 12M6 18 18 6"/>
            @break
    @endswitch
</svg>
