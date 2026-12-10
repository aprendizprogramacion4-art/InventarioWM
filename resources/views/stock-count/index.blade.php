@extends('layouts.app')
@section('title', 'Verificación de existencias | Inventario WM')
@section('content')
<section class="page-heading flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
    <div>
        <p class="eyebrow">Control de existencias / 04</p>
        <h1>Verificar existencias</h1>
        <p class="muted text-wm-muted">Registra las unidades encontradas y solicita la revisión del ajuste antes de modificar las existencias.</p>
    </div>
    <a class="button button-outline wm-action" href="{{ route('movements.index') }}"><span aria-hidden="true">↕</span> Ver movimientos</a>
</section>

<section class="panel stock-count-panel rounded-2xl border border-wm-border bg-wm-panel shadow-lg shadow-black/10">
    <div class="panel-heading mb-5 flex items-center gap-3">
        <div class="panel-heading-icon icon-orange">▣</div>
        <div>
            <p class="eyebrow">Registrar verificación</p>
            <h2>Registrar nueva verificación</h2>
        </div>
    </div>
    <p class="panel-description">Selecciona el producto, cuenta las unidades físicas y registra el resultado. El sistema calculará la diferencia y la dejará pendiente de aprobación.</p>

    @if ($errors->any())
        <div class="mb-4 rounded-xl border border-wm-border bg-wm-panel-soft p-3 text-sm" role="alert">
            {{ $errors->first() }}
        </div>
    @endif

    <form method="POST" action="{{ route('stock-count.store') }}" class="form-grid stock-count-form grid grid-cols-1 gap-4 sm:grid-cols-2">
        @csrf
        <x-wm.field class="field-wide" label="Producto" for="stock-count-product-search" :required="true" hint="Escribe al menos 2 caracteres y selecciona una sugerencia." :error="$errors->first('product_id')">
            <input class="wm-control"
                id="stock-count-product-search"
                name="product_search"
                type="search"
                list="stock-count-product-options"
                data-product-autocomplete
                data-endpoint="{{ route('products.lookup') }}"
                data-target="#stock-count-product-id"
                data-list="#stock-count-product-options"
                data-hint="#stock-count-product-search-hint"
                data-require-selection="true"
                value="{{ $selectedProduct ? $selectedProduct->name.' · '.($selectedProduct->sku ?: 'Sin SKU').' ('.$selectedProduct->stock.' disponibles)' : old('product_search') }}"
                placeholder="Busca por nombre o SKU…"
                autocomplete="off"
                required
                @if ($errors->has('product_id')) aria-invalid="true" aria-describedby="stock-count-product-search-hint stock-count-product-search-error" @else aria-describedby="stock-count-product-search-hint" @endif
            >
            <input type="hidden" id="stock-count-product-id" name="product_id" value="{{ $selectedProduct?->id ?? old('product_id') }}">
            <datalist id="stock-count-product-options"></datalist>
        </x-wm.field>

        @if ($selectedProduct)
            <div class="stock-count-current field-wide rounded-xl border border-wm-border bg-wm-panel-soft p-4">
                <span>Existencias registradas en el sistema</span>
                <strong>{{ number_format($selectedProduct->stock, 0, ',', '.') }} unidades</strong>
                <small>Este saldo es una referencia. El stock no cambiará hasta que un administrador apruebe el conteo.</small>
            </div>
        @endif

        <x-wm.field label="Unidades que encontraste" for="stock-count-quantity" :required="true" hint="Cuenta las unidades que tienes físicamente disponibles." :error="$errors->first('stock_counted')">
            <input class="wm-control" id="stock-count-quantity" type="number" name="stock_counted" value="{{ old('stock_counted') }}" min="0" max="1000000" step="1" required placeholder="Ej. 18" @if ($errors->has('stock_counted')) aria-invalid="true" aria-describedby="stock-count-quantity-hint stock-count-quantity-error" @else aria-describedby="stock-count-quantity-hint" @endif>
        </x-wm.field>

        <x-wm.field label="Comentario adicional (opcional)" for="stock-count-notes" hint="Anota cualquier diferencia o detalle que ayude a revisar el conteo." :error="$errors->first('notes')">
            <input class="wm-control" id="stock-count-notes" name="notes" value="{{ old('notes') }}" maxlength="450" placeholder="Ej. Conteo realizado en estantería" @if ($errors->has('notes')) aria-invalid="true" aria-describedby="stock-count-notes-hint stock-count-notes-error" @else aria-describedby="stock-count-notes-hint" @endif>
        </x-wm.field>

        <button class="button button-orange wm-action" type="submit">Enviar verificación para revisión <span aria-hidden="true">↗</span></button>
    </form>

    <div class="stock-count-guidance mt-5 rounded-xl border border-wm-border bg-wm-panel-soft p-4">
        <p><strong>¿Qué sucede al guardar?</strong></p>
        <ul>
            <li>El conteo queda pendiente de aprobación y las existencias actuales no se modifican.</li>
            <li>Un administrador revisa la diferencia y puede aprobar el ajuste o rechazarlo indicando el motivo.</li>
            <li>Solo al aprobarse se actualiza el stock y se registra el movimiento de entrada o salida.</li>
            <li>Si el conteo coincide con el saldo registrado, la aprobación no genera un movimiento.</li>
        </ul>
        <p class="muted text-wm-muted">El historial conserva quién contó, quién revisó, las cantidades comparadas y la decisión tomada.</p>
    </div>
