@extends('layouts.app')
@section('title', 'Inventario | Inventario WM')
@section('content')
<section class="dashboard-hero relative isolate overflow-hidden rounded-2xl border border-wm-border bg-gradient-to-br from-[#1d2a22] via-[#18211c] to-[#101512] shadow-2xl shadow-black/20">
    <div class="hero-copy relative z-10 max-w-xl">
        <p class="eyebrow eyebrow-light"><span class="eyebrow-dot"></span> Tu tienda, en orden</p>
        <h1 class="text-4xl font-extrabold leading-[0.98] tracking-tight text-wm-text sm:text-5xl lg:text-6xl">El inventario<br><em class="text-wm-orange-strong not-italic">bajo control.</em></h1>
        <p class="mt-4 max-w-md text-sm leading-6 text-wm-text-soft">Una mirada clara a tus productos, existencias y movimientos del día a día.</p>
        <a class="hero-link mt-5 inline-flex items-center gap-3 border-b border-wm-border-strong pb-2 text-sm font-semibold text-wm-text transition hover:text-wm-orange-strong" href="#productos">Explorar productos <span aria-hidden="true">↓</span></a>
    </div>
    <div class="hero-art" aria-hidden="true">
        <div class="art-orbit orbit-one"></div><div class="art-orbit orbit-two"></div>
        <div class="art-box box-back"><span></span></div><div class="art-box box-front"><span></span><i></i></div>
        <div class="art-sticker">WM<br><small>STOCK<br>ROOM</small></div><span class="art-caption">TODO CUENTA.</span>
    </div>
    <div class="hero-index">01 <span>/ 03</span></div>
</section>

<section class="stats mb-9 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4" aria-label="Resumen del inventario">
    <article class="stat stat-products min-w-0 rounded-xl border border-wm-border bg-wm-panel p-4 shadow-lg shadow-black/10 transition hover:-translate-y-0.5"><div class="stat-top"><span class="stat-label text-[10px] font-semibold uppercase tracking-[0.12em] text-wm-muted">Catálogo</span><span class="stat-symbol" aria-hidden="true">▦</span></div><div class="stat-content mt-3 flex flex-wrap items-baseline gap-2 text-wm-text"><strong class="text-3xl font-extrabold tracking-tight text-wm-text">{{ $totalProducts }}</strong><span>Productos registrados</span></div><div class="stat-foot"><span class="stat-line"></span> En tu catálogo</div></article>
    <article class="stat stat-units min-w-0 rounded-xl border border-wm-border bg-wm-panel p-4 shadow-lg shadow-black/10 transition hover:-translate-y-0.5"><div class="stat-top"><span class="stat-label text-[10px] font-semibold uppercase tracking-[0.12em] text-wm-muted">Existencias</span><span class="stat-symbol" aria-hidden="true">↗</span></div><div class="stat-content mt-3 flex flex-wrap items-baseline gap-2 text-wm-text"><strong class="text-3xl font-extrabold tracking-tight text-wm-text">{{ $totalUnits }}</strong><span>Unidades disponibles</span></div><div class="stat-foot"><span class="stat-line"></span> Stock actual</div></article>
    <article class="stat stat-warning min-w-0 rounded-xl border border-wm-border bg-wm-panel p-4 shadow-lg shadow-black/10 transition hover:-translate-y-0.5 {{ $lowStockCount > 0 ? 'has-alert' : '' }}"><div class="stat-top"><span class="stat-label text-[10px] font-semibold uppercase tracking-[0.12em] text-wm-muted">Atención</span><span class="stat-symbol" aria-hidden="true">!</span></div><div class="stat-content mt-3 flex flex-wrap items-baseline gap-2 text-wm-text"><strong class="text-3xl font-extrabold tracking-tight text-wm-text">{{ $lowStockCount }}</strong><span>Por debajo del mínimo</span></div><div class="stat-foot"><span class="stat-line"></span> Productos por reponer</div></article>
<article class="stat stat-value min-w-0 rounded-xl border border-wm-border bg-wm-panel p-4 shadow-lg shadow-black/10 transition hover:-translate-y-0.5"><div class="stat-top"><span class="stat-label text-[10px] font-semibold uppercase tracking-[0.12em] text-wm-muted">Valor de compra</span><span class="stat-symbol" aria-hidden="true">$</span></div><div class="stat-content mt-3 flex flex-wrap items-baseline gap-2 text-wm-text"><strong class="text-2xl font-extrabold tracking-tight text-wm-text">$ {{ number_format((float) $inventoryValue, 2) }}</strong><span>Valor al costo</span></div><div class="stat-foot"><span class="stat-line"></span> Capital en inventario</div></article>
</section>

