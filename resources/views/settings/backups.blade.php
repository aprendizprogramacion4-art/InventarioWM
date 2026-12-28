@extends('layouts.app')
@section('title', 'Copias de seguridad | Inventario WM')
@section('content')
<section class="inventory-intro">
    <div><p class="eyebrow">Administración / Configuración</p><h1>Copias de seguridad</h1></div>
    <a class="button button-outline" href="{{ route('settings.edit') }}">Volver a configuración</a>
</section>
<section class="panel wm-sheet">
    <h2>Base de datos SQLite</h2>
    <p>La tarea diaria está programada para las 2 a. m. de Bogotá. Requiere que el programador de Laravel esté activo. Estas copias no incluyen fotos ni archivos privados de perfil.</p>
    <p>Se conservan {{ config('inventory.backup_retention') }} copias. Al crear una nueva se eliminan las más antiguas que superen ese límite.</p>
    <form method="POST" action="{{ route('backups.store') }}" data-confirm="Se verificará la base y se aplicará la política de conservación de copias." data-action="Crear copia">
        @csrf
        <button class="button button-dark" type="submit">Crear y verificar copia</button>
    </form>
    @if ($unavailable)
        <p role="alert">No se pudo leer todo el directorio de respaldo.</p>
    @endif
    <h2>Copias locales · {{ count($copies) }}</h2>
    <div class="table-scroll">
        <table>
            <thead><tr><th>Fecha de modificación</th><th>Tamaño</th></tr></thead>
            <tbody>
                @forelse ($copies as $copy)
                    <tr><td>{{ $copy['date'] }}</td><td>{{ number_format($copy['bytes'] / 1024, 1, ',', '.') }} KB</td></tr>
                @empty
                    <tr><td colspan="2">No hay copias visibles en el directorio configurado.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
@endsection
