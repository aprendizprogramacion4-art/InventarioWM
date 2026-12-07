@extends('layouts.app')
@section('title', 'Detalle de entrega | Portal de proveedor')
@section('content')
<section class="page-heading flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
    <div>
        <p class="eyebrow">Portal de proveedor / Seguimiento</p>
        <h1>{{ $delivery->reference ?: 'Entrega #'.$delivery->id }}</h1>
        <p class="muted text-wm-muted">Enviada el {{ $delivery->submitted_at->format('d/m/Y H:i') }} · {{ $delivery->supplier->name }}</p>
    </div>
    <a class="button button-outline wm-action" href="{{ route('supplier.dashboard') }}">Volver a mis entregas</a>
</section>

<section class="panel panel-table rounded-2xl border border-wm-border bg-wm-panel p-5 shadow-lg shadow-black/10 sm:p-6">
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <div><p class="eyebrow">Estado general</p><h2>{{ match($delivery->status) { 'pending' => 'Pendiente de revisión', 'partially_approved' => 'Aprobación parcial', 'approved' => 'Aprobada', 'returned' => 'Devuelta para corrección', 'closed' => 'Cerrada', default => $delivery->status } }}</h2></div>
        <span class="badge">{{ $delivery->items->count() }} líneas</span>
    </div>
    @if ($delivery->notes)
        <p class="muted text-wm-muted mb-5">{{ $delivery->notes }}</p>
    @endif

    <div class="grid gap-4">
        @foreach ($delivery->items as $item)
            <article class="rounded-xl border border-wm-border bg-wm-panel-soft p-4 sm:p-5">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h3 class="font-semibold text-wm-text">{{ $item->product?->name ?? $item->proposed_name }}</h3>
                        <p class="text-xs text-wm-muted">{{ $item->product?->sku ?? $item->proposed_sku ?? 'SKU por asignar' }} · {{ $item->product ? 'Producto del catálogo' : 'Propuesta pendiente de revisión' }}</p>
                    </div>
                    <span class="badge {{ in_array($item->status, ['approved', 'closed']) ? 'badge-good' : ($item->status === 'returned' ? 'badge-warning' : '') }}"><i></i>{{ match($item->status) { 'pending' => 'Pendiente', 'partially_approved' => 'Aprobación parcial', 'approved' => 'Aprobada', 'returned' => 'Devuelta', 'closed' => 'Cerrada', default => $item->status } }}</span>
                </div>
                <div class="mt-4 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
                    <div><span class="text-xs text-wm-muted">Entregadas</span><strong class="block text-xl">{{ $item->quantity_delivered }}</strong></div>
                    <div><span class="text-xs text-wm-muted">Aprobadas</span><strong class="block text-xl">{{ $item->quantity_approved }}</strong></div>
                    <div><span class="text-xs text-wm-muted">Pendientes de aprobación</span><strong class="block text-xl">{{ $item->quantityPending() }}</strong></div>
                    <div><span class="text-xs text-wm-muted">Faltantes por entregar</span><strong class="block text-xl">{{ $item->quantityToDeliver() }}</strong></div>
                </div>
                @if ($item->complements_item_id)
                    <p class="mt-3 text-xs text-wm-muted">Esta línea complementa la entrega anterior #{{ $item->complements_item_id }}.</p>
                @endif
                @if ($item->return_notes)
                    <div class="mt-4 rounded-lg border border-amber-500/20 bg-amber-950/20 p-3 text-sm text-amber-100">
                        <strong>Observaciones del administrador:</strong> {{ $item->return_notes }}
                    </div>
                @endif

                @if ($item->status === 'returned' && (int) $item->quantity_approved === 0)
                    <div class="mt-5 border-t border-wm-border pt-4">
                        <h4 class="mb-3 font-semibold text-wm-text">Corregir y reenviar esta línea</h4>
                        <form method="POST" action="{{ route('supplier.deliveries.items.resubmit', [$delivery, $item]) }}" class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            @csrf
                            <x-wm.field label="Buscar producto existente (opcional)" :for="'resubmit-product-search-'.$item->id" hint="Busca por nombre o SKU. Déjalo vacío para mantener la propuesta nueva.">
                                <input
                                    class="wm-control"
                                    id="resubmit-product-search-{{ $item->id }}"
                                    type="search"
                                    list="resubmit-product-options-{{ $item->id }}"
                                    data-product-autocomplete
                                    data-endpoint="{{ route('supplier.products.lookup') }}"
                                    data-target="#resubmit-product-id-{{ $item->id }}"
                                    data-list="#resubmit-product-options-{{ $item->id }}"
                                    data-hint="#resubmit-product-hint-{{ $item->id }}"
                                    data-require-selection="true"
                                    value="{{ $item->product ? $item->product->name.' · '.$item->product->sku : '' }}"
                                    placeholder="Buscar nombre o SKU…"
                                    autocomplete="off"
                                >
                                <input type="hidden" id="resubmit-product-id-{{ $item->id }}" name="product_id" value="{{ $item->product_id }}">
                                <datalist id="resubmit-product-options-{{ $item->id }}"></datalist>
                                <small class="field-hint" id="resubmit-product-hint-{{ $item->id }}" aria-live="polite"></small>
                            </x-wm.field>
                            <x-wm.field label="Nombre propuesto" for="resubmit-name-{{ $item->id }}">
                                <input class="wm-control" id="resubmit-name-{{ $item->id }}" name="proposed_name" value="{{ old('proposed_name', $item->proposed_name) }}" maxlength="150">
                            </x-wm.field>
                            <x-wm.field label="SKU propuesto" for="resubmit-sku-{{ $item->id }}">
                                <input class="wm-control" id="resubmit-sku-{{ $item->id }}" name="proposed_sku" value="{{ old('proposed_sku', $item->proposed_sku) }}" maxlength="64">
                            </x-wm.field>
                            <x-wm.field label="Categoría propuesta" for="resubmit-category-{{ $item->id }}">
                                <input class="wm-control" id="resubmit-category-{{ $item->id }}" name="proposed_category" value="{{ old('proposed_category', $item->proposed_category) }}" maxlength="100">
                            </x-wm.field>
                            <x-wm.field label="Cantidad entregada corregida" for="resubmit-quantity-{{ $item->id }}">
                                <input class="wm-control" id="resubmit-quantity-{{ $item->id }}" type="number" min="1" max="1000000" name="quantity_delivered" value="{{ $item->quantity_delivered }}" required>
                            </x-wm.field>
                            <x-wm.field label="Costo unitario (COP)" for="resubmit-cost-{{ $item->id }}">
                                <input class="wm-control" id="resubmit-cost-{{ $item->id }}" type="number" min="0" max="99999999.99" step="0.01" name="unit_cost" value="{{ $item->unit_cost }}" required>
                            </x-wm.field>
                            <div class="sm:col-span-2"><button class="button button-orange wm-action" type="submit">Reenviar línea corregida</button></div>
                        </form>
                    </div>
                @endif
            </article>
        @endforeach
    </div>
