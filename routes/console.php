<?php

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
