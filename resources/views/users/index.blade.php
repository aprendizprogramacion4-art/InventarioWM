@extends('layouts.app')
@section('title', 'Usuarios | Inventario WM')
@section('content')
<section class="page-heading flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
    <div><h1>Usuarios del sistema</h1><p class="muted text-wm-muted">Crea, edita, activa o desactiva las cuentas de los empleados.</p></div>
    <x-wm.button href="{{ route('dashboard') }}" variant="outline">Volver al inventario</x-wm.button>
</section>

<div class="columns operation-grid grid grid-cols-1 gap-5 xl:grid-cols-2">
    <x-wm.panel class="panel-form">
        <div class="panel-heading mb-5 flex items-center gap-3"><h2>Crear empleado</h2></div>
        <p class="panel-description">Los empleados pueden consultar el inventario y registrar movimientos, pero no administrar productos ni usuarios.</p>
        <form method="POST" action="{{ route('users.store') }}" class="form-stack grid gap-4">
            @csrf
            <x-wm.field label="Nombre completo" for="new-user-name" :required="true" :error="$errors->first('name')">
                <input class="wm-control" id="new-user-name" name="name" value="{{ old('name') }}" maxlength="120" required @if ($errors->has('name')) aria-invalid="true" aria-describedby="new-user-name-error" @endif>
            </x-wm.field>
            <x-wm.field label="Nombre de usuario" for="new-user-username" :required="true" :error="$errors->first('username')">
                <input class="wm-control" id="new-user-username" name="username" value="{{ old('username') }}" maxlength="100" autocomplete="off" required @if ($errors->has('username')) aria-invalid="true" aria-describedby="new-user-username-error" @endif>
            </x-wm.field>
            <x-wm.field label="Contraseña" for="new-user-password" :required="true" :error="$errors->first('password')">
                <input class="wm-control" id="new-user-password" type="password" name="password" minlength="8" autocomplete="new-password" required @if ($errors->has('password')) aria-invalid="true" aria-describedby="new-user-password-error" @endif>
            </x-wm.field>
            <x-wm.field label="Confirmar contraseña" for="new-user-password-confirmation" :required="true" :error="$errors->first('password_confirmation')">
                <input class="wm-control" id="new-user-password-confirmation" type="password" name="password_confirmation" minlength="8" autocomplete="new-password" required @if ($errors->has('password_confirmation')) aria-invalid="true" aria-describedby="new-user-password-confirmation-error" @endif>
            </x-wm.field>
            <x-wm.button type="submit" variant="dark">Crear usuario</x-wm.button>
        </form>
    </x-wm.panel>

    <x-wm.panel class="panel-table">
        <div class="section-heading mb-5 flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end"><div><h2>Empleados</h2><p class="muted section-subtitle text-wm-muted">{{ $users->count() }} usuarios</p></div></div>
        <div class="table-scroll max-w-full overflow-x-auto rounded-xl border border-wm-border bg-wm-panel"><table>
            <thead><tr><th scope="col">Nombre</th><th scope="col">Usuario</th><th scope="col">Estado</th><th scope="col">Acciones</th></tr></thead>
            <tbody>
                @forelse ($users as $user)
                    <tr>
                        <td><strong>{{ $user->name }}</strong></td>
                        <td>{{ $user->username }}</td>
                        <td><span class="badge {{ $user->is_active ? 'badge-good' : 'badge-warning' }}">{{ $user->is_active ? 'Activo' : 'Inactivo' }}</span></td>
                        <td class="actions flex flex-wrap items-center gap-3">
                            <x-wm.button href="{{ route('users.edit', $user) }}" variant="quiet" size="sm">Editar</x-wm.button>
                            <form method="POST" action="{{ route('users.status', $user) }}" data-confirm="¿Cambiar el acceso de {{ $user->name }} al inventario?" data-action="{{ $user->is_active ? 'Desactivar' : 'Activar' }}">
                                @csrf
                                @method('PATCH')
                                <x-wm.button type="submit" variant="quiet" size="sm">{{ $user->is_active ? 'Desactivar' : 'Activar' }}</x-wm.button>
                            </form>
                            <form method="POST" action="{{ route('users.destroy', $user) }}" data-confirm="Se eliminará el registro de usuario «{{ $user->name }}». Esta acción no se puede deshacer." data-action="Eliminar">
                                @csrf
                                @method('DELETE')
                                <button class="text-danger" type="submit">Eliminar</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="empty">Todavía no hay empleados registrados.</td></tr>
                @endforelse
            </tbody>
        </table></div>
    </x-wm.panel>
</div>
@endsection
