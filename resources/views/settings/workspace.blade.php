@extends('layouts.app')
@section('title', 'Configuración | Inventario WM')
@section('content')
<section class="page-heading">
    <div>
        <h1>Configuración</h1>
        <p class="muted">Personaliza los informes y administra las copias del inventario.</p>
    </div>
    <div class="wm-doctor-actions">
        <span class="wm-health" data-ok="{{ (int) $healthy }}">{{ $healthy ? 'Esquema al día' : 'Revisar base de datos' }}</span>
        <x-wm.button :href="route('settings.diagnostics')">Diagnóstico</x-wm.button>
        @unless (app()->environment('inventory-test'))
            <x-wm.button :href="route('backups.index')" variant="outline">Administrar copias de seguridad</x-wm.button>
        @endunless
    </div>
</section>
<section class="panel wm-sheet">
    <h2>Datos de la empresa</h2>
    <p>El nombre identifica el archivo Excel. Los demás datos aparecen en el informe para imprimir.</p>
    <form class="form-grid edit-form" method="POST" action="{{ route('settings.update') }}" enctype="multipart/form-data">
        @csrf
        @method('PUT')
        @foreach (['company' => ['Nombre de la empresa', 100], 'nit' => ['NIT', 32], 'address' => ['Dirección', 150], 'phone' => ['Teléfono', 40]] as $field => [$label, $limit])
            <x-wm.field :label="$label" :for="'company-'.$field" :required="$field === 'company'" :error="$errors->first($field)">
                <input class="wm-control" id="company-{{ $field }}" name="{{ $field }}" maxlength="{{ $limit }}"
                    value="{{ is_string(old($field, $settings?->$field)) ? old($field, $settings?->$field) : '' }}"
                    @required($field === 'company') @if ($field === 'phone') type="tel" @endif
                    @error($field) aria-invalid="true" aria-describedby="company-{{ $field }}-error" @enderror>
            </x-wm.field>
        @endforeach
        <x-wm.field label="Logotipo" for="company-logo" hint="PNG, JPG o WebP de hasta 256 KB y 1000 × 1000 píxeles." :error="$errors->first('logo')">
            <input class="wm-control" id="company-logo" data-logo-upload type="file" name="logo" accept="image/png,image/jpeg,image/webp"
                aria-describedby="company-logo-hint{{ $errors->has('logo') ? ' company-logo-error' : '' }}" @error('logo') aria-invalid="true" @enderror>
        </x-wm.field>
        @if ($settings?->logo)
            <div><img width="80" src="{{ $settings->logo }}" alt="Logotipo actual"><label><input type="checkbox" name="remove_logo" value="1" @checked(old('remove_logo') === '1')> Quitar logotipo</label></div>
        @endif
        <div class="form-actions"><button class="button button-dark" type="submit">Guardar configuración</button></div>
    </form>
</section>
<section class="panel wm-sheet">
    <h2>Operación</h2>
    <p>Una bodega · Unidades enteras · COP · {{ config('app.timezone') }}</p>
    <p>Retención configurada de respaldos: {{ config('inventory.backup_retention') }}.</p>
    <h2 id="accesses">Historial de sesiones y dispositivos</h2>
    @if ($canFilter)
        <nav class="wm-doctor-actions" aria-label="Filtrar sesiones">
            @foreach (['all' => 'Todas', 'open' => 'Sin cierre registrado', 'closed' => 'Finalizadas'] as $key => $label)
                <x-wm.button :href="route('settings.edit', ['sessions' => $key]).'#accesses'" :variant="$sessionFilter === $key ? 'dark' : 'outline'" :aria-current="$sessionFilter === $key ? 'page' : null">{{ $label }}</x-wm.button>
            @endforeach
        </nav>
    @endif
    <p>El dispositivo es aproximado. Un acceso sin cierre registrado no demuestra que la sesión siga activa.</p>
    <div class="table-scroll">
        <table>
            <thead><tr><th>Usuario</th><th>Perfil</th><th>Inicio</th><th>Dispositivo</th><th>Cierre observado</th></tr></thead>
            <tbody>
                @forelse ($accesses as $access)
                    <tr><td>{{ $access->username }}</td><td>{{ ['admin' => 'Administrador', 'employee' => 'Empleado', 'supplier' => 'Proveedor'][$access->role] ?? $access->role }}</td><td>{{ $access->created_at }}</td>
                        <td>{{ $access->device ?? 'Sin datos' }}</td>
                        <td>
                            @if ($access->id === session('workspace_access_id'))
                                Esta sesión
                            @elseif ($access->ended_at ?? null)
                                {{ $access->ended_at }} · {{ ['manual' => 'Cierre manual', 'idle' => 'Inactividad', 'revoked' => 'Acceso revocado'][$access->end_reason] ?? 'Finalizada' }}
                            @else
                                Sin cierre registrado
                                @if (session('workspace_access_id') && property_exists($access, 'ended_at'))
                                    <form method="POST" action="{{ route('settings.revoke', $access->id) }}" data-confirm="¿Revocar el acceso de {{ $access->username }} en {{ $access->device ?? 'este dispositivo' }} del {{ $access->created_at }}?" data-action="Revocar acceso">
                                        @csrf
                                        <button type="submit" class="button button-outline" aria-label="Revocar acceso de {{ $access->username }} del {{ $access->created_at }}">Cerrar sesión remota</button>
                                    </form>
                                @endif
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5">Los próximos accesos aparecerán aquí.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $accesses->links() }}
</section>
@endsection
