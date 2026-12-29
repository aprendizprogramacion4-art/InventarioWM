@extends('layouts.app')
@section('title', 'Configuración | Inventario WM')
@section('content')
<section class="page-heading">
    <div>
        <h1>Configuración</h1>
        <p class="muted">Personaliza los informes y administra las copias del inventario.</p>
    </div>
    @unless (app()->environment('inventory-test'))
        <x-wm.button :href="route('backups.index')" variant="outline">Administrar copias de seguridad</x-wm.button>
    @endunless
</section>
<section class="panel wm-sheet">
    <h2>Datos de la empresa</h2>
    <p>El nombre identifica el archivo Excel. Los demás datos aparecen en el informe para imprimir.</p>
    <form class="form-grid edit-form" method="POST" action="{{ route('settings.update') }}" enctype="multipart/form-data">
        @csrf
        @method('PUT')
        @foreach (['company' => ['Nombre de la empresa', 100], 'nit' => ['NIT', 32], 'address' => ['Dirección', 150], 'phone' => ['Teléfono', 40]] as $field => [$label, $limit])
            <label>{{ $label }} {{ $field === 'company' ? '*' : '' }}
                <input class="wm-control" name="{{ $field }}" maxlength="{{ $limit }}" value="{{ old($field, $settings?->$field) }}" @required($field === 'company')>
            </label>
        @endforeach
        <label>Logotipo
            <input class="wm-control" type="file" name="logo" accept="image/png,image/jpeg,image/webp">
            <small>PNG, JPG o WebP de hasta 256 KB y 1000 × 1000 píxeles.</small>
        </label>
        @if ($settings?->logo)
            <div><img width="80" src="{{ $settings->logo }}" alt="Logotipo actual"><label><input type="checkbox" name="remove_logo" value="1"> Quitar logotipo</label></div>
        @endif
        <div class="form-actions"><button class="button button-dark" type="submit">Guardar configuración</button></div>
    </form>
</section>
<section class="panel wm-sheet">
    <h2>Operación</h2>
    <p>Una bodega · Unidades enteras · COP · {{ config('app.timezone') }}</p>
    <p>Retención configurada de respaldos: {{ config('inventory.backup_retention') }}.</p>
    <h2>Últimos 20 inicios de sesión</h2>
    <div class="table-scroll">
        <table>
            <thead><tr><th>Usuario</th><th>Perfil</th><th>Fecha y hora</th></tr></thead>
            <tbody>
                @forelse ($accesses as $access)
                    <tr><td>{{ $access->username }}</td><td>{{ ['admin' => 'Administrador', 'employee' => 'Empleado', 'supplier' => 'Proveedor'][$access->role] ?? $access->role }}</td><td>{{ $access->created_at }}</td></tr>
                @empty
                    <tr><td colspan="3">Los próximos accesos aparecerán aquí.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
@endsection
