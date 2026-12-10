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
    <article class="stat stat-products min-w-0 rounded-xl border border-wm-border bg-wm-panel p-4 shadow-lg shadow-black/10 transition hover:-translate-y-0.5"><div class="stat-top"><span class="stat-label text-[10px] font-semibold uppercase tracking-[0.12em] text-wm-muted">Productos</span><span class="stat-symbol" aria-hidden="true">▦</span></div><div class="stat-content mt-3 flex flex-wrap items-baseline gap-2 text-wm-text"><strong class="text-3xl font-extrabold tracking-tight text-wm-text">{{ $totalProducts }}</strong><span>Productos registrados</span></div><div class="stat-foot"><span class="stat-line"></span> En tu catálogo</div></article>
    <article class="stat stat-units min-w-0 rounded-xl border border-wm-border bg-wm-panel p-4 shadow-lg shadow-black/10 transition hover:-translate-y-0.5"><div class="stat-top"><span class="stat-label text-[10px] font-semibold uppercase tracking-[0.12em] text-wm-muted">Existencias</span><span class="stat-symbol" aria-hidden="true">↗</span></div><div class="stat-content mt-3 flex flex-wrap items-baseline gap-2 text-wm-text"><strong class="text-3xl font-extrabold tracking-tight text-wm-text">{{ $totalUnits }}</strong><span>Unidades en inventario</span></div><div class="stat-foot"><span class="stat-line"></span> Stock actual</div></article>
    <article class="stat stat-warning min-w-0 rounded-xl border border-wm-border bg-wm-panel p-4 shadow-lg shadow-black/10 transition hover:-translate-y-0.5 {{ $lowStockCount > 0 ? 'has-alert' : '' }}"><div class="stat-top"><span class="stat-label text-[10px] font-semibold uppercase tracking-[0.12em] text-wm-muted">Atención</span><span class="stat-symbol" aria-hidden="true">!</span></div><div class="stat-content mt-3 flex flex-wrap items-baseline gap-2 text-wm-text"><strong class="text-3xl font-extrabold tracking-tight text-wm-text">{{ $lowStockCount }}</strong><span>Necesitan reposición</span></div><div class="stat-foot"><span class="stat-line"></span> Productos por reponer</div></article>
    <article class="stat stat-value min-w-0 rounded-xl border border-wm-border bg-wm-panel p-4 shadow-lg shadow-black/10 transition hover:-translate-y-0.5"><div class="stat-top"><span class="stat-label text-[10px] font-semibold uppercase tracking-[0.12em] text-wm-muted">Valor del inventario</span><span class="stat-symbol" aria-hidden="true">$</span></div><div class="stat-content mt-3 flex flex-wrap items-baseline gap-2 text-wm-text"><strong>{{ '$' }}{{ number_format((float) $inventoryValue, 2) }}</strong><span>Calculado al precio de compra</span></div><div class="stat-foot"><span class="stat-line"></span> Capital en inventario</div></article>
</section>

