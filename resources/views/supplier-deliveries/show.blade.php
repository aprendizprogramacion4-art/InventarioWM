@extends('layouts.app')
@section('title', 'Revisión de entrega | Inventario WM')
@section('content')
<section class="page-heading flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
    <div>
        <p class="eyebrow">Administración / Revisión de entrega</p>
        <h1>{{ $delivery->reference ?: 'Entrega #'.$delivery->id }}</h1>
        <p class="muted text-wm-muted">{{ $delivery->supplier->name }} · enviada por {{ $delivery->submittedBy->name }} el {{ $delivery->submitted_at->format('d/m/Y H:i') }}</p>
    </div>
    <a class="button button-outline wm-action" href="{{ route('supplier-deliveries.index') }}">Volver a la bandeja</a>
</section>

@if ($delivery->notes)
    <section class="panel mb-5 rounded-2xl border border-wm-border bg-wm-panel p-4"><strong>Observaciones del proveedor:</strong> {{ $delivery->notes }}</section>
@endif

<div class="grid gap-5">
@foreach ($delivery->items as $item)
    <section class="panel rounded-2xl border border-wm-border bg-wm-panel p-5 shadow-lg shadow-black/10 sm:p-6">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <p class="eyebrow">Línea #{{ $item->id }}</p>
                <h2>{{ $item->product?->name ?? $item->proposed_name }}</h2>
                <p class="muted text-wm-muted">{{ $item->product?->sku ?? $item->proposed_sku ?? 'SKU por asignar' }} · {{ $item->proposal_status === 'pending' ? 'Producto propuesto, requiere aprobación' : ($item->product ? 'Producto del catálogo' : 'Sin producto asociado') }}</p>
            </div>
            <span class="badge {{ in_array($item->status, ['approved', 'closed']) ? 'badge-good' : ($item->status === 'returned' ? 'badge-warning' : '') }}"><i></i>{{ match($item->status) { 'pending' => 'Pendiente', 'partially_approved' => 'Parcial', 'approved' => 'Aprobada', 'returned' => 'Devuelta', 'closed' => 'Cerrada', default => $item->status } }}</span>
        </div>
        <div class="mt-4 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
            <div><span class="text-xs text-wm-muted">Entregadas</span><strong class="block text-xl">{{ $item->quantity_delivered }}</strong></div>
            <div><span class="text-xs text-wm-muted">Aprobadas</span><strong class="block text-xl">{{ $item->quantity_approved }}</strong></div>
            <div><span class="text-xs text-wm-muted">Pendientes por aprobar</span><strong class="block text-xl">{{ $item->quantityPending() }}</strong></div>
            <div><span class="text-xs text-wm-muted">Faltantes no entregados</span><strong class="block text-xl">{{ $item->quantityToDeliver() }}</strong></div>
        </div>
        @if ($item->complements_item_id)
            <p class="mt-3 text-xs text-wm-muted">Entrega complementaria de la línea #{{ $item->complements_item_id }}.</p>
        @endif
        @if ($item->return_notes)
            <div class="mt-4 rounded-lg border border-amber-500/20 bg-amber-950/20 p-3 text-sm text-amber-100"><strong>Devolución anterior:</strong> {{ $item->return_notes }}</div>
        @endif

        @if ($item->product_id === null && $item->proposal_status === 'pending')
            <div class="mt-5 rounded-xl border border-amber-500/20 bg-amber-950/10 p-4">
                <h3 class="mb-2 font-semibold text-wm-text">Aprobar propuesta de producto</h3>
                <p class="mb-3 text-sm text-wm-muted">Al aprobar, el producto se agregará al catálogo con stock cero. La existencia solo aumentará cuando apruebes las unidades de esta entrega.</p>
                <form method="POST" action="{{ route('supplier-deliveries.items.approve-product', [$delivery, $item]) }}" class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    @csrf
                    <x-wm.field label="SKU definitivo" for="proposal-sku-{{ $item->id }}">
                        <input class="wm-control" id="proposal-sku-{{ $item->id }}" name="sku" value="{{ old('sku', $item->proposed_sku ?: 'SUP-'.$delivery->id.'-'.$item->id) }}" maxlength="64" required>
                    </x-wm.field>
                    <x-wm.field label="Categoría" for="proposal-category-{{ $item->id }}">
                        <select class="wm-control" id="proposal-category-{{ $item->id }}" name="category_id" required>
                            <option value="">Selecciona</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->id }}">{{ $category->name }}</option>
                            @endforeach
                        </select>
                    </x-wm.field>
                    <x-wm.field label="Stock mínimo" for="proposal-minimum-{{ $item->id }}">
                        <input class="wm-control" id="proposal-minimum-{{ $item->id }}" type="number" name="minimum_stock" min="0" max="1000000" value="5" required>
                    </x-wm.field>
                    <x-wm.field label="Precio de venta (COP)" for="proposal-sale-{{ $item->id }}">
                        <input class="wm-control" id="proposal-sale-{{ $item->id }}" type="number" name="sale_price" min="0" max="999999999.99" step="0.01" value="0" required>
                    </x-wm.field>
                    <div class="sm:col-span-2 lg:col-span-4"><button class="button button-dark wm-action" type="submit">Aprobar producto y agregar al catálogo</button></div>
                </form>
            </div>
        @endif

        @if ($item->product_id !== null && in_array($item->status, ['pending', 'partially_approved'], true))
            <div class="mt-5 grid grid-cols-1 gap-4 border-t border-wm-border pt-4 lg:grid-cols-3">
                <form method="POST" action="{{ route('supplier-deliveries.items.approve', [$delivery, $item]) }}" class="grid gap-3">
                    @csrf
                    <h3 class="font-semibold text-wm-text">Aprobar unidades</h3>
                    <x-wm.field label="Cantidad a aprobar" for="approve-quantity-{{ $item->id }}">
                        <input class="wm-control" id="approve-quantity-{{ $item->id }}" type="number" name="quantity" min="1" max="{{ $item->quantityPending() }}" value="{{ $item->quantityPending() }}" required>
                    </x-wm.field>
                    <x-wm.field label="Observación (opcional)" for="approve-notes-{{ $item->id }}">
                        <input class="wm-control" id="approve-notes-{{ $item->id }}" name="notes" maxlength="500">
                    </x-wm.field>
                    <button class="button button-orange wm-action" type="submit">Aprobar y sumar al stock</button>
                </form>

                @if ((int) $item->quantity_approved === 0)
                    <form method="POST" action="{{ route('supplier-deliveries.items.return', [$delivery, $item]) }}" class="grid gap-3">
                        @csrf
                        <h3 class="font-semibold text-wm-text">Devolver para corrección</h3>
                        <x-wm.field label="Motivo y observaciones" for="return-notes-{{ $item->id }}">
                            <textarea class="wm-control min-h-24" id="return-notes-{{ $item->id }}" name="notes" minlength="3" maxlength="500" required></textarea>
                        </x-wm.field>
                        <button class="button button-outline wm-action" type="submit">Devolver esta línea</button>
                    </form>
                @endif

                @if ($item->quantityToDeliver() > 0)
                    <form method="POST" action="{{ route('supplier-deliveries.items.close-missing', [$delivery, $item]) }}" class="grid gap-3">
                        @csrf
                        <h3 class="font-semibold text-wm-text">Cerrar faltantes</h3>
                        <p class="text-sm text-wm-muted">Se cerrarán {{ $item->quantityToDeliver() }} unidades como no entregadas, sin sumar stock.</p>
                        <x-wm.field label="Motivo de cierre" for="close-notes-{{ $item->id }}">
                            <textarea class="wm-control min-h-24" id="close-notes-{{ $item->id }}" name="notes" minlength="3" maxlength="500" required></textarea>
                        </x-wm.field>
                        <button class="button quiet wm-action" type="submit">Cerrar unidades faltantes</button>
                    </form>
                @endif
            </div>
        @endif
    </section>
