@extends('layouts.app')
@section('title', 'Mis entregas | Portal de proveedor')
@section('content')
<section class="page-heading flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
    <div>
        <p class="eyebrow">Portal externo / Proveedor</p>
        <h1>Mis entregas</h1>
        <p class="muted text-wm-muted">Registra tus entregas y consulta el estado de revisión de cada producto.</p>
    </div>
    <a class="button button-orange wm-action" href="{{ route('supplier.deliveries.create') }}">Registrar una entrega <span aria-hidden="true">↗</span></a>
</section>

<section class="stats mb-6 grid grid-cols-1 gap-3 sm:grid-cols-3">
    <article class="stat rounded-xl border border-wm-border bg-wm-panel p-4">
        <span class="stat-label">Proveedor</span>
        <div class="stat-content mt-2"><strong class="text-xl">{{ $supplier->name }}</strong></div>
        <div class="stat-foot">Cuenta vinculada</div>
    </article>
    <article class="stat rounded-xl border border-wm-border bg-wm-panel p-4">
        <span class="stat-label">Entregas registradas</span>
        <div class="stat-content mt-2"><strong class="text-3xl">{{ $deliveries->total() }}</strong></div>
        <div class="stat-foot">Historial de envíos</div>
    </article>
    <article class="stat rounded-xl border border-wm-border bg-wm-panel p-4">
        <span class="stat-label">Importante</span>
        <div class="stat-content mt-2"><strong class="text-base">Stock protegido</strong></div>
        <div class="stat-foot">Solo aumenta después de aprobación</div>
    </article>
</section>

<section class="panel panel-table rounded-2xl border border-wm-border bg-wm-panel p-5 shadow-lg shadow-black/10 sm:p-6">
    <div class="section-heading mb-5"><p class="eyebrow">Trazabilidad</p><h2>Historial de entregas</h2></div>
    <div class="table-scroll max-w-full overflow-x-auto rounded-xl border border-wm-border bg-wm-panel">
        <table>
            <thead><tr><th>Fecha de envío</th><th>Referencia</th><th>Líneas</th><th>Estado</th><th>Acción</th></tr></thead>
            <tbody>
                @forelse ($deliveries as $delivery)
                    <tr>
                        <td>{{ $delivery->submitted_at->format('d/m/Y H:i') }}</td>
                        <td><strong>{{ $delivery->reference ?: 'Entrega #'.$delivery->id }}</strong></td>
                        <td>{{ $delivery->items_count }}</td>
                        <td><span class="badge {{ in_array($delivery->status, ['approved', 'closed']) ? 'badge-good' : ($delivery->status === 'returned' ? 'badge-warning' : '') }}"><i></i>{{ match($delivery->status) { 'pending' => 'Pendiente de revisión', 'partially_approved' => 'Aprobación parcial', 'approved' => 'Aprobada', 'returned' => 'Devuelta', 'closed' => 'Cerrada', default => $delivery->status } }}</span></td>
                        <td><a href="{{ route('supplier.deliveries.show', $delivery) }}">Ver detalle →</a></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="empty">Todavía no has registrado entregas. Usa “Registrar una entrega” para comenzar.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $deliveries->links() }}
</section>
@endsection