<div class="section-kicker mb-4 flex items-center gap-3 text-[10px] font-semibold uppercase tracking-[0.16em] text-wm-orange-strong"><span>02</span><span>Operación diaria</span><i></i></div>
<div class="columns operation-grid grid grid-cols-1 gap-5 xl:grid-cols-2">

    @if (session('inventory_role') === 'admin' || session('admin_authenticated'))
        <section class="panel panel-form panel-create rounded-2xl border border-wm-border bg-wm-panel p-5 shadow-lg shadow-black/10 sm:p-6">
            <div class="panel-heading mb-2 flex items-center gap-3"><div class="panel-heading-icon grid size-10 shrink-0 place-items-center rounded-xl border border-wm-border bg-wm-panel-soft text-xl font-semibold text-wm-orange">＋</div><div><p class="eyebrow">Ampliar catálogo</p><h2 class="text-xl font-bold tracking-tight text-wm-text">Nuevo producto</h2></div></div>
            <p class="panel-description mb-5 text-sm leading-6 text-wm-muted">Registra el artículo con un código único y sus datos comerciales.</p>
            <form method="POST" action="{{ route('products.store') }}" class="form-grid product-form-grid gap-x-4 gap-y-4">
                @csrf

                <div class="product-form-field">
                    <label for="product-sku">Código SKU</label>
                    <input class="wm-control" id="product-sku" name="sku" value="{{ old('sku') }}" required maxlength="64" pattern="[A-Za-z0-9_-]+" placeholder="Ej. WM-CAFE-500">
                </div>

                <div class="product-form-field">
                    <label for="product-name">Nombre del producto</label>
                    <input class="wm-control" id="product-name" name="name" value="{{ old('name') }}" required maxlength="150" placeholder="Ej. Café molido 500 g">
                </div>

                <div class="product-form-field">
                    <label for="product-category">Categoría</label>
                    <select class="wm-control" id="product-category" name="category_id" required>
                        <option value="">Selecciona una categoría</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}" @selected((string) old('category_id') === (string) $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="product-form-field">
                    <label for="product-supplier">Proveedor&nbsp;(opcional)</label>
                    <select class="wm-control" id="product-supplier" name="supplier_id">
                        <option value="">Sin proveedor asignado</option>
                        @foreach ($suppliers as $supplier)
                            <option value="{{ $supplier->id }}" @selected((string) old('supplier_id') === (string) $supplier->id)>{{ $supplier->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="product-form-field">
                    <label for="product-stock">Existencia inicial</label>
                    <input class="wm-control" id="product-stock" type="number" name="stock" value="{{ old('stock', 0) }}" min="0" required>
                </div>

                <div class="product-form-field">
                    <label for="product-minimum-stock">Stock mínimo</label>
                    <input class="wm-control" id="product-minimum-stock" type="number" name="minimum_stock" value="{{ old('minimum_stock', 5) }}" min="0" required>
                </div>

                <div class="product-form-field">
                    <label for="product-buy-price">Precio de compra</label>
                    <input class="wm-control" id="product-buy-price" type="number" name="buy_price" value="{{ old('buy_price', 0) }}" min="0" step="0.01" required>
                </div>

                <div class="product-form-field">
                    <label for="product-sale-price">Precio de venta</label>
                    <input class="wm-control" id="product-sale-price" type="number" name="sale_price" value="{{ old('sale_price', 0) }}" min="0" step="0.01" required>
                </div>

                <button class="button button-dark wm-action" type="submit">Guardar producto <span aria-hidden="true">↗</span></button>
            </form>
        </section>
    @endif

    <section class="panel panel-form panel-movement rounded-2xl border border-wm-border bg-wm-panel p-5 shadow-lg shadow-black/10 sm:p-6">
        <div class="panel-heading mb-2 flex items-center gap-3"><div class="panel-heading-icon icon-orange grid size-10 shrink-0 place-items-center rounded-xl border border-wm-border bg-wm-orange-soft text-xl font-semibold text-wm-orange-strong">⇄</div><div><p class="eyebrow">Actualizar existencias</p><h2 class="text-xl font-bold tracking-tight text-wm-text">Registrar movimiento</h2></div></div>
        <p class="panel-description mb-5 text-sm leading-6 text-wm-muted">Registra mercancía que entra o sale de tu tienda.</p>
        <form method="POST" action="{{ route('movements.store') }}" class="form-stack gap-4">
            @csrf
            <label for="movement-product-search">Producto
                <input
                    id="movement-product-search"
                    type="search"
                    list="movement-product-options"
                    data-product-autocomplete
                    data-endpoint="{{ route('products.lookup') }}"
                    data-target="#movement-product-id"
                    data-list="#movement-product-options"
                    data-hint="#movement-product-hint"
                    data-require-selection="true"
                    value="{{ $selectedMovementProduct ? $selectedMovementProduct->name.' · '.($selectedMovementProduct->sku ?: 'Sin SKU').' ('.$selectedMovementProduct->stock.' disponibles)' : old('product_search') }}"
                    placeholder="Buscar por nombre o SKU…"
                    autocomplete="off"
                    required
                >
                <input class="wm-control" type="hidden" id="movement-product-id" name="product_id" value="{{ $selectedMovementProduct?->id ?? old('product_id') }}">
                <datalist id="movement-product-options"></datalist>
                <small class="muted" id="movement-product-hint" aria-live="polite">Escribe al menos 2 caracteres del nombre o del SKU.</small>
            </label>
            <div class="form-grid movement-form-row">
                <label>Tipo de movimiento<select class="wm-control" name="type" required><option value="entry" @selected(old('type', 'entry') === 'entry')>＋ Entrada</option><option value="exit" @selected(old('type') === 'exit')>− Salida / venta</option></select></label>
                <label>Cantidad<input class="wm-control" type="number" name="quantity" value="{{ old('quantity', 1) }}" min="1" required></label>
            </div>
            <label>Motivo u observación<input class="wm-control" name="notes" value="{{ old('notes') }}" maxlength="500" placeholder="Proveedor, venta o ajuste" required></label>
            <button class="button button-orange wm-action" type="submit">Guardar movimiento <span aria-hidden="true">↗</span></button>
        </form>
    </section>
</div>

<section class="panel panel-table rounded-2xl border border-wm-border bg-wm-panel p-5 shadow-lg shadow-black/10 sm:p-6" id="productos">
    <div class="section-heading mb-5 flex flex-col items-start justify-between gap-4 xl:flex-row xl:items-end">
        <div><p class="eyebrow">03 / Catálogo</p><h2>Todos los productos</h2><p class="muted section-subtitle">Consulta el código, proveedor, estado y precios de cada artículo.</p></div>
        <form method="GET" action="{{ route('dashboard') }}" class="search">
            <label class="sr-only" for="product-search">Buscar por producto, SKU, categoría o proveedor</label><input class="wm-control" id="product-search" name="search" value="{{ $search }}" placeholder="Buscar por nombre, SKU o categoría…">
            <button class="button button-search wm-action" type="submit">Buscar</button>
            @if ($search !== '')<a class="button quiet wm-action" href="{{ route('dashboard') }}">Limpiar</a>@endif
        </form>
    </div>

    <div class="table-scroll max-w-full overflow-x-auto rounded-xl border border-wm-border bg-wm-panel"><table>
        <thead><tr><th scope="col">SKU</th><th scope="col">Producto</th><th scope="col">Categoría</th><th scope="col">Proveedor</th><th scope="col">Existencia</th><th scope="col">Estado</th><th scope="col">Mínimo</th><th scope="col">Compra</th><th scope="col">Venta</th>@if (session('inventory_role') === 'admin' || session('admin_authenticated'))<th scope="col">Acciones</th>@endif</tr></thead>
        <tbody>
            @forelse ($products as $product)
                @php $status = $product->stock <= $product->minimum_stock ? 'Reponer' : 'Disponible'; $statusClass = $product->stock <= $product->minimum_stock ? 'badge-warning' : 'badge-good'; @endphp
                <tr>
                    <td><strong>{{ $product->sku ?: '—' }}</strong></td><td><strong class="product-name">{{ $product->name }}</strong></td><td><span class="category-label">{{ $product->category }}</span></td><td>{{ $product->supplier?->name ?? '—' }}</td><td><strong>{{ $product->stock }}</strong></td>
                    <td><span class="badge {{ $statusClass }}"><i></i>{{ $status }}</span></td><td>{{ $product->minimum_stock }}</td><td>{{ '$' }}{{ number_format((float) $product->buy_price, 2) }}</td><td>{{ '$' }}{{ number_format((float) $product->sale_price, 2) }}</td>
                    @if (session('inventory_role') === 'admin' || session('admin_authenticated'))
                        <td class="actions"><a href="{{ route('products.edit', $product) }}">Editar</a><form method="POST" action="{{ route('products.destroy', $product) }}" onsubmit="return confirm('¿Seguro que deseas eliminar este producto?')">@csrf @method('DELETE')<button class="text-danger" type="submit">Eliminar</button></form></td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ session('inventory_role') === 'admin' || session('admin_authenticated') ? 10 : 9 }}" class="empty"><span class="empty-mark">▦</span><strong>No hay productos para mostrar.</strong><span>Prueba con otra búsqueda o agrega un producto nuevo.</span></td></tr>
            @endforelse
        </tbody>
    </table></div>


    {{ $products->links() }}
