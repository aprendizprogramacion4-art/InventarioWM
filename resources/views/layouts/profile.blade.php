@php
    $role = $supplier ? 'Proveedor' : ($admin ? 'Administrador' : 'Empleado');
@endphp

<details class="workspace-account-menu">
<summary class="profile-summary" title="Mi cuenta">
    <span class="profile-avatar" aria-hidden="true">
        <img alt="" @if ($profile['photo']) src="data:image/jpeg;base64,{{ $profile['photo'] }}" @else hidden @endif>
        <span @if ($profile['photo']) hidden @endif>{{ $profile['initials'] }}</span>
    </span>
    <span class="profile-identity">
        <bdi class="profile-name">{{ $profile['name'] }}</bdi>
        <span class="profile-role">{{ $role }}<span data-profile-area>{{ $profile['area'] !== '' ? ' · '.$profile['area'] : '' }}</span></span>
    </span>
    <span aria-hidden="true" class="account-chevron">⌄</span>
</summary>
<div class="workspace-actions">
    <button type="button" class="profile-trigger button button-outline" aria-haspopup="dialog" aria-controls="profile-editor" disabled><x-wm.icon name="pencil" />Editar mi perfil</button>
    <x-wm.theme-picker />
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button class="button button-outline" type="submit"><x-wm.icon name="log-out" />Cerrar sesión</button>
    </form>
</div>
</details>

<dialog id="profile-editor" class="wm-dialog" aria-labelledby="profile-title">
    <form method="POST" action="{{ route($supplier ? 'supplier.profile.update' : 'profile.update') }}" enctype="multipart/form-data">
        @csrf
        <div class="wm-dialog-head">
            <h2 id="profile-title">Mi perfil</h2>
            <button type="button" class="wm-close" aria-label="Cerrar perfil"><x-wm.icon name="x" /></button>
        </div>
        <div class="profile-photo-field">
            <span class="profile-avatar" aria-hidden="true"><img alt="" hidden><span></span></span>
            <div>
                <input type="file" accept="image/jpeg,image/png,image/webp" aria-label="Foto de perfil" hidden>
                <button type="button" class="button button-outline" data-choose-photo>Elegir foto</button>
                <button type="button" class="button quiet" data-remove-photo hidden>Quitar foto</button>
                <p>JPG, PNG o WebP de hasta 10 MB.</p>
            </div>
        </div>
        <label for="profile-name">Nombre visible</label>
        <input id="profile-name" name="display_name" type="text" maxlength="120" autocomplete="name"
               placeholder="{{ $workspaceProfile->defaultName }}" aria-describedby="profile-hint">
        <p id="profile-hint">Tu usuario de acceso sigue siendo <bdi>{{ session('inventory_username') ?: config('inventory.admin_username') }}</bdi>.</p>
        <label for="profile-reading">Texto de tablas y formularios</label>
        <select class="wm-control" id="profile-reading" name="reading">
            <option value="standard" @selected($profile['reading'] === 'standard')>Normal</option>
            <option value="large" @selected($profile['reading'] === 'large')>Grande</option>
        </select>
        <label for="profile-area">Área de trabajo (opcional)</label>
        <input id="profile-area" name="area" type="text" maxlength="48" placeholder="Ej. Bodega principal" value="{{ $profile['area'] }}">
        @unless ($supplier)
            @if ($admin)
                <label for="profile-expiry">Avisar vencimientos con estos días de anticipación</label>
                <input class="wm-control" type="number" id="profile-expiry" min="1" max="365" required name="expiry_days" value="{{ $profile['expiry_days'] }}">
            @endif
            <fieldset class="wm-modules">
                <legend>Ocultar columnas del catálogo</legend>
                <input type="hidden" name="columns_present" value="1">
                @foreach (['source' => 'Categoría y proveedor', 'state' => 'Estado', 'cost' => 'Costo', 'price' => 'Precio'] as $key => $caption)
                    <label><input type="checkbox" name="hidden_columns[]" value="{{ $key }}" @checked(in_array($key, $profile['hidden_columns'], true))> {{ $caption }}</label>
                @endforeach
            </fieldset>
            <label for="profile-indicators">Indicadores del inventario</label>
            <select class="wm-control" id="profile-indicators" name="indicators">
                @foreach (['all' => 'Todos', 'units' => 'Solo cantidades y alertas, sin valores monetarios', 'summary' => 'Resumen sin movimientos recientes'] as $key => $text)
                    <option value="{{ $key }}" @selected($profile['indicators'] === $key)>{{ $text }}</option>
                @endforeach
            </select>
            <label for="profile-days">Período inicial del gráfico de actividad</label>
            <select class="wm-control" id="profile-days" name="days">
                @foreach ([7, 30, 90] as $days)
                    <option value="{{ $days }}" @selected($profile['days'] === $days)>{{ $days }} días</option>
                @endforeach
            </select>
        @endunless
        <p class="profile-error" role="alert" hidden></p>
        <div class="profile-buttons">
            <button type="button" class="button quiet" data-cancel-profile>Cancelar</button>
            <button type="submit" class="button button-dark">Guardar cambios</button>
        </div>
    </form>
</dialog>
