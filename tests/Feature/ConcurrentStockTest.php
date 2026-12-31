<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use PDO;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ConcurrentStockTest extends TestCase
{
    public function test_concurrent_exits_cannot_spend_the_same_units_twice(): void
    {
        $dir = sys_get_temp_dir().'/wm-race-'.bin2hex(random_bytes(8));
        $this->assertTrue(mkdir($dir, 0700));
        $process = fn ($role) => new Process([PHP_BINARY, base_path('tests/Fixtures/stock-worker.php'), $dir, $role], base_path(), [
            'APP_ENV' => 'testing', 'APP_CONFIG_CACHE' => $dir.'/config.php', 'DB_DATABASE' => ':memory:', 'DB_URL' => false,
        ]);
        $workers = [$process('one'), $process('two')];
        try {
            $process('setup')->mustRun();
            foreach ($workers as $worker) {
                $worker->start();
            }
            $results = [];
            foreach ($workers as $worker) {
                $this->assertSame(0, $worker->wait(), $worker->getErrorOutput().$worker->getOutput());
                $results[] = trim($worker->getOutput());
            }
            $this->assertEqualsCanonicalizing(['saved', 'conflict'], $results);
            $db = new PDO('sqlite:'.$dir.'/stock.sqlite');
            $this->assertSame(1, (int) $db->query("SELECT stock FROM products WHERE sku = 'WM-RACE'")->fetchColumn());
            $this->assertSame([[5, 1, 4]], $db->query("SELECT stock_before, stock_after, quantity FROM inventory_movements WHERE type = 'exit'")->fetchAll(PDO::FETCH_NUM));
        } finally {
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop();
                }
            }
            unset($db);
            File::deleteDirectory($dir);
        }
    }
}
