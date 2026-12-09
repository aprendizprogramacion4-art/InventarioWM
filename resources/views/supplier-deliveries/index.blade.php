@extends('layouts.app')
@section('title', 'Entregas de proveedores | Inventario WM')
@section('content')
<section class="page-heading flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
    <div>
        <p class="eyebrow">Administración / Abastecimiento</p>
        <h1>Entregas de proveedores</h1>
        <p class="muted text-wm-muted">Revisa las entregas recibidas, aprueba cantidades y gestiona propuestas de productos.</p>
    </div>
    <a class="button button-outline wm-action" href="{{ route('dashboard') }}">Volver al inventario</a>
</section>

<section class="panel panel-form mb-5 rounded-2xl border border-wm-border bg-wm-panel p-5 shadow-lg shadow-black/10 sm:p-6">
    <form method="GET" action="{{ route('supplier-deliveries.index') }}" class="grid grid-cols-1 items-end gap-4 sm:grid-cols-2 xl:grid-cols-6">
        <x-wm.field label="Buscar" for="delivery-filter-search">
            <input class="wm-control" id="delivery-filter-search" name="search" type="search" maxlength="100" value="{{ $filters['search'] ?? '' }}" placeholder="Referencia, SKU o producto">
        </x-wm.field>
        <x-wm.field label="Proveedor" for="delivery-filter-supplier">
            <select class="wm-control" id="delivery-filter-supplier" name="supplier_id">
                <option value="">Todos los proveedores</option>
                @foreach ($suppliers as $supplier)
                    <option value="{{ $supplier->id }}" @selected(($filters['supplier_id'] ?? '') == $supplier->id)>{{ $supplier->name }}</option>
                @endforeach
            </select>
        </x-wm.field>
        <x-wm.field label="Estado" for="delivery-filter-status">
            <select class="wm-control" id="delivery-filter-status" name="status">
                <option value="">Todos</option>
                @foreach (['pending' => 'Pendiente', 'partially_approved' => 'Aprobación parcial', 'approved' => 'Aprobada', 'returned' => 'Devuelta', 'closed' => 'Cerrada'] as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </x-wm.field>
        <x-wm.field label="Desde" for="delivery-filter-from">
            <input class="wm-control" id="delivery-filter-from" name="from" type="date" value="{{ $filters['from'] ?? '' }}">
        </x-wm.field>
        <x-wm.field label="Hasta" for="delivery-filter-to">
            <input class="wm-control" id="delivery-filter-to" name="to" type="date" value="{{ $filters['to'] ?? '' }}">
        </x-wm.field>
        <div class="flex flex-wrap gap-2">
            <button class="button button-dark wm-action" type="submit">Filtrar</button>
            <a class="button quiet wm-action" href="{{ route('supplier-deliveries.index') }}">Limpiar</a>
        </div>
    </form>
</section>

<section class="panel panel-table rounded-2xl border border-wm-border bg-wm-panel p-5 shadow-lg shadow-black/10 sm:p-6">
    <div class="section-heading mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <p class="eyebrow">Bandeja de revisión</p>
            <h2>Entregas enviadas</h2>
        </div>
        <a class="button button-outline wm-action" href="{{ route('supplier-deliveries.export', $filters) }}">Exportar historial CSV</a>
    </div>
    <div class="table-scroll max-w-full overflow-x-auto rounded-xl border border-wm-border bg-wm-panel">
        <table>
            <thead><tr><th>Fecha</th><th>Proveedor</th><th>Referencia</th><th>Líneas</th><th>Estado</th><th>Acción</th></tr></thead>
            <tbody>
                @forelse ($deliveries as $delivery)
                    <tr>
                        <td>{{ $delivery->submitted_at->format('d/m/Y H:i') }}</td>
                        <td><strong>{{ $delivery->supplier->name }}</strong></td>
                        <td>{{ $delivery->reference ?: 'Entrega #'.$delivery->id }}</td>
                        <td>{{ $delivery->items_count }}</td>
                        <td><span class="badge {{ in_array($delivery->status, ['approved', 'closed']) ? 'badge-good' : ($delivery->status === 'returned' ? 'badge-warning' : '') }}"><i></i>{{ match($delivery->status) { 'pending' => 'Pendiente', 'partially_approved' => 'Parcial', 'approved' => 'Aprobada', 'returned' => 'Devuelta', 'closed' => 'Cerrada', default => $delivery->status } }}</span></td>
                        <td><a href="{{ route('supplier-deliveries.show', $delivery) }}">Revisar →</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="empty">No hay entregas que coincidan con los filtros.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $deliveries->links() }}
</section>
@endsection
