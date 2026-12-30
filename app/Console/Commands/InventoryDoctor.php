<?php

namespace App\Console\Commands;

use App\Services\InventoryDiagnostics;
use Illuminate\Console\Command;

class InventoryDoctor extends Command
{
    protected $signature = 'inventory:doctor';

    protected $description = 'Revisa migraciones, esquema e integridad de SQLite sin modificar datos';

    public function handle(InventoryDiagnostics $diagnostics): int
    {
        $result = $diagnostics->inspect(full: true);
        foreach ($result['checks'] as $label => $ok) {
            $this->line(($ok ? '<info>[OK]</info> ' : '<error>[REVISAR]</error> ').$label);
        }
        foreach (['pending' => 'Migración pendiente', 'missing' => 'Falta la tabla', 'columns' => 'Falta la columna'] as $key => $label) {
            foreach ($result[$key] as $name) {
                $this->line($label.' · '.$name);
            }
        }

        if ($result['healthy']) {
            $this->info('Diagnóstico correcto.');

            return self::SUCCESS;
        }

        if ($result['pending']) {
            $this->warn('Verifica la base configurada con php artisan migrate:status. Si es la correcta, ejecuta php artisan inventory:backup y comprueba la copia antes de aplicar php artisan migrate.');
        } else {
            $this->warn('Verifica la conexión y el último respaldo. No borres ni reinicies la base de datos.');
        }

        return self::FAILURE;
    }
}