</section>

<section class="panel panel-table recent-panel rounded-2xl border border-wm-border bg-wm-panel p-5 shadow-lg shadow-black/10 sm:p-6">
    <div class="section-heading mb-5 flex flex-col items-start justify-between gap-4 xl:flex-row xl:items-end"><div><p class="eyebrow">Actividad reciente</p><h2>Últimos movimientos</h2></div><a class="button button-outline wm-action" href="{{ route('movements.index') }}">Ver historial completo <span aria-hidden="true">→</span></a></div>
    <div class="table-scroll max-w-full overflow-x-auto rounded-xl border border-wm-border bg-wm-panel"><table>
        <thead><tr><th>Fecha</th><th>Producto</th><th>Movimiento</th><th>Cantidad</th><th>Motivo / observación</th><th>Responsable</th></tr></thead>
        <tbody>
            @forelse ($recentMovements as $movement)
                <tr><td>{{ $movement->created_at->format('d/m/Y H:i') }}</td><td><strong>{{ $movement->product->name }}</strong></td><td><span class="movement-type {{ $movement->type === 'entry' ? 'entry' : 'exit' }}">{{ $movement->type === 'entry' ? 'Entrada' : 'Salida' }}</span></td><td>{{ $movement->quantity }}</td><td>{{ $movement->notes ?: '—' }}</td><td>{{ $movement->created_by ?: 'Histórico anterior' }}</td></tr>
            @empty
                <tr><td colspan="6" class="empty">Todavía no hay movimientos.</td></tr>
            @endforelse
        </tbody>
    </table></div>
</section>
@endsection
 }}{{ number_format((float) $inventoryValue, 2) }}</strong><span>Valor al costo</span></div><div class="stat-foot"><span class="stat-line"></span> Capital en inventario</div></article>
</section>

