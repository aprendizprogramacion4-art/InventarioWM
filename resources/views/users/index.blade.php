@extends('layouts.app')
@section('title', 'Usuarios | Inventario WM')
@section('content')
<section class="page-heading flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
    <div><h1>Usuarios del sistema</h1><p class="muted text-wm-muted">Crea, edita, activa o desactiva las cuentas de los empleados.</p></div>
    <div class="inventory-intro-actions">
        <x-wm.button href="{{ route('users.activity') }}" variant="outline">Historial de actividad</x-wm.button>
        <x-wm.button href="{{ route('dashboard') }}" variant="quiet">Volver al inventario</x-wm.button>
    </div>
</section>

<div class="employee-workspace">
    <x-wm.panel class="panel-form">
        <div class="panel-heading mb-5 flex items-center gap-3"><h2>Crear empleado</h2></div>
        <p class="panel-description">Los empleados pueden consultar el inventario y registrar movimientos, pero no administrar productos ni usuarios.</p>
        <form method="POST" action="{{ route('users.store') }}" class="form-stack grid gap-4">
            @csrf
            <x-wm.field label="Nombre completo" for="new-user-name" :required="true" :error="$errors->first('name')">
                <input class="wm-control" id="new-user-name" name="name" value="{{ is_scalar(old('name')) ? old('name') : '' }}" maxlength="120" required @if ($errors->has('name')) aria-invalid="true" aria-describedby="new-user-name-error" @endif>
            </x-wm.field>
            <x-wm.field label="Nombre de usuario" for="new-user-username" :required="true" :error="$errors->first('username')">
                <input class="wm-control" id="new-user-username" name="username" value="{{ is_scalar(old('username')) ? old('username') : '' }}" maxlength="100" autocomplete="off" required @if ($errors->has('username')) aria-invalid="true" aria-describedby="new-user-username-error" @endif>
            </x-wm.field>
            <x-wm.field label="Contraseña" for="new-user-password" :required="true" :error="$errors->first('password')">
                <input class="wm-control" id="new-user-password" type="password" name="password" minlength="8" autocomplete="new-password" required @if ($errors->has('password')) aria-invalid="true" aria-describedby="new-user-password-error" @endif>
            </x-wm.field>
            <x-wm.field label="Confirmar contraseña" for="new-user-password-confirmation" :required="true" :error="$errors->first('password_confirmation')">
                <input class="wm-control" id="new-user-password-confirmation" type="password" name="password_confirmation" minlength="8" autocomplete="new-password" required @if ($errors->has('password_confirmation')) aria-invalid="true" aria-describedby="new-user-password-confirmation-error" @endif>
            </x-wm.field>
            @include('users.modules', ['employee' => null])
            <x-wm.button type="submit" variant="dark">Crear usuario</x-wm.button>
        </form>
    </x-wm.panel>

    <x-wm.panel class="panel-table employee-directory">
        <div class="employee-heading">
            <h2 id="employees">Empleados</h2>
            <span class="muted">{{ $users->total() }} {{ $users->total() === 1 ? 'resultado' : 'resultados' }}</span>
        </div>
        <form class="employee-filters" role="search" aria-label="Buscar empleados" action="{{ route('users.index') }}" method="GET">
            <x-wm.field label="Nombre o usuario" for="employee-search">
                <input class="wm-control" type="search" name="q" id="employee-search" value="{{ $search }}" maxlength="120" placeholder="Ej. Ana o ana_01">
            </x-wm.field>
            <x-wm.field label="Estado" for="employee-state">
                <select class="wm-control" id="employee-state" name="state">
                    <option value="">Todos</option>
                    <option value="active" @selected($state === 'active')>Activos</option>
                    <option value="inactive" @selected($state === 'inactive')>Inactivos</option>
                </select>
            </x-wm.field>
            <button type="submit" class="button button-outline">Buscar</button>
            @if ($search !== '' || $state !== '')
                <x-wm.button :href="route('users.index').'#employees'" variant="quiet">Limpiar filtros</x-wm.button>
            @endif
        </form>
        @if ($users->isEmpty())
            <p class="employee-empty">{{ $search !== '' || $state !== '' ? 'No hay coincidencias. Prueba con otro nombre o cambia el estado.' : 'Todavía no hay empleados registrados.' }}</p>
        @else
            <div class="table-scroll max-w-full overflow-x-auto rounded-xl border border-wm-border bg-wm-panel"><table aria-labelledby="employees" role="table">
                <thead><tr><th scope="col">Nombre</th><th scope="col">Usuario</th><th scope="col">Estado</th><th scope="col">Acciones</th></tr></thead>
                <tbody>
                    @foreach ($users as $user)
                        <tr>
                            <td data-label="Nombre"><strong>{{ $user->name }}</strong></td>
                            <td data-label="Usuario"><span>{{ $user->username }}</span></td>
                            <td data-label="Estado"><span class="badge {{ $user->is_active ? 'badge-good' : 'badge-warning' }}">{{ $user->is_active ? 'Activo' : 'Inactivo' }}</span></td>
                            <td class="actions flex flex-wrap items-center gap-3">
                                <x-wm.button href="{{ route('users.edit', $user) }}" variant="quiet" size="sm">Editar</x-wm.button>
                                <form method="POST" action="{{ route('users.status', $user) }}" data-confirm="¿{{ $user->is_active ? 'Desactivar' : 'Activar' }} el acceso de {{ $user->name }} ({{ $user->username }})?" data-action="{{ $user->is_active ? 'Desactivar' : 'Activar' }}">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="record_version" value="{{ $user->auth_version }}">
                                    <x-wm.button type="submit" variant="quiet" size="sm">{{ $user->is_active ? 'Desactivar' : 'Activar' }}</x-wm.button>
                                </form>
                                @if ($user->is_active)
                                    <form method="POST" action="{{ route('users.revoke', $user) }}" data-confirm="¿Cerrar todas las sesiones de {{ $user->username }}? La cuenta seguirá activa y podrá volver a iniciar sesión." data-action="Cerrar sesiones">
                                        @csrf
                                        <input type="hidden" name="record_version" value="{{ $user->auth_version }}">
                                        <x-wm.button type="submit" variant="quiet" size="sm">Cerrar sesiones</x-wm.button>
                                    </form>
                                @endif
                                <form method="POST" action="{{ route('users.destroy', $user) }}" data-confirm="Se eliminará el registro de usuario «{{ $user->name }} ({{ $user->username }})». Esta acción no se puede deshacer." data-action="Eliminar">
                                    @csrf
                                    @method('DELETE')
                                    <input type="hidden" name="record_version" value="{{ $user->auth_version }}">
                                    <x-wm.button type="submit" variant="danger" size="sm">Eliminar</x-wm.button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
            @if ($users->hasPages())
                <nav class="employee-pages" aria-label="Páginas de empleados">
                    @if ($users->previousPageUrl())
                        <x-wm.button rel="prev" :href="$users->previousPageUrl().'#employees'" variant="outline" size="sm">Anterior</x-wm.button>
                    @endif
                    <span aria-current="page">Página {{ $users->currentPage() }} de {{ $users->lastPage() }}</span>
                    @if ($users->nextPageUrl())
                        <x-wm.button rel="next" :href="$users->nextPageUrl().'#employees'" variant="outline" size="sm">Siguiente</x-wm.button>
                    @endif
                </nav>
            @endif
        @endif
    </x-wm.panel>
</div>
@endsection
