<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;
use Throwable;

class BackupInventoryDatabase extends Command
{
    protected $signature = 'inventory:backup {--keep= : Número de copias que se conservarán (entre 1 y 365)}';

    protected $description = 'Crea y verifica una copia privada de la base de datos SQLite del inventario';

    public function handle(): int
    {
        $connection = DB::connection();

        if ($connection->getDriverName() !== 'sqlite') {
            $this->error('Este comando está preparado para bases de datos SQLite.');

            return self::FAILURE;
        }

        $databasePath = (string) $connection->getDatabaseName();

        if (
            $databasePath === ''
            || $databasePath === ':memory:'
            || str_contains($databasePath, 'mode=memory')
        ) {
            $this->error('No se puede respaldar una base SQLite en memoria. Configura una base de datos en archivo.');

            return self::FAILURE;
        }

        $absoluteDatabasePath = realpath($databasePath);

        if ($absoluteDatabasePath === false) {
            $absoluteDatabasePath = realpath(base_path($databasePath));
        }

        if (
            $absoluteDatabasePath === false
            || ! is_file($absoluteDatabasePath)
            || ! is_readable($absoluteDatabasePath)
        ) {
            $this->error('No se encontró un archivo SQLite legible para respaldar.');

            return self::FAILURE;
        }

        $keepOption = $this->option('keep');
        $keep = $keepOption === null
            ? (int) config('inventory.backup_retention', 14)
            : filter_var($keepOption, FILTER_VALIDATE_INT);

        if (! is_int($keep) || $keep < 1 || $keep > 365) {
            $this->error('El número de copias debe ser un entero entre 1 y 365.');

            return self::FAILURE;
        }

        $backupDirectory = rtrim(
            (string) config('inventory.backup_directory', storage_path('app/private/backups')),
            DIRECTORY_SEPARATOR
        );

        if ($backupDirectory === '') {
            $this->error('La carpeta de copias de seguridad no está configurada.');

            return self::FAILURE;
        }

        if (
            ! is_dir($backupDirectory)
            && @mkdir($backupDirectory, 0700, true) === false
            && ! is_dir($backupDirectory)
        ) {
            $this->error('No se pudo crear la carpeta privada de copias de seguridad.');

            return self::FAILURE;
        }

        if (! is_writable($backupDirectory)) {
            $this->error('La carpeta de copias de seguridad no tiene permisos de escritura.');

            return self::FAILURE;
        }

        $filename = 'inventariowm_'.now()->format('Ymd_His_u').'.sqlite';
        $backupPath = $backupDirectory.DIRECTORY_SEPARATOR.$filename;
        $pdo = $connection->getPdo();
        $quotedBackupPath = $pdo->quote($backupPath);

        if (! is_string($quotedBackupPath)) {
            $this->error('No se pudo preparar la ruta de destino de la copia.');

            return self::FAILURE;
        }

        try {
            // VACUUM INTO creates a consistent SQLite snapshot, including committed
            // data that may still be present in the WAL file.
            $pdo->exec('VACUUM INTO '.$quotedBackupPath);

            if (! is_file($backupPath) || (filesize($backupPath) ?: 0) < 1) {
                throw new RuntimeException('El archivo de respaldo quedó vacío o no se creó.');
            }

            $verification = new PDO('sqlite:'.$backupPath, options: [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ]);
            $integrityResults = $verification->query('PRAGMA integrity_check')->fetchAll(PDO::FETCH_COLUMN);
            $foreignKeyViolations = $verification->query('PRAGMA foreign_key_check')->fetchAll(PDO::FETCH_NUM);
            $verification = null;

            if ($integrityResults !== ['ok']) {
                throw new RuntimeException('La verificación completa de integridad de la copia no fue satisfactoria.');
            }

            if ($foreignKeyViolations !== []) {
                throw new RuntimeException('La copia contiene relaciones entre tablas que no son válidas.');
            }

            // Backups contain business data; limit access to the current OS user.
            if (DIRECTORY_SEPARATOR !== '\\') {
                @chmod($backupPath, 0600);
            }
        } catch (Throwable $exception) {
            if (is_file($backupPath)) {
                @unlink($backupPath);
            }

            $this->error('No se pudo crear o verificar la copia de seguridad: '.$exception->getMessage());

            return self::FAILURE;
        }

        $backups = glob($backupDirectory.DIRECTORY_SEPARATOR.'inventariowm_*.sqlite') ?: [];
        sort($backups, SORT_STRING);

        $removed = 0;
        $expiredBackups = array_slice($backups, 0, max(0, count($backups) - $keep));

        foreach ($expiredBackups as $expiredBackup) {
            if ($expiredBackup !== $backupPath && @unlink($expiredBackup)) {
                $removed++;
            } elseif ($expiredBackup !== $backupPath) {
                $this->warn('No se pudo eliminar una copia antigua: '.basename($expiredBackup));
            }
        }

        $this->info('Copia de seguridad creada y verificada correctamente.');
        $this->line('Archivo: storage/app/private/backups/'.$filename);
        $this->line('Copias conservadas: '.(count($backups) - $removed));

        return self::SUCCESS;
    }
}