<section class="quick-guide panel mb-8 rounded-2xl border border-wm-border bg-wm-panel p-5 shadow-lg shadow-black/10 sm:p-6" aria-label="Guía de uso">
    <details>
        <summary class="flex cursor-pointer list-none flex-wrap items-center justify-between gap-4 rounded-lg focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-wm-orange">
            <div>
                <p class="eyebrow">Ayuda rápida</p>
                <h2 class="text-lg font-bold text-wm-text">¿Cómo usar Inventario WM?</h2>
                <p class="muted text-sm text-wm-muted">Tres pasos para mantener los productos y las existencias al día.</p>
            </div>
            <span class="button button-outline wm-action" aria-hidden="true">Ver guía <span>⌄</span></span>
        </summary>

        <div class="mt-5 grid grid-cols-1 gap-3 md:grid-cols-3">
            @if (session('inventory_role') === 'admin' || session('admin_authenticated'))
                <article class="rounded-xl border border-wm-border bg-wm-panel-soft p-4">
                    <span class="font-mono text-xs font-bold text-wm-orange-strong">PASO 01</span>
                    <h3 class="mt-2 font-semibold text-wm-text">Registra tus productos</h3>
                    <p class="mt-2 text-sm leading-6 text-wm-muted">Añade el nombre, código, categoría, cantidad disponible y nivel mínimo de cada artículo.</p>
                    <a class="mt-3 inline-flex text-sm font-semibold text-wm-orange-strong" href="#nuevo-producto">Registrar producto →</a>
                </article>
            @else
                <article class="rounded-xl border border-wm-border bg-wm-panel-soft p-4">
                    <span class="font-mono text-xs font-bold text-wm-orange-strong">PASO 01</span>
                    <h3 class="mt-2 font-semibold text-wm-text">Consulta los productos</h3>
                    <p class="mt-2 text-sm leading-6 text-wm-muted">Busca el artículo en el catálogo. Si no aparece, solicita al administrador que lo registre.</p>
                    <a class="mt-3 inline-flex text-sm font-semibold text-wm-orange-strong" href="#productos">Ver catálogo →</a>
                </article>
            @endif

            <article class="rounded-xl border border-wm-border bg-wm-panel-soft p-4">
                <span class="font-mono text-xs font-bold text-wm-orange-strong">PASO 02</span>
                <h3 class="mt-2 font-semibold text-wm-text">Registra entradas y salidas</h3>
                <p class="mt-2 text-sm leading-6 text-wm-muted">Cada vez que recibas, vendas o retires mercancía, registra el tipo, la cantidad y el motivo.</p>
                <a class="mt-3 inline-flex text-sm font-semibold text-wm-orange-strong" href="#registrar-movimiento">Registrar movimiento →</a>
            </article>

            <article class="rounded-xl border border-wm-border bg-wm-panel-soft p-4">
                <span class="font-mono text-xs font-bold text-wm-orange-strong">PASO 03</span>
                <h3 class="mt-2 font-semibold text-wm-text">Verifica las existencias</h3>
                <p class="mt-2 text-sm leading-6 text-wm-muted">Cuenta las unidades que tienes físicamente. El ajuste queda pendiente hasta que un administrador lo revise.</p>
                <a class="mt-3 inline-flex text-sm font-semibold text-wm-orange-strong" href="{{ route('stock-count.index') }}">Verificar existencias →</a>
            </article>
        </div>
    </details>
</section>

@if ($canReviewSupplierDeliveries)
    <section class="panel supplier-review-dashboard mb-8 rounded-2xl border border-wm-border bg-wm-panel p-5 shadow-lg shadow-black/10 sm:p-6">
        <div class="mb-5 flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
            <div>
                <p class="eyebrow">Abastecimiento / Revisión</p>
                <h2 class="text-xl font-bold tracking-tight text-wm-text">Entregas de proveedores</h2>
                <p class="muted text-sm text-wm-muted">Revisa propuestas, cantidades recibidas y correcciones pendientes.</p>
            </div>
            <a class="button button-outline wm-action" href="{{ route('supplier-deliveries.index') }}">Abrir bandeja de entregas <span aria-hidden="true">↗</span></a>
        </div>

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <article class="rounded-xl border border-wm-border bg-wm-panel-soft p-4">
                <span class="text-xs font-semibold uppercase tracking-wide text-wm-muted">Entregas por revisar</span>
                <strong class="mt-2 block text-3xl font-extrabold text-wm-text">{{ number_format((int) $supplierReviewSummary->pending_delivery_count, 0, ',', '.') }}</strong>
                <span class="text-xs text-wm-muted">{{ number_format((int) $supplierReviewSummary->pending_line_count, 0, ',', '.') }} líneas pendientes</span>
            </article>
            <article class="rounded-xl border border-wm-border bg-wm-panel-soft p-4">
                <span class="text-xs font-semibold uppercase tracking-wide text-wm-muted">Productos por aprobar</span>
                <strong class="mt-2 block text-3xl font-extrabold text-wm-text">{{ number_format((int) $supplierReviewSummary->pending_proposal_count, 0, ',', '.') }}</strong>
                <span class="text-xs text-wm-muted">Propuestas nuevas en catálogo</span>
            </article>
            <article class="rounded-xl border border-wm-border bg-wm-panel-soft p-4">
                <span class="text-xs font-semibold uppercase tracking-wide text-wm-muted">Unidades por aprobar</span>
                <strong class="mt-2 block text-3xl font-extrabold text-wm-text">{{ number_format((int) $supplierReviewSummary->units_awaiting_approval, 0, ',', '.') }}</strong>
                <span class="text-xs text-wm-muted">No se suman al stock hasta aprobar</span>
            </article>
            <article class="rounded-xl border border-wm-border bg-wm-panel-soft p-4">
                <span class="text-xs font-semibold uppercase tracking-wide text-wm-muted">Devueltas para corrección</span>
                <strong class="mt-2 block text-3xl font-extrabold text-wm-text">{{ number_format((int) $supplierReviewSummary->returned_line_count, 0, ',', '.') }}</strong>
                <span class="text-xs text-wm-muted">Esperando respuesta del proveedor</span>
            </article>
        </div>

        <div class="mt-5">
            <div class="mb-3 flex items-center justify-between gap-3">
                <h3 class="font-semibold text-wm-text">Entregas recientes que requieren atención</h3>
                <a class="text-sm font-semibold text-wm-orange-strong" href="{{ route('supplier-deliveries.index') }}">Ver todas →</a>
            </div>
            <div class="table-scroll max-w-full overflow-x-auto rounded-xl border border-wm-border bg-wm-panel">
                <table>
                    <thead><tr><th scope="col">Proveedor</th><th scope="col">Referencia</th><th scope="col">Fecha de envío</th><th scope="col">Líneas pendientes</th><th scope="col">Devueltas</th><th scope="col">Acción</th></tr></thead>
                    <tbody>
                        @forelse ($supplierDeliveriesNeedingAttention as $delivery)
                            <tr>
                                <td><strong>{{ $delivery->supplier->name }}</strong></td>
                                <td>{{ $delivery->reference ?: 'Entrega #'.$delivery->id }}</td>
                                <td>{{ $delivery->submitted_at->format('d/m/Y H:i') }}</td>
                                <td>{{ number_format((int) $delivery->pending_items_count, 0, ',', '.') }}</td>
                                <td>{{ number_format((int) $delivery->returned_items_count, 0, ',', '.') }}</td>
                                <td><a href="{{ route('supplier-deliveries.show', $delivery) }}">Revisar →</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="empty">No hay entregas pendientes de revisión.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </section>
