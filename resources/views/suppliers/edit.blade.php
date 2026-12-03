@extends('layouts.app')
@section('title', 'Editar proveedor | Inventario WM')
@section('content')
<section class="page-heading">
    <div>
        <p class="eyebrow">Administración / Catálogo</p>
        <h1>Editar proveedor</h1>
        <p class="muted">Mantén actualizada la información de contacto de tus proveedores.</p>
    </div>
    <a class="button button-outline" href="{{ route('suppliers.index') }}"><span aria-hidden="true">←</span> Volver a proveedores</a>
</section>

<section class="panel form-panel edit-panel">
    <div class="panel-heading">
        <div class="panel-heading-icon">✎</div>
        <div>
            <p class="eyebrow">Ficha del proveedor</p>
            <h2>{{ $supplier->name }}</h2>
        </div>
    </div>
    <form method="POST" action="{{ route('suppliers.update', $supplier) }}" class="form-grid edit-form">
        @csrf
        @method('PUT')
        <label>
            Nombre del proveedor
            <input name="name" value="{{ old('name', $supplier->name) }}" maxlength="150" required>
        </label>
        <label>
            Persona de contacto
            <input name="contact_name" value="{{ old('contact_name', $supplier->contact_name) }}" maxlength="120">
        </label>
        <label>
            Teléfono
            <input name="phone" value="{{ old('phone', $supplier->phone) }}" maxlength="40">
        </label>
        <label>
            Correo electrónico
            <input type="email" name="email" value="{{ old('email', $supplier->email) }}" maxlength="150">
        </label>
        <label>
            Dirección
            <input name="address" value="{{ old('address', $supplier->address) }}" maxlength="255">
        </label>
        <div class="stock-note">
            <span>Productos asociados</span>
            <strong>{{ $productsCount }} <small>productos</small></strong>
            <p>Los productos vinculados conservarán su relación con este proveedor al actualizar sus datos.</p>
        </div>
        <div class="form-actions">
            <button class="button button-dark" type="submit">Guardar cambios <span aria-hidden="true">↗</span></button>
            <a class="button quiet" href="{{ route('suppliers.index') }}">Cancelar</a>
        </div>
    </form>
</section>
@endsection
