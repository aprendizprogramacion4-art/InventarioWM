<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use PDO;
use RuntimeException;
use Throwable;

class PrepareRestore extends Command
{
    protected $signature = 'inventory:restore {copy : Nombre de la copia privada} {--prepare : Crear una base separada tras verificar}';

    protected $description = 'Verifica una copia SQLite y permite restaurarla en un archivo nuevo sin tocar la base activa';

    public function handle(): int
    {
        $name = (string) $this->argument('copy');
        $source = config('inventory.backup_directory').DIRECTORY_SEPARATOR.$name;
        if (! preg_match('/^inventariowm_\d{8}_\d{6}_\d{6}_[a-f0-9]{16}\.sqlite$/D', $name)
            || is_link($source) || ! is_file($source) || ! is_readable($source)) {
            $this->error('Selecciona el nombre exacto de una copia privada disponible.');

            return self::FAILURE;
        }

        $target = storage_path('app/private/restored/'.bin2hex(random_bytes(16)).'.sqlite');
        $keep = false;
        try {
            File::ensureDirectoryExists(dirname($target), 0700);
            if (! touch($target) || ! chmod($target, 0600) || ! copy($source, $target) || ! chmod($target, 0600)) {
                throw new RuntimeException;
            }
            $db = new PDO('sqlite:'.$target);
            $db->exec('PRAGMA trusted_schema=OFF');
            $db->exec('PRAGMA query_only=ON');
            if ($db->query('PRAGMA integrity_check')->fetchAll(PDO::FETCH_COLUMN) !== ['ok']
                || $db->query('PRAGMA foreign_key_check')->fetch() !== false) {
                throw new RuntimeException;
            }
            $tables = $db->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_COLUMN);
            if (array_diff(['migrations', 'products', 'inventory_movements', 'users', 'purchase_orders', 'purchase_order_items', 'workspace_accesses'], $tables)) {
                throw new RuntimeException;
            }
            $known = array_keys(app('migrator')->getMigrationFiles(database_path('migrations')));
            $ran = $db->query('SELECT migration FROM migrations')->fetchAll(PDO::FETCH_COLUMN);
            if (! $ran || array_diff($ran, $known)) {
                throw new RuntimeException;
            }
            $this->info('Copia verificada. Productos · '.$db->query('SELECT COUNT(*) FROM products')->fetchColumn());
            $this->line('Migraciones pendientes · '.count(array_diff($known, $ran)));
            if ($this->option('prepare')) {
                $keep = true;
                $this->line('Base restaurada independiente · '.$target);
                $this->warn('Usa inventory:doctor en la copia y renueva las sesiones antes de ponerla en servicio.');
            }

            return self::SUCCESS;
        } catch (Throwable) {
            $this->error('No se pudo verificar la copia. La base activa sigue intacta.');

            return self::FAILURE;
        } finally {
            unset($db);
            if (! $keep && is_file($target)) {
                unlink($target);
            }
        }
    }
}
