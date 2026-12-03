@extends('layouts.app')
@section('title', 'Editar empleado | Inventario WM')
@section('content')
<section class="page-heading">
    <div>
        <p class="eyebrow">Administración / Usuarios</p>
        <h1>Editar empleado</h1>
        <p class="muted">Actualiza los datos de acceso de {{ $user->name }}.</p>
    </div>
    <a class="button button-outline" href="{{ route('users.index') }}">Volver a usuarios</a>
</section>

<div class="columns operation-grid">
    <section class="panel panel-form">
        <div class="panel-heading">
            <div class="panel-heading-icon">✎</div>
            <div><p class="eyebrow">Cuenta seleccionada</p><h2>Datos del empleado</h2></div>
        </div>
        <p class="panel-description">Los permisos del empleado se mantienen. Este formulario no permite cambiar su rol ni activar o desactivar la cuenta.</p>

        <form method="POST" action="{{ route('users.update', $user) }}" class="form-stack">
            @csrf
            @method('PUT')

            <label>
                Nombre completo
                <input name="name" value="{{ old('name', $user->name) }}" maxlength="120" autocomplete="name" required>
            </label>

            <label>
                Nombre de usuario
                <input name="username" value="{{ old('username', $user->username) }}" maxlength="100" autocomplete="off" required>
            </label>

            <div class="section-heading">
                <div><p class="eyebrow">Seguridad</p><h2>Restablecer contraseña</h2></div>
            </div>
            <p class="muted">Deja estos campos vacíos para conservar la contraseña actual. Usa al menos 8 caracteres para asignar una nueva.</p>

            <label>
                Nueva contraseña (opcional)
                <input type="password" name="password" minlength="8" maxlength="255" autocomplete="new-password">
            </label>

            <label>
                Confirmar nueva contraseña
                <input type="password" name="password_confirmation" minlength="8" maxlength="255" autocomplete="new-password">
            </label>

            <button class="button button-dark" type="submit">Guardar cambios</button>
        </form>
    </section>
</div>
@endsection
