@extends('layouts.app')
@section('title', 'Mis entregas | Portal de proveedor')
@section('content')
<section class="page-heading flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
    <div>
        <h1>Mis entregas</h1>
        <p class="muted text-wm-muted">Registra tus entregas y consulta el estado de revisión de cada producto.</p>
    </div>
    <a class="button button-orange wm-action" href="{{ route('supplier.deliveries.create') }}">Registrar una entrega</a>
</section>

<section class="panel delivery-summary">
    <div>Proveedor <strong>{{ $supplier->name }}</strong></div>
    <div>Entregas registradas <strong>{{ $deliveries->total() }}</strong></div>
    <p>Las existencias aumentan cuando el administrador aprueba cada producto.</p>
</section>

<section class="panel panel-table rounded-2xl border border-wm-border bg-wm-panel p-5 shadow-lg shadow-black/10 sm:p-6">
    <div class="section-heading mb-5"><h2>Historial de entregas</h2></div>
    <div class="table-scroll max-w-full overflow-x-auto rounded-xl border border-wm-border bg-wm-panel">
        <table>
            <thead><tr><th>Fecha de envío</th><th>Referencia</th><th>Líneas</th><th>Estado</th><th>Acción</th></tr></thead>
            <tbody>
                @forelse ($deliveries as $delivery)
                    <tr>
                        <td>{{ $delivery->submitted_at->format('d/m/Y H:i') }}</td>
                        <td><strong>{{ $delivery->reference ?: 'Entrega #'.$delivery->id }}</strong></td>
                        <td>{{ $delivery->items_count }}</td>
                        <td><span class="badge {{ in_array($delivery->status, ['approved', 'closed']) ? 'badge-good' : 'badge-warning' }}">{{ match($delivery->status) { 'pending' => 'Pendiente de revisión', 'partially_approved' => 'Aprobación parcial', 'approved' => 'Aprobada', 'returned' => 'Devuelta', 'closed' => 'Cerrada', default => $delivery->status } }}</span></td>
                        <td><x-wm.button :href="route('supplier.deliveries.show', $delivery)" variant="outline" size="sm">Ver detalle</x-wm.button></td>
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
