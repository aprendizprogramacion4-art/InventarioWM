<!doctype html>
@php
    $sidebarMode = request()->cookie('wm_sidebar');
    $compactSidebar = $sidebarMode === 'compact';
@endphp
<html lang="es" @if ($compactSidebar) class="workspace-compact" @endif @if (in_array($sidebarMode, ['compact', 'expanded'], true)) data-sidebar-saved @endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="manifest" href="{{ asset('wm.webmanifest') }}">
    <link rel="icon" type="image/svg+xml" href="{{ asset('images/wm-box.svg') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/wm-192.png') }}">
    <meta name="theme-color" content="#102a47">
    <meta name="description" content="Gestiona productos, materiales y existencias de cualquier tipo de negocio con Inventario WM.">
    <title>@yield('title', 'Inventario WM')</title>
    <script src="{{ asset('js/workspace-theme.js') }}?v={{ hash_file('crc32b', public_path('js/workspace-theme.js')) }}"></script>
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite('resources/css/app.css')
    @else
        <link rel="stylesheet" href="{{ asset('css/fallback.css') }}?v=1">
        <link rel="stylesheet" href="{{ asset('css/workspace.css') }}?v={{ hash_file('crc32b', public_path('css/workspace.css')) }}">
        <link rel="stylesheet" href="{{ asset('css/inventory.css') }}?v={{ hash_file('crc32b', public_path('css/inventory.css')) }}">
    @endif
    {{-- La navegación debe coincidir con Blade incluso si el manifiesto de Vite es anterior. --}}
    <link rel="stylesheet" href="{{ asset('css/navigation.css') }}?v={{ hash_file('crc32b', public_path('css/navigation.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/operations.css') }}?v={{ hash_file('crc32b', public_path('css/operations.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/interface.css') }}?v={{ hash_file('crc32b', public_path('css/interface.css')) }}">
</head>
@php
    $signedIn = session('inventory_authenticated') || session('admin_authenticated');
    $supplier = session('inventory_role') === 'supplier';
    $admin = session('inventory_role') === 'admin' || session('admin_authenticated');
    $home = $supplier ? 'supplier.dashboard' : 'dashboard';
