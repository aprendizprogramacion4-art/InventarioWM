@extends('layouts.app')
@section('title', 'Bitácora de cambios | Inventario WM')
@section('content')
<section class="page-heading">
    <div>
        <p class="eyebrow">Administración / 04</p>
        <h1>Bitácora de cambios</h1>
        <p class="muted">Consulta quién creó, actualizó o eliminó fichas de productos y qué información cambió.</p>
    </div>
    <a class="button button-outline" href="{{ route('dashboard') }}"><span aria-hidden="true">←</span> Volver al inventario</a>
</section>

<section class="panel filter-panel">
    <div class="panel-heading"><div class="panel-heading-icon icon-orange">⌕</div><div><p class="eyebrow">Afinar consulta</p><h2>Buscar en la bitácora</h2></div></div>
    <form method="GET" action="{{ route('product-audits.index') }}" class="movement-filters">
        <label for="audit-search">Producto o responsable
            <input id="audit-search" type="search" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="100" placeholder="Nombre, SKU o usuario…">
        </label>
        <label for="audit-action">Tipo de cambio
            <select id="audit-action" name="action">
                <option value="">Todos los cambios</option>
                <option value="created" @selected(($filters['action'] ?? '') === 'created')>Creación</option>
                <option value="updated" @selected(($filters['action'] ?? '') === 'updated')>Actualización</option>
                <option value="deleted" @selected(($filters['action'] ?? '') === 'deleted')>Eliminación</option>
            </select>
        </label>
        <label for="audit-from">Desde<input id="audit-from" type="date" name="from" value="{{ $filters['from'] ?? '' }}"></label>
        <label for="audit-to">Hasta<input id="audit-to" type="date" name="to" value="{{ $filters['to'] ?? '' }}"></label>
        <div class="filter-actions">
            <button class="button button-dark" type="submit">Aplicar filtros</button>
            <a class="button quiet" href="{{ route('product-audits.index') }}">Limpiar</a>
        </div>
    </form>
</section>

<section class="panel panel-table">
    <div class="section-heading">
        <div>
            <p class="eyebrow">Trazabilidad de productos</p>
            <h2>Registro de actividad</h2>
            <p class="muted result-count">{{ $audits->total() }} registros encontrados</p>
        </div>
    </div>
    @php
        $fieldLabels = [
            'sku' => 'Código SKU',
            'name' => 'Nombre',
            'category' => 'Categoría',
            'supplier' => 'Proveedor',
            'minimum_stock' => 'Stock mínimo',
            'buy_price' => 'Precio de compra',
            'sale_price' => 'Precio de venta',
        ];
        $actionLabels = [
            'created' => 'Creación',
            'updated' => 'Actualización',
            'deleted' => 'Eliminación',
        ];
    @endphp
    <div class="table-scroll">
        <table>
            <thead>
                <tr>
                    <th scope="col">Fecha y hora</th>
                    <th scope="col">Producto</th>
                    <th scope="col">Acción</th>
                    <th scope="col">Detalle de cambios</th>
                    <th scope="col">Responsable</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($audits as $audit)
                    <tr>
                        <td>{{ $audit->created_at->format('d/m/Y H:i') }}</td>
                        <td><strong>{{ $audit->product_name }}</strong><br><span class="muted">{{ $audit->sku }}</span></td>
                        <td>
                            <span class="movement-type {{ $audit->action === 'created' ? 'entry' : ($audit->action === 'deleted' ? 'exit' : '') }}">
                                {{ $actionLabels[$audit->action] ?? 'Cambio' }}
                            </span>
                        </td>
                        <td>
                            @forelse (($audit->changes ?? []) as $field => $change)
                                <div><strong>{{ $fieldLabels[$field] ?? $field }}:</strong> {{ $change['old'] ?? '—' }} <span aria-hidden="true">→</span> {{ $change['new'] ?? '—' }}</div>
                            @empty
                                <span class="muted">Sin detalle adicional</span>
                            @endforelse
                        </td>
                        <td>{{ $audit->changed_by }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="empty"><span class="empty-mark">◷</span><strong>No hay cambios registrados.</strong><span>Cuando se creen, actualicen o eliminen productos, aparecerán aquí.</span></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $audits->links() }}
</section>
@endsection