<div class="section-kicker mb-4 flex items-center gap-3 text-[10px] font-semibold uppercase tracking-[0.16em] text-wm-orange-strong"><span>02</span><span>Operación diaria</span><i></i></div>
<div class="columns operation-grid grid grid-cols-1 gap-5 xl:grid-cols-2">

    @if (session('inventory_role') === 'admin' || session('admin_authenticated'))
        <section class="panel panel-form panel-create rounded-2xl border border-wm-border bg-wm-panel p-5 shadow-lg shadow-black/10 sm:p-6">
            <div class="panel-heading mb-2 flex items-center gap-3"><div class="panel-heading-icon grid size-10 shrink-0 place-items-center rounded-xl border border-wm-border bg-wm-panel-soft text-xl font-semibold text-wm-orange">＋</div><div><p class="eyebrow">Ampliar catálogo</p><h2 class="text-xl font-bold tracking-tight text-wm-text">Nuevo producto</h2></div></div>
            <p class="panel-description mb-5 text-sm leading-6 text-wm-muted">Registra el artículo con un código único y sus datos comerciales.</p>
            <form method="POST" action="{{ route('products.store') }}" class="form-grid product-form-grid gap-x-4 gap-y-4">
                @csrf

                <div class="product-form-field">
                    <label for="product-sku">Código SKU</label>
                    <input class="wm-control" id="product-sku" name="sku" value="{{ old('sku') }}" required maxlength="64" pattern="[A-Za-z0-9_-]+" placeholder="Ej. WM-CAFE-500">
                </div>

                <div class="product-form-field">
                    <label for="product-name">Nombre del producto</label>
                    <input class="wm-control" id="product-name" name="name" value="{{ old('name') }}" required maxlength="150" placeholder="Ej. Café molido 500 g">
                </div>

                <div class="product-form-field">
                    <label for="product-category">Categoría</label>
                    <select class="wm-control" id="product-category" name="category_id" required>
                        <option value="">Selecciona una categoría</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}" @selected((string) old('category_id') === (string) $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="product-form-field">
                    <label for="product-supplier">Proveedor&nbsp;(opcional)</label>
                    <select class="wm-control" id="product-supplier" name="supplier_id">
                        <option value="">Sin proveedor asignado</option>
                        @foreach ($suppliers as $supplier)
                            <option value="{{ $supplier->id }}" @selected((string) old('supplier_id') === (string) $supplier->id)>{{ $supplier->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="product-form-field">
                    <label for="product-stock">Existencia inicial</label>
                    <input class="wm-control" id="product-stock" type="number" name="stock" value="{{ old('stock', 0) }}" min="0" required>
                </div>

                <div class="product-form-field">
                    <label for="product-minimum-stock">Stock mínimo</label>
                    <input class="wm-control" id="product-minimum-stock" type="number" name="minimum_stock" value="{{ old('minimum_stock', 5) }}" min="0" required>
                </div>

                <div class="product-form-field">
                    <label for="product-buy-price">Precio de compra</label>
                    <input class="wm-control" id="product-buy-price" type="number" name="buy_price" value="{{ old('buy_price', 0) }}" min="0" step="0.01" required>
                </div>

                <div class="product-form-field">
                    <label for="product-sale-price">Precio de venta</label>
                    <input class="wm-control" id="product-sale-price" type="number" name="sale_price" value="{{ old('sale_price', 0) }}" min="0" step="0.01" required>
                </div>

                <button class="button button-dark wm-action" type="submit">Guardar producto <span aria-hidden="true">↗</span></button>
            </form>
        </section>
    @endif

    <section class="panel panel-form panel-movement rounded-2xl border border-wm-border bg-wm-panel p-5 shadow-lg shadow-black/10 sm:p-6">
        <div class="panel-heading mb-2 flex items-center gap-3"><div class="panel-heading-icon icon-orange grid size-10 shrink-0 place-items-center rounded-xl border border-wm-border bg-wm-orange-soft text-xl font-semibold text-wm-orange-strong">⇄</div><div><p class="eyebrow">Actualizar existencias</p><h2 class="text-xl font-bold tracking-tight text-wm-text">Registrar movimiento</h2></div></div>
        <p class="panel-description mb-5 text-sm leading-6 text-wm-muted">Registra mercancía que entra o sale de tu tienda.</p>
        <form method="POST" action="{{ route('movements.store') }}" class="form-stack gap-4">
            @csrf
            <label for="movement-product-search">Producto
                <input
                    id="movement-product-search"
                    type="search"
                    list="movement-product-options"
                    data-product-autocomplete
                    data-endpoint="{{ route('products.lookup') }}"
                    data-target="#movement-product-id"
                    data-list="#movement-product-options"
                    data-hint="#movement-product-hint"
                    data-require-selection="true"
                    value="{{ $selectedMovementProduct ? $selectedMovementProduct->name.' · '.($selectedMovementProduct->sku ?: 'Sin SKU').' ('.$selectedMovementProduct->stock.' disponibles)' : old('product_search') }}"
                    placeholder="Buscar por nombre o SKU…"
                    autocomplete="off"
                    required
                >
                <input class="wm-control" type="hidden" id="movement-product-id" name="product_id" value="{{ $selectedMovementProduct?->id ?? old('product_id') }}">
                <datalist id="movement-product-options"></datalist>
                <small class="muted" id="movement-product-hint" aria-live="polite">Escribe al menos 2 caracteres del nombre o del SKU.</small>
            </label>
            <div class="form-grid movement-form-row">
                <label>Tipo de movimiento<select class="wm-control" name="type" required><option value="entry" @selected(old('type', 'entry') === 'entry')>＋ Entrada</option><option value="exit" @selected(old('type') === 'exit')>− Salida / venta</option></select></label>
                <label>Cantidad<input class="wm-control" type="number" name="quantity" value="{{ old('quantity', 1) }}" min="1" required></label>
            </div>
            <label>Motivo u observación<input class="wm-control" name="notes" value="{{ old('notes') }}" maxlength="500" placeholder="Proveedor, venta o ajuste" required></label>
            <button class="button button-orange wm-action" type="submit">Guardar movimiento <span aria-hidden="true">↗</span></button>
        </form>
    </section>
</div>

<section class="panel panel-table rounded-2xl border border-wm-border bg-wm-panel p-5 shadow-lg shadow-black/10 sm:p-6" id="productos">
    <div class="section-heading mb-5 flex flex-col items-start justify-between gap-4 xl:flex-row xl:items-end">
        <div><p class="eyebrow">03 / Catálogo</p><h2>Todos los productos</h2><p class="muted section-subtitle">Consulta el código, proveedor, estado y precios de cada artículo.</p></div>
        <form method="GET" action="{{ route('dashboard') }}" class="search">
            <label class="sr-only" for="product-search">Buscar por producto, SKU, categoría o proveedor</label><input class="wm-control" id="product-search" name="search" value="{{ $search }}" placeholder="Buscar por nombre, SKU o categoría…">
            <button class="button button-search wm-action" type="submit">Buscar</button>
            @if ($search !== '')<a class="button quiet wm-action" href="{{ route('dashboard') }}">Limpiar</a>@endif
        </form>
    </div>

    <div class="table-scroll max-w-full overflow-x-auto rounded-xl border border-wm-border bg-wm-panel"><table>
        <thead><tr><th scope="col">SKU</th><th scope="col">Producto</th><th scope="col">Categoría</th><th scope="col">Proveedor</th><th scope="col">Existencia</th><th scope="col">Estado</th><th scope="col">Mínimo</th><th scope="col">Compra</th><th scope="col">Venta</th>@if (session('inventory_role') === 'admin' || session('admin_authenticated'))<th scope="col">Acciones</th>@endif</tr></thead>
        <tbody>
            @forelse ($products as $product)
                @php $status = $product->stock <= $product->minimum_stock ? 'Reponer' : 'Disponible'; $statusClass = $product->stock <= $product->minimum_stock ? 'badge-warning' : 'badge-good'; @endphp
                <tr>
                    <td><strong>{{ $product->sku ?: '—' }}</strong></td><td><strong class="product-name">{{ $product->name }}</strong></td><td><span class="category-label">{{ $product->category }}</span></td><td>{{ $product->supplier?->name ?? '—' }}</td><td><strong>{{ $product->stock }}</strong></td>
                    <td><span class="badge {{ $statusClass }}"><i></i>{{ $status }}</span></td><td>{{ $product->minimum_stock }}</td><td>{{ '$' }}{{ number_format((float) $product->buy_price, 2) }}</td><td>{{ '$' }}{{ number_format((float) $product->sale_price, 2) }}</td>
                    @if (session('inventory_role') === 'admin' || session('admin_authenticated'))
                        <td class="actions"><a href="{{ route('products.edit', $product) }}">Editar</a><form method="POST" action="{{ route('products.destroy', $product) }}" onsubmit="return confirm('¿Seguro que deseas eliminar este producto?')">@csrf @method('DELETE')<button class="text-danger" type="submit">Eliminar</button></form></td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ session('inventory_role') === 'admin' || session('admin_authenticated') ? 10 : 9 }}" class="empty"><span class="empty-mark">▦</span><strong>No hay productos para mostrar.</strong><span>Prueba con otra búsqueda o agrega un producto nuevo.</span></td></tr>
            @endforelse
        </tbody>
    </table></div>


    {{ $products->links() }}
