<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inventory:about', function () {
    $this->comment('Inventario WM funciona con Laravel y SQLite.');
})->purpose('Muestra información del sistema de inventario');

Schedule::command('inventory:backup')
    ->dailyAt('02:00')
    ->timezone('America/Bogota')
    ->withoutOverlapping();
