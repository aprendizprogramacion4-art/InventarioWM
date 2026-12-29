@extends('layouts.app')
@section('title', 'Historial de actividad | Inventario WM')
@section('content')
<section class="page-heading inventory-intro">
    <div>
        <p class="eyebrow">Administración / Usuarios</p>
        <h1>Historial de actividad</h1>
    </div>
    <a href="{{ route('users.index') }}" class="button button-outline">Volver a usuarios</a>
</section>
<section class="panel audit-feed" aria-label="Actividad de cuentas">
    <form method="GET" action="{{ route('users.activity') }}" class="audit-search">
        <x-wm.field label="Actividad" for="event-type">
            <select name="action" class="wm-control" id="event-type">
                <option value="">Todos los cambios de empleados</option>
                @foreach ($labels as $key => $label)
                    <option value="{{ $key }}" @selected($action === $key)>{{ $label }}</option>
                @endforeach
                <option value="failed" @selected($action === 'failed')>Intentos fallidos</option>
                <option value="login" @selected($action === 'login')>Inicios de sesión</option>
            </select>
        </x-wm.field>
        <x-wm.field label="Usuario exacto" for="event-user">
            <input id="event-user" type="search" name="employee" class="wm-control" maxlength="100" value="{{ $employee }}" placeholder="Todas las cuentas">
        </x-wm.field>
        <button class="button button-dark" type="submit">Consultar</button>
        <x-wm.button :href="route('users.activity')" variant="quiet">Limpiar</x-wm.button>
    </form>
    @if ($action === 'failed')
        <p class="muted">Intentos rechazados por el inicio de sesión. Las cuentas desconocidas y los intentos ya limitados se muestran sin nombre.</p>
    @else
    <p class="muted">{{ $action === 'login' ? 'Accesos correctos de administradores, empleados y proveedores. Un acceso no indica que la sesión siga abierta.' : 'Cambios administrativos registrados desde la instalación del historial.' }}</p>
    @endif
    <ol>
        @forelse ($events as $event)
            <li>
                <time datetime="{{ str_replace(' ', 'T', $event->created_at) }}">{{ \Illuminate\Support\Carbon::parse($event->created_at)->format('d/m/Y H:i:s') }}</time>
                @if ($action === 'failed')
                    <strong>{{ ['invalid' => 'Credenciales incorrectas', 'disabled' => 'Cuenta deshabilitada', 'limited' => 'Límite de intentos'][$event->reason] ?? 'Acceso denegado' }}</strong>
                    <span>{{ $event->username ?? 'Sin identificar' }}</span>
                @elseif ($action === 'login')
                    <strong>Inicio de sesión</strong>
                    <span>{{ $event->username }} · {{ ['admin' => 'Administrador', 'employee' => 'Empleado', 'supplier' => 'Proveedor'][$event->role] ?? 'Cuenta' }}</span>
                @else
                    <strong>{{ $labels[$event->action] ?? 'Cambio de cuenta' }}</strong>
                    <span>@if ($event->previous_username){{ $event->previous_username }} → @endif{{ $event->username }} · ID {{ $event->employee_id }}</span>
                    <span>Por {{ $event->actor }}</span>
                @endif
            </li>
        @empty
            <li>No hay registros para esta consulta.</li>
        @endforelse
    </ol>
    <nav class="employee-pages" aria-label="Páginas del historial">
        @if ($events->previousPageUrl())
            <x-wm.button rel="prev" :href="$events->previousPageUrl()" variant="outline" size="sm">Anterior</x-wm.button>
        @endif
        <span>Página {{ $events->currentPage() }}</span>
        @if ($events->nextPageUrl())
            <x-wm.button rel="next" :href="$events->nextPageUrl()" variant="outline" size="sm">Siguiente</x-wm.button>
        @endif
    </nav>
</section>
@endsection