</section>

<section class="panel panel-table recent-panel rounded-2xl border border-wm-border bg-wm-panel p-5 shadow-lg shadow-black/10 sm:p-6">
    <div class="section-heading mb-5 flex flex-col items-start justify-between gap-4 xl:flex-row xl:items-end"><div><p class="eyebrow">Actividad reciente</p><h2>Últimos movimientos</h2></div><a class="button button-outline wm-action" href="{{ route('movements.index') }}">Ver historial completo <span aria-hidden="true">→</span></a></div>
    <div class="table-scroll max-w-full overflow-x-auto rounded-xl border border-wm-border bg-wm-panel"><table>
        <thead><tr><th>Fecha</th><th>Producto</th><th>Movimiento</th><th>Cantidad</th><th>Motivo / observación</th><th>Responsable</th></tr></thead>
        <tbody>
            @forelse ($recentMovements as $movement)
                <tr><td>{{ $movement->created_at->format('d/m/Y H:i') }}</td><td><strong>{{ $movement->product->name }}</strong></td><td><span class="movement-type {{ $movement->type === 'entry' ? 'entry' : 'exit' }}">{{ $movement->type === 'entry' ? 'Entrada' : 'Salida' }}</span></td><td>{{ $movement->quantity }}</td><td>{{ $movement->notes ?: '—' }}</td><td>{{ $movement->created_by ?: 'Histórico anterior' }}</td></tr>
            @empty
                <tr><td colspan="6" class="empty">Todavía no hay movimientos.</td></tr>
            @endforelse
        </tbody>
    </table></div>
</section>
@endsection
 }}{{ number_format((float) $inventoryValue, 2) }}</strong><span>Valor al costo</span></div><div class="stat-foot"><span class="stat-line"></span> Capital en inventario</div></article>
</section>

