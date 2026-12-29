@extends('layouts.app')
@section('title', 'Proveedores | Inventario WM')
@section('content')
<section class="page-heading flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
    <div><p class="eyebrow">Administración / Catálogo</p><h1>Proveedores</h1><p class="muted text-wm-muted">Organiza los datos de contacto de las personas y empresas que te abastecen.</p></div>
    <x-wm.button href="{{ route('dashboard') }}" variant="outline">Volver al inventario</x-wm.button>
</section>

<div class="columns operation-grid grid grid-cols-1 gap-5 xl:grid-cols-2">
    <x-wm.panel class="panel-form">
        <div class="panel-heading mb-5 flex items-center gap-3"><h2>Registrar proveedor</h2></div>
        <form method="POST" action="{{ route('suppliers.store') }}" class="form-stack grid gap-4">
            @csrf
            <x-wm.field label="Nombre del proveedor" for="supplier-name" :required="true" :error="$errors->first('name')">
                <input class="wm-control" id="supplier-name" name="name" value="{{ old('name') }}" maxlength="150" required @if ($errors->has('name')) aria-invalid="true" aria-describedby="supplier-name-error" @endif>
            </x-wm.field>
            <x-wm.field label="Persona de contacto" for="supplier-contact" :error="$errors->first('contact_name')">
                <input class="wm-control" id="supplier-contact" name="contact_name" value="{{ old('contact_name') }}" maxlength="120" @if ($errors->has('contact_name')) aria-invalid="true" aria-describedby="supplier-contact-error" @endif>
            </x-wm.field>
            <x-wm.field label="Teléfono" for="supplier-phone" :error="$errors->first('phone')">
                <input class="wm-control" id="supplier-phone" name="phone" value="{{ old('phone') }}" maxlength="40" @if ($errors->has('phone')) aria-invalid="true" aria-describedby="supplier-phone-error" @endif>
            </x-wm.field>
            <x-wm.field label="Correo electrónico" for="supplier-email" :error="$errors->first('email')">
                <input class="wm-control" id="supplier-email" type="email" name="email" value="{{ old('email') }}" maxlength="150" @if ($errors->has('email')) aria-invalid="true" aria-describedby="supplier-email-error" @endif>
            </x-wm.field>
            <x-wm.field label="Dirección" for="supplier-address" :error="$errors->first('address')">
                <input class="wm-control" id="supplier-address" name="address" value="{{ old('address') }}" maxlength="255" @if ($errors->has('address')) aria-invalid="true" aria-describedby="supplier-address-error" @endif>
            </x-wm.field>
            <x-wm.button type="submit" variant="dark">Guardar proveedor</x-wm.button>
        </form>
    </x-wm.panel>

    <x-wm.panel class="panel-table">
        <div class="section-heading mb-5 flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end"><div><h2>Proveedores registrados</h2><p class="muted section-subtitle text-wm-muted">{{ $suppliers->count() }} proveedores</p></div></div>
        <div class="table-scroll max-w-full overflow-x-auto rounded-xl border border-wm-border bg-wm-panel"><table>
            <thead><tr><th>Proveedor</th><th>Contacto</th><th>Teléfono / correo</th><th>Productos</th><th>Portal</th><th>Acción</th></tr></thead>
            <tbody>
                @forelse ($suppliers as $supplier)
                    <tr>
                        <td><strong>{{ $supplier->name }}</strong><small class="muted text-wm-muted">{{ $supplier->address }}</small></td>
                        <td>{{ $supplier->contact_name ?: '—' }}</td>
                        <td>{{ $supplier->phone ?: '—' }}<small class="muted text-wm-muted">{{ $supplier->email }}</small></td>
                        <td>{{ $supplier->products_count }}</td>
                        <td>
                            @if ($supplier->portalUser)
                                <span class="badge {{ $supplier->portalUser->is_active ? 'badge-good' : 'badge-warning' }}">{{ $supplier->portalUser->is_active ? 'Activo' : 'Inactivo' }}</span>
                                <small class="muted text-wm-muted">{{ $supplier->portalUser->username }}</small>
                            @else
                                <span class="muted text-wm-muted">Sin acceso</span>
                            @endif
                        </td>
                        <td class="actions flex flex-wrap items-center gap-3">
                            <x-wm.button :href="route('suppliers.edit', $supplier)" variant="outline" size="sm">Editar</x-wm.button>
                            <form method="POST" action="{{ route('suppliers.destroy', $supplier) }}" data-confirm="Se eliminará el registro de proveedor «{{ $supplier->name }}». Esta acción no se puede deshacer." data-action="Eliminar">
                                @csrf
                                @method('DELETE')
                                <x-wm.button type="submit" variant="danger" size="sm">Eliminar</x-wm.button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="empty">No hay proveedores registrados.</td></tr>
                @endforelse
            </tbody>
        </table></div>
    </x-wm.panel>
</div>
@endsection
