@extends('layouts.app')
@section('title', 'Inventario | Inventario WM')
@section('content')
@include('products.tour')
@php
    $needsCategory = $canManageCatalog && $categories->isEmpty();
    $showProductForm = $canManageCatalog && ! $needsCategory;
    $employee = request()->attributes->get('inventory_account');
    $canEnter = ! $employee || $employee->can_enter;
    $canExit = ! $employee || $employee->can_exit;
    $canMove = \App\Services\EmployeeModules::allows('movements.store');
    $movementError = $errors->any() && (old('request_id') || $errors->has('product_id'));
    $showMovementForm = $canMove && ($totalProducts > 0 || $errors->has('product_id'));
@endphp

<section class="inventory-intro" aria-labelledby="inventory-title">
    <div class="inventory-welcome">
        <h1 id="inventory-title">Inventario</h1>
        <p class="muted">
            @if ($needsCategory)
                Crea una categoría para registrar tu primer producto.
            @elseif (! $totalProducts)
                {{ $canManageCatalog ? 'Agrega tu primer producto y registra cuántas unidades tienes.' : 'El catálogo todavía está vacío.' }}
            @elseif ($emptyStockCount)
                Usa el filtro «Agotados» del catálogo para ver qué productos están sin existencias.
            @elseif ($lowStockCount)
                Selecciona «Por reponer» en el catálogo para revisar qué hace falta.
            @else
                Todos los productos superan su nivel mínimo de existencias.
            @endif
        </p>
    </div>
    <x-wm.button href="#productos" class="catalog-jump" size="sm" variant="outline">
        Ver catálogo <x-wm.icon name="chevron-down" />
    </x-wm.button>
    <div class="inventory-intro-actions">
        <button type="button" class="button button-outline" disabled data-start-tour aria-haspopup="dialog" aria-controls="wm-tour">Guía rápida</button>
        @if ($needsCategory)
            <a class="button button-dark" href="{{ route('categories.index') }}">Crear primera categoría</a>
        @elseif ($canManageCatalog)
            <a class="button {{ $totalProducts ? 'button-outline' : 'button-dark' }}" href="#nuevo-producto">
                <x-wm.icon name="plus" /> Nuevo producto
            </a>
        @endif
        @if ($canMove && $totalProducts > 0)
            <a class="button button-dark" href="#registrar-movimiento">
                <x-wm.icon name="arrow-left-right" /> Registrar movimiento
            </a>
        @endif
    </div>
</section>
@if ($reservations && ($reservations->waiting || $reservations->active))
    <section class="panel wm-reserve-strip" aria-label="Reservas internas">
        <strong>Reservas internas</strong>
        <span>{{ $reservations->waiting }} por aprobar · {{ $reservations->held }} unidades separadas</span>
        @if ($reservations->late)<strong class="wm-late">{{ $reservations->late }} atrasadas</strong>@endif
        <x-wm.button :href="route('reservations.index')" variant="outline" size="sm">Revisar solicitudes</x-wm.button>
    </section>
@endif
@if ($lossMonths && max($lossMonths) > 0)
    <details class="panel wm-analysis" data-value-metric open>
        <summary>Pérdidas mensuales · últimos seis meses</summary>
        <ol class="wm-loss-bars">
            @foreach ($lossMonths as $month => $amount)
                <li><a href="{{ route('operations', ['tab' => 'losses', 'from' => $month.'-01', 'until' => \Carbon\Carbon::parse($month.'-01')->endOfMonth()->toDateString()]) }}">{{ $month }}</a>
                    <meter min="0" max="{{ max($lossMonths) }}" value="{{ $amount }}" aria-label="Pérdidas {{ $month }}"></meter>
                    <strong>$ {{ number_format($amount, 2, ',', '.') }}</strong></li>
            @endforeach
        </ol>
        <small>COP · Mes actual en curso. Los registros anteriores sin costo histórico se estiman al costo actual.</small>
    </details>
@endif
@if ($lotAlerts)
    <section class="panel wm-analysis" aria-label="Productos en riesgo por vencimiento">
        <h2>Productos en riesgo por vencimiento</h2>
        <div class="wm-doctor-actions">
            @foreach ($lotAlerts as $alert)
                <x-wm.button :href="$alert['url']" variant="outline">{{ $alert['label'] }} · {{ $alert['detail'] }}</x-wm.button>
            @endforeach
        </div>
    </section>
