<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use PDO;

class StartInventoryTest extends Command
{
    protected $signature = 'inventory:test {--host=127.0.0.1 : Dirección donde escuchar} {--port=8010 : Puerto HTTP para la prueba}';

    protected $description = 'Inicia Inventario WM con una base de datos vacía e independiente';

    public function handle(): int
    {
        $port = filter_var($this->option('port'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);

        if ($port === false) {
            $this->error('Indica un puerto entre 1 y 65535.');

            return self::FAILURE;
        }

        $id = Str::uuid()->toString();
        $root = storage_path('app/private/test-runs');
        $storage = $root.'/'.$id;
        $database = $storage.'/inventory.sqlite';
        $views = $storage.'/framework/views';

        File::ensureDirectoryExists($root, 0700);

        if (! File::makeDirectory($storage, 0700, force: true) || ! touch($database)) {
            $this->error('No se pudo crear la base de datos de pruebas.');

            return self::FAILURE;
        }

        foreach ([$views, $storage.'/framework/cache/data', $storage.'/framework/sessions', $storage.'/logs'] as $directory) {
            File::ensureDirectoryExists($directory, 0700);
        }

        $username = 'admin-prueba';
        $password = Str::random(20);
        $environment = [
            'APP_ENV' => 'inventory-test',
            'APP_DEBUG' => 'false',
            'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
            'APP_PREVIOUS_KEYS' => '',
            'APP_CONFIG_CACHE' => $storage.'/config.php',
            'LARAVEL_STORAGE_PATH' => $storage,
            'VIEW_COMPILED_PATH' => $views,
            'DB_CONNECTION' => 'sqlite',
            'DB_URL' => '',
            'DB_DATABASE' => $database,
            'SESSION_DRIVER' => 'file',
            'SESSION_COOKIE' => 'inventariowm_test_'.$id,
            'SESSION_DOMAIN' => '',
            'CACHE_STORE' => 'file',
            'HASH_DRIVER' => 'bcrypt',
            'INVENTORY_ADMIN_USERNAME' => $username,
            'INVENTORY_ADMIN_PASSWORD_HASH' => password_hash($password, PASSWORD_BCRYPT),
        ];

        $artisan = [PHP_BINARY, base_path('artisan')];
        $output = fn ($type, $line) => $this->output->write($line);
        $migration = Process::path(base_path())->env($environment)->forever()
            ->run([...$artisan, 'migrate', '--database=sqlite', '--no-interaction'], $output);

        if ($migration->failed()) {
            return self::FAILURE;
        }

        // The catalog migration creates General for regular installations.
        $testConnection = new PDO('sqlite:'.$database);
        $testConnection->exec("DELETE FROM categories WHERE name = 'General'");
        $testConnection = null;

        $this->info('Base de pruebas lista.');
        $this->line('Usuario: '.$username);
        $this->line('Contraseña temporal: '.$password);

        return Process::path(base_path())->env($environment)->forever()->run([
            ...$artisan, 'serve', '--host='.$this->option('host'), '--port='.$port, '--tries=1', '--no-reload',
        ], $output)->exitCode() ?? self::FAILURE;
    }
}
