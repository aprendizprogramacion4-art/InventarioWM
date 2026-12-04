<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#101312">
    <meta name="description" content="Inventario WM: una forma clara y sencilla de llevar el control de tu tienda.">
    <title>@yield('title', 'Inventario WM')</title>
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite('resources/css/app.css')
    @else
        <link rel="stylesheet" href="{{ asset('css/app.css') }}?v=tailwind-vite-20261204-1">
    @endif
</head>
<body class="min-h-screen antialiased bg-wm-page text-wm-text @if (session('inventory_authenticated') || session('admin_authenticated')) app-shell @else auth-shell @endif">
    @if (session('inventory_authenticated') || session('admin_authenticated'))
        <header class="topbar">
            <div class="topbar-head">
                <a class="brand" href="{{ route('dashboard') }}" aria-label="Inventario WM, inicio">
                    <span class="brand-mark" aria-hidden="true"><span>W</span><i></i></span>
                    <span class="brand-copy">
                        <span class="brand-name">Inventario <strong>WM</strong></span>
                        <span class="brand-caption">SISTEMA DE INVENTARIO</span>
                    </span>
                </a>
                <div class="topbar-account">
                    <div class="account-info">
                        <span class="account-label">USUARIO ACTIVO</span>
                        <strong>{{ session('inventory_username', 'Administrador') }}</strong>
                    </div>
                    <form class="logout-form" method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button class="link-button" type="submit">
                            <span class="logout-symbol" aria-hidden="true">↪</span>
                            <span>Cerrar sesión</span>
                        </button>
                    </form>
                </div>
            </div>

            <nav class="main-nav" aria-label="Navegación principal">
                <div class="nav-group">
                    <span class="nav-group-label">OPERACIÓN</span>
                    <div class="nav-items">
                        <a class="nav-link" href="{{ route('dashboard') }}" @if (request()->routeIs('dashboard', 'products.*')) aria-current="page" @endif>
                            <span class="nav-icon" aria-hidden="true">▦</span><span>Inventario</span>
                        </a>
                        <a class="nav-link" href="{{ route('movements.index') }}" @if (request()->routeIs('movements.*')) aria-current="page" @endif>
                            <span class="nav-icon" aria-hidden="true">↕</span><span>Movimientos</span>
                        </a>
                        <a class="nav-link" href="{{ route('stock-count.index') }}" @if (request()->routeIs('stock-count.*')) aria-current="page" @endif>
                            <span class="nav-icon" aria-hidden="true">▣</span><span>Conteo físico</span>
                        </a>
                        <a class="nav-link" href="{{ route('reports.index') }}" @if (request()->routeIs('reports.*')) aria-current="page" @endif>
                            <span class="nav-icon" aria-hidden="true">▤</span><span>Reportes</span>
                        </a>
                    </div>
                </div>
                @if (session('inventory_role') === 'admin' || session('admin_authenticated'))
                    <span class="nav-separator" aria-hidden="true"></span>
                    <div class="nav-group">
                        <span class="nav-group-label">ADMINISTRACIÓN</span>
                        <div class="nav-items">
                            <a class="nav-link" href="{{ route('users.index') }}" @if (request()->routeIs('users.*')) aria-current="page" @endif>
                                <span class="nav-icon" aria-hidden="true">♙</span><span>Usuarios</span>
                            </a>
                            <a class="nav-link" href="{{ route('categories.index') }}" @if (request()->routeIs('categories.*')) aria-current="page" @endif>
                                <span class="nav-icon" aria-hidden="true">▥</span><span>Categorías</span>
                            </a>
                            <a class="nav-link" href="{{ route('purchases.index') }}" @if (request()->routeIs('purchases.*')) aria-current="page" @endif>
                                <span class="nav-icon" aria-hidden="true">↗</span><span>Compras</span>
                            </a>
                            <a class="nav-link" href="{{ route('suppliers.index') }}" @if (request()->routeIs('suppliers.*')) aria-current="page" @endif>
                                <span class="nav-icon" aria-hidden="true">▣</span><span>Proveedores</span>
                            </a>
                            <a class="nav-link" href="{{ route('product-audits.index') }}" @if (request()->routeIs('product-audits.*')) aria-current="page" @endif>
                                <span class="nav-icon" aria-hidden="true">◷</span><span>Bitácora</span>
                            </a>
                        </div>
                    </div>
                @endif
            </nav>
        </header>
    @endif

    <main class="container mx-auto">
        @if (session('status'))
            <div class="notice" role="status"><span class="notice-mark" aria-hidden="true">✓</span><span>{{ session('status') }}</span></div>
        @endif
        @if ($errors->any())
            <div class="error-box" role="alert">
                <strong>Hay algo que revisar</strong>
                <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif
        @yield('content')
    </main>

    @if (session('inventory_authenticated') || session('admin_authenticated'))
        <footer class="app-footer"><span>INVENTARIO WM</span><span>Hecho para trabajar con más orden <b>✳</b></span></footer>
        <script src="/js/product-autocomplete.js?v=inventory-product-lookup-20261203-1" defer></script>
    @endif
</body>
</html>