@endif

<div class="section-kicker mb-4 flex items-center gap-3 text-[10px] font-semibold uppercase tracking-[0.16em] text-wm-orange-strong"><span>02</span><span>Operación diaria</span><i></i></div>
<div class="columns operation-grid grid grid-cols-1 gap-5 xl:grid-cols-2">

    @if (session('inventory_role') === 'admin' || session('admin_authenticated'))
        <section id="nuevo-producto" class="panel panel-form panel-create rounded-2xl border border-wm-border bg-wm-panel p-5 shadow-lg shadow-black/10 sm:p-6">
            <div class="panel-heading mb-2 flex items-center gap-3"><div class="panel-heading-icon grid size-10 shrink-0 place-items-center rounded-xl border border-wm-border bg-wm-panel-soft text-xl font-semibold text-wm-orange">＋</div><div><p class="eyebrow">Ampliar catálogo</p><h2 class="text-xl font-bold tracking-tight text-wm-text">Nuevo producto</h2></div></div>
            <p class="panel-description mb-5 text-sm leading-6 text-wm-muted">Registra el artículo con un código único y sus datos comerciales.</p>
            <form method="POST" action="{{ route('products.store') }}" class="form-grid product-form-grid gap-x-4 gap-y-4">
                @csrf

                <x-wm.field class="product-form-field" label="Código del producto (SKU)" for="product-sku" :required="true" hint="Es un identificador único para distinguir este producto." :error="$errors->first('sku')">
                    <input class="wm-control" id="product-sku" name="sku" value="{{ old('sku') }}" required maxlength="64" pattern="[A-Za-z0-9_-]+" placeholder="Ej. WM-CAFE-500" @if ($errors->has('sku')) aria-invalid="true" aria-describedby="product-sku-hint product-sku-error" @else aria-describedby="product-sku-hint" @endif>
                </x-wm.field>

                <x-wm.field class="product-form-field" label="Nombre del producto" for="product-name" :required="true" :error="$errors->first('name')">
                    <input class="wm-control" id="product-name" name="name" value="{{ old('name') }}" required maxlength="150" placeholder="Ej. Café molido 500 g" @if ($errors->has('name')) aria-invalid="true" aria-describedby="product-name-error" @endif>
                </x-wm.field>

                <x-wm.field class="product-form-field" label="Categoría" for="product-category" :required="true" :error="$errors->first('category_id')">
                    <select class="wm-control" id="product-category" name="category_id" required @if ($errors->has('category_id')) aria-invalid="true" aria-describedby="product-category-error" @endif>
                        <option value="">Selecciona una categoría</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}" @selected((string) old('category_id') === (string) $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </select>
                </x-wm.field>

                <x-wm.field class="product-form-field" label="Proveedor (opcional)" for="product-supplier" hint="Selecciona quién suministra este producto." :error="$errors->first('supplier_id')">
                    <select class="wm-control" id="product-supplier" name="supplier_id" @if ($errors->has('supplier_id')) aria-invalid="true" aria-describedby="product-supplier-hint product-supplier-error" @else aria-describedby="product-supplier-hint" @endif>
                        <option value="">Sin proveedor asignado</option>
                        @foreach ($suppliers as $supplier)
                            <option value="{{ $supplier->id }}" @selected((string) old('supplier_id') === (string) $supplier->id)>{{ $supplier->name }}</option>
                        @endforeach
                    </select>
                </x-wm.field>

                <x-wm.field class="product-form-field" label="Cantidad inicial" for="product-stock" :required="true" hint="Unidades que tienes disponibles al registrar el producto." :error="$errors->first('stock')">
                    <input class="wm-control" id="product-stock" type="number" name="stock" value="{{ old('stock', 0) }}" min="0" required @if ($errors->has('stock')) aria-invalid="true" aria-describedby="product-stock-hint product-stock-error" @else aria-describedby="product-stock-hint" @endif>
                </x-wm.field>

                <x-wm.field class="product-form-field" label="Nivel mínimo de existencias" for="product-minimum-stock" :required="true" hint="Recibirás una alerta cuando llegue a esta cantidad." :error="$errors->first('minimum_stock')">
                    <input class="wm-control" id="product-minimum-stock" type="number" name="minimum_stock" value="{{ old('minimum_stock', 5) }}" min="0" required @if ($errors->has('minimum_stock')) aria-invalid="true" aria-describedby="product-minimum-stock-hint product-minimum-stock-error" @else aria-describedby="product-minimum-stock-hint" @endif>
                </x-wm.field>

                <x-wm.field class="product-form-field" label="Precio de compra por unidad" for="product-buy-price" :required="true" hint="Cuánto pagas por cada unidad." :error="$errors->first('buy_price')">
                    <input class="wm-control" id="product-buy-price" type="number" name="buy_price" value="{{ old('buy_price', 0) }}" min="0" step="0.01" required @if ($errors->has('buy_price')) aria-invalid="true" aria-describedby="product-buy-price-hint product-buy-price-error" @else aria-describedby="product-buy-price-hint" @endif>
                </x-wm.field>

                <x-wm.field class="product-form-field" label="Precio de venta por unidad" for="product-sale-price" :required="true" hint="Cuánto cobras por cada unidad." :error="$errors->first('sale_price')">
                    <input class="wm-control" id="product-sale-price" type="number" name="sale_price" value="{{ old('sale_price', 0) }}" min="0" step="0.01" required @if ($errors->has('sale_price')) aria-invalid="true" aria-describedby="product-sale-price-hint product-sale-price-error" @else aria-describedby="product-sale-price-hint" @endif>
                </x-wm.field>

                <button class="button button-dark wm-action" type="submit">Guardar producto <span aria-hidden="true">↗</span></button>
            </form>
        </section>
    @endif

    <section id="registrar-movimiento" class="panel panel-form panel-movement rounded-2xl border border-wm-border bg-wm-panel p-5 shadow-lg shadow-black/10 sm:p-6">
        <div class="panel-heading mb-2 flex items-center gap-3"><div class="panel-heading-icon icon-orange grid size-10 shrink-0 place-items-center rounded-xl border border-wm-border bg-wm-orange-soft text-xl font-semibold text-wm-orange-strong">⇄</div><div><p class="eyebrow">Actualizar existencias</p><h2 class="text-xl font-bold tracking-tight text-wm-text">Registrar movimiento</h2></div></div>
        <p class="panel-description mb-5 text-sm leading-6 text-wm-muted">Registra mercancía que entra o sale de tu tienda.</p>
        <form method="POST" action="{{ route('movements.store') }}" class="form-stack gap-4">
            @csrf
            <x-wm.field label="Producto" for="movement-product-search" :required="true" hint="Escribe al menos 2 caracteres del nombre o del SKU." :error="$errors->first('product_id')">
                <input
                    class="wm-control"
                    id="movement-product-search"
                    type="search"
                    list="movement-product-options"
                    data-product-autocomplete
                    data-endpoint="{{ route('products.lookup') }}"
                    data-target="#movement-product-id"
                    data-list="#movement-product-options"
                    data-hint="#movement-product-search-hint"
                    data-require-selection="true"
                    value="{{ $selectedMovementProduct ? $selectedMovementProduct->name.' · '.($selectedMovementProduct->sku ?: 'Sin SKU').' ('.$selectedMovementProduct->stock.' disponibles)' : old('product_search') }}"
                    placeholder="Buscar por nombre o SKU…"
                    autocomplete="off"
                    required
                    @if ($errors->has('product_id')) aria-invalid="true" aria-describedby="movement-product-search-hint movement-product-search-error" @else aria-describedby="movement-product-search-hint" @endif
                >
                <input class="wm-control" type="hidden" id="movement-product-id" name="product_id" value="{{ $selectedMovementProduct?->id ?? old('product_id') }}">
                <datalist id="movement-product-options"></datalist>
            </x-wm.field>
            <div class="form-grid movement-form-row">
                <x-wm.field label="¿Qué deseas registrar?" for="movement-type" :required="true" hint="Elige si la mercancía entra o sale de tu inventario." :error="$errors->first('type')">
                    <select class="wm-control" id="movement-type" name="type" required @if ($errors->has('type')) aria-invalid="true" aria-describedby="movement-type-hint movement-type-error" @else aria-describedby="movement-type-hint" @endif>
                        <option value="entry" @selected(old('type', 'entry') === 'entry')>＋ Entrada (recibiste mercancía)</option>
                        <option value="exit" @selected(old('type') === 'exit')>− Salida (venta o retiro)</option>
                    </select>
                </x-wm.field>
                <x-wm.field label="Cantidad" for="movement-quantity" :required="true" :error="$errors->first('quantity')">
                    <input class="wm-control" id="movement-quantity" type="number" name="quantity" value="{{ old('quantity', 1) }}" min="1" required @if ($errors->has('quantity')) aria-invalid="true" aria-describedby="movement-quantity-error" @endif>
                </x-wm.field>
            </div>
            <x-wm.field label="Motivo del movimiento" for="movement-notes" :required="true" hint="Ej. compra a proveedor, venta o ajuste de inventario." :error="$errors->first('notes')">
                <input class="wm-control" id="movement-notes" name="notes" value="{{ old('notes') }}" maxlength="500" placeholder="Proveedor, venta o ajuste" required @if ($errors->has('notes')) aria-invalid="true" aria-describedby="movement-notes-hint movement-notes-error" @else aria-describedby="movement-notes-hint" @endif>
            </x-wm.field>
            <button class="button button-orange wm-action" type="submit">Guardar movimiento <span aria-hidden="true">↗</span></button>
        </form>
    </section>
