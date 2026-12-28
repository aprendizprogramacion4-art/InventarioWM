<fieldset class="wm-modules">
    <legend>Permisos del empleado</legend>
    <p>El catálogo y el historial de movimientos siguen disponibles para consulta.</p>
    @foreach (\App\Services\EmployeeModules::LABELS as $key => $label)
        <label>
            <input type="hidden" name="modules[{{ $key }}]" value="0">
            <input type="checkbox" name="modules[{{ $key }}]" value="1" @checked(old('modules.'.$key, $employee->{$key} ?? true))>
            {{ $label }}
        </label>
    @endforeach
</fieldset>
