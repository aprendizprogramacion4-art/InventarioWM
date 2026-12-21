<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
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
