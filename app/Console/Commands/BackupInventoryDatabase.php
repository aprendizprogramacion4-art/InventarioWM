<?php

namespace App\Console\Commands;

use FilesystemIterator;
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

        $backupDirectory = realpath($backupDirectory);

        if ($backupDirectory === false || ! is_writable($backupDirectory)) {
            $this->error('La carpeta de copias de seguridad no tiene permisos de escritura.');

            return self::FAILURE;
        }

        $lock = @fopen($backupDirectory.DIRECTORY_SEPARATOR.'.inventariowm-backup.lock', 'c');

        if ($lock === false) {
            $this->error('No se pudo abrir el bloqueo de la carpeta de copias de seguridad.');

            return self::FAILURE;
        }

        try {
            if (! flock($lock, LOCK_EX | LOCK_NB)) {
                $this->error('Ya hay una copia de seguridad en curso o no se pudo bloquear su carpeta.');

                return self::FAILURE;
            }

            $backupPath = $this->createVerifiedBackup($connection->getPdo(), $backupDirectory);
            $retained = $this->rotateBackups($backupDirectory, $backupPath, $keep);
        } catch (Throwable $exception) {
            $this->error('No se pudo completar la copia de seguridad: '.$exception->getMessage());

            return self::FAILURE;
        } finally {
            fclose($lock);
        }

        $this->info('Copia de seguridad creada y verificada correctamente.');
        $this->line('Restauración temporal y reversión de escritura comprobadas.');
        $this->line('Archivo: '.$backupPath);
        $this->line('Copias conservadas: '.$retained);

        return self::SUCCESS;
    }

    private function createVerifiedBackup(PDO $pdo, string $backupDirectory): string
    {
        // tempnam creates a private file and VACUUM INTO accepts an empty destination.
        $temporaryPath = @tempnam($backupDirectory, '.inventariowm-');

        if ($temporaryPath === false) {
            throw new RuntimeException('No se pudo crear un archivo temporal para la copia.');
        }

        try {
            if (realpath(dirname($temporaryPath)) !== $backupDirectory) {
                throw new RuntimeException('No se pudo crear un archivo temporal en la carpeta de copias.');
            }

            $quotedPath = $pdo->quote($temporaryPath);

            if (! is_string($quotedPath)) {
                throw new RuntimeException('No se pudo preparar la ruta de destino de la copia.');
            }

            // VACUUM INTO includes committed data that may still be in the WAL file.
            $pdo->exec('VACUUM INTO '.$quotedPath);
            clearstatcache(true, $temporaryPath);

            if ((filesize($temporaryPath) ?: 0) < 1) {
                throw new RuntimeException('El archivo de respaldo quedó vacío.');
            }

            $this->verifyBackup($temporaryPath);
            $this->testRecovery($temporaryPath, $backupDirectory);

            $filename = 'inventariowm_'.now()->format('Ymd_His_u').'_'.bin2hex(random_bytes(8)).'.sqlite';
            $backupPath = $backupDirectory.DIRECTORY_SEPARATOR.$filename;

            if (! @rename($temporaryPath, $backupPath)) {
                throw new RuntimeException('No se pudo guardar la copia de seguridad verificada.');
            }

            return $backupPath;
        } finally {
            if (is_file($temporaryPath)) {
                @unlink($temporaryPath);
            }
        }
    }

    private function verifyBackup(string $temporaryPath): void
    {
        $verification = new PDO('sqlite:'.$temporaryPath, options: [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);

        if ($verification->query('PRAGMA integrity_check')->fetchAll(PDO::FETCH_COLUMN) !== ['ok']) {
            throw new RuntimeException('La verificación completa de integridad de la copia no fue satisfactoria.');
        }

        if ($verification->query('PRAGMA foreign_key_check')->fetch(PDO::FETCH_NUM) !== false) {
            throw new RuntimeException('La copia contiene relaciones entre tablas que no son válidas.');
        }
    }

    private function testRecovery(string $snapshot, string $directory): void
    {
        $path = @tempnam($directory, '.wm-restore-');
        if ($path === false) {
            throw new RuntimeException('No se pudo reservar espacio para probar la recuperación.');
        }

        try {
            if (realpath(dirname($path)) !== $directory || ! copy($snapshot, $path)
                || ! hash_equals(hash_file('sha256', $snapshot), hash_file('sha256', $path))) {
                throw new RuntimeException('La restauración temporal no coincide con la copia.');
            }

            $restored = new PDO('sqlite:'.$path, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $restored->query('SELECT id FROM products LIMIT 1')->closeCursor();
            $restored->beginTransaction();
            $restored->exec('CREATE TABLE wm_restore_probe (id INTEGER PRIMARY KEY)');
            $restored->exec('INSERT INTO wm_restore_probe VALUES (1)');
            $restored->rollBack();
            if ((int) $restored->query("SELECT COUNT(*) FROM sqlite_master WHERE name = 'wm_restore_probe'")->fetchColumn() !== 0) {
                throw new RuntimeException('No se pudo revertir la prueba de escritura.');
            }
        } finally {
            unset($restored);
            foreach (['-wal', '-shm', '-journal', ''] as $suffix) {
                if (is_file($path.$suffix) && ! @unlink($path.$suffix)) {
                    $this->warn('Revisa los archivos temporales de recuperación en la carpeta privada.');
                }
            }
        }
    }

    private function rotateBackups(string $backupDirectory, string $backupPath, int $keep): int
    {
        $filename = basename($backupPath);
        $previousBackups = [];

        foreach (new FilesystemIterator($backupDirectory) as $file) {
            $name = $file->getFilename();

            if ($name !== $filename && str_starts_with($name, 'inventariowm_') && str_ends_with($name, '.sqlite') && $file->isFile()) {
                $previousBackups[] = $name;
            }
        }

        sort($previousBackups, SORT_STRING);

        $removed = 0;
        $expiredBackups = array_slice($previousBackups, 0, max(0, count($previousBackups) - ($keep - 1)));

        foreach ($expiredBackups as $expiredBackup) {
            if (@unlink($backupDirectory.DIRECTORY_SEPARATOR.$expiredBackup)) {
                $removed++;
            } else {
                $this->warn('No se pudo eliminar una copia antigua: '.$expiredBackup);
            }
        }

        return 1 + count($previousBackups) - $removed;
    }
}
