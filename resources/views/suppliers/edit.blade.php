@extends('layouts.app')
@section('title', 'Editar proveedor | Inventario WM')
@section('content')
@php
    $portalErrors = $errors->getBag('portal');
    $portalName = $portalUser?->name ?? ($supplier->contact_name ?: $supplier->name);
    $portalUsername = $portalUser?->username;
    if ($portalErrors->any()) {
        $portalName = is_string(old('name')) ? old('name') : '';
        $portalUsername = is_string(old('username')) ? old('username') : '';
    }
@endphp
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
        <x-wm.field label="Nombre del proveedor" for="edit-supplier-name" :required="true" :error="$errors->first('name')">
            <input class="wm-control" id="edit-supplier-name" name="name" value="{{ $portalErrors->any() ? $supplier->name : old('name', $supplier->name) }}" maxlength="150" required @if ($errors->has('name')) aria-invalid="true" aria-describedby="edit-supplier-name-error" @endif>
        </x-wm.field>
        <x-wm.field label="Persona de contacto" for="edit-supplier-contact" :error="$errors->first('contact_name')">
            <input class="wm-control" id="edit-supplier-contact" name="contact_name" value="{{ old('contact_name', $supplier->contact_name) }}" maxlength="120" @if ($errors->has('contact_name')) aria-invalid="true" aria-describedby="edit-supplier-contact-error" @endif>
        </x-wm.field>
        <x-wm.field label="Teléfono" for="edit-supplier-phone" :error="$errors->first('phone')">
            <input class="wm-control" id="edit-supplier-phone" name="phone" value="{{ old('phone', $supplier->phone) }}" maxlength="40" @if ($errors->has('phone')) aria-invalid="true" aria-describedby="edit-supplier-phone-error" @endif>
        </x-wm.field>
        <x-wm.field label="Correo electrónico" for="edit-supplier-email" :error="$errors->first('email')">
            <input class="wm-control" id="edit-supplier-email" type="email" name="email" value="{{ old('email', $supplier->email) }}" maxlength="150" @if ($errors->has('email')) aria-invalid="true" aria-describedby="edit-supplier-email-error" @endif>
        </x-wm.field>
        <x-wm.field label="Dirección" for="edit-supplier-address" :error="$errors->first('address')">
            <input class="wm-control" id="edit-supplier-address" name="address" value="{{ old('address', $supplier->address) }}" maxlength="255" @if ($errors->has('address')) aria-invalid="true" aria-describedby="edit-supplier-address-error" @endif>
        </x-wm.field>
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

<section class="panel form-panel mt-5 max-w-4xl rounded-2xl border border-wm-border bg-wm-panel p-5 sm:p-7" aria-labelledby="portal-title">
    <div class="section-heading mb-4 flex flex-wrap items-center justify-between gap-3">
        <h2 id="portal-title">Acceso al portal</h2>
        @if ($portalUser)
            <span class="badge {{ $portalUser->is_active ? 'badge-good' : 'badge-warning' }}">{{ $portalUser->is_active ? 'Activo' : 'Inactivo' }}</span>
        @endif
    </div>
    <p class="panel-description">
        @if ($portalUser)
            Al cambiar las credenciales se cerrarán las sesiones anteriores.
            @unless ($portalUser->is_active)
                El acceso seguirá inactivo hasta que lo actives.
            @endunless
        @else
            Crea una cuenta para que el proveedor registre y consulte sus entregas.
        @endif
    </p>
    <form method="POST" action="{{ route('suppliers.portal-access', $supplier) }}" class="form-grid edit-form grid grid-cols-1 gap-4 sm:grid-cols-2">
        @csrf
        <x-wm.field label="Nombre de la persona" for="portal-name" :required="true" :error="$portalErrors->first('name')">
            <input class="wm-control" id="portal-name" name="name" value="{{ $portalName }}" maxlength="120" required @if ($portalErrors->has('name')) aria-invalid="true" aria-describedby="portal-name-error" @endif>
        </x-wm.field>
        <x-wm.field label="Usuario del portal" for="portal-username" :required="true" :error="$portalErrors->first('username')">
            <input class="wm-control" id="portal-username" name="username" value="{{ $portalUsername }}" maxlength="100" autocomplete="off" autocapitalize="none" required @if ($portalErrors->has('username')) aria-invalid="true" aria-describedby="portal-username-error" @endif>
        </x-wm.field>
        <x-wm.field label="Nueva contraseña" for="portal-password" :required="true" hint="Usa al menos 8 caracteres." :error="$portalErrors->first('password')">
            <input class="wm-control" id="portal-password" type="password" name="password" minlength="8" maxlength="255" autocomplete="new-password" required @if ($portalErrors->has('password')) aria-invalid="true" aria-describedby="portal-password-hint portal-password-error" @else aria-describedby="portal-password-hint" @endif>
        </x-wm.field>
        <x-wm.field label="Confirmar contraseña" for="portal-confirmation" :required="true">
            <input class="wm-control" id="portal-confirmation" type="password" name="password_confirmation" minlength="8" maxlength="255" autocomplete="new-password" required>
        </x-wm.field>
        <div class="form-actions flex flex-wrap gap-3">
            <x-wm.button type="submit">{{ $portalUser ? 'Actualizar credenciales' : 'Crear acceso al portal' }}</x-wm.button>
        </div>
    </form>
    @if ($portalUser)
        <form method="POST" action="{{ route('suppliers.portal-access.status', $supplier) }}" class="mt-5 border-t border-wm-border pt-4">
            @csrf
            @method('PATCH')
            <p class="mb-3 text-sm text-wm-muted">Desactivar el acceso impide iniciar sesión e invalida las sesiones abiertas.</p>
            <button class="button {{ $portalUser->is_active ? 'button-outline' : 'button-dark' }} wm-action" type="submit">{{ $portalUser->is_active ? 'Desactivar acceso del proveedor' : 'Activar acceso del proveedor' }}</button>
        </form>
    @endif
</section>
@endsection
