@extends('layouts.app')
@section('title', 'Reportes | Inventario WM')
@section('content')
<section class="page-heading flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
    <div>
        <p class="eyebrow">Lectura del negocio / 03</p>
        <h1>Los números hablan.</h1>
        <p class="muted text-wm-muted">Analiza el valor actual de tus existencias, las alertas de stock y la salida de productos durante un periodo.</p>
    </div>
    <a class="button button-orange wm-action" href="{{ route('reports.excel') }}"><span aria-hidden="true">↓</span> Descargar inventario Excel</a>
</section>

<section class="panel filter-panel report-filter-panel rounded-2xl border border-wm-border bg-wm-panel shadow-lg shadow-black/10 p-5 sm:p-6">
    <div class="panel-heading mb-5 flex items-center gap-3">
        <div class="panel-heading-icon icon-orange">◷</div>
        <div><p class="eyebrow">Periodo de análisis</p><h2>Filtrar actividad</h2></div>
    </div>
    <form method="GET" action="{{ route('reports.index') }}" class="report-period-filters grid grid-cols-1 items-end gap-4 md:grid-cols-2 xl:grid-cols-4">
        <label for="report-from">Desde
            <input class="wm-control" id="report-from" type="date" name="from" value="{{ $fromDate }}" required>
        </label>
        <label for="report-to">Hasta
            <input class="wm-control" id="report-to" type="date" name="to" value="{{ $toDate }}" required>
        </label>
        <div class="filter-actions flex min-w-0 flex-wrap items-center gap-2 pt-2">
            <button class="button button-dark wm-action" type="submit">Aplicar periodo</button>
            <a class="button quiet wm-action" href="{{ route('reports.index') }}">Últimos 30 días</a>
        </div>
    </form>
    <p class="muted report-period-note text-wm-muted">El periodo afecta las entradas, salidas, rotación y recepciones de mercancía. Las existencias, alertas y compromisos pendientes son valores actuales; la venta potencial no equivale a utilidad neta. El Excel descarga el inventario completo actual.</p>
</section>

<section class="stats report-stats grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
    <article class="stat stat-value min-w-0 rounded-xl border border-wm-border bg-wm-panel p-4 shadow-lg shadow-black/10">
        <div class="stat-top"><span class="stat-label">Valor al costo</span><span class="stat-symbol">$</span></div>
        <div class="stat-content"><strong>&#36;{{ number_format($inventoryCost, 0, ',', '.') }}</strong></div>
        <div class="stat-foot"><span class="stat-line"></span> Costo de {{ number_format($totalUnits, 0, ',', '.') }} unidades actuales · COP</div>
    </article>
    <article class="stat stat-products min-w-0 rounded-xl border border-wm-border bg-wm-panel p-4 shadow-lg shadow-black/10">
        <div class="stat-top"><span class="stat-label">Valor potencial</span><span class="stat-symbol">↗</span></div>
        <div class="stat-content"><strong>&#36;{{ number_format($potentialSalesValue, 0, ',', '.') }}</strong></div>
        <div class="stat-foot"><span class="stat-line"></span> Venta potencial del stock · COP</div>
    </article>
    <article class="stat stat-warning min-w-0 rounded-xl border border-wm-border bg-wm-panel p-4 shadow-lg shadow-black/10">
        <div class="stat-top"><span class="stat-label">Atención</span><span class="stat-symbol">!</span></div>
        <div class="stat-content"><strong>{{ $lowStockCount }}</strong><span>de {{ $totalProducts }} productos</span></div>
        <div class="stat-foot"><span class="stat-line"></span> En mínimo o por debajo</div>
    </article>
    <article class="stat stat-units min-w-0 rounded-xl border border-wm-border bg-wm-panel p-4 shadow-lg shadow-black/10">
        <div class="stat-top"><span class="stat-label">Salidas del periodo</span><span class="stat-symbol">−</span></div>
        <div class="stat-content"><strong>{{ number_format($totalExits, 0, ',', '.') }}</strong><span>unidades</span></div>
        <div class="stat-foot"><span class="stat-line"></span> Entradas: {{ number_format($totalEntries, 0, ',', '.') }} · {{ $fromDate }} al {{ $toDate }}</div>
    </article>
