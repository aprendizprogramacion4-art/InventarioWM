<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#102a47">
    <meta name="description" content="Gestiona productos, materiales y existencias de cualquier tipo de negocio con Inventario WM.">
    <title>@yield('title', 'Inventario WM')</title>
    <script src="{{ asset('js/workspace-theme.js') }}?v=1"></script>
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite('resources/css/app.css')
    @else
        <link rel="stylesheet" href="{{ asset('css/fallback.css') }}?v=1">
ux/collapsible-workspace-navigation-20261223
        <link rel="stylesheet" href="{{ asset('css/workspace.css') }}?v=7">
        <link rel="stylesheet" href="{{ asset('css/navigation.css') }}?v=3">
        <link rel="stylesheet" href="{{ asset('css/inventory.css') }}?v=1">

        <link rel="stylesheet" href="{{ asset('css/workspace.css') }}?v=8">
        <link rel="stylesheet" href="{{ asset('css/navigation.css') }}?v=2">
        <link rel="stylesheet" href="{{ asset('css/inventory.css') }}?v=2">
 main
    @endif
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
                <button class="workspace-menu workspace-collapse" type="button" data-sidebar-toggle aria-controls="workspace-navigation" aria-expanded="true" hidden><x-wm.icon name="menu" /><span>Contraer menú</span></button>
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
                            ['Inventario', 'dashboard', ['dashboard', 'products.*'], 'package'],
                            ['Entradas y salidas', 'movements.index', ['movements.*'], 'arrow-left-right'],
                            ['Verificar existencias', 'stock-count.index', ['stock-count.*'], 'clipboard-check'],
                            ['Informes', 'reports.index', ['reports.*'], 'chart-column'],
                        ]];
                    if ($admin && ! $supplier) {
                        $groups['Administración'] = [
                            ['Categorías', 'categories.index', ['categories.*'], 'shapes'],
                            ['Proveedores', 'suppliers.index', ['suppliers.*'], 'building-2'],
                            ['Órdenes de compra', 'purchases.index', ['purchases.*'], 'clipboard-list'],
                            ['Revisar entregas', 'supplier-deliveries.index', ['supplier-deliveries.*'], 'truck'],
                            ['Historial de cambios', 'product-audits.index', ['product-audits.*'], 'history'],
                            ['Usuarios', 'users.index', ['users.*'], 'users-round'],
                        ];
                    }
                @endphp
                @foreach ($groups as $label => $links)
                    <div class="workspace-nav-group">
                        <p>{{ $label }}</p>
                        <ul>
                            @foreach ($links as [$name, $route, $patterns, $icon])
                                <li>
                                    <a class="workspace-nav-link" href="{{ route($route) }}" @if (request()->routeIs(...$patterns)) aria-current="page" @endif>
                                        <x-wm.icon :name="$icon" />{{ $name }}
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
            @include('layouts.profile')
            <details class="workspace-account-menu">
                <summary>Cuenta y preferencias</summary>
                <div class="workspace-actions">
                <x-wm.theme-picker />
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="button button-outline" type="submit"><x-wm.icon name="log-out" />Cerrar sesión</button>
                </form>
                </div>
            </details>
        </div>
    @endif

    <main id="main-content" tabindex="-1" class="{{ $signedIn ? 'workspace-main' : 'public-main' }}">
        @env('inventory-test')
            <p class="test-instance"><strong>Entorno de pruebas</strong> · Los cambios se guardan en una base de datos independiente.</p>
        @endenv
        @if (session('status'))
            <div class="notice" role="status"><x-wm.icon name="check" /><span>{{ session('status') }}</span></div>
        @endif
        @if ($errors->any() && $signedIn)
            <div class="error-box" role="alert">
                <strong>Revisa los siguientes datos</strong>
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        @yield('content')
    </main>

    @if ($signedIn)
        <script src="{{ asset('js/workspace-navigation.js') }}?v=3" defer></script>
        <script src="{{ asset('js/workspace-profile.js') }}?v=1" defer></script>
        <script src="{{ asset('js/product-autocomplete.js') }}?v=2" defer></script>
        @stack('scripts')
    @endif
</body>
</html>
