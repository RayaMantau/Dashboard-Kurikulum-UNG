<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class TestDatabaseIsolationTest extends TestCase
{
    public static function configurations(): array
    {
        return [
            'memory allowed' => ['memory', true],
            'persistent SQLite rejected' => ['file', false],
            'production rejected' => ['production', false],
            'cached development config rejected' => ['cached', false],
            'URL override rejected' => ['url', false],
        ];
    }

    #[DataProvider('configurations')]
    public function test_guard_precedes_refresh_database_and_preserves_disposable_data(string $scenario, bool $allowed): void
    {
        $directory = storage_path('framework/testing/isolation-'.bin2hex(random_bytes(8)));
        mkdir($directory, 0700, true);
        $database = $directory.'/disposable.sqlite';
        $pdo = new PDO('sqlite:'.$database);
        $pdo->exec("CREATE TABLE sentinel (value TEXT); INSERT INTO sentinel VALUES ('must survive')");
        $pdo = null;
        $before = hash_file('sha256', $database);
        $cache = $directory.'/config.php';
        if ($scenario === 'cached') {
            file_put_contents($cache, '<?php return '.var_export([
                'app' => ['env' => 'testing', 'timezone' => 'Asia/Makassar'],
                'database' => ['default' => 'sqlite', 'connections' => ['sqlite' => ['driver' => 'sqlite', 'database' => $database]]],
            ], true).';');
        }
        $probe = <<<'PHP'
require getenv('PROJECT_ROOT').'/vendor/autoload.php';
$probe = new class('probe') extends \Tests\TestCase {
    use \Illuminate\Foundation\Testing\RefreshDatabase;
    public function probe(): void {}
    public function refreshDatabase(): void { file_put_contents(getenv('GUARD_MARKER'), 'RefreshDatabase reached'); }
    public function runProbe(): void { $this->setUp(); }
};
try { $probe->runProbe(); echo 'SAFE'; } catch (\RuntimeException $error) { echo $error->getMessage(); exit(23); }
PHP;
        $process = new Process([PHP_BINARY, '-r', $probe], base_path(), [
            'PROJECT_ROOT' => base_path(), 'GUARD_MARKER' => $directory.'/refresh-marker',
            'APP_ENV' => $scenario === 'production' ? 'production' : 'testing',
            'APP_CONFIG_CACHE' => str_replace(base_path().DIRECTORY_SEPARATOR, '', $cache),
            'DB_CONNECTION' => $scenario === 'production' ? 'mysql' : 'sqlite',
            'DB_DATABASE' => $scenario === 'file' ? $database : ':memory:',
            'DB_URL' => $scenario === 'url' ? 'sqlite://localhost/'.$database : '',
            'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array',
        ]);
        try {
            $process->run();
            $this->assertSame($allowed ? 0 : 23, $process->getExitCode(), $process->getOutput().$process->getErrorOutput());
            $this->assertSame($allowed, file_exists($directory.'/refresh-marker'));
            $this->assertStringContainsString($allowed ? 'SAFE' : 'SQLite :memory:', $process->getOutput());
            $this->assertSame($before, hash_file('sha256', $database));
            $pdo = new PDO('sqlite:'.$database);
            $this->assertSame('must survive', $pdo->query('SELECT value FROM sentinel')->fetchColumn());
            $pdo = null;
        } finally {
            foreach (glob($directory.'/*') as $file) {
                unlink($file);
            }
            rmdir($directory);
        }
    }

    public function test_unused_production_connections_are_not_available_to_the_default_suite(): void
    {
        $this->assertSame(['sqlite'], array_keys(config('database.connections')));
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }
}