@endforeach
</div>

<section class="panel panel-table mt-5 rounded-2xl border border-wm-border bg-wm-panel p-5 shadow-lg shadow-black/10 sm:p-6">
    <div class="section-heading mb-4"><p class="eyebrow">Auditoría</p><h2>Historial inalterable</h2></div>
    <div class="table-scroll max-w-full overflow-x-auto rounded-xl border border-wm-border bg-wm-panel">
        <table>
            <thead><tr><th>Fecha</th><th>Línea</th><th>Acción</th><th>Responsable</th><th>Cantidad</th><th>Detalle</th></tr></thead>
            <tbody>
                @forelse ($delivery->events as $event)
                    <tr>
                        <td>{{ $event->created_at->format('d/m/Y H:i') }}</td>
                        <td>{{ $event->supplier_delivery_item_id ? '#'.$event->supplier_delivery_item_id : 'Entrega' }}</td>
                        <td>{{ match($event->action) { 'submitted' => 'Entrega enviada', 'resubmitted' => 'Corrección reenviada', 'quantity_approved' => 'Unidades aprobadas', 'returned_for_correction' => 'Devuelta', 'shortage_closed' => 'Faltantes cerrados', 'product_proposal_approved' => 'Producto aprobado', default => $event->action } }}</td>
                        <td>{{ $event->actor_name }} ({{ $event->actor_role }})</td>
                        <td>{{ $event->quantity ?? '—' }}</td>
                        <td>{{ $event->notes ?: '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="empty">Sin eventos registrados.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
@endsection
