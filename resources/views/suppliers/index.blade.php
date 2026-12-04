@extends('layouts.app')
@section('title', 'Proveedores | Inventario WM')
@section('content')
<section class="page-heading flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
    <div><p class="eyebrow">Administración / Catálogo</p><h1>Proveedores</h1><p class="muted text-wm-muted">Centraliza los datos de contacto de quienes abastecen tu tienda.</p></div>
    <a class="button button-outline wm-action" href="{{ route('dashboard') }}">Volver al inventario</a>
</section>

<div class="columns operation-grid grid grid-cols-1 gap-5 xl:grid-cols-2">
    <section class="panel panel-form rounded-2xl border border-wm-border bg-wm-panel shadow-lg shadow-black/10 p-5 sm:p-6">
        <div class="panel-heading mb-5 flex items-center gap-3"><div class="panel-heading-icon">＋</div><div><p class="eyebrow">Nuevo registro</p><h2>Registrar proveedor</h2></div></div>
        <form method="POST" action="{{ route('suppliers.store') }}" class="form-stack grid gap-4">
            @csrf
            <label>Nombre del proveedor<input class="wm-control" name="name" value="{{ old('name') }}" maxlength="150" required></label>
            <label>Persona de contacto<input class="wm-control" name="contact_name" value="{{ old('contact_name') }}" maxlength="120"></label>
            <label>Teléfono<input class="wm-control" name="phone" value="{{ old('phone') }}" maxlength="40"></label>
            <label>Correo electrónico<input class="wm-control" type="email" name="email" value="{{ old('email') }}" maxlength="150"></label>
            <label>Dirección<input class="wm-control" name="address" value="{{ old('address') }}" maxlength="255"></label>
            <button class="button button-dark wm-action" type="submit">Guardar proveedor</button>
        </form>
    </section>

    <section class="panel panel-table rounded-2xl border border-wm-border bg-wm-panel shadow-lg shadow-black/10 p-5 sm:p-6">
        <div class="section-heading mb-5 flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end"><div><p class="eyebrow">Directorio</p><h2>Proveedores registrados</h2><p class="muted section-subtitle text-wm-muted">{{ $suppliers->count() }} proveedores</p></div></div>
        <div class="table-scroll max-w-full overflow-x-auto rounded-xl border border-wm-border bg-wm-panel"><table>
            <thead><tr><th>Proveedor</th><th>Contacto</th><th>Teléfono / correo</th><th>Productos</th><th>Acción</th></tr></thead>
            <tbody>
                @forelse ($suppliers as $supplier)
                    <tr>
                        <td><strong>{{ $supplier->name }}</strong><small class="muted text-wm-muted">{{ $supplier->address }}</small></td>
                        <td>{{ $supplier->contact_name ?: '—' }}</td>
                        <td>{{ $supplier->phone ?: '—' }}<small class="muted text-wm-muted">{{ $supplier->email }}</small></td>
                        <td>{{ $supplier->products_count }}</td>
                        <td class="actions flex flex-wrap items-center gap-3"><a href="{{ route('suppliers.edit', $supplier) }}">Editar</a><form method="POST" action="{{ route('suppliers.destroy', $supplier) }}" onsubmit="return confirm('¿Eliminar este proveedor?')">@csrf @method('DELETE')<button class="text-danger" type="submit">Eliminar</button></form></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="empty">No hay proveedores registrados.</td></tr>
                @endforelse
            </tbody>
        </table></div>
    </section>
</div>
@endsection