<div class="section-kicker mb-4 flex items-center gap-3 text-[10px] font-semibold uppercase tracking-[0.16em] text-wm-orange-strong"><span>02</span><span>Operación diaria</span><i></i></div>
<div class="columns operation-grid grid grid-cols-1 gap-5 xl:grid-cols-2">

    @if (session('inventory_role') === 'admin' || session('admin_authenticated'))
        <section class="panel panel-form panel-create rounded-2xl border border-wm-border bg-wm-panel p-5 shadow-lg shadow-black/10 sm:p-6">
            <div class="panel-heading mb-2 flex items-center gap-3"><div class="panel-heading-icon grid size-10 shrink-0 place-items-center rounded-xl border border-wm-border bg-wm-panel-soft text-xl font-semibold text-wm-orange">＋</div><div><p class="eyebrow">Ampliar catálogo</p><h2 class="text-xl font-bold tracking-tight text-wm-text">Nuevo producto</h2></div></div>
            <p class="panel-description mb-5 text-sm leading-6 text-wm-muted">Registra el artículo con un código único y sus datos comerciales.</p>
            <form method="POST" action="{{ route('products.store') }}" class="form-grid product-form-grid gap-x-4 gap-y-4">
                @csrf

                <div class="product-form-field">
                    <label for="product-sku">Código SKU</label>
                    <input class="wm-control" id="product-sku" name="sku" value="{{ old('sku') }}" required maxlength="64" pattern="[A-Za-z0-9_-]+" placeholder="Ej. WM-CAFE-500">
                </div>

                <div class="product-form-field">
                    <label for="product-name">Nombre del producto</label>
                    <input class="wm-control" id="product-name" name="name" value="{{ old('name') }}" required maxlength="150" placeholder="Ej. Café molido 500 g">
                </div>

                <div class="product-form-field">
                    <label for="product-category">Categoría</label>
                    <select class="wm-control" id="product-category" name="category_id" required>
                        <option value="">Selecciona una categoría</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}" @selected((string) old('category_id') === (string) $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="product-form-field">
                    <label for="product-supplier">Proveedor&nbsp;(opcional)</label>
                    <select class="wm-control" id="product-supplier" name="supplier_id">
                        <option value="">Sin proveedor asignado</option>
                        @foreach ($suppliers as $supplier)
                            <option value="{{ $supplier->id }}" @selected((string) old('supplier_id') === (string) $supplier->id)>{{ $supplier->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="product-form-field">
                    <label for="product-stock">Existencia inicial</label>
                    <input class="wm-control" id="product-stock" type="number" name="stock" value="{{ old('stock', 0) }}" min="0" required>
                </div>

                <div class="product-form-field">
                    <label for="product-minimum-stock">Stock mínimo</label>
                    <input class="wm-control" id="product-minimum-stock" type="number" name="minimum_stock" value="{{ old('minimum_stock', 5) }}" min="0" required>
                </div>

                <div class="product-form-field">
                    <label for="product-buy-price">Precio de compra</label>
                    <input class="wm-control" id="product-buy-price" type="number" name="buy_price" value="{{ old('buy_price', 0) }}" min="0" step="0.01" required>
                </div>

                <div class="product-form-field">
                    <label for="product-sale-price">Precio de venta</label>
                    <input class="wm-control" id="product-sale-price" type="number" name="sale_price" value="{{ old('sale_price', 0) }}" min="0" step="0.01" required>
                </div>

                <button class="button button-dark wm-action" type="submit">Guardar producto <span aria-hidden="true">↗</span></button>
            </form>
        </section>
    @endif

    <section class="panel panel-form panel-movement rounded-2xl border border-wm-border bg-wm-panel p-5 shadow-lg shadow-black/10 sm:p-6">
        <div class="panel-heading mb-2 flex items-center gap-3"><div class="panel-heading-icon icon-orange grid size-10 shrink-0 place-items-center rounded-xl border border-wm-border bg-wm-orange-soft text-xl font-semibold text-wm-orange-strong">⇄</div><div><p class="eyebrow">Actualizar existencias</p><h2 class="text-xl font-bold tracking-tight text-wm-text">Registrar movimiento</h2></div></div>
        <p class="panel-description mb-5 text-sm leading-6 text-wm-muted">Registra mercancía que entra o sale de tu tienda.</p>
        <form method="POST" action="{{ route('movements.store') }}" class="form-stack gap-4">
            @csrf
            <label for="movement-product-search">Producto
                <input
                    id="movement-product-search"
                    type="search"
                    list="movement-product-options"
                    data-product-autocomplete
                    data-endpoint="{{ route('products.lookup') }}"
                    data-target="#movement-product-id"
                    data-list="#movement-product-options"
                    data-hint="#movement-product-hint"
                    data-require-selection="true"
                    value="{{ $selectedMovementProduct ? $selectedMovementProduct->name.' · '.($selectedMovementProduct->sku ?: 'Sin SKU').' ('.$selectedMovementProduct->stock.' disponibles)' : old('product_search') }}"
                    placeholder="Buscar por nombre o SKU…"
                    autocomplete="off"
                    required
                >
                <input class="wm-control" type="hidden" id="movement-product-id" name="product_id" value="{{ $selectedMovementProduct?->id ?? old('product_id') }}">
                <datalist id="movement-product-options"></datalist>
                <small class="muted" id="movement-product-hint" aria-live="polite">Escribe al menos 2 caracteres del nombre o del SKU.</small>
            </label>
            <div class="form-grid movement-form-row">
                <label>Tipo de movimiento<select class="wm-control" name="type" required><option value="entry" @selected(old('type', 'entry') === 'entry')>＋ Entrada</option><option value="exit" @selected(old('type') === 'exit')>− Salida / venta</option></select></label>
                <label>Cantidad<input class="wm-control" type="number" name="quantity" value="{{ old('quantity', 1) }}" min="1" required></label>
            </div>
            <label>Motivo u observación<input class="wm-control" name="notes" value="{{ old('notes') }}" maxlength="500" placeholder="Proveedor, venta o ajuste" required></label>
            <button class="button button-orange wm-action" type="submit">Guardar movimiento <span aria-hidden="true">↗</span></button>
        </form>
    </section>
</div>

<section class="panel panel-table rounded-2xl border border-wm-border bg-wm-panel p-5 shadow-lg shadow-black/10 sm:p-6" id="productos">
    <div class="section-heading mb-5 flex flex-col items-start justify-between gap-4 xl:flex-row xl:items-end">
        <div><p class="eyebrow">03 / Catálogo</p><h2>Todos los productos</h2><p class="muted section-subtitle">Consulta el código, proveedor, estado y precios de cada artículo.</p></div>
        <form method="GET" action="{{ route('dashboard') }}" class="search">
            <label class="sr-only" for="product-search">Buscar por producto, SKU, categoría o proveedor</label><input class="wm-control" id="product-search" name="search" value="{{ $search }}" placeholder="Buscar por nombre, SKU o categoría…">
            <button class="button button-search wm-action" type="submit">Buscar</button>
            @if ($search !== '')<a class="button quiet wm-action" href="{{ route('dashboard') }}">Limpiar</a>@endif
        </form>
    </div>

    <div class="table-scroll max-w-full overflow-x-auto rounded-xl border border-wm-border bg-wm-panel"><table>
        <thead><tr><th scope="col">SKU</th><th scope="col">Producto</th><th scope="col">Categoría</th><th scope="col">Proveedor</th><th scope="col">Existencia</th><th scope="col">Estado</th><th scope="col">Mínimo</th><th scope="col">Compra</th><th scope="col">Venta</th>@if (session('inventory_role') === 'admin' || session('admin_authenticated'))<th scope="col">Acciones</th>@endif</tr></thead>
        <tbody>
            @forelse ($products as $product)
                @php $status = $product->stock <= $product->minimum_stock ? 'Reponer' : 'Disponible'; $statusClass = $product->stock <= $product->minimum_stock ? 'badge-warning' : 'badge-good'; @endphp
                <tr>
                    <td><strong>{{ $product->sku ?: '—' }}</strong></td><td><strong class="product-name">{{ $product->name }}</strong></td><td><span class="category-label">{{ $product->category }}</span></td><td>{{ $product->supplier?->name ?? '—' }}</td><td><strong>{{ $product->stock }}</strong></td>
                    <td><span class="badge {{ $statusClass }}"><i></i>{{ $status }}</span></td><td>{{ $product->minimum_stock }}</td><td>{{ '$' }}{{ number_format((float) $product->buy_price, 2) }}</td><td>{{ '$' }}{{ number_format((float) $product->sale_price, 2) }}</td>
                    @if (session('inventory_role') === 'admin' || session('admin_authenticated'))
                        <td class="actions"><a href="{{ route('products.edit', $product) }}">Editar</a><form method="POST" action="{{ route('products.destroy', $product) }}" onsubmit="return confirm('¿Seguro que deseas eliminar este producto?')">@csrf @method('DELETE')<button class="text-danger" type="submit">Eliminar</button></form></td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ session('inventory_role') === 'admin' || session('admin_authenticated') ? 10 : 9 }}" class="empty"><span class="empty-mark">▦</span><strong>No hay productos para mostrar.</strong><span>Prueba con otra búsqueda o agrega un producto nuevo.</span></td></tr>
            @endforelse
        </tbody>
    </table></div>


    {{ $products->links() }}
</section>