@endif

<dl class="inventory-metrics" aria-label="Resumen de todo el inventario">
    <div class="inventory-metric">
        <dt><x-wm.icon name="package" /> Productos en catálogo</dt>
        <dd>{{ number_format($totalProducts, 0, ',', '.') }}</dd>
    </div>
    <div class="inventory-metric">
        <dt><x-wm.icon name="layers" /> Unidades disponibles</dt>
        <dd>{{ number_format($totalUnits, 0, ',', '.') }}</dd>
    </div>
    <div class="inventory-metric" data-value-metric>
        <dt><x-wm.icon name="wallet" /> Valor al costo (COP)</dt>
        <dd>
            $ {{ number_format($inventoryValue, 2, ',', '.') }}
            @if ($canManageCatalog)
                <details class="inventory-margin">
                    <summary>Margen bruto potencial</summary>
                    <p>$ {{ number_format($potentialValue - $inventoryValue, 2, ',', '.') }} COP · {{ $potentialValue > 0 ? number_format(100 * ($potentialValue - $inventoryValue) / $potentialValue, 1, ',', '.').' %' : 'Sin base porcentual' }}</p>
                    <small>Si se vendiera todo al precio actual, antes de gastos e impuestos. Incluye productos con precios en cero.</small>
                </details>
            @endif
        </dd>
    </div>
    <div class="stock-overview" data-attention="{{ $emptyStockCount ? 'empty' : ($lowStockCount ? 'low' : 'ok') }}">
        <dt>
            <span>Productos por reponer <strong>{{ number_format($lowStockCount, 0, ',', '.') }}</strong></span>
            @if ($lowStockCount > 0)
                <x-wm.button :href="route('dashboard', ['availability' => 'low']).'#productos'" variant="outline" size="sm" aria-label="Ver lista de productos por reponer">Ver lista</x-wm.button>
            @endif
        </dt>
        <dd>
            @php
                // El filtro de reposición ya incluye los agotados. La barra los separa.
                $stockGroups = [
                    ['good', $totalProducts - $lowStockCount, 'Disponible', 'Disponibles', 'available'],
                    ['warning', $lowStockCount - $emptyStockCount, 'Stock bajo', 'Stock bajo', 'warning'],
                    ['danger', $emptyStockCount, 'Agotado', 'Agotados', 'empty'],
                ];
            @endphp
            <div class="stock-bar" aria-hidden="true">
                @foreach ($stockGroups as [$tone, $count])
                    @if ($count > 0)
                        <span class="stock-{{ $tone }}" style="flex-grow: {{ $count }}"></span>
                    @endif
                @endforeach
            </div>
            <div class="stock-key">
                @foreach ($stockGroups as [$tone, $count, $singular, $plural, $group])
                    <x-wm.button :href="route('dashboard', ['availability' => $group]).'#productos'" variant="outline" size="sm" class="stock-{{ $tone }}">
                        {{ $count === 1 ? $singular : $plural }} <strong>{{ number_format($count, 0, ',', '.') }}</strong>
                    </x-wm.button>
                @endforeach
            </div>
        </dd>
    </div>
</dl>

@if ($idleCapital)
    <section class="wm-aging" aria-label="Capital inmovilizado">
        <div><strong>Capital sin movimiento en 90 días · $ {{ number_format($idleCapital->amount, 2, ',', '.') }} COP</strong>
            <p>{{ $idleCapital->items_count }} productos con existencias · {{ $inventoryValue ? number_format(100 * $idleCapital->amount / $inventoryValue, 1, ',', '.').' % del valor al costo' : 'Sin inversión registrada' }}</p>
        </div>
        <div class="wm-doctor-actions">
            <x-wm.button :href="route('products.review', ['days' => 90, 'stocked' => 1])" variant="outline" size="sm">Revisar capital</x-wm.button>
            <x-wm.button :href="route('inventory.abc')" variant="outline" size="sm">Clasificación ABC</x-wm.button>
        </div>
    </section>
@endif

