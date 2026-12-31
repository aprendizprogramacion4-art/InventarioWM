<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PDO;
use Tests\TestCase;

class InventoryDatabaseBackupTest extends TestCase
{
    private string $temporaryRoot;

    private string $databasePath;

    private string $backupDirectory;

    private ?PDO $walConnection = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->temporaryRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'inventariowm-backup-'.bin2hex(random_bytes(6));
        $this->databasePath = $this->temporaryRoot.DIRECTORY_SEPARATOR.'database.sqlite';
        $this->backupDirectory = $this->temporaryRoot.DIRECTORY_SEPARATOR.'backups';

        if (! mkdir($this->temporaryRoot, 0700, true) && ! is_dir($this->temporaryRoot)) {
            $this->fail('No se pudo crear el directorio temporal de pruebas.');
        }

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.url' => null,
            'database.connections.sqlite.database' => $this->databasePath,
            'inventory.backup_directory' => $this->backupDirectory,
            'inventory.backup_retention' => 14,
        ]);

        DB::purge('sqlite');

        $database = new PDO('sqlite:'.$this->databasePath, options: [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        $database->exec('CREATE TABLE products (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
        $database->exec("INSERT INTO products (id, name) VALUES (1, 'Producto de prueba')");
        $database = null;
    }

    protected function tearDown(): void
    {
        $this->walConnection = null;
        DB::purge('sqlite');

        if (isset($this->temporaryRoot) && is_dir($this->temporaryRoot)) {
            File::deleteDirectory($this->temporaryRoot);
        }

        parent::tearDown();
    }

    public function test_backup_creates_a_verified_snapshot_and_rotates_expired_copies(): void
    {
        $directory = $this->backupDirectory.' [tienda]';
        config(['inventory.backup_directory' => $directory]);
        mkdir($directory, 0700, true);

        $oldBackup = $directory.DIRECTORY_SEPARATOR.'inventariowm_20260101_000000_000000.sqlite';
        file_put_contents($oldBackup, 'copia antigua');

        $this->artisan('inventory:backup', ['--keep' => 1])
            ->assertExitCode(0);

        $backups = array_map(fn ($file) => $file->getPathname(), File::files($directory));

        $this->assertCount(1, $backups);
        $this->assertNotSame($oldBackup, $backups[0]);
        $this->assertFileDoesNotExist($oldBackup);
        $this->assertGreaterThan(0, filesize($backups[0]));

        if (DIRECTORY_SEPARATOR !== '\\') {
            $this->assertSame(0600, fileperms($backups[0]) & 0777);
        }

        $backup = new PDO('sqlite:'.$backups[0], options: [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);

        $this->assertSame(['ok'], $backup->query('PRAGMA integrity_check')->fetchAll(PDO::FETCH_COLUMN));
        $this->assertSame([], $backup->query('PRAGMA foreign_key_check')->fetchAll(PDO::FETCH_NUM));
        $this->assertSame(
            'Producto de prueba',
            $backup->query('SELECT name FROM products WHERE id = 1')->fetchColumn()
        );
        $backup = null;

        // Exercise a real restore into a separate SQLite file, not just opening
        // the generated backup in place.
        $restoredPath = $this->temporaryRoot.DIRECTORY_SEPARATOR.'restored.sqlite';
        $this->assertTrue(copy($backups[0], $restoredPath));

        $restored = new PDO('sqlite:'.$restoredPath, options: [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);

        $this->assertSame(['ok'], $restored->query('PRAGMA integrity_check')->fetchAll(PDO::FETCH_COLUMN));
        $this->assertSame(
            'Producto de prueba',
            $restored->query('SELECT name FROM products WHERE id = 1')->fetchColumn()
        );
        $restored = null;
    }

    public function test_backup_includes_committed_data_that_is_still_in_the_wal_file(): void
    {
        $this->walConnection = new PDO('sqlite:'.$this->databasePath, options: [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);

        $this->assertSame('wal', $this->walConnection->query('PRAGMA journal_mode=WAL')->fetchColumn());
        $this->walConnection->exec("INSERT INTO products (id, name) VALUES (2, 'Producto confirmado en WAL')");

        $walPath = $this->databasePath.'-wal';
        $this->assertFileExists($walPath);
        $this->assertGreaterThan(0, filesize($walPath));

        mkdir($this->backupDirectory, 0700, true);

        $this->artisan('inventory:backup')->assertExitCode(0);

        $backups = glob($this->backupDirectory.DIRECTORY_SEPARATOR.'inventariowm_*.sqlite') ?: [];
        $this->assertCount(1, $backups);

        $backup = new PDO('sqlite:'.$backups[0], options: [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);

        $this->assertSame(
            'Producto confirmado en WAL',
            $backup->query('SELECT name FROM products WHERE id = 2')->fetchColumn()
        );
        $this->assertSame(['ok'], $backup->query('PRAGMA integrity_check')->fetchAll(PDO::FETCH_COLUMN));
        $backup = null;
    }

    public function test_backup_rejects_databases_with_foreign_key_violations(): void
    {
        $this->artisan('inventory:backup')->assertExitCode(0);
        $previousFiles = scandir($this->backupDirectory);

        $database = new PDO('sqlite:'.$this->databasePath, options: [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        $database->exec('CREATE TABLE backup_suppliers (id INTEGER PRIMARY KEY)');
        $database->exec(<<<'SQL'
            CREATE TABLE backup_delivery_refs (
                id INTEGER PRIMARY KEY,
                supplier_id INTEGER NOT NULL,
                FOREIGN KEY (supplier_id) REFERENCES backup_suppliers(id)
            )
        SQL);
        $database->exec('INSERT INTO backup_delivery_refs (id, supplier_id) VALUES (1, 999)');
        $database = null;

        $this->artisan('inventory:backup', ['--keep' => 1])->assertExitCode(1);

        $this->assertSame($previousFiles, scandir($this->backupDirectory));
    }

    public function test_backup_skips_a_locked_directory_and_can_run_after_the_lock_is_released(): void
    {
        mkdir($this->backupDirectory, 0700, true);
        $lock = fopen($this->backupDirectory.DIRECTORY_SEPARATOR.'.inventariowm-backup.lock', 'c');

        try {
            $this->assertTrue(flock($lock, LOCK_EX | LOCK_NB));

            $this->artisan('inventory:backup')
                ->expectsOutput('Ya hay una copia de seguridad en curso o no se pudo bloquear su carpeta.')
                ->assertExitCode(1);

            $this->assertSame([], File::files($this->backupDirectory));
        } finally {
            fclose($lock);
        }

        $this->artisan('inventory:backup')->assertExitCode(0);
        $this->assertCount(1, File::files($this->backupDirectory));
    }

    public function test_backups_created_at_the_same_time_have_distinct_names(): void
    {
        $this->freezeTime(function (): void {
            $this->artisan('inventory:backup', ['--keep' => 2])->assertExitCode(0);
            $this->artisan('inventory:backup', ['--keep' => 2])->assertExitCode(0);
        });

        $this->assertCount(2, File::files($this->backupDirectory));
    }

    public function test_failed_trial_restore_keeps_the_previous_backup_and_cleans_temporary_files(): void
    {
        $this->artisan('inventory:backup')->assertSuccessful();
        $before = scandir($this->backupDirectory);
        DB::statement('DROP TABLE products');
        $this->artisan('inventory:backup', ['--keep' => 1])->assertFailed();
        $this->assertSame($before, scandir($this->backupDirectory));
    }

    public function test_backup_rejects_an_in_memory_database(): void
    {
        config(['database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');

        $this->artisan('inventory:backup')
            ->assertExitCode(1);
    }

    public function test_backup_rejects_invalid_retention_values(): void
    {
        $this->artisan('inventory:backup', ['--keep' => 0])
            ->assertExitCode(1);
    }
}
