@extends('layouts.app')
@section('title', 'Bitácora de cambios | Inventario WM')
@section('content')
<section class="page-heading flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
    <div>
        <p class="eyebrow font-mono tracking-[0.12em]">Administración / 04</p>
        <h1>Bitácora de cambios</h1>
        <p class="muted text-wm-muted">Consulta quién creó, actualizó o eliminó fichas de productos y qué información cambió.</p>
    </div>
    <a class="button button-outline wm-action" href="{{ route('dashboard') }}"><span aria-hidden="true">←</span> Volver al inventario</a>
</section>

<section class="panel filter-panel rounded-2xl border border-wm-border bg-wm-panel shadow-lg shadow-black/10 p-5 sm:p-6">
    <div class="panel-heading mb-5 flex items-center gap-3"><div class="panel-heading-icon icon-orange">⌕</div><div><p class="eyebrow font-mono tracking-[0.12em]">Afinar consulta</p><h2>Buscar en la bitácora</h2></div></div>
    <form method="GET" action="{{ route('product-audits.index') }}" class="movement-filters grid grid-cols-1 items-start gap-4 md:grid-cols-2 xl:grid-cols-5">
        <label for="audit-search">Producto o responsable
            <input class="wm-control" id="audit-search" type="search" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="100" placeholder="Nombre, SKU o usuario…">
        </label>
        <label for="audit-action">Tipo de cambio
            <select class="wm-control" id="audit-action" name="action">
                <option value="">Todos los cambios</option>
                <option value="created" @selected(($filters['action'] ?? '') === 'created')>Creación</option>
                <option value="updated" @selected(($filters['action'] ?? '') === 'updated')>Actualización</option>
                <option value="deleted" @selected(($filters['action'] ?? '') === 'deleted')>Eliminación</option>
            </select>
        </label>
        <label for="audit-from">Desde<input class="wm-control" id="audit-from" type="date" name="from" value="{{ $filters['from'] ?? '' }}"></label>
        <label for="audit-to">Hasta<input class="wm-control" id="audit-to" type="date" name="to" value="{{ $filters['to'] ?? '' }}"></label>
        <div class="filter-actions flex flex-wrap items-center gap-2 pt-2 min-w-0">
            <button class="button button-dark wm-action" type="submit">Aplicar filtros</button>
            <a class="button quiet wm-action" href="{{ route('product-audits.index') }}">Limpiar</a>
        </div>
    </form>
</section>

<section class="panel panel-table rounded-2xl border border-wm-border bg-wm-panel shadow-lg shadow-black/10 p-5 sm:p-6">
    <div class="section-heading mb-5 flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
        <div>
            <p class="eyebrow font-mono tracking-[0.12em]">Trazabilidad de productos</p>
            <h2>Registro de actividad</h2>
            <p class="muted result-count text-wm-muted">{{ $audits->total() }} registros encontrados</p>
        </div>
        <a class="button button-orange wm-action" href="{{ route('product-audits.export', $filters) }}">
            <span aria-hidden="true">↓</span> Exportar CSV
        </a>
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
    <div class="table-scroll max-w-full overflow-x-auto rounded-xl border border-wm-border bg-wm-panel">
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
                        <td><strong>{{ $audit->product_name }}</strong><br><span class="muted text-wm-muted">{{ $audit->sku }}</span></td>
                        <td>
                            <span class="movement-type {{ $audit->action === 'created' ? 'entry' : ($audit->action === 'deleted' ? 'exit' : '') }}">
                                {{ $actionLabels[$audit->action] ?? 'Cambio' }}
                            </span>
                        </td>
                        <td>
                            @forelse (($audit->changes ?? []) as $field => $change)
                                <div><strong>{{ $fieldLabels[$field] ?? $field }}:</strong> {{ $change['old'] ?? '—' }} <span aria-hidden="true">→</span> {{ $change['new'] ?? '—' }}</div>
                            @empty
                                <span class="muted text-wm-muted">Sin detalle adicional</span>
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