@endphp
<body class="{{ $signedIn ? 'app-shell' : 'auth-shell' }}">
    <a class="skip-link" href="#main-content">Saltar al contenido principal</a>

    @if ($signedIn)
        <header class="workspace-sidebar">
            <div class="workspace-sidebar-head">
                <a class="workspace-brand" href="{{ route($home) }}">
                    <span class="workspace-logo" aria-hidden="true"></span>
                    <span class="workspace-brand-label">Inventario <strong>WM</strong></span>
                </a>
                <button class="workspace-menu workspace-collapse" type="button" data-sidebar-toggle aria-controls="workspace-navigation" aria-expanded="{{ $compactSidebar ? 'false' : 'true' }}" aria-label="{{ $compactSidebar ? 'Expandir menú' : 'Contraer menú' }}" title="{{ $compactSidebar ? 'Expandir menú' : 'Contraer menú' }}" hidden><x-wm.icon name="sidebar" /></button>
                <button class="workspace-menu" type="button" data-menu-toggle aria-haspopup="dialog" aria-controls="workspace-navigation" aria-expanded="false" hidden>
                    <x-wm.icon name="menu" /> Menú
                </button>
            </div>
            <nav id="workspace-navigation" class="workspace-nav" aria-label="Navegación principal">
                @php
                    $groups = $supplier
                        ? ['Portal de proveedores' => [
                            ['Mis entregas', 'supplier.dashboard', ['supplier.*'], 'truck'],
                        ]]
                        : ['Operación' => [
                            ['Inventario', 'dashboard', ['dashboard', 'products.*', 'workspace.notifications'], 'package'],
                            ['Entradas y salidas', 'movements.index', ['movements.*'], 'arrow-left-right'],
                            ['Reservas internas', 'reservations.index', ['reservations.*'], 'clipboard-check'],
                            ['Verificar existencias', 'stock-count.index', ['stock-count.*'], 'clipboard-check'],
                            ['Informes', 'reports.index', ['reports.*'], 'chart-column'],
                        ]];
                    if ($admin && ! $supplier) {
                        $groups['Abastecimiento'] = [
                            ['Proveedores', 'suppliers.index', ['suppliers.*'], 'building-2'],
                            ['Órdenes de compra', 'purchases.index', ['purchases.*'], 'clipboard-list'],
                            ['Revisar entregas', 'supplier-deliveries.index', ['supplier-deliveries.*'], 'truck'],
                        ];
                        $groups['Administración'] = [
                            ['Categorías', 'categories.index', ['categories.*'], 'shapes'],
                            ['Historial de cambios', 'product-audits.index', ['product-audits.*'], 'history'],
                            ['Usuarios', 'users.index', ['users.*'], 'users-round'],
                            ['Configuración', 'settings.edit', ['settings.*', 'backups.*'], 'building-2'],
                        ];
                    }
                    $currentGroup = $currentModule = null;
                @endphp
                @foreach ($groups as $label => $links)
                    <div class="workspace-nav-group">
                        <p>{{ $label }}</p>
                        <ul>
                            @foreach ($links as [$name, $route, $patterns, $icon])
                                @continue(! \App\Services\EmployeeModules::allows($route))
                                @php
                                    $current = request()->routeIs(...$patterns);
                                    if ($current) {
                                        $currentGroup = $label;
                                        $currentModule = $name;
                                    }
                                @endphp
                                <li>
                                    <a class="workspace-nav-link" href="{{ route($route) }}" title="{{ $name }}" @if ($current) aria-current="page" @endif>
                                        <x-wm.icon :name="$icon" /><span>{{ $name }}</span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </nav>
        </header>
        <dialog class="wm-dialog mobile-navigation" aria-labelledby="mobile-navigation-title">
            <div class="wm-dialog-head">
                <h2 id="mobile-navigation-title">Menú</h2>
                <button class="wm-close" type="button" aria-label="Cerrar menú" autofocus><x-wm.icon name="x" /></button>
            </div>
        </dialog>
        <div class="workspace-account">
            @if ($currentModule)
                <div class="workspace-location">
                    {{ $currentGroup }} <x-wm.icon name="chevron-right" /> <strong>{{ $currentModule }}</strong>
                </div>
            @endif
            @unless ($supplier)
                <button type="button" class="wm-find-button" aria-label="Buscar módulos y productos" aria-haspopup="dialog" aria-controls="wm-find" title="Buscar módulos y productos (Ctrl + K)" hidden>
                    <x-wm.icon name="search" /><span>Buscar</span>
                </button>
                <details class="wm-alerts" data-alerts="{{ route('workspace.alerts') }}"
                    @isset($initialAlerts) data-initial-alerts="{{ json_encode($initialAlerts, JSON_THROW_ON_ERROR) }}" @endisset
                    data-owner="{{ hash('sha256', session('inventory_role').'|'.session('inventory_username', config('inventory.admin_username'))) }}" hidden>
                    <summary aria-label="Notificaciones" title="Notificaciones">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg>
                        <span hidden></span>
                    </summary>
                    <div class="wm-inbox">
                        <strong>Notificaciones</strong>
                        <x-wm.button :href="route('workspace.notifications')">Centro de notificaciones y reposición</x-wm.button>
                        <div data-list-alerts role="status">Consultando pendientes…</div>
                        <button type="button" class="button button-outline" data-read hidden>Marcar como leídas</button>
                        <details>
                            <summary>Preferencias e historial</summary>
                            <label><input type="checkbox" data-count checked> Mostrar contador</label>
                            <p>Últimos cambios en este navegador</p>
                            <ol></ol>
                        </details>
                    </div>
                </details>
            @endunless
            @inject('workspaceProfile', 'App\Services\WorkspaceProfile')
            @php($profile = $workspaceProfile->read())
            @include('layouts.profile')
        </div>
    @endif

    <main id="main-content" tabindex="-1" @if ($signedIn) data-indicators="{{ $profile['indicators'] ?? 'all' }}" data-reading="{{ $profile['reading'] ?? 'standard' }}" @endif class="{{ $signedIn ? 'workspace-main' : 'public-main' }}">
        @env('inventory-test')
            <p class="test-instance"><strong>Entorno de pruebas</strong> · Los cambios se guardan en una base de datos independiente.</p>
        @endenv
        @if (session('status'))
            <div class="notice" role="status" data-level="{{ session('notice_level', 'success') }}">
                @if (session('notice_level') === 'warning')
                    <strong>Atención</strong>
                @else
                    <x-wm.icon name="check" />
                @endif
                <span>{{ session('status') }}</span>
            </div>
        @endif
        @if ($errors->any() && $signedIn)
            <div class="error-box" role="alert" tabindex="-1" data-error-summary>
                <strong>Revisa los siguientes datos</strong>
                <ul>
                    @foreach (array_unique($errors->all()) as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        @yield('content')
    </main>

    @if ($signedIn)
        @unless ($supplier)
            <dialog id="wm-find" class="wm-dialog" aria-labelledby="wm-find-title" data-lookup="{{ route('products.lookup') }}" data-product="{{ route('products.show', ['product' => 0]) }}">
                <div class="wm-dialog-head">
                    <h2 id="wm-find-title">Buscar módulos y productos</h2>
                    <button type="button" class="wm-close" aria-label="Cerrar búsqueda"><x-wm.icon name="x" /></button>
                </div>
                <input type="search" class="wm-control" maxlength="100" aria-label="Nombre del módulo, producto o SKU" placeholder="Nombre del módulo, producto o SKU" autocomplete="off">
                <div data-modules></div>
                <p role="status"></p>
                <div data-products></div>
            </dialog>
            <script src="{{ asset('js/workspace-search.js') }}?v={{ hash_file('crc32b', public_path('js/workspace-search.js')) }}" defer></script>
        @endunless
        <script src="{{ asset('js/session-idle.js') }}?v={{ hash_file('crc32b', public_path('js/session-idle.js')) }}"
            data-status="{{ route('session.remaining') }}" data-login="{{ route('login') }}"
            data-seconds="{{ max(1, (int) config('inventory.idle_minutes', 30)) * 60 }}" defer></script>
        <script src="{{ asset('js/workspace-navigation.js') }}?v={{ hash_file('crc32b', public_path('js/workspace-navigation.js')) }}" defer></script>
        <script src="{{ asset('js/workspace-profile.js') }}?v={{ hash_file('crc32b', public_path('js/workspace-profile.js')) }}" defer></script>
        <script src="{{ asset('js/product-autocomplete.js') }}?v={{ hash_file('crc32b', public_path('js/product-autocomplete.js')) }}" defer></script>
        @stack('scripts')
        <dialog id="operation-confirm" class="wm-dialog" aria-labelledby="operation-title" aria-describedby="operation-description">
            <h2 id="operation-title">Confirmar operación</h2>
            <p id="operation-description"></p>
            <div class="profile-buttons">
                <button type="button" class="button button-outline" data-cancel autofocus>Cancelar</button>
                <button type="button" class="button button-dark" data-accept>Confirmar</button>
            </div>
        </dialog>
        <script src="{{ asset('js/workspace-operations.js') }}?v={{ hash_file('crc32b', public_path('js/workspace-operations.js')) }}" defer></script>
    @endif
    <span class="wm-progress-message" role="status" data-progress-message></span>
    <script src="{{ asset('js/form-feedback.js') }}?v={{ hash_file('crc32b', public_path('js/form-feedback.js')) }}" defer></script>
</body>
</html>