</div>

<section class="panel panel-table rounded-2xl border border-wm-border bg-wm-panel p-5 shadow-lg shadow-black/10 sm:p-6" id="productos">
    <div class="section-heading mb-5 flex flex-col items-start justify-between gap-4 xl:flex-row xl:items-end">
        <div><p class="eyebrow">03 / Catálogo</p><h2>Todos los productos</h2><p class="muted section-subtitle">Consulta el código, proveedor, estado y precios de cada artículo.</p></div>
        <form method="GET" action="{{ route('dashboard') }}" class="search">
            <label class="sr-only" for="product-search">Buscar por producto, SKU, categoría o proveedor</label><input class="wm-control" id="product-search" name="search" value="{{ $search }}" placeholder="Buscar por nombre, código, categoría o proveedor…">
            <button class="button button-search wm-action" type="submit">Buscar</button>
            @if ($search !== '')<a class="button quiet wm-action" href="{{ route('dashboard') }}">Limpiar</a>@endif
        </form>
    </div>

    <div class="table-scroll max-w-full overflow-x-auto rounded-xl border border-wm-border bg-wm-panel"><table>
        <thead><tr><th scope="col">Código (SKU)</th><th scope="col">Producto</th><th scope="col">Categoría</th><th scope="col">Proveedor</th><th scope="col">Unidades disponibles</th><th scope="col">Estado</th><th scope="col">Nivel mínimo</th><th scope="col">Compra por unidad</th><th scope="col">Venta por unidad</th>@if (session('inventory_role') === 'admin' || session('admin_authenticated'))<th scope="col">Acciones</th>@endif</tr></thead>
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
