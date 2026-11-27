<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\ConfigurationUrlParser;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $app = require dirname(__DIR__).'/bootstrap/app.php';
        $this->traitsUsedByTest = class_uses_recursive(static::class);
        $app->afterBootstrapping(LoadConfiguration::class, function (Application $app): void {
            $this->requireIsolatedDatabase($app);
            // The default suite supports only SQLite in-memory; named production connections are unavailable.
            $app['config']->set('database.connections', ['sqlite' => $app['config']['database.connections.sqlite']]);
        });
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function requireIsolatedDatabase(Application $app): void
    {
        $connection = $app['config']['database.connections.sqlite'] ?? [];
        $effective = (new ConfigurationUrlParser)->parseConfiguration($connection);
        if ($app->configurationIsCached() || ($app->bound('config_loaded_from_cache') && $app['config_loaded_from_cache'])
            || ! $app->environment('testing') || $app['config']['database.default'] !== 'sqlite'
            || ($connection['database'] ?? null) !== ':memory:'
            || ($effective['driver'] ?? null) !== 'sqlite' || ($effective['database'] ?? null) !== ':memory:'
            || isset($effective['read']) || isset($effective['write'])) {
            throw new RuntimeException('Tests require testing environment and SQLite :memory: without config cache. Clear config cache before running tests.');
        }
    }
}