</section>

<section class="panel panel-table rounded-2xl border border-wm-border bg-wm-panel shadow-lg shadow-black/10 p-5 sm:p-6">
    <div class="section-heading mb-5 flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
        <div>
            <p class="eyebrow">Trazabilidad de verificaciones</p>
            <h2>Conteos registrados</h2>
            <p class="muted section-subtitle text-wm-muted">{{ $counts->total() }} conteos encontrados</p>
        </div>
        @if ($canReviewCounts)
            <a class="button button-orange wm-action" href="{{ route('stock-count.export', $filters) }}">
                <span aria-hidden="true">↓</span> Exportar historial CSV
            </a>
        @endif
    </div>

    <form method="GET" action="{{ route('stock-count.index') }}" class="stock-count-filters grid grid-cols-1 items-end gap-4 md:grid-cols-2 xl:grid-cols-5">
        <label for="stock-count-search">Producto o responsable
            <input class="wm-control" id="stock-count-search" type="search" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="100" placeholder="Nombre, SKU o usuario…">
        </label>
        <label for="stock-count-status">Estado
            <select class="wm-control" id="stock-count-status" name="status">
                <option value="">Todos</option>
                <option value="pending" @selected(($filters['status'] ?? '') === 'pending')>Pendiente</option>
                <option value="approved" @selected(($filters['status'] ?? '') === 'approved')>Aprobado</option>
                <option value="rejected" @selected(($filters['status'] ?? '') === 'rejected')>Rechazado</option>
                <option value="applied" @selected(($filters['status'] ?? '') === 'applied')>Histórico aplicado</option>
            </select>
        </label>
        <label for="stock-count-from">Desde
            <input class="wm-control" id="stock-count-from" type="date" name="from" value="{{ $filters['from'] ?? '' }}">
        </label>
        <label for="stock-count-to">Hasta
            <input class="wm-control" id="stock-count-to" type="date" name="to" value="{{ $filters['to'] ?? '' }}">
        </label>
        <div class="filter-actions flex min-w-0 flex-wrap items-center gap-2 pt-2">
            <button class="button button-dark wm-action" type="submit">Filtrar</button>
            <a class="button quiet wm-action" href="{{ route('stock-count.index') }}">Limpiar</a>
        </div>
    </form>

    <div class="table-scroll max-w-full overflow-x-auto rounded-xl border border-wm-border bg-wm-panel">
        <table>
            <thead>
                <tr>
                    <th scope="col">Fecha y hora</th>
                    <th scope="col">Producto</th>
                    <th scope="col">Stock al contar</th>
                    <th scope="col">Conteo físico</th>
                    <th scope="col">Diferencia</th>
                    <th scope="col">Responsable</th>
                    <th scope="col">Estado y revisión</th>
                    <th scope="col">Observación</th>
                    @if ($canReviewCounts)
                        <th scope="col">Acciones</th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @forelse ($counts as $count)
                    <tr>
                        <td>{{ $count->created_at->format('d/m/Y H:i') }}</td>
                        <td><strong>{{ $count->product_name }}</strong><br><span class="muted text-wm-muted">{{ $count->sku }}</span></td>
                        <td>{{ number_format($count->stock_before, 0, ',', '.') }}</td>
                        <td><strong>{{ number_format($count->stock_counted, 0, ',', '.') }}</strong></td>
                        <td>
                            @if ($count->difference > 0)
                                <span class="movement-type entry">+{{ number_format($count->difference, 0, ',', '.') }} unidades</span>
                            @elseif ($count->difference < 0)
                                <span class="movement-type exit">−{{ number_format(abs($count->difference), 0, ',', '.') }} unidades</span>
                            @else
                                <span class="badge badge-good">Coincide</span>
                            @endif
                        </td>
                        <td>{{ $count->counted_by }}</td>
                        <td>
                            @if ($count->status === 'pending')
                                <span class="badge badge-warning">Pendiente de aprobación</span>
                            @elseif ($count->status === 'approved')
                                <span class="badge badge-good">Aprobado</span>
                                <small class="block text-wm-muted">Por {{ $count->reviewed_by }} · {{ $count->reviewed_at?->format('d/m/Y H:i') }}</small>
                            @elseif ($count->status === 'rejected')
                                <span class="badge">Rechazado</span>
                                <small class="block text-wm-muted">Por {{ $count->reviewed_by }} · {{ $count->reviewed_at?->format('d/m/Y H:i') }}</small>
                                <small class="block text-wm-muted">{{ $count->review_notes }}</small>
                            @else
                                <span class="badge">Histórico aplicado</span>
                                <small class="block text-wm-muted">Registro anterior al flujo de aprobación</small>
                            @endif
                            @if ($count->status === 'approved' && $count->review_notes)
                                <small class="block text-wm-muted">{{ $count->review_notes }}</small>
                            @endif
                        </td>
                        <td>{{ $count->notes ?: '—' }}</td>
                        @if ($canReviewCounts)
                            <td>
                                @if ($count->status === 'pending')
                                    <details class="min-w-52">
                                        <summary class="cursor-pointer font-semibold">Revisar conteo</summary>
                                        <div class="mt-2 grid gap-3 rounded-lg border border-wm-border bg-wm-panel-soft p-3">
                                            <form method="POST" action="{{ route('stock-count.approve', $count) }}" class="grid gap-2">
                                                @csrf
                                                <label class="text-xs" for="approve-notes-{{ $count->id }}">Observación de aprobación (opcional)</label>
                                                <input class="wm-control" id="approve-notes-{{ $count->id }}" name="review_notes" maxlength="450" placeholder="Detalle de la revisión">
                                                <button class="button button-orange wm-action" type="submit">Aprobar ajuste</button>
                                            </form>
                                            <form method="POST" action="{{ route('stock-count.reject', $count) }}" class="grid gap-2">
                                                @csrf
                                                <label class="text-xs" for="reject-notes-{{ $count->id }}">Motivo del rechazo</label>
                                                <input class="wm-control" id="reject-notes-{{ $count->id }}" name="review_notes" maxlength="450" minlength="5" required placeholder="Explica por qué se rechaza">
                                                <button class="button button-outline wm-action" type="submit">Rechazar conteo</button>
                                            </form>
                                        </div>
                                    </details>
                                @elseif ($count->reviewed_by)
                                    <span class="muted text-wm-muted">Revisado</span>
                                @else
                                    <span class="muted text-wm-muted">—</span>
                                @endif
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ $canReviewCounts ? 9 : 8 }}" class="empty">
                            <span class="empty-mark">▣</span>
                            <strong>No hay conteos registrados.</strong>
                            <span>Cuando verifiques las existencias de un producto, el resultado aparecerá aquí.</span>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $counts->links() }}
</section>
@endsection