<div class="inventory-tools" role="group" aria-label="Herramientas de inventario">
    @if ($canManageCatalog)
        <x-wm.button :href="route('operations')" variant="outline" size="sm">Lotes, bajas y auditoría</x-wm.button>
    @endif
    <details class="wm-activity wm-scan-tools" name="inventory-tools" @if ($errors->has('code')) open @endif>
        <summary><x-wm.icon name="scan" /> Escanear producto</summary>
        <section class="wm-tools">
            <a class="button button-outline" href="{{ route('warehouse.camera') }}">Usar cámara del celular</a>
            <form method="GET" action="{{ route('products.scan') }}">
                <label for="wm-code">Lector de barras o QR</label>
                <div><input class="wm-control" id="wm-code" type="text" name="code" maxlength="100" required autocomplete="off" placeholder="Escanea o escribe el SKU">
                <button type="submit" class="button button-dark">Abrir ficha</button></div>
                <small>Selecciona el campo y escanea. Pulsa Enter si el lector no lo hace.</small>
            </form>
        </section>
    </details>
    <details class="wm-activity" name="inventory-tools" data-activity="{{ route('workspace.activity') }}" hidden>
        <summary><x-wm.icon name="chart-column" /> Actividad del inventario</summary>
        <div class="wm-period" role="group" aria-label="Período de actividad">
            @foreach ([7, 30, 90] as $days)
                <button type="button" data-days="{{ $days }}" aria-pressed="{{ $days === 7 ? 'true' : 'false' }}">{{ $days }} días</button>
            @endforeach
        </div>
        <div data-result></div>
    </details>
    <details class="workspace-guide" name="inventory-tools">
        <summary><x-wm.icon name="help" /> ¿Cómo usar Inventario WM?</summary>
        <div class="workspace-guide-links">
            @if ($needsCategory)
                <x-wm.button variant="outline" :href="route('categories.index')">Crea una categoría <span>Agrupa artículos similares, por ejemplo, empaques o bebidas.</span></x-wm.button>
            @elseif ($canManageCatalog)
                <x-wm.button variant="outline" href="#nuevo-producto">Registra tus productos <span>Usa un código único y selecciona una categoría para cada artículo.</span></x-wm.button>
            @else
                <x-wm.button variant="outline" href="#productos">Consulta los productos <span>Busca por nombre o por código para comprobar las existencias.</span></x-wm.button>
            @endif
            @if ($canMove && $totalProducts > 0)
                <x-wm.button variant="outline" href="#registrar-movimiento">Registra entradas y salidas <span>Anota cada recepción, consumo, traslado o venta.</span></x-wm.button>
            @elseif ($canMove)
                <x-wm.button variant="outline" href="#productos">Registra entradas y salidas <span>Esta opción se habilita cuando hay productos en el catálogo.</span></x-wm.button>
            @endif
            @if (\App\Services\EmployeeModules::allows('stock-count.index'))
                <x-wm.button variant="outline" :href="route('stock-count.index')">Verificar existencias <span>Compara el conteo físico con las cantidades del sistema.</span></x-wm.button>
            @endif
        </div>
    </details>
    <x-wm.button :href="route('products.review')" variant="outline" class="review-action"><x-wm.icon name="clipboard-check" /> Revisar catálogo</x-wm.button>
    <x-wm.button :href="route('workspace.notifications', ['priority' => 'risk'])" variant="outline" class="risk-action">
        <x-wm.icon name="chart-column" /> Riesgo de agotamiento a 7 días <x-wm.icon name="chevron-right" />
    </x-wm.button>
</div>

@if ($canManageCatalog)
    <div class="wm-dock"><a class="button button-dark" href="{{ route('warehouse.index') }}">Control de bodega</a> <span>Comparar periodos · Prever faltantes · Imprimir etiquetas</span></div>
@endif
@include('products.catalog')

@push('scripts')
    <script src="{{ asset('js/inventory.js') }}?v={{ hash_file('crc32b', public_path('js/inventory.js')) }}" defer></script>
@endpush

