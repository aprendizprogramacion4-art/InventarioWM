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
    <a class="skip-link" href="#main-content">Saltar al contenido principal</a>

    @if (session('inventory_authenticated') || session('admin_authenticated'))
        <header class="topbar relative z-30 border-b border-wm-border bg-wm-panel shadow-lg shadow-black/10">
            <div class="topbar-head mx-auto flex w-full max-w-[1320px] items-center justify-between gap-4">
                <a class="brand inline-flex items-center gap-3 no-underline" href="{{ route('dashboard') }}" aria-label="Inventario WM, inicio">
                    <span class="brand-mark grid size-10 place-items-center rounded-lg border border-wm-orange/30 bg-wm-orange text-[#171b18] shadow-none" aria-hidden="true"><span>W</span><i></i></span>
                    <span class="brand-copy grid gap-0.5">
                        <span class="brand-name text-base font-extrabold tracking-tight text-wm-text">Inventario <strong class="text-wm-orange">WM</strong></span>
                        <span class="brand-caption text-[9px] tracking-[0.14em] text-wm-muted">SISTEMA DE INVENTARIO</span>
                    </span>
                </a>
                <div class="topbar-account flex items-center gap-3 sm:gap-5">
                    <div class="account-info grid gap-0.5 text-right">
                        <span class="account-label text-[9px] font-medium tracking-[0.14em] text-wm-muted">USUARIO ACTIVO</span>
                        <strong class="text-xs font-semibold text-wm-text">{{ session('inventory_username', 'Administrador') }}</strong>
                    </div>
                    <form class="logout-form ml-1 border-l border-wm-border pl-3 sm:pl-4" method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button class="link-button inline-flex min-h-9 items-center gap-2 rounded-lg border border-wm-border bg-wm-panel-soft px-3 py-2 text-xs font-semibold text-wm-text-soft transition hover:bg-wm-panel-hover hover:text-wm-text" type="submit">
                            <span class="logout-symbol" aria-hidden="true">↪</span>
                            <span>Cerrar sesión</span>
                        </button>
                    </form>
                </div>
            </div>

            <nav class="main-nav mx-auto flex max-w-[1320px] flex-wrap items-center gap-3 overflow-x-auto py-3" aria-label="Navegación principal">
                @if (session('inventory_role') === 'supplier')
                    <div class="nav-group grid gap-2">
                        <span class="nav-group-label text-[9px] font-semibold uppercase tracking-[0.16em] text-wm-muted">PORTAL DE PROVEEDOR</span>
                        <div class="nav-items flex flex-wrap gap-1.5">
                            <a class="nav-link" href="{{ route('supplier.dashboard') }}" @if (request()->routeIs('supplier.*')) aria-current="page" @endif>
                                <span class="nav-icon" aria-hidden="true">▣</span><span>Mis entregas</span>
                            </a>
                        </div>
                    </div>
                @else
                <div class="nav-group grid gap-2">
                    <span class="nav-group-label text-[9px] font-semibold uppercase tracking-[0.16em] text-wm-muted">OPERACIÓN</span>
                    <div class="nav-items flex flex-wrap gap-1.5">
                        <a class="nav-link inline-flex min-h-10 items-center gap-2 rounded-lg border border-transparent px-3 py-2 text-xs font-semibold text-wm-text-soft transition-colors hover:border-wm-border hover:bg-wm-panel-soft hover:text-wm-text" href="{{ route('dashboard') }}" @if (request()->routeIs('dashboard', 'products.*')) aria-current="page" @endif>
                            <span class="nav-icon" aria-hidden="true">▦</span><span>Inventario</span>
                        </a>
                        <a class="nav-link" href="{{ route('movements.index') }}" @if (request()->routeIs('movements.*')) aria-current="page" @endif>
                            <span class="nav-icon" aria-hidden="true">↕</span><span>Entradas y salidas</span>
                        </a>
                        <a class="nav-link" href="{{ route('stock-count.index') }}" @if (request()->routeIs('stock-count.*')) aria-current="page" @endif>
                            <span class="nav-icon" aria-hidden="true">▣</span><span>Verificar existencias</span>
                        </a>
                        <a class="nav-link" href="{{ route('reports.index') }}" @if (request()->routeIs('reports.*')) aria-current="page" @endif>
                            <span class="nav-icon" aria-hidden="true">▤</span><span>Informes</span>
                        </a>
                    </div>
                </div>
                @if (session('inventory_role') === 'admin' || session('admin_authenticated'))
                    <span class="nav-separator h-8 border-l border-wm-border" aria-hidden="true"></span>
                    <div class="nav-group grid gap-2">
                        <span class="nav-group-label text-[9px] font-semibold uppercase tracking-[0.16em] text-wm-muted">ADMINISTRACIÓN</span>
                        <div class="nav-items flex flex-wrap gap-1.5">
                            <a class="nav-link" href="{{ route('users.index') }}" @if (request()->routeIs('users.*')) aria-current="page" @endif>
                                <span class="nav-icon" aria-hidden="true">♙</span><span>Usuarios</span>
                            </a>
                            <a class="nav-link" href="{{ route('categories.index') }}" @if (request()->routeIs('categories.*')) aria-current="page" @endif>
                                <span class="nav-icon" aria-hidden="true">▥</span><span>Categorías</span>
                            </a>
                            <a class="nav-link" href="{{ route('purchases.index') }}" @if (request()->routeIs('purchases.*')) aria-current="page" @endif>
                                <span class="nav-icon" aria-hidden="true">↗</span><span>Órdenes de compra</span>
                            </a>
                            <a class="nav-link" href="{{ route('supplier-deliveries.index') }}" @if (request()->routeIs('supplier-deliveries.*')) aria-current="page" @endif>
                                <span class="nav-icon" aria-hidden="true">▤</span><span>Revisar entregas</span>
                            </a>
                            <a class="nav-link" href="{{ route('suppliers.index') }}" @if (request()->routeIs('suppliers.*')) aria-current="page" @endif>
                                <span class="nav-icon" aria-hidden="true">▣</span><span>Proveedores</span>
                            </a>
                            <a class="nav-link" href="{{ route('product-audits.index') }}" @if (request()->routeIs('product-audits.*')) aria-current="page" @endif>
                                <span class="nav-icon" aria-hidden="true">◷</span><span>Historial de cambios</span>
                            </a>
                        </div>
                    </div>
                @endif
                @endif
            </nav>
        </header>
    @endif

    <main id="main-content" tabindex="-1" class="container mx-auto w-full max-w-[1376px] px-4 pb-14 pt-7 sm:px-6 lg:px-7">
        @if (session('status'))
            <div class="notice mb-5 flex items-start gap-3 rounded-xl border border-emerald-500/20 bg-emerald-950/40 px-4 py-3 text-sm text-emerald-200" role="status"><span class="notice-mark" aria-hidden="true">✓</span><span>{{ session('status') }}</span></div>
        @endif
        @if ($errors->any())
            <div class="error-box mb-5 rounded-xl border border-rose-500/25 bg-rose-950/40 p-4 text-sm text-rose-200" role="alert">
                <strong>Hay algo que revisar</strong>
                <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif
        @yield('content')
    </main>

    @if (session('inventory_authenticated') || session('admin_authenticated'))
        <footer class="app-footer flex flex-wrap items-center justify-between gap-3 border-t border-wm-border bg-wm-panel px-4 py-5 text-xs text-wm-muted sm:px-8"><span>INVENTARIO WM</span><span>Hecho para trabajar con más orden <b>✳</b></span></footer>
        <script src="/js/product-autocomplete.js?v=inventory-product-lookup-20261203-1" defer></script>
    @endif
</body>
</html>
