<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

/** Opt-in local QA only; never registered in normal application startup. */
class BrowserQaEnvironment
{
    public function __construct(public string $project, public string $run) {}

    private function canonical(string $path): string
    {
        if (! preg_match('~^(?:[A-Za-z]:[/\\\\]|/)~', $path) || preg_match('~(?:^|[/\\\\])\.\.(?:[/\\\\]|$)~', $path)) {
            throw new RuntimeException('QA paths must be absolute, without traversal.');
        }
        $resolved = realpath($path);
        if ($resolved === false || $this->normalize($path) !== $this->normalize($resolved) || is_link($path)) {
            throw new RuntimeException('QA path missing or aliased.');
        }

        return $this->normalize($resolved);
    }

    private function normalize(string $path): string
    {
        $path = rtrim(str_replace('\\', '/', $path), '/');

        return PHP_OS_FAMILY === 'Windows' ? strtolower($path) : $path;
    }

    public function prepareBootstrapCaches(): void
    {
        $this->verifyPaths();
        foreach (['APP_CONFIG_CACHE', 'APP_ROUTES_CACHE'] as $key) {
            if (getenv($key) || isset($_ENV[$key]) || isset($_SERVER[$key])) {
                throw new RuntimeException('External cache override rejected.');
            }
        }
        foreach (['APP_SERVICES_CACHE' => 'services.php', 'APP_PACKAGES_CACHE' => 'packages.php', 'APP_ROUTES_CACHE' => 'routes.php', 'APP_EVENTS_CACHE' => 'events.php'] as $key => $file) {
            $relative = substr(str_replace('\\', '/', $this->run), strlen(str_replace('\\', '/', $this->project)) + 1).'/cache/'.$file;
            $_ENV[$key] = $_SERVER[$key] = $relative;
        }
    }

    public function verifyPaths(): void
    {
        $project = $this->canonical($this->project);
        $run = $this->canonical($this->run);
        $allowed = $this->canonical($this->project.'/storage/logs/qa-runs');
        if (dirname($run) !== $allowed || is_file($this->project.'/bootstrap/cache/config.php')
            || is_file($this->run.'/config.php')) {
            throw new RuntimeException('QA requires an isolated run and uncached configuration.');
        }
        foreach (['database.sqlite', 'storage/app/private-documents', 'storage/app/private', 'storage/app/public',
            'storage/framework/views', 'storage/framework/sessions', 'storage/framework/cache/data', 'storage/logs', 'tmp', 'cache'] as $relative) {
            if ($this->canonical($this->run.'/'.$relative) !== $run.'/'.$relative) {
                throw new RuntimeException('QA resource escapes run directory.');
            }
        }
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->run, RecursiveDirectoryIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST) as $file) {
            $this->canonical($file->getPathname());
            if ($file->isFile() && (stat($file->getPathname())['nlink'] ?? 1) > 1) {
                throw new RuntimeException('QA hardlink rejected.');
            }
        }
        if ($run === $project || ! is_file($this->run.'/database.sqlite')) {
            throw new RuntimeException('Missing QA database.');
        }
    }

    public function configure(Application $app): void
    {
        $this->verifyPaths();
        if ($app->configurationIsCached()) {
            throw new RuntimeException('QA cached configuration rejected before bootstrap.');
        }
        $app->useStoragePath($this->run.'/storage');
        $app->afterBootstrapping(LoadConfiguration::class, function (Application $app): void {
            if ($app->configurationIsCached() || $app->bound('config_loaded_from_cache') && $app['config_loaded_from_cache']) {
                throw new RuntimeException('QA config cache rejected.');
            }
            $config = $app['config'];
            $config->set('app.env', 'local');
            $config->set('app.debug', false);
            $config->set('database.default', 'sqlite');
            $config->set('database.connections', ['sqlite' => ['driver' => 'sqlite', 'database' => $this->run.'/database.sqlite', 'prefix' => '', 'foreign_key_constraints' => true]]);
            $config->set('filesystems.default', 'local');
            $config->set('filesystems.disks', [
                'documents' => ['driver' => 'local', 'root' => $this->run.'/storage/app/private-documents', 'visibility' => 'private', 'serve' => false, 'throw' => true],
                'local' => ['driver' => 'local', 'root' => $this->run.'/storage/app/private', 'serve' => false],
                'public' => ['driver' => 'local', 'root' => $this->run.'/storage/app/public', 'serve' => false],
            ]);
            $config->set('session.driver', 'file');
            $config->set('session.files', $this->run.'/storage/framework/sessions');
            $config->set('cache.default', 'file');
            $config->set('cache.stores.file.path', $this->run.'/storage/framework/cache/data');
            $config->set('cache.stores.file.lock_path', $this->run.'/storage/framework/cache/data');
            $config->set('view.compiled', $this->run.'/storage/framework/views');
            $config->set('logging.default', 'single');
            $config->set('logging.channels.single.path', $this->run.'/storage/logs/laravel.log');
            $config->set('queue.default', 'sync');
            $this->verifyEffective($app);
        });
    }

    public function verifyEffective(Application $app): void
    {
        $this->verifyPaths();
        $config = $app['config'];
        if ($app->configurationIsCached() || $config->get('database.default') !== 'sqlite'
            || array_keys($config->get('database.connections')) !== ['sqlite']
            || $config->get('database.connections.sqlite.url') || $config->get('database.connections.sqlite.read') || $config->get('database.connections.sqlite.write')) {
            throw new RuntimeException('Unsafe effective QA database configuration.');
        }
        foreach (['database.connections.sqlite.database' => 'database.sqlite', 'filesystems.disks.documents.root' => 'storage/app/private-documents',
            'filesystems.disks.local.root' => 'storage/app/private', 'filesystems.disks.public.root' => 'storage/app/public',
            'session.files' => 'storage/framework/sessions', 'cache.stores.file.path' => 'storage/framework/cache/data',
            'cache.stores.file.lock_path' => 'storage/framework/cache/data', 'view.compiled' => 'storage/framework/views'] as $key => $relative) {
            if ($this->canonical((string) $config->get($key)) !== $this->canonical($this->run.'/'.$relative)) {
                throw new RuntimeException('Unsafe effective QA resource: '.$key);
            }
        }
        if ($config->get('session.driver') !== 'file' || $config->get('cache.default') !== 'file'
            || $config->get('filesystems.disks.documents.driver') !== 'local' || $config->get('filesystems.disks.documents.serve') !== false) {
            throw new RuntimeException('Unsafe QA driver.');
        }
    }
}