<div @class(['workspace-forms' => $showProductForm && $showMovementForm])>

    @if ($showProductForm)
        <section id="nuevo-producto" data-entry-panel @if ($errors->any() && ! $movementError && ! $errors->has('code')) data-entry-error @endif class="panel panel-form panel-create rounded-2xl border border-wm-border bg-wm-panel p-5 shadow-lg shadow-black/10 sm:p-6">
            <div class="entry-heading">
                <h2 tabindex="-1">Nuevo producto</h2>
                <x-wm.button href="#productos" variant="outline" size="sm">Volver al catálogo</x-wm.button>
            </div>
            <p class="panel-description mb-5 text-sm leading-6 text-wm-muted">Si indicas una cantidad inicial, se registrará una entrada por esas unidades.</p>
            <x-wm.button :href="route('products.import')" variant="outline" size="sm" class="wm-shortcut">Pegar varios productos desde Excel</x-wm.button>
            <form method="POST" action="{{ route('products.store') }}" enctype="multipart/form-data" data-draft="{{ hash('sha256', session()->getId()) }}" class="form-grid product-form-grid gap-x-4 gap-y-4">
                @csrf

                <h3 class="wm-product-section">Identificación</h3>
                <x-wm.field class="product-form-field" label="Código del producto (SKU)" for="product-sku" hint="Déjalo vacío para generar un código según la categoría o escribe uno propio." :error="$errors->first('sku')">
                    <input class="wm-control" id="product-sku" name="sku" value="{{ is_string(old('sku')) ? old('sku') : '' }}" maxlength="64" placeholder="Ej. MAT-001" @if ($errors->has('sku')) aria-invalid="true" aria-describedby="product-sku-hint product-sku-error" @else aria-describedby="product-sku-hint" @endif>
                </x-wm.field>

                <x-wm.field class="product-form-field" label="Nombre del producto" for="product-name" :required="true" :error="$errors->first('name')">
                    <input class="wm-control" id="product-name" name="name" value="{{ old('name') }}" required maxlength="150" placeholder="Ej. Papel tamaño carta" @if ($errors->has('name')) aria-invalid="true" aria-describedby="product-name-error" @endif>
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

                <h3 class="wm-product-section">Existencias</h3>
                <x-wm.field class="product-form-field" label="Cantidad inicial" for="product-stock" :required="true" hint="Unidades que tienes disponibles al registrar el producto." :error="$errors->first('stock')">
                    <input class="wm-control" id="product-stock" type="number" name="stock" value="{{ old('stock', 0) }}" min="0" max="1000000" required @if ($errors->has('stock')) aria-invalid="true" aria-describedby="product-stock-hint product-stock-error" @else aria-describedby="product-stock-hint" @endif>
                </x-wm.field>

                <x-wm.field class="product-form-field" label="Nivel mínimo de existencias" for="product-minimum-stock" :required="true" hint="El producto aparecerá por reponer al llegar a este nivel o por debajo." :error="$errors->first('minimum_stock')">
                    <input class="wm-control" id="product-minimum-stock" type="number" name="minimum_stock" value="{{ old('minimum_stock', 5) }}" min="0" max="1000000" required @if ($errors->has('minimum_stock')) aria-invalid="true" aria-describedby="product-minimum-stock-hint product-minimum-stock-error" @else aria-describedby="product-minimum-stock-hint" @endif>
                </x-wm.field>

                <output class="wm-stock-preview" id="initial-stock-preview" for="product-stock product-minimum-stock" hidden></output>
                <h3 class="wm-product-section">Precios en COP</h3>
                <x-wm.field class="product-form-field" label="Costo unitario (opcional)" for="product-buy-price" hint="Déjalo en blanco si no registras costos." :error="$errors->first('buy_price')">
                    <input class="wm-control" id="product-buy-price" type="number" name="buy_price" value="{{ old('buy_price') }}" min="0" step="0.01" @if ($errors->has('buy_price')) aria-invalid="true" aria-describedby="product-buy-price-hint product-buy-price-error" @else aria-describedby="product-buy-price-hint" @endif>
                </x-wm.field>

                <x-wm.field class="product-form-field" label="Precio de venta (opcional)" for="product-sale-price" hint="Déjalo en blanco si el artículo es de uso interno." :error="$errors->first('sale_price')">
                    <input class="wm-control" id="product-sale-price" type="number" name="sale_price" value="{{ old('sale_price') }}" min="0" step="0.01" @if ($errors->has('sale_price')) aria-invalid="true" aria-describedby="product-sale-price-hint product-sale-price-error" @else aria-describedby="product-sale-price-hint" @endif>
                </x-wm.field>

                @include('products.organization', ['record' => null])
                <button class="button button-dark wm-action" type="submit">Guardar producto</button>
            </form>
        </section>
    @endif

    @if ($showMovementForm)
    <section id="registrar-movimiento" data-entry-panel @if ($movementError) data-entry-error @endif class="panel panel-form panel-movement rounded-2xl border border-wm-border bg-wm-panel p-5 shadow-lg shadow-black/10 sm:p-6">
        <div class="entry-heading">
            <h2 tabindex="-1">Registrar movimiento</h2>
            <x-wm.button href="#productos" variant="outline" size="sm">Volver al catálogo</x-wm.button>
        </div>
        <p class="panel-description mb-5 text-sm leading-6 text-wm-muted">Si ya recibiste una compra o aprobaste una entrega, evita volver a sumar esas unidades.</p>
        <form method="POST" action="{{ route('movements.store') }}" data-confirm="Revisa el movimiento antes de guardarlo." data-action="Registrar movimiento" class="form-stack gap-4">
            @csrf
            <input type="hidden" name="request_id" value="{{ (string) Illuminate\Support\Str::uuid() }}">
            <x-wm.field label="Producto" for="movement-product-search" :required="true" hint="Escribe al menos 2 caracteres del nombre o del SKU." :error="$errors->first('product_id')">
                <input
                    class="wm-control"
                    id="movement-product-search"
                    type="search"
                    list="movement-product-options"
                    data-product-autocomplete
                    data-stock="{{ $selectedMovementProduct?->stock }}"
                    data-minimum="{{ $selectedMovementProduct?->minimum_stock }}"
                    data-endpoint="{{ route('products.lookup') }}"
                    data-target="#movement-product-id"
                    data-list="#movement-product-options"
                    data-hint="#movement-product-search-hint"
                    data-require-selection="true"
                    value="{{ $selectedMovementProduct ? $selectedMovementProduct->name.' · '.($selectedMovementProduct->sku ?: 'Sin SKU').' ('.$selectedMovementProduct->stock.' físicas)' : old('product_search') }}"
                    placeholder="Buscar por nombre o SKU…"
                    autocomplete="off"
                    required
                    @if ($errors->has('product_id')) aria-invalid="true" aria-describedby="movement-product-search-hint movement-product-search-error" @else aria-describedby="movement-product-search-hint" @endif
                >
                <input class="wm-control" type="hidden" id="movement-product-id" name="product_id" value="{{ $selectedMovementProduct?->id ?? old('product_id') }}">
                <input type="hidden" id="movement-expected-stock" name="expected_stock" value="{{ $selectedMovementProduct?->stock }}">
                <datalist id="movement-product-options"></datalist>
            </x-wm.field>
            <div class="form-grid movement-form-row">
                <x-wm.field label="¿Qué deseas registrar?" for="movement-type" :required="true" hint="Elige si las unidades se suman o se restan." :error="$errors->first('type')">
                    <select class="wm-control" id="movement-type" name="type" required @if ($errors->has('type')) aria-invalid="true" aria-describedby="movement-type-hint movement-type-error" @else aria-describedby="movement-type-hint" @endif>
                        @if ($canEnter)
                            <option value="entry" @selected(old('type', 'entry') === 'entry')>Entrada · Sumar unidades</option>
                        @endif
                        @if ($canExit)
                            <option value="exit" @selected(old('type') === 'exit')>Salida · Restar unidades</option>
                        @endif
                    </select>
                </x-wm.field>
                <x-wm.field label="Cantidad" for="movement-quantity" :required="true" :error="$errors->first('quantity')">
                    <input class="wm-control" id="movement-quantity" type="number" max="1000000" name="quantity" value="{{ old('quantity', 1) }}" min="1" required @if ($errors->has('quantity')) aria-invalid="true" aria-describedby="movement-quantity-error" @endif>
                </x-wm.field>
            </div>
            @if ($canExit)
            <label class="wm-fefo"><input type="checkbox" name="fefo" value="1" @checked(old('fefo'))> Salida FEFO · Usar primero los lotes que vencen antes</label>
            <small>Para consumo. Se reparten las unidades entre lotes vigentes con fecha, sin incluir vencidos. Deja el lote manual vacío.</small>
            @endif
            <output id="movement-preview" aria-live="polite" for="movement-product-search movement-type movement-quantity" hidden></output>
            <details class="wm-extra" @if (old('reason') || old('lot') || old('expires_on') || $errors->hasAny(['reason', 'lot', 'expires_on'])) open @endif>
                <summary>Devolución, baja o referencia de lote</summary>
                <label for="movement-reason">Causa opcional</label>
                <select class="wm-control" name="reason" id="movement-reason">
                    <option value="">Movimiento general</option>
                    @foreach (App\Models\InventoryMovement::REASONS as $code => $label)
                        @continue($code === 'supplier_return' || ($code === 'customer_return' ? ! $canEnter : ! $canExit))
                        @continue($employee && ! $employee->can_write_off && in_array($code, ['loss', 'damage', 'expired']))
                        <option value="{{ $code }}" @selected(old('reason') === $code)>{{ $label }}</option>
                    @endforeach
                </select>
                <small>Una devolución recibida suma unidades. Una baja resta unidades. Registra las devoluciones al proveedor desde la recepción en Compras.</small>
                <label for="movement-lot">Lote</label>
                <input class="wm-control" name="lot" id="movement-lot" maxlength="64" value="{{ old('lot') }}">
                <label for="movement-expiry">Vencimiento de este lote</label>
                <input class="wm-control" type="date" name="expires_on" id="movement-expiry" value="{{ old('expires_on') }}">
                <small>Usa el mismo lote en cada entrada y salida. Verifica su saldo en Control operativo.</small>
            </details>
            <x-wm.field label="Motivo del movimiento" for="movement-notes" :required="true" hint="Ej. recepción, consumo interno, venta o traslado." :error="$errors->first('notes')">
                <input class="wm-control" id="movement-notes" name="notes" value="{{ old('notes') }}" maxlength="500"  required @if ($errors->has('notes')) aria-invalid="true" aria-describedby="movement-notes-hint movement-notes-error" @else aria-describedby="movement-notes-hint" @endif>
            </x-wm.field>
            <button class="button button-orange wm-action" type="submit">Guardar movimiento</button>
        </form>
    </section>
    @endif
