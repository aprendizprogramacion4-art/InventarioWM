<?php

use App\Services\AdminOtp;
use App\Services\InventoryDiagnostics;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schedule;

Event::listen(CommandStarting::class, function (CommandStarting $event): void {
    if ($event->command === 'serve' && ! app(InventoryDiagnostics::class)->inspect()['healthy']) {
        $event->output->writeln('<error>Base de datos pendiente de revisión. Ejecuta php artisan inventory:doctor antes de operar.</error>');
    }
});

Artisan::command('inventory:otp-key', function () {
    $this->warn('Solo en una terminal privada. No compartas ni captures esta clave.');
    if ($this->confirm('¿Generar una clave nueva para configurar manualmente tu autenticador?')) {
        $this->line('INVENTORY_ADMIN_TOTP='.AdminOtp::generate());
        $this->comment('Usa una cuenta TOTP de seis dígitos, SHA-1 y 30 segundos. La clave no se ha guardado.');
    }
})->purpose('Genera una clave de configuración para el segundo factor del administrador');

Artisan::command('inventory:about', function () {
    $this->comment('Inventario WM funciona con Laravel y SQLite.');
})->purpose('Muestra información del sistema de inventario');

Schedule::command('inventory:backup')
    ->dailyAt('02:00')
    ->timezone('America/Bogota')
    ->withoutOverlapping();

Schedule::call(fn () => DB::table('failed_accesses')->where('created_at', '<', now()->subDays(90))->delete())
    ->dailyAt('03:00')
    ->timezone('America/Bogota');