<section class="panel panel-table recent-panel rounded-2xl border border-wm-border bg-wm-panel p-5 shadow-lg shadow-black/10 sm:p-6">
    <div class="section-heading mb-5 flex flex-col items-start justify-between gap-4 xl:flex-row xl:items-end"><div><p class="eyebrow">Actividad reciente</p><h2>Últimos movimientos</h2></div><a class="button button-outline wm-action" href="{{ route('movements.index') }}">Ver historial completo <span aria-hidden="true">→</span></a></div>
    <div class="table-scroll max-w-full overflow-x-auto rounded-xl border border-wm-border bg-wm-panel"><table>
        <thead><tr><th>Fecha</th><th>Producto</th><th>Movimiento</th><th>Cantidad</th><th>Motivo / observación</th><th>Responsable</th></tr></thead>
        <tbody>
            @forelse ($recentMovements as $movement)
                <tr><td>{{ $movement->created_at->format('d/m/Y H:i') }}</td><td><strong>{{ $movement->product->name }}</strong></td><td><span class="movement-type {{ $movement->type === 'entry' ? 'entry' : 'exit' }}">{{ $movement->type === 'entry' ? 'Entrada' : 'Salida' }}</span></td><td>{{ $movement->quantity }}</td><td>{{ $movement->notes ?: '—' }}</td><td>{{ $movement->created_by ?: 'Histórico anterior' }}</td></tr>
            @empty
                <tr><td colspan="6" class="empty">Todavía no hay movimientos.</td></tr>
            @endforelse
        </tbody>
    </table></div>
</section>
@endsection
 }}{{ number_format((float) $inventoryValue, 2) }}</strong><span>Valor al costo</span></div><div class="stat-foot"><span class="stat-line"></span> Capital en inventario</div></article>
</section>

<div class="section-kicker mb-4 flex items-center gap-3 text-[10px] font-semibold uppercase tracking-[0.16em] text-wm-orange-strong"><span>02</span><span>Operación diaria</span><i></i></div>
<div class="columns operation-grid grid grid-cols-1 gap-5 xl:grid-cols-2">

    @if (session('inventory_role') === 'admin' || session('admin_authenticated'))
        <section class="panel panel-form panel-create rounded-2xl border border-wm-border bg-wm-panel p-5 shadow-lg shadow-black/10 sm:p-6">
            <div class="panel-heading mb-2 flex items-center gap-3"><div class="panel-heading-icon grid size-10 shrink-0 place-items-center rounded-xl border border-wm-border bg-wm-panel-soft text-xl font-semibold text-wm-orange">＋</div><div><p class="eyebrow">Ampliar catálogo</p><h2 class="text-xl font-bold tracking-tight text-wm-text">Nuevo producto</h2></div></div>
            <p class="panel-description mb-5 text-sm leading-6 text-wm-muted">Registra el artículo con un código único y sus datos comerciales.</p>
            <form method="POST" action="{{ route('products.store') }}" class="form-grid product-form-grid gap-x-4 gap-y-4">
                @csrf

                <div class="product-form-field">
                    <label for="product-sku">Código SKU</label>
                    <input class="wm-control" id="product-sku" name="sku" value="{{ old('sku') }}" required maxlength="64" pattern="[A-Za-z0-9_-]+" placeholder="Ej. WM-CAFE-500">
                </div>

                <div class="product-form-field">
                    <label for="product-name">Nombre del producto</label>
                    <input class="wm-control" id="product-name" name="name" value="{{ old('name') }}" required maxlength="150" placeholder="Ej. Café molido 500 g">
                </div>

                <div class="product-form-field">
                    <label for="product-category">Categoría</label>
                    <select class="wm-control" id="product-category" name="category_id" required>
                        <option value="">Selecciona una categoría</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}" @selected((string) old('category_id') === (string) $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="product-form-field">
                    <label for="product-supplier">Proveedor&nbsp;(opcional)</label>
                    <select class="wm-control" id="product-supplier" name="supplier_id">
                        <option value="">Sin proveedor asignado</option>
                        @foreach ($suppliers as $supplier)
                            <option value="{{ $supplier->id }}" @selected((string) old('supplier_id') === (string) $supplier->id)>{{ $supplier->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="product-form-field">
                    <label for="product-stock">Existencia inicial</label>
                    <input class="wm-control" id="product-stock" type="number" name="stock" value="{{ old('stock', 0) }}" min="0" required>
                </div>

                <div class="product-form-field">
                    <label for="product-minimum-stock">Stock mínimo</label>
                    <input class="wm-control" id="product-minimum-stock" type="number" name="minimum_stock" value="{{ old('minimum_stock', 5) }}" min="0" required>
                </div>

                <div class="product-form-field">
                    <label for="product-buy-price">Precio de compra</label>
                    <input class="wm-control" id="product-buy-price" type="number" name="buy_price" value="{{ old('buy_price', 0) }}" min="0" step="0.01" required>
                </div>

                <div class="product-form-field">
                    <label for="product-sale-price">Precio de venta</label>
                    <input class="wm-control" id="product-sale-price" type="number" name="sale_price" value="{{ old('sale_price', 0) }}" min="0" step="0.01" required>
                </div>

                <button class="button button-dark wm-action" type="submit">Guardar producto <span aria-hidden="true">↗</span></button>
            </form>
        </section>
    @endif

    <section class="panel panel-form panel-movement rounded-2xl border border-wm-border bg-wm-panel p-5 shadow-lg shadow-black/10 sm:p-6">
        <div class="panel-heading mb-2 flex items-center gap-3"><div class="panel-heading-icon icon-orange grid size-10 shrink-0 place-items-center rounded-xl border border-wm-border bg-wm-orange-soft text-xl font-semibold text-wm-orange-strong">⇄</div><div><p class="eyebrow">Actualizar existencias</p><h2 class="text-xl font-bold tracking-tight text-wm-text">Registrar movimiento</h2></div></div>
        <p class="panel-description mb-5 text-sm leading-6 text-wm-muted">Registra mercancía que entra o sale de tu tienda.</p>
        <form method="POST" action="{{ route('movements.store') }}" class="form-stack gap-4">
            @csrf
            <label for="movement-product-search">Producto
                <input
                    id="movement-product-search"
                    type="search"
                    list="movement-product-options"
                    data-product-autocomplete
                    data-endpoint="{{ route('products.lookup') }}"
                    data-target="#movement-product-id"
                    data-list="#movement-product-options"
                    data-hint="#movement-product-hint"
                    data-require-selection="true"
                    value="{{ $selectedMovementProduct ? $selectedMovementProduct->name.' · '.($selectedMovementProduct->sku ?: 'Sin SKU').' ('.$selectedMovementProduct->stock.' disponibles)' : old('product_search') }}"
                    placeholder="Buscar por nombre o SKU…"
                    autocomplete="off"
                    required
                >
                <input class="wm-control" type="hidden" id="movement-product-id" name="product_id" value="{{ $selectedMovementProduct?->id ?? old('product_id') }}">
                <datalist id="movement-product-options"></datalist>
                <small class="muted" id="movement-product-hint" aria-live="polite">Escribe al menos 2 caracteres del nombre o del SKU.</small>
            </label>
            <div class="form-grid movement-form-row">
                <label>Tipo de movimiento<select class="wm-control" name="type" required><option value="entry" @selected(old('type', 'entry') === 'entry')>＋ Entrada</option><option value="exit" @selected(old('type') === 'exit')>− Salida / venta</option></select></label>
                <label>Cantidad<input class="wm-control" type="number" name="quantity" value="{{ old('quantity', 1) }}" min="1" required></label>
            </div>
            <label>Motivo u observación<input class="wm-control" name="notes" value="{{ old('notes') }}" maxlength="500" placeholder="Proveedor, venta o ajuste" required></label>
            <button class="button button-orange wm-action" type="submit">Guardar movimiento <span aria-hidden="true">↗</span></button>
        </form>
    </section>
</div>

<section class="panel panel-table rounded-2xl border border-wm-border bg-wm-panel p-5 shadow-lg shadow-black/10 sm:p-6" id="productos">
    <div class="section-heading mb-5 flex flex-col items-start justify-between gap-4 xl:flex-row xl:items-end">
        <div><p class="eyebrow">03 / Catálogo</p><h2>Todos los productos</h2><p class="muted section-subtitle">Consulta el código, proveedor, estado y precios de cada artículo.</p></div>
        <form method="GET" action="{{ route('dashboard') }}" class="search">
            <label class="sr-only" for="product-search">Buscar por producto, SKU, categoría o proveedor</label><input class="wm-control" id="product-search" name="search" value="{{ $search }}" placeholder="Buscar por nombre, SKU o categoría…">
            <button class="button button-search wm-action" type="submit">Buscar</button>
            @if ($search !== '')<a class="button quiet wm-action" href="{{ route('dashboard') }}">Limpiar</a>@endif
        </form>
    </div>

    <div class="table-scroll max-w-full overflow-x-auto rounded-xl border border-wm-border bg-wm-panel"><table>
        <thead><tr><th scope="col">SKU</th><th scope="col">Producto</th><th scope="col">Categoría</th><th scope="col">Proveedor</th><th scope="col">Existencia</th><th scope="col">Estado</th><th scope="col">Mínimo</th><th scope="col">Compra</th><th scope="col">Venta</th>@if (session('inventory_role') === 'admin' || session('admin_authenticated'))<th scope="col">Acciones</th>@endif</tr></thead>
        <tbody>
            @forelse ($products as $product)
                @php $status = $product->stock <= $product->minimum_stock ? 'Reponer' : 'Disponible'; $statusClass = $product->stock <= $product->minimum_stock ? 'badge-warning' : 'badge-good'; @endphp
                <tr>
                    <td><strong>{{ $product->sku ?: '—' }}</strong></td><td><strong class="product-name">{{ $product->name }}</strong></td><td><span class="category-label">{{ $product->category }}</span></td><td>{{ $product->supplier?->name ?? '—' }}</td><td><strong>{{ $product->stock }}</strong></td>
                    <td><span class="badge {{ $statusClass }}"><i></i>{{ $status }}</span></td><td>{{ $product->minimum_stock }}</td><td>{{ '$' }}{{ number_format((float) $product->buy_price, 2) }}</td><td>{{ '$' }}{{ number_format((float) $product->sale_price, 2) }}</td>
                    @if (session('inventory_role') === 'admin' || session('admin_authenticated'))
                        <td class="actions"><a href="{{ route('products.edit', $product) }}">Editar</a><form method="POST" action="{{ route('products.destroy', $product) }}" onsubmit="return confirm('¿Seguro que deseas eliminar este producto?')">@csrf @method('DELETE')<button class="text-danger" type="submit">Eliminar</button></form></td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ session('inventory_role') === 'admin' || session('admin_authenticated') ? 10 : 9 }}" class="empty"><span class="empty-mark">▦</span><strong>No hay productos para mostrar.</strong><span>Prueba con otra búsqueda o agrega un producto nuevo.</span></td></tr>
            @endforelse
        </tbody>
    </table></div>


    {{ $products->links() }}
