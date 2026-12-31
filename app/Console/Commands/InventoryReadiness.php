<?php

namespace App\Console\Commands;

use App\Services\InventoryDiagnostics;
use Illuminate\Console\Command;

class InventoryReadiness extends Command
{
    protected $signature = 'inventory:preflight {--production : Comprobar también los ajustes del servidor}';

    protected $description = 'Comprueba los requisitos de Inventario WM sin modificar la configuración';

    public function handle(InventoryDiagnostics $diagnostics): int
    {
        $checks = [
            'Base y controles de inventario (inventory:doctor)' => $diagnostics->inspect(true)['healthy'],
            'Importador Excel (DOM y zlib)' => extension_loaded('dom') && function_exists('gzinflate'),
            'Recursos compilados (npm run build)' => is_file(public_path('build/manifest.json')),
            'Escritura en storage y bootstrap/cache' => is_writable(storage_path()) && is_writable(base_path('bootstrap/cache')),
        ];
        if ($this->option('production')) {
            $checks += [
                'APP_ENV=production' => app()->environment('production'),
                'APP_DEBUG desactivado' => ! config('app.debug'),
                'APP_KEY configurada' => filled(config('app.key')),
                'Dirección HTTPS' => parse_url((string) config('app.url'), PHP_URL_SCHEME) === 'https',
                'Cookie de sesión segura' => (bool) config('session.secure'),
                'Sin servidor de desarrollo Vite' => ! is_file(public_path('hot')),
                'Contraseña de administrador configurada' => filled(config('inventory.admin_password_hash')),
            ];
        }
        foreach ($checks as $label => $ok) {
            $this->line(($ok ? '[OK] ' : '[REVISAR] ').$label);
        }

        return in_array(false, $checks, true) ? self::FAILURE : self::SUCCESS;
    }
}
