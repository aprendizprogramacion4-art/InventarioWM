@extends('layouts.app')
@section('title', 'Diagnóstico | Inventario WM')
@section('content')
<section class="page-heading">
    <div>
        <h1>Diagnóstico de la base de datos</h1>
        <p class="muted">Revisión de solo lectura · {{ now()->format('d/m/Y H:i:s') }} · {{ config('app.timezone') }}</p>
    </div>
    <div class="wm-doctor-actions">
        @if ($settingsAvailable)
            <x-wm.button :href="route('settings.edit')" variant="outline">Configuración</x-wm.button>
        @endif
        <x-wm.button :href="route('settings.diagnostics')">Volver a comprobar</x-wm.button>
    </div>
</section>
<section class="panel wm-doctor">
    <h2 class="wm-health" data-ok="{{ (int) $healthy }}" role="status">{{ $healthy ? 'Esquema al día' : 'Se requiere revisión' }}</h2>
    <ul>
        @foreach ($checks as $label => $ok)
            <li><span>{{ $label }}</span><strong class="wm-health" data-ok="{{ (int) $ok }}">{{ $ok ? 'Correcto' : 'Revisar' }}</strong></li>
        @endforeach
    </ul>
    @if ($pending)
        <h3>Migraciones pendientes ({{ count($pending) }})</h3>
        @foreach ($pending as $migration)
            <p><code>{{ $migration }}</code></p>
        @endforeach
        <p>Verifica la base configurada y su respaldo antes de aplicar las migraciones desde la terminal.</p>
    @endif
    @if ($missing)
        <p><strong>Tablas ausentes</strong> · {{ implode(', ', $missing) }}</p>
    @endif
    @if ($columns)
        <p><strong>Columnas ausentes</strong> · {{ implode(', ', $columns) }}</p>
    @endif
    @unless ($healthy || $pending)
        <p>Comprueba la conexión y el último respaldo. Si faltan tablas con las migraciones al día, revisa el esquema antes de seguir operando.</p>
    @endunless
    <h3>Comprobación completa</h3>
    <p>Para revisar también la integridad del archivo SQLite y las relaciones entre registros, ejecuta en la terminal del proyecto</p>
    <code>php artisan inventory:doctor</code>
</section>
@endsection
