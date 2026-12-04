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

<div class="columns operation-grid grid grid-cols-1 gap-5 xl:grid-cols-2">
    <section class="panel panel-form rounded-2xl border border-wm-border bg-wm-panel shadow-lg shadow-black/10 p-5 sm:p-6">
        <div class="panel-heading mb-5 flex items-center gap-3">
            <div class="panel-heading-icon">✎</div>
            <div><p class="eyebrow">Cuenta seleccionada</p><h2>Datos del empleado</h2></div>
        </div>
        <p class="panel-description">Los permisos del empleado se mantienen. Este formulario no permite cambiar su rol ni activar o desactivar la cuenta.</p>

        <form method="POST" action="{{ route('users.update', $user) }}" class="form-stack grid gap-4">
            @csrf
            @method('PUT')

            <label>
                Nombre completo
                <input class="wm-control" name="name" value="{{ old('name', $user->name) }}" maxlength="120" autocomplete="name" required>
            </label>

            <label>
                Nombre de usuario
                <input class="wm-control" name="username" value="{{ old('username', $user->username) }}" maxlength="100" autocomplete="off" required>
            </label>

            <div class="section-heading mb-5 flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
                <div><p class="eyebrow">Seguridad</p><h2>Restablecer contraseña</h2></div>
            </div>
            <p class="muted text-wm-muted">Deja estos campos vacíos para conservar la contraseña actual. Usa al menos 8 caracteres para asignar una nueva.</p>

            <label>
                Nueva contraseña (opcional)
                <input class="wm-control" type="password" name="password" minlength="8" maxlength="255" autocomplete="new-password">
            </label>

            <label>
                Confirmar nueva contraseña
                <input class="wm-control" type="password" name="password_confirmation" minlength="8" maxlength="255" autocomplete="new-password">
            </label>

            <button class="button button-dark wm-action" type="submit">Guardar cambios</button>
        </form>
    </section>
</div>
@endsection
