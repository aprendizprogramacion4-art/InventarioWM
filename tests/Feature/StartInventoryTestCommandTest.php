<?php

namespace Tests\Feature;

use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use PDO;
use Tests\TestCase;

class StartInventoryTestCommandTest extends TestCase
{
    private string $testStorage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->testStorage = sys_get_temp_dir().DIRECTORY_SEPARATOR.'inventario-test-'.Str::uuid();
        File::ensureDirectoryExists($this->testStorage);
        $this->app->useStoragePath($this->testStorage);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->testStorage);

        parent::tearDown();
    }

    public function test_each_run_uses_a_new_database_and_its_own_session(): void
    {
        $regularDatabase = $this->testStorage.'/regular.sqlite';
        File::put($regularDatabase, 'inventario existente');
        config(['database.connections.sqlite.database' => $regularDatabase]);

        $processes = [];
        Process::fake(function (PendingProcess $process) use (&$processes) {
            $processes[] = $process;

            if (in_array('migrate', $process->command, true)) {
                $database = new PDO('sqlite:'.$process->environment['DB_DATABASE']);
                $database->exec('CREATE TABLE categories (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL)');
                $database->exec("INSERT INTO categories (name) VALUES ('General')");
            }

            return Process::result();
        });

        $this->artisan('inventory:test')->expectsOutput('Usuario: admin-prueba')->assertSuccessful();
        $this->artisan('inventory:test', ['--port' => 8011])->assertSuccessful();

        $this->assertCount(4, $processes);
        $first = $processes[0]->environment;
        $second = $processes[2]->environment;

        $this->assertSame('inventory-test', $first['APP_ENV']);
        $this->assertSame('', $first['DB_URL']);
        $this->assertSame('true', $first['DB_FOREIGN_KEYS']);
        $this->assertStringStartsWith($this->testStorage.'/app/private/test-runs/', $first['DB_DATABASE']);
        $this->assertFileExists($first['DB_DATABASE']);
        $this->assertFileExists($second['DB_DATABASE']);
        $this->assertNotSame($first['DB_DATABASE'], $second['DB_DATABASE']);
        $this->assertNotSame($first['SESSION_COOKIE'], $second['SESSION_COOKIE']);
        $this->assertSame($first, $processes[1]->environment);
        $this->assertSame($second, $processes[3]->environment);
        $this->assertContains('--port=8011', $processes[3]->command);
        $this->assertSame('inventario existente', File::get($regularDatabase));

        $database = new PDO('sqlite:'.$second['DB_DATABASE']);
        $this->assertSame(0, (int) $database->query('SELECT COUNT(*) FROM categories')->fetchColumn());
    }

    public function test_prepare_only_runs_real_migrations_and_leaves_every_business_table_empty(): void
    {
        $this->artisan('inventory:test', ['--prepare-only' => true])
            ->expectsOutputToContain('Archivo: ')
            ->doesntExpectOutputToContain('Contraseña temporal')
            ->assertSuccessful();

        $files = File::glob($this->testStorage.'/app/private/test-runs/*/inventory.sqlite');
        $this->assertCount(1, $files);
        $database = new PDO('sqlite:'.$files[0]);
        $tables = $database->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' AND name <> 'migrations'")
            ->fetchAll(PDO::FETCH_COLUMN);

        $this->assertContains('products', $tables);
        $this->assertContains('users', $tables);
        $this->assertContains('inventory_movements', $tables);
        foreach ($tables as $table) {
            $this->assertSame(0, $database->query('SELECT COUNT(*) FROM '.$database->quote($table))->fetchColumn(), $table);
        }

        $database->exec("INSERT INTO categories (name) VALUES ('Prueba')");
        $this->assertSame('1', $database->lastInsertId());
    }

    public function test_invalid_relations_prevent_starting_the_test_server(): void
    {
        Process::fake(function (PendingProcess $process) {
            $database = new PDO('sqlite:'.$process->environment['DB_DATABASE']);
            $database->exec('PRAGMA foreign_keys = OFF');
            $database->exec('CREATE TABLE categories (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL)');
            $database->exec('CREATE TABLE products (category_id INTEGER REFERENCES categories(id))');
            $database->exec('INSERT INTO products VALUES (999)');

            return Process::result();
        });

        $this->artisan('inventory:test')
            ->expectsOutputToContain('no superó la verificación')
            ->assertFailed();

        Process::assertRanTimes(fn (PendingProcess $process) => true, 1);
    }

    public function test_migration_failure_does_not_start_the_test_server(): void
    {
        Process::fake(fn () => Process::result(exitCode: 1));

        $this->artisan('inventory:test')->assertFailed();

        Process::assertRanInOrder([
            fn (PendingProcess $process): bool => in_array('migrate', $process->command, true),
        ]);
    }
}
