<?php

use App\Http\Controllers\InventoryMovementController;
use App\Models\Product;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$directory = realpath($argv[1]);
$worker = $argv[2];
if (! $app->environment('testing') || ! $directory || dirname($directory) !== realpath(sys_get_temp_dir())
    || ! preg_match('/^wm-race-[a-f0-9]{16}$/D', basename($directory)) || ! in_array($worker, ['setup', 'one', 'two'], true)) {
    throw new RuntimeException('Se requiere un directorio de prueba aislado.');
}

$db = $directory.'/stock.sqlite';
config([
    'database.default' => 'sqlite',
    'database.connections.sqlite.database' => $db,
    'database.connections.sqlite.url' => null,
    'database.connections.sqlite.busy_timeout' => 3000,
    'session.driver' => 'array',
    'cache.default' => 'array',
]);
DB::purge('sqlite');
if ($worker === 'setup') {
    fclose(fopen($db, 'xb'));
    DB::statement('PRAGMA journal_mode=WAL');
    if (Artisan::call('migrate', ['--force' => true]) !== 0) {
        throw new RuntimeException(Artisan::output());
    }
    Product::create(['name' => 'Prueba simultánea', 'sku' => 'WM-RACE', 'category' => 'General', 'stock' => 5, 'minimum_stock' => 1]);

    exit(0);
}

session()->put('inventory_username', $worker);
$product = Product::where('sku', 'WM-RACE')->firstOrFail();
Product::retrieved(function () use ($directory, $worker) {
    touch($directory.'/'.$worker);
    $deadline = microtime(true) + 10;
    while (! is_file($directory.'/one') || ! is_file($directory.'/two')) {
        if (microtime(true) > $deadline) {
            throw new RuntimeException('No coincidieron las dos lecturas del saldo.');
        }
        usleep(10000);
    }
});
$request = Request::create('/movements', 'POST', [
    'product_id' => $product->id, 'type' => 'exit', 'quantity' => 4,
    'expected_stock' => 5, 'notes' => 'Prueba simultánea '.$worker,
]);
app(InventoryMovementController::class)->store($request);
if (session()->has('status')) {
    echo 'saved';
} elseif (session('errors')?->has('quantity')) {
    echo 'conflict';
} else {
    throw new RuntimeException('Respuesta de movimiento inesperada.');
}
