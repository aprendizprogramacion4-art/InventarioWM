@extends('layouts.app')
@section('title', 'Editar proveedor | Inventario WM')
@section('content')
<section class="page-heading flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
    <div>
        <p class="eyebrow">Administración / Catálogo</p>
        <h1>Editar proveedor</h1>
        <p class="muted text-wm-muted">Mantén actualizada la información de contacto de tus proveedores.</p>
    </div>
    <a class="button button-outline wm-action" href="{{ route('suppliers.index') }}"><span aria-hidden="true">←</span> Volver a proveedores</a>
</section>

<section class="panel form-panel edit-panel rounded-2xl border border-wm-border bg-wm-panel shadow-lg shadow-black/10 max-w-4xl p-5 sm:p-7">
    <div class="panel-heading mb-5 flex items-center gap-3">
        <div class="panel-heading-icon">✎</div>
        <div>
            <p class="eyebrow">Ficha del proveedor</p>
            <h2>{{ $supplier->name }}</h2>
        </div>
    </div>
    <form method="POST" action="{{ route('suppliers.update', $supplier) }}" class="form-grid edit-form grid grid-cols-1 gap-4 sm:grid-cols-2">
        @csrf
        @method('PUT')
        <label>
            Nombre del proveedor
            <input class="wm-control" name="name" value="{{ old('name', $supplier->name) }}" maxlength="150" required>
        </label>
        <label>
            Persona de contacto
            <input class="wm-control" name="contact_name" value="{{ old('contact_name', $supplier->contact_name) }}" maxlength="120">
        </label>
        <label>
            Teléfono
            <input class="wm-control" name="phone" value="{{ old('phone', $supplier->phone) }}" maxlength="40">
        </label>
        <label>
            Correo electrónico
            <input class="wm-control" type="email" name="email" value="{{ old('email', $supplier->email) }}" maxlength="150">
        </label>
        <label>
            Dirección
            <input class="wm-control" name="address" value="{{ old('address', $supplier->address) }}" maxlength="255">
        </label>
        <div class="stock-note rounded-xl border border-wm-border bg-wm-panel-soft p-4">
            <span>Productos asociados</span>
            <strong>{{ $productsCount }} <small>productos</small></strong>
            <p>Los productos vinculados conservarán su relación con este proveedor al actualizar sus datos.</p>
        </div>
        <div class="form-actions flex flex-wrap items-center gap-3 pt-2">
            <button class="button button-dark wm-action" type="submit">Guardar cambios <span aria-hidden="true">↗</span></button>
            <a class="button quiet wm-action" href="{{ route('suppliers.index') }}">Cancelar</a>
        </div>
    </form>
</section>
@endsection