</section>

<section class="panel panel-table mt-5 rounded-2xl border border-wm-border bg-wm-panel p-5 shadow-lg shadow-black/10 sm:p-6">
    <div class="section-heading mb-4"><p class="eyebrow">Trazabilidad</p><h2>Historial de decisiones</h2></div>
    <div class="table-scroll max-w-full overflow-x-auto rounded-xl border border-wm-border bg-wm-panel">
        <table>
            <thead><tr><th>Fecha</th><th>Acción</th><th>Responsable</th><th>Cantidad</th><th>Observación</th></tr></thead>
            <tbody>
                @forelse ($delivery->events as $event)
                    <tr>
                        <td>{{ $event->created_at->format('d/m/Y H:i') }}</td>
                        <td>{{ match($event->action) { 'submitted' => 'Entrega enviada', 'resubmitted' => 'Línea reenviada', 'quantity_approved' => 'Unidades aprobadas', 'returned_for_correction' => 'Devuelta para corrección', 'shortage_closed' => 'Faltantes cerrados', 'product_proposal_approved' => 'Producto aprobado', default => $event->action } }}</td>
                        <td>{{ $event->actor_name }} ({{ $event->actor_role }})</td>
                        <td>{{ $event->quantity ?? '—' }}</td>
                        <td>{{ $event->notes ?: '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="empty">Todavía no hay eventos registrados.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
@endsection