</div>


<section class="panel panel-table recent-panel rounded-2xl border border-wm-border bg-wm-panel p-5 shadow-lg shadow-black/10 sm:p-6">
    <div class="section-heading mb-5 flex flex-col items-start justify-between gap-4 xl:flex-row xl:items-end"><div><h2>Últimos movimientos</h2></div><a class="button button-outline wm-action" href="{{ route('movements.index') }}">Ver todos los movimientos</a></div>
    <div class="table-scroll max-w-full overflow-x-auto rounded-xl border border-wm-border bg-wm-panel"><table>
        <thead><tr><th scope="col">Fecha</th><th scope="col">Producto</th><th scope="col">Movimiento</th><th scope="col">Cantidad</th><th scope="col">Motivo / observación</th><th scope="col">Responsable</th></tr></thead>
        <tbody>
            @forelse ($recentMovements as $movement)
                <tr><td>{{ $movement->created_at->format('d/m/Y H:i') }}</td><td><strong>{{ $movement->product->name }}</strong></td><td><span class="movement-type {{ $movement->type === 'entry' ? 'entry' : 'exit' }}">{{ $movement->type === 'entry' ? 'Entrada' : 'Salida' }}</span></td><td>{{ $movement->quantity }}</td><td>{{ App\Models\InventoryMovement::description($movement) ?: '—' }}</td><td>{{ $movement->created_by ?: 'Histórico anterior' }}</td></tr>
            @empty
                <tr><td colspan="6" class="empty">Todavía no hay movimientos.</td></tr>
            @endforelse
        </tbody>
    </table></div>
</section>

@if ($canReviewSupplierDeliveries)
    <section class="panel supplier-review-dashboard mb-8 rounded-2xl border border-wm-border bg-wm-panel p-5 shadow-lg shadow-black/10 sm:p-6">
        <div class="mb-5 flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
            <div>
                <h2 class="text-xl font-bold tracking-tight text-wm-text">Entregas de proveedores</h2>
                <p class="muted text-sm text-wm-muted">Revisa propuestas, cantidades recibidas y correcciones pendientes.</p>
            </div>
            <a class="button button-outline wm-action" href="{{ route('supplier-deliveries.index') }}">Abrir bandeja de entregas</a>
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
                <x-wm.button :href="route('supplier-deliveries.index')" variant="outline" size="sm">Ver todas</x-wm.button>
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
                                <td><x-wm.button :href="route('supplier-deliveries.show', $delivery)" variant="outline" size="sm">Revisar</x-wm.button></td>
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

@endsection
