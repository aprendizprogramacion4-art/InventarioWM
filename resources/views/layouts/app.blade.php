<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#1d2b3a">
    <meta name="description" content="Gestiona productos, materiales y existencias de cualquier tipo de negocio con Inventario WM.">
    <title>@yield('title', 'Inventario WM')</title>
    <script src="{{ asset('js/workspace-theme.js') }}?v=1"></script>
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite('resources/css/app.css')
    @else
        <link rel="stylesheet" href="{{ asset('css/app.css') }}?v=6">
        <link rel="stylesheet" href="{{ asset('css/workspace.css') }}?v=6">
    @endif
</head>
@php
    $signedIn = session('inventory_authenticated') || session('admin_authenticated');
    $supplier = session('inventory_role') === 'supplier';
    $admin = session('inventory_role') === 'admin' || session('admin_authenticated');
    $home = $supplier ? 'supplier.dashboard' : 'dashboard';
    $username = session('inventory_username', 'Administrador');
@endphp
<body class="{{ $signedIn ? 'app-shell' : 'auth-shell' }}">
    <a class="skip-link" href="#main-content">Saltar al contenido principal</a>

    @if ($signedIn)
        <header class="workspace-sidebar">
            <div class="workspace-sidebar-head">
                <a class="workspace-brand" href="{{ route($home) }}">
                    <span class="workspace-logo" aria-hidden="true">W</span>
                    <span>Inventario <strong>WM</strong></span>
                </a>
                <button class="workspace-menu" type="button" data-menu-toggle aria-controls="workspace-navigation" aria-expanded="false" hidden>
                    <span class="workspace-menu-icon" aria-hidden="true"></span> Menú
                </button>
            </div>
            <nav id="workspace-navigation" class="workspace-nav" aria-label="Navegación principal">
                @php
                    $groups = $supplier
                        ? ['Portal de proveedores' => [
                            ['Mis entregas', 'supplier.dashboard', ['supplier.*'], '▣'],
                        ]]
                        : ['Operación' => [
                            ['Inventario', 'dashboard', ['dashboard', 'products.*'], '▦'],
                            ['Entradas y salidas', 'movements.index', ['movements.*'], '↕'],
                            ['Verificar existencias', 'stock-count.index', ['stock-count.*'], '✓'],
                            ['Informes', 'reports.index', ['reports.*'], '▤'],
                        ]];
                    if ($admin && ! $supplier) {
                        $groups['Administración'] = [
                            ['Categorías', 'categories.index', ['categories.*'], '⊞'],
                            ['Proveedores', 'suppliers.index', ['suppliers.*'], '◇'],
                            ['Órdenes de compra', 'purchases.index', ['purchases.*'], '↔'],
                            ['Revisar entregas', 'supplier-deliveries.index', ['supplier-deliveries.*'], '▣'],
                            ['Historial de cambios', 'product-audits.index', ['product-audits.*'], '◷'],
                            ['Usuarios', 'users.index', ['users.*'], '♙'],
                        ];
                    }
                @endphp
                @foreach ($groups as $label => $links)
                    <div class="workspace-nav-group">
                        <p>{{ $label }}</p>
                        <ul>
                            @foreach ($links as [$name, $route, $patterns, $symbol])
                                <li>
                                    <a class="workspace-nav-link" href="{{ route($route) }}" @if (request()->routeIs(...$patterns)) aria-current="page" @endif>
                                        <span aria-hidden="true">{{ $symbol }}</span>{{ $name }}
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </nav>
        </header>
        <div class="workspace-account">
            <x-wm.theme-picker />
            <div class="workspace-session">
                <div class="workspace-account-user">
                    <span class="workspace-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($username, 0, 1)) }}</span>
                    <span class="workspace-username" title="{{ $username }}">{{ $username }}</span>
                </div>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="button button-outline" type="submit">Cerrar sesión</button>
                </form>
            </div>
        </div>
    @endif

    <main id="main-content" tabindex="-1" class="{{ $signedIn ? 'workspace-main' : 'public-main' }}">
        @env('inventory-test')
            <p class="test-instance"><strong>Entorno de pruebas</strong> · Los cambios se guardan en una base de datos independiente.</p>
        @endenv
        @if (session('status'))
            <div class="notice" role="status"><span class="notice-mark" aria-hidden="true">✓</span><span>{{ session('status') }}</span></div>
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
        <script src="{{ asset('js/workspace-navigation.js') }}" defer></script>
        <script src="{{ asset('js/product-autocomplete.js') }}?v=inventory-product-list-20261211" defer></script>
    @endif
</body>
</html>
