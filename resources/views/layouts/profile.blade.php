@inject('workspaceProfile', 'App\Services\WorkspaceProfile')
@php
    $profile = $workspaceProfile->read();
    $role = $supplier ? 'Proveedor' : ($admin ? 'Administrador' : 'Empleado');
@endphp

<button type="button" class="profile-trigger" aria-haspopup="dialog" aria-controls="profile-editor" title="Editar mi perfil" disabled>
    <span class="profile-avatar" aria-hidden="true">
        <img alt="" @if ($profile['photo']) src="data:image/jpeg;base64,{{ $profile['photo'] }}" @else hidden @endif>
        <span @if ($profile['photo']) hidden @endif>{{ $profile['initials'] }}</span>
    </span>
    <span class="profile-identity">
        <bdi class="profile-name">{{ $profile['name'] }}</bdi>
        <span class="profile-role">{{ $role }}</span>
    </span>
    <span class="profile-edit" hidden><x-wm.icon name="edit" /></span>
</button>

<dialog id="profile-editor" class="wm-dialog" aria-labelledby="profile-title">
    <form method="POST" action="{{ route($supplier ? 'supplier.profile.update' : 'profile.update') }}" enctype="multipart/form-data">
        @csrf
        <div class="wm-dialog-head">
            <h2 id="profile-title">Mi perfil</h2>
            <button type="button" class="wm-close" aria-label="Cerrar perfil"><x-wm.icon name="close" /></button>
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
        <p class="profile-error" role="alert" hidden></p>
        <div class="profile-buttons">
            <button type="button" class="button quiet" data-cancel-profile>Cancelar</button>
            <button type="submit" class="button button-dark">Guardar cambios</button>
        </div>
    </form>
</dialog>
