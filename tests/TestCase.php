<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Never load or change the installation's private profiles in a feature test.
        Storage::fake('local');
    }

    public function createApplication(): Application
    {
        $app = parent::createApplication();

        // Cached configuration can override phpunit.xml. Check before RefreshDatabase runs.
        $config = $app['config'];
        if (! $app->environment('testing')
            || $config->get('database.default') !== 'sqlite'
            || $config->get('database.connections.sqlite.driver') !== 'sqlite'
            || $config->get('database.connections.sqlite.database') !== ':memory:'
            || $config->get('database.connections.sqlite.url')) {
            throw new RuntimeException(
                'Pruebas detenidas para proteger los datos. Se requiere SQLite en memoria en el entorno testing. Revisa phpunit.xml y ejecuta php artisan config:clear.'
            );
        }

        return $app;
    }
}