</section>

<section class="panel panel-table recent-panel rounded-2xl border border-wm-border bg-wm-panel p-5 shadow-lg shadow-black/10 sm:p-6">
    <div class="section-heading mb-5 flex flex-col items-start justify-between gap-4 xl:flex-row xl:items-end"><div><p class="eyebrow">Actividad reciente</p><h2>Últimos movimientos</h2></div><a class="button button-outline wm-action" href="{{ route('movements.index') }}">Ver historial completo <span aria-hidden="true">→</span></a></div>
    <div class="table-scroll max-w-full overflow-x-auto rounded-xl border border-wm-border bg-wm-panel"><table>
        <thead><tr><th>Fecha</th><th>Producto</th><th>Movimiento</th><th>Cantidad</th><th>Motivo / observación</th><th>Responsable</th></tr></thead>
        <tbody>
            @forelse ($recentMovements as $movement)
                <tr><td>{{ $movement->created_at->format('d/m/Y H:i') }}</td><td><strong>{{ $movement->product->name }}</strong></td><td><span class="movement-type {{ $movement->type === 'entry' ? 'entry' : 'exit' }}">{{ $movement->type === 'entry' ? 'Entrada' : 'Salida' }}</span></td><td>{{ $movement->quantity }}</td><td>{{ $movement->notes ?: '—' }}</td><td>{{ $movement->created_by ?: 'Histórico anterior' }}</td></tr>
            @empty
                <tr><td colspan="6" class="empty">Todavía no hay movimientos.</td></tr>
            @endforelse
        </tbody>
    </table></div>
</section>
@endsection
