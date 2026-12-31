<fieldset class="wm-modules">
    <legend>Permisos del empleado</legend>
    <p>Los permisos de acción requieren el módulo correspondiente. Las bajas requieren también permiso de salida. El historial sigue disponible para consulta.</p>
    @foreach (\App\Services\EmployeeModules::LABELS as $key => $label)
        <label>
            <input type="hidden" name="modules[{{ $key }}]" value="0">
            <input type="checkbox" name="modules[{{ $key }}]" value="1" @checked(old('modules.'.$key, $employee->{$key} ?? true))>
            {{ $label }}
        </label>
    @endforeach
</fieldset>