</section>

<section class="panel purchase-analytics-panel rounded-2xl border border-wm-border bg-wm-panel shadow-lg shadow-black/10">
    <div class="section-heading mb-5 flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
        <div>
            <p class="eyebrow">Abastecimiento / Compras</p>
            <h2>Abastecimiento y compras</h2>
            <p class="muted section-subtitle text-wm-muted">Seguimiento de mercancía recibida durante {{ $fromDate }} al {{ $toDate }}.</p>
        </div>
    </div>
    <div class="purchase-analytics-summary grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <article>
            <span>Costo de mercancía recibida (COP)</span>
            <strong>&#36;{{ number_format($purchaseReceivedValue, 0, ',', '.') }}</strong>
        </article>
        <article>
            <span>Unidades recibidas</span>
            <strong>{{ number_format($purchaseReceivedUnits, 0, ',', '.') }}</strong>
        </article>
        <article>
            <span>Órdenes creadas en el periodo</span>
            <strong>{{ number_format($purchaseOrdersCreated, 0, ',', '.') }}</strong>
        </article>
        <article>
            <span>Recepciones registradas</span>
            <strong>{{ number_format($purchaseReceiptCount, 0, ',', '.') }}</strong>
        </article>
    </div>
    <p class="muted report-explainer text-wm-muted">Las compras recibidas se calculan según la fecha real de recepción y el costo acordado en cada orden. Las órdenes creadas usan su fecha de registro. Los compromisos pendientes corresponden a todas las órdenes abiertas actualmente, sin importar el periodo seleccionado.</p>
    <div class="purchase-pending-summary grid grid-cols-1 gap-3 sm:grid-cols-3">
        <div>
            <span>Órdenes con unidades pendientes</span>
            <strong>{{ number_format($pendingPurchaseOrderCount, 0, ',', '.') }}</strong>
        </div>
        <div>
            <span>Unidades por recibir</span>
            <strong>{{ number_format($pendingPurchaseUnits, 0, ',', '.') }}</strong>
        </div>
        <div>
            <span>Valor estimado pendiente (COP)</span>
            <strong>&#36;{{ number_format($pendingPurchaseValue, 0, ',', '.') }}</strong>
        </div>
    </div>
</section>

<section class="panel panel-table purchase-pending-orders-panel rounded-2xl border border-wm-border bg-wm-panel shadow-lg shadow-black/10 p-5 sm:p-6">
    <div class="section-heading mb-5 flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
        <div>
            <p class="eyebrow">Seguimiento / Pendientes</p>
            <h2>Órdenes por recibir</h2>
            <p class="muted section-subtitle text-wm-muted">Pedidos que todavía tienen unidades pendientes, independientemente del periodo seleccionado.</p>
        </div>
    </div>
    <div class="table-scroll max-w-full overflow-x-auto rounded-xl border border-wm-border bg-wm-panel">
        <table>
            <thead>
                <tr>
                    <th scope="col">Orden</th>
                    <th scope="col">Proveedor</th>
                    <th scope="col">Fecha de creación</th>
                    <th scope="col">Unidades pendientes</th>
                    <th scope="col">Valor pendiente (COP)</th>
                    <th scope="col">Estado</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($pendingPurchaseOrders as $order)
                    <tr>
                        <td><strong>#{{ $order->id }}</strong> · {{ $order->reference ?: 'Sin referencia' }}</td>
                        <td>{{ $order->supplier_name }}</td>
                        <td>{{ \Illuminate\Support\Carbon::parse($order->created_at)->format('d/m/Y') }}</td>
                        <td>{{ number_format((int) $order->pending_units, 0, ',', '.') }}</td>
                        <td>&#36;{{ number_format((float) $order->pending_value, 0, ',', '.') }}</td>
                        <td>
                            @if ($order->status === 'partially_received')
                                <span class="badge badge-warning">Recepción parcial</span>
                            @else
                                <span class="badge">Pendiente</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="empty">No hay órdenes abiertas con unidades pendientes.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

