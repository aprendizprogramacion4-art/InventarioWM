@php
    $filters = ['' => 'Todos', 'low' => 'Por reponer', 'empty' => 'Agotados', 'warning' => 'Stock bajo', 'available' => 'Disponibles'];
    $searchQuery = $search === '' ? [] : ['search' => $search];
@endphp

<section class="panel inventory-catalog" id="productos" aria-labelledby="catalog-title">
    <div class="catalog-tools">
        <div class="catalog-title">
            <h2 id="catalog-title">Catálogo<span> de productos</span></h2>
            <span class="catalog-count">{{ number_format($products->total(), 0, ',', '.') }} {{ $products->total() === 1 ? 'producto' : 'productos' }}</span>
        </div>
        <form method="GET" action="{{ route('dashboard') }}#productos" class="inventory-search" role="search" aria-label="Buscar en el catálogo">
            @if ($availability !== '')
                <input type="hidden" name="availability" value="{{ $availability }}">
            @endif
            <label class="sr-only" for="product-search">Nombre, código, categoría o proveedor. También puedes buscar por ubicación.</label>
            <div class="catalog-search-field">
                <input class="wm-control" id="product-search" name="search" type="search" value="{{ $search }}" placeholder="Buscar por nombre o código" aria-keyshortcuts="/" maxlength="150">
                <button type="submit" aria-label="Buscar"><x-wm.icon name="search" /></button>
            </div>
            @if ($search !== '')
                <x-wm.button :href="route('dashboard', $availability === '' ? [] : ['availability' => $availability]).'#productos'" variant="quiet" size="sm">Limpiar</x-wm.button>
            @endif
        </form>
        <nav class="catalog-filters" aria-label="Filtrar por existencias">
            @foreach ($filters as $key => $label)
                <x-wm.button :href="route('dashboard', $searchQuery + ($key === '' ? [] : ['availability' => $key])).'#productos'"
                    :variant="$availability === $key ? 'dark' : 'outline'" size="sm"
                    :aria-current="$availability === $key ? 'true' : null">
                    {{ $label }} <span class="wm-filter-total">{{ number_format($filterTotals[$key], 0, ',', '.') }}</span>
                </x-wm.button>
            @endforeach
        </nav>
        @if ($products->isNotEmpty())
            <button type="button" class="catalog-density" role="switch" aria-checked="false" hidden>Vista compacta</button>
        @endif
    </div>
    @if ($search !== '' || $availability !== '' || $products->hasPages())
        <div class="wm-filter-summary">
            <span role="status">
                @if ($products->isNotEmpty())
                    Mostrando {{ $products->firstItem() }}–{{ $products->lastItem() }} de {{ $products->total() }}
                @else
                    Sin resultados
                @endif
                @if ($search !== '') para «{{ $search }}» @endif
                @if ($availability !== '') · {{ $filters[$availability] }} @endif
            </span>
            @if ($search !== '' || $availability !== '')
                <x-wm.button :href="route('dashboard').'#productos'" variant="outline" size="sm">Quitar filtros</x-wm.button>
            @endif
        </div>
    @endif
    @if ($availability === 'warning')
        <p class="catalog-note">Productos con existencias positivas en el mínimo o por debajo.</p>
    @elseif ($availability === 'low')
        <p class="catalog-note">Incluye los productos agotados y los que están en el mínimo o por debajo.</p>
    @endif

    @if ($products->isEmpty())
        <div class="catalog-empty">
            @if ($search !== '' || $availability !== '' || $totalProducts > 0)
                <strong>No hay productos que coincidan con los filtros.</strong>
                <x-wm.button :href="route('dashboard').'#productos'" variant="outline" size="sm">Ver todo el catálogo</x-wm.button>
            @elseif ($needsCategory)
                <strong>Aún no hay productos registrados.</strong>
                <span>Primero crea una categoría para organizar los productos.</span>
                <x-wm.button :href="route('categories.index')" variant="outline">Crear categoría</x-wm.button>
            @elseif ($canManageCatalog)
                <strong>Aún no hay productos registrados.</strong>
                <x-wm.button href="#nuevo-producto" variant="outline">Registra tu primer producto</x-wm.button>
            @else
                <span>El catálogo aparecerá cuando un administrador registre productos.</span>
            @endif
        </div>
    @else
        <div class="table-scroll catalog-table" data-hide="{{ implode(' ', app(\App\Services\WorkspaceProfile::class)->read()['hidden_columns']) }}">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Producto y código</th>
                        <th scope="col" class="catalog-source">Categoría y proveedor</th>
                        <th scope="col" class="catalog-number">Unidades</th>
                        <th scope="col" class="catalog-state">Estado</th>
                        <th scope="col" class="catalog-price catalog-number">Costo unitario</th>
                        <th scope="col" class="catalog-price catalog-number">Precio de venta</th>
                        <th scope="col" class="catalog-toggle"><span class="sr-only">Detalles y acciones</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($products as $product)
                        @php
                            [$status, $badge] = match (true) {
                                $product->stock === 0 => ['Agotado', 'badge-danger'],
                                $product->stock <= $product->minimum_stock => ['Stock bajo', 'badge-warning'],
                                default => ['Disponible', 'badge-good'],
                            };
                            $supplierName = $product->supplier?->name ?? 'Sin proveedor';
                            $cost = '$ '.number_format((float) $product->buy_price, 2, ',', '.');
                            $price = '$ '.number_format((float) $product->sale_price, 2, ',', '.');
                        @endphp
                        <tr>
                            <th scope="row">
                                <x-wm.button :href="route('products.show', ['product' => $product] + $catalogFilters)" variant="outline" size="sm" class="catalog-product">{{ $product->name }} <x-wm.icon name="chevron-right" /></x-wm.button>
                                <small>{{ $product->sku ?: 'Sin código' }}@if ($product->location) · {{ $product->location }}@endif</small>
                            </th>
                            <td class="catalog-source">{{ $product->category }}<small>{{ $supplierName }}</small></td>
                            <td class="catalog-number">
                                <strong>{{ number_format($product->stock, 0, ',', '.') }}</strong>
                                @if (isset($held[$product->id]))
                                    <small class="wm-held">{{ $product->stock - $held[$product->id] }} libres · {{ $held[$product->id] }} reservadas</small>
                                @endif
                                <small>Mín. {{ number_format($product->minimum_stock, 0, ',', '.') }}</small>
                                @if ($product->stock < $product->minimum_stock)
                                    <small class="wm-deficit">{{ $product->minimum_stock - $product->stock === 1 ? 'Falta' : 'Faltan' }} {{ number_format($product->minimum_stock - $product->stock, 0, ',', '.') }} para el mínimo</small>
                                @endif
                                <span class="catalog-mobile-state badge {{ $badge }}">{{ $status }}</span>
                            </td>
                            <td class="catalog-state"><span class="badge {{ $badge }}">{{ $status }}</span></td>
                            <td class="catalog-price catalog-number">{{ $cost }}</td>
                            <td class="catalog-price catalog-number">{{ $price }}</td>
                            <td class="catalog-toggle">
                                <button type="button" hidden aria-label="Detalles y acciones de {{ $product->name }}" aria-controls="details-{{ $product->id }}" aria-expanded="false">
                                    <x-wm.icon name="chevron-down" />
                                </button>
                            </td>
                        </tr>
                        <tr class="catalog-details" id="details-{{ $product->id }}">
                            <td colspan="7">
                                <dl>
                                    <div class="catalog-source-detail"><dt>Categoría</dt><dd>{{ $product->category }}</dd></div>
                                    <div class="catalog-source-detail"><dt>Proveedor</dt><dd>{{ $supplierName }}</dd></div>
                                    <div><dt>Costo unitario</dt><dd>{{ $cost }}</dd></div>
                                    <div><dt>Precio de venta</dt><dd>{{ $price }}</dd></div>
                                </dl>
                                <div class="catalog-actions">
                                    @if ($canMove)
                                        <x-wm.button size="sm" hidden data-movement-product="{{ $product->id }}" data-stock="{{ $product->stock }}" data-minimum="{{ $product->minimum_stock }}"
                                            data-label="{{ $product->name }} · {{ $product->sku ?: 'Sin código' }} · {{ $product->stock - ($held[$product->id] ?? 0) }} disponibles">Registrar movimiento</x-wm.button>
                                    @endif
                                    <x-wm.button :href="route('movements.index', ['product_id' => $product->id])" variant="outline" size="sm">Ver historial</x-wm.button>
                                    @if ($canManageCatalog)
                                        <x-wm.button :href="route('products.edit', ['product' => $product] + $catalogFilters)" variant="outline" size="sm" aria-label="Editar {{ $product->name }}">Editar</x-wm.button>
                                        <form method="POST" action="{{ route('products.destroy', ['product' => $product] + $catalogFilters) }}" data-confirm="Se eliminará el registro de producto «{{ $product->name }}». Esta acción no se puede deshacer." data-action="Eliminar">
                                            @csrf
                                            @method('DELETE')
                                            <x-wm.button type="submit" variant="danger" size="sm" aria-label="Eliminar {{ $product->name }}">Eliminar</x-wm.button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $products->links() }}
    @endif
</section>
