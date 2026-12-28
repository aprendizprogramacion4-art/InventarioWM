@extends('layouts.app')
@section('title', 'Editar empleado | Inventario WM')
@section('content')
<section class="page-heading flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
    <div>
        <p class="eyebrow">Administración / Usuarios</p>
        <h1>Editar empleado</h1>
        <p class="muted text-wm-muted">Actualiza los datos de acceso de {{ $user->name }}.</p>
    </div>
    <a class="button button-outline wm-action" href="{{ route('users.index') }}">Volver a usuarios</a>
</section>

<div class="employee-editor">
    <section class="panel panel-form rounded-2xl border border-wm-border bg-wm-panel shadow-lg shadow-black/10 p-5 sm:p-6">
        <div class="panel-heading mb-5 flex items-center gap-3"><h2>Datos del empleado</h2></div>
        <p class="panel-description">Los permisos del empleado se mantienen. Este formulario no permite cambiar su rol ni activar o desactivar la cuenta.</p>

        <form method="POST" action="{{ route('users.update', $user) }}" class="form-stack grid gap-4">
            @csrf
            @method('PUT')
            <input type="hidden" name="record_version" value="{{ is_scalar(old('record_version', $user->auth_version)) ? old('record_version', $user->auth_version) : '' }}">

            <x-wm.field label="Nombre completo" for="edit-user-name" :required="true" :error="$errors->first('name')">
                <input class="wm-control" id="edit-user-name" name="name" value="{{ is_scalar(old('name', $user->name)) ? old('name', $user->name) : '' }}" maxlength="120" autocomplete="name" required @if ($errors->has('name')) aria-invalid="true" aria-describedby="edit-user-name-error" @endif>
            </x-wm.field>

            <x-wm.field label="Nombre de usuario" for="edit-user-username" :required="true" :error="$errors->first('username')">
                <input class="wm-control" id="edit-user-username" name="username" value="{{ is_scalar(old('username', $user->username)) ? old('username', $user->username) : '' }}" maxlength="100" autocomplete="off" required @if ($errors->has('username')) aria-invalid="true" aria-describedby="edit-user-username-error" @endif>
            </x-wm.field>

            <div class="section-heading mb-5 flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
                <div><p class="eyebrow">Seguridad</p><h2>Restablecer contraseña</h2></div>
            </div>
            <p class="muted text-wm-muted">Usa al menos 8 caracteres para asignar una contraseña nueva.</p>

            <x-wm.field label="Nueva contraseña (opcional)" for="edit-user-password" hint="Déjalo vacío para conservar la contraseña actual." :error="$errors->first('password')">
                <input class="wm-control" id="edit-user-password" type="password" name="password" minlength="8" maxlength="255" autocomplete="new-password" @if ($errors->has('password')) aria-invalid="true" aria-describedby="edit-user-password-error" @endif>
            </x-wm.field>

            <x-wm.field label="Confirmar nueva contraseña" for="edit-user-password-confirmation" :error="$errors->first('password_confirmation')">
                <input class="wm-control" id="edit-user-password-confirmation" type="password" name="password_confirmation" minlength="8" maxlength="255" autocomplete="new-password" @if ($errors->has('password_confirmation')) aria-invalid="true" aria-describedby="edit-user-password-confirmation-error" @endif>
            </x-wm.field>

            @include('users.modules', ['employee' => $user])
            <button class="button button-dark wm-action" type="submit">Guardar cambios</button>
        </form>
    </section>
</div>
@endsection