<section class="panel panel-table purchase-suppliers-panel rounded-2xl border border-wm-border bg-wm-panel shadow-lg shadow-black/10 p-5 sm:p-6">
    <div class="section-heading mb-5 flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
        <div>
            <p class="eyebrow">Proveedores / Periodo</p>
            <h2>Compras recibidas por proveedor</h2>
            <p class="muted section-subtitle text-wm-muted">Los diez proveedores con mayor valor de mercancía recibida durante el periodo seleccionado.</p>
        </div>
    </div>
    <div class="table-scroll max-w-full overflow-x-auto rounded-xl border border-wm-border bg-wm-panel">
        <table>
            <thead>
                <tr>
                    <th scope="col">Proveedor</th>
                    <th scope="col">Recepciones</th>
                    <th scope="col">Unidades recibidas</th>
                    <th scope="col">Valor recibido (COP)</th>
                    <th scope="col">Última recepción</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($purchaseSuppliers as $supplier)
                    <tr>
                        <td><strong>{{ $supplier->name }}</strong></td>
                        <td>{{ number_format((int) $supplier->receipt_count, 0, ',', '.') }}</td>
                        <td>{{ number_format((int) $supplier->received_units, 0, ',', '.') }}</td>
                        <td>&#36;{{ number_format((float) $supplier->received_value, 0, ',', '.') }}</td>
                        <td>{{ \Illuminate\Support\Carbon::parse($supplier->last_received_at)->format('d/m/Y') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="empty">No hay mercancía recibida de proveedores durante este periodo.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

@if ($canReviewSupplierDeliveries)
<section class="panel supplier-delivery-analytics-panel mb-5 rounded-2xl border border-wm-border bg-wm-panel p-5 shadow-lg shadow-black/10 sm:p-6">
    <div class="section-heading mb-5 flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
        <div>
            <p class="eyebrow">Abastecimiento / Portal de proveedores</p>
            <h2>Seguimiento de entregas</h2>
            <p class="muted section-subtitle text-wm-muted">Actividad registrada y decisiones administrativas durante {{ $fromDate }} al {{ $toDate }}.</p>
        </div>
        <a class="button button-outline wm-action" href="{{ route('supplier-deliveries.index') }}">Revisar entregas <span aria-hidden="true">↗</span></a>
    </div>

    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <article class="rounded-xl border border-wm-border bg-wm-panel-soft p-4">
            <span class="text-xs font-semibold uppercase tracking-wide text-wm-muted">Entregas enviadas</span>
            <strong class="mt-2 block text-3xl font-extrabold text-wm-text">{{ number_format((int) $supplierDeliveriesSubmitted, 0, ',', '.') }}</strong>
            <span class="text-xs text-wm-muted">Durante el periodo seleccionado</span>
        </article>
        <article class="rounded-xl border border-wm-border bg-wm-panel-soft p-4">
            <span class="text-xs font-semibold uppercase tracking-wide text-wm-muted">Unidades aprobadas</span>
            <strong class="mt-2 block text-3xl font-extrabold text-wm-text">{{ number_format((int) $supplierApprovedUnits, 0, ',', '.') }}</strong>
            <span class="text-xs text-wm-muted">{{ number_format((int) $supplierApprovalDecisions, 0, ',', '.') }} decisiones de aprobación</span>
        </article>
        <article class="rounded-xl border border-wm-border bg-wm-panel-soft p-4">
            <span class="text-xs font-semibold uppercase tracking-wide text-wm-muted">Propuestas aprobadas</span>
            <strong class="mt-2 block text-3xl font-extrabold text-wm-text">{{ number_format((int) $supplierApprovedProductProposals, 0, ',', '.') }}</strong>
            <span class="text-xs text-wm-muted">Productos agregados al catálogo</span>
        </article>
        <article class="rounded-xl border border-wm-border bg-wm-panel-soft p-4">
            <span class="text-xs font-semibold uppercase tracking-wide text-wm-muted">Faltantes cerrados</span>
            <strong class="mt-2 block text-3xl font-extrabold text-wm-text">{{ number_format((int) $supplierClosedMissingUnits, 0, ',', '.') }}</strong>
            <span class="text-xs text-wm-muted">{{ number_format((int) $supplierReturnedLines, 0, ',', '.') }} líneas devueltas en el periodo</span>
        </article>
    </div>

    <p class="muted report-explainer mt-4 text-wm-muted">Las aprobaciones, devoluciones y cierres se contabilizan por la fecha del evento administrativo. Las entregas enviadas se cuentan por su fecha de envío más reciente. Las cifras pendientes siguientes son una fotografía actual y no cambian al modificar el periodo.</p>

    <div class="mt-5">
        <div class="section-heading mb-3"><p class="eyebrow">Estado actual / Pendientes</p><h3 class="font-semibold text-wm-text">Trabajo por atender</h3></div>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-xl border border-wm-border p-4"><span class="text-xs text-wm-muted">Entregas pendientes</span><strong class="mt-1 block text-2xl text-wm-text">{{ number_format((int) $pendingSupplierDeliveryCount, 0, ',', '.') }}</strong></div>
            <div class="rounded-xl border border-wm-border p-4"><span class="text-xs text-wm-muted">Líneas por revisar</span><strong class="mt-1 block text-2xl text-wm-text">{{ number_format((int) $pendingSupplierLineCount, 0, ',', '.') }}</strong></div>
            <div class="rounded-xl border border-wm-border p-4"><span class="text-xs text-wm-muted">Productos por aprobar</span><strong class="mt-1 block text-2xl text-wm-text">{{ number_format((int) $pendingSupplierProposalCount, 0, ',', '.') }}</strong></div>
            <div class="rounded-xl border border-wm-border p-4"><span class="text-xs text-wm-muted">Unidades por aprobar</span><strong class="mt-1 block text-2xl text-wm-text">{{ number_format((int) $supplierUnitsAwaitingApproval, 0, ',', '.') }}</strong></div>
        </div>
        <p class="muted mt-3 text-sm text-wm-muted">{{ number_format((int) $returnedSupplierLineCount, 0, ',', '.') }} líneas adicionales esperan corrección del proveedor.</p>
    </div>
</section>

<section class="panel panel-table mb-5 rounded-2xl border border-wm-border bg-wm-panel p-5 shadow-lg shadow-black/10 sm:p-6">
    <div class="section-heading mb-4"><p class="eyebrow">Rendimiento / Proveedores</p><h2>Unidades aprobadas por proveedor</h2><p class="muted section-subtitle text-wm-muted">Los diez proveedores con más unidades aprobadas en el periodo, según el historial de decisiones.</p></div>
    <div class="table-scroll max-w-full overflow-x-auto rounded-xl border border-wm-border bg-wm-panel">
        <table>
            <thead><tr><th scope="col">Proveedor</th><th scope="col">Aprobaciones</th><th scope="col">Unidades aprobadas</th><th scope="col">Última aprobación</th></tr></thead>
            <tbody>
                @forelse ($supplierDeliveryPerformance as $supplier)
                    <tr>
                        <td><strong>{{ $supplier->name }}</strong></td>
                        <td>{{ number_format((int) $supplier->approval_decisions, 0, ',', '.') }}</td>
                        <td>{{ number_format((int) $supplier->approved_units, 0, ',', '.') }}</td>
                        <td>{{ \Illuminate\Support\Carbon::parse($supplier->last_approval_at)->format('d/m/Y H:i') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="empty">No hay aprobaciones de entregas durante este periodo.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

<section class="panel panel-table mb-5 rounded-2xl border border-wm-border bg-wm-panel p-5 shadow-lg shadow-black/10 sm:p-6">
    <div class="section-heading mb-4"><p class="eyebrow">Seguimiento / Cola de trabajo</p><h2>Entregas pendientes de atención</h2><p class="muted section-subtitle text-wm-muted">Estado actual de las entregas que todavía tienen líneas por revisar o correcciones abiertas, sin depender del periodo seleccionado.</p></div>
    <div class="table-scroll max-w-full overflow-x-auto rounded-xl border border-wm-border bg-wm-panel">
        <table>
            <thead><tr><th scope="col">Proveedor</th><th scope="col">Referencia</th><th scope="col">Enviada</th><th scope="col">Líneas pendientes</th><th scope="col">Devueltas</th><th scope="col">Estado</th><th scope="col">Acción</th></tr></thead>
            <tbody>
                @forelse ($pendingSupplierDeliveries as $delivery)
                    <tr>
                        <td><strong>{{ $delivery->supplier->name }}</strong></td>
                        <td>{{ $delivery->reference ?: 'Entrega #'.$delivery->id }}</td>
                        <td>{{ $delivery->submitted_at->format('d/m/Y') }}</td>
                        <td>{{ number_format((int) $delivery->pending_items_count, 0, ',', '.') }}</td>
                        <td>{{ number_format((int) $delivery->returned_items_count, 0, ',', '.') }}</td>
                        <td>{{ match($delivery->status) { 'partially_approved' => 'Aprobación parcial', 'returned' => 'Devuelta', default => 'Pendiente' } }}</td>
                        <td><a href="{{ route('supplier-deliveries.show', $delivery) }}">Revisar →</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="empty">No hay entregas pendientes de atención.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

@endif

<section class="panel panel-table rounded-2xl border border-wm-border bg-wm-panel shadow-lg shadow-black/10 p-5 sm:p-6">
    <div class="section-heading mb-5 flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
        <div>
            <p class="eyebrow">Cómo se distribuye</p>
            <h2>Inventario por categoría</h2>
            <p class="muted section-subtitle text-wm-muted">Productos, unidades disponibles, costo acumulado y valor potencial de venta.</p>
        </div>
    </div>
    <div class="table-scroll max-w-full overflow-x-auto rounded-xl border border-wm-border bg-wm-panel">
        <table>
            <thead>
                <tr><th scope="col">Categoría</th><th scope="col">Productos</th><th scope="col">Unidades</th><th scope="col">Valor al costo (COP)</th><th scope="col">Venta potencial (COP)</th><th scope="col">Precio venta promedio</th></tr>
            </thead>
            <tbody>
                @forelse ($categories as $category)
                    <tr>
                        <td><strong>{{ $category->category }}</strong></td>
                        <td>{{ $category->product_count }}</td>
                        <td>{{ number_format((int) $category->units, 0, ',', '.') }}</td>
                        <td>&#36;{{ number_format((float) $category->inventory_cost, 0, ',', '.') }}</td>
                        <td>&#36;{{ number_format((float) $category->potential_sales_value, 0, ',', '.') }}</td>
                        <td>&#36;{{ number_format((float) $category->average_price, 0, ',', '.') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="empty">Aún no existen productos.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

<section class="panel panel-table replenishment-panel rounded-2xl border border-wm-border bg-wm-panel shadow-lg shadow-black/10 p-5 sm:p-6">
    <div class="section-heading mb-5 flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
        <div>
            <p class="eyebrow">Preparar la próxima compra</p>
            <h2>Plan de reposición sugerido</h2>
            <p class="muted section-subtitle text-wm-muted">Productos que llegaron al stock mínimo o están por debajo de él.</p>
        </div>
    </div>

    <div class="replenishment-summary grid grid-cols-1 gap-3 sm:grid-cols-3">
        <div>
            <span>Productos en alerta</span>
            <strong>{{ number_format($replenishmentProductCount, 0, ',', '.') }}</strong>
        </div>
        <div>
            <span>Unidades para recuperar el mínimo</span>
            <strong>{{ number_format($replenishmentUnits, 0, ',', '.') }}</strong>
        </div>
        <div>
            <span>Costo estimado de reposición (COP)</span>
            <strong>&#36;{{ number_format($replenishmentCost, 0, ',', '.') }}</strong>
        </div>
    </div>

    <p class="muted report-explainer text-wm-muted">La cantidad sugerida solo cubre la diferencia necesaria para alcanzar el stock mínimo configurado. El costo se calcula con el precio de compra actual; no es una orden de compra ni incluye ventas futuras, empaques o cambios de precio.</p>

    <div class="table-scroll max-w-full overflow-x-auto rounded-xl border border-wm-border bg-wm-panel">
        <table>
            <thead>
                <tr>
                    <th scope="col">Producto</th>
                    <th scope="col">Categoría</th>
                    <th scope="col">Proveedor</th>
                    <th scope="col">Stock actual</th>
                    <th scope="col">Stock mínimo</th>
                    <th scope="col">Unidades sugeridas</th>
                    <th scope="col">Costo unitario (COP)</th>
                    <th scope="col">Costo estimado (COP)</th>
                    <th scope="col">Estado</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($replenishment as $product)
                    <tr>
                        <td><strong>{{ $product->name }}</strong><br><span class="muted text-wm-muted">{{ $product->sku ?: 'Sin SKU' }}</span></td>
                        <td>{{ $product->category }}</td>
                        <td>{{ $product->supplier?->name ?? 'Sin proveedor' }}</td>
                        <td>{{ number_format((int) $product->stock, 0, ',', '.') }}</td>
                        <td>{{ number_format((int) $product->minimum_stock, 0, ',', '.') }}</td>
                        <td>
                            @if ((int) $product->suggested_quantity > 0)
                                <strong>{{ number_format((int) $product->suggested_quantity, 0, ',', '.') }}</strong>
                            @else
                                <span class="muted text-wm-muted">0</span>
                            @endif
                        </td>
                        <td>&#36;{{ number_format((float) $product->buy_price, 0, ',', '.') }}</td>
                        <td>&#36;{{ number_format((float) $product->estimated_cost, 0, ',', '.') }}</td>
                        <td>
                            @if ((int) $product->suggested_quantity > 0)
                                <span class="badge badge-warning">Por debajo</span>
                            @else
                                <span class="badge badge-good">En el mínimo</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="empty">No hay productos en el mínimo ni por debajo. El inventario está por encima de los niveles configurados.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $replenishment->links() }}
</section>

<section class="panel panel-table rounded-2xl border border-wm-border bg-wm-panel shadow-lg shadow-black/10 p-5 sm:p-6">
    <div class="section-heading mb-5 flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
        <div>
            <p class="eyebrow">Ritmo de la tienda</p>
            <h2>Productos con menor salida</h2>
            <p class="muted section-subtitle text-wm-muted">Los 20 primeros, ordenados desde menos unidades de salida hasta más, según el periodo seleccionado.</p>
        </div>
    </div>
    <p class="muted report-explainer text-wm-muted">Los productos sin salidas aparecen primero. Esto es una señal para revisar, no una conclusión automática de que el producto no se vende: depende del tiempo analizado y del tipo de negocio. La cobertura se estima con el stock actual y el promedio diario de salidas del periodo; supone que ese ritmo se mantiene y no es una predicción garantizada.</p>
    <div class="table-scroll max-w-full overflow-x-auto rounded-xl border border-wm-border bg-wm-panel">
        <table>
            <thead>
                <tr><th scope="col">Producto</th><th scope="col">Categoría</th><th scope="col">Stock actual</th><th scope="col">Stock mínimo</th><th scope="col">Entradas</th><th scope="col">Salidas</th><th scope="col">Cobertura estimada</th><th scope="col">Actividad</th></tr>
            </thead>
            <tbody>
                @forelse ($rotation as $product)
                    <tr>
                        <td><strong>{{ $product->name }}</strong><br><span class="muted text-wm-muted">{{ $product->sku ?: 'Sin SKU' }}</span></td>
                        <td>{{ $product->category }}</td>
                        <td>{{ number_format((int) $product->stock, 0, ',', '.') }}</td>
                        <td>{{ number_format((int) $product->minimum_stock, 0, ',', '.') }}</td>
                        <td><span class="movement-type entry">＋ {{ number_format((int) $product->entries, 0, ',', '.') }}</span></td>
                        <td><span class="movement-type exit">− {{ number_format((int) $product->exits, 0, ',', '.') }}</span></td>
                        <td>
                            @if ((int) $product->exits > 0)
                                {{ number_format((float) $product->estimated_coverage_days, 1, ',', '.') }} días
                            @else
                                <span class="muted text-wm-muted">Sin salidas</span>
                            @endif
                        </td>
                        <td>
                            @if ((int) $product->exits === 0)
                                <span class="badge badge-warning">Sin salidas</span>
                            @else
                                <span class="badge badge-good">Con salidas</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="empty">Aún no existen productos para analizar.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
@endsection
