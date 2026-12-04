<?php

namespace Tests\Feature;

use Illuminate\Filesystem\FilesystemManager;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use League\Flysystem\PathTraversalDetected;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\BrowserQaEnvironment;

class BrowserQaIsolationTest extends TestCase
{
    private string $project;

    private string $run;

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = dirname(__DIR__, 2).'/storage/framework/testing/qa-guard-'.bin2hex(random_bytes(6));
        $this->run = $this->project.'/storage/logs/qa-runs/run';
        foreach (['storage/app/private-documents', 'storage/app/private', 'storage/app/public', 'storage/framework/views', 'storage/framework/sessions',
            'storage/framework/cache/data', 'storage/logs', 'tmp', 'cache'] as $relative) {
            mkdir($this->run.'/'.$relative, 0700, true);
        }
        mkdir($this->project.'/database', 0700, true);
        mkdir($this->project.'/bootstrap/cache', 0700, true);
        mkdir($this->project.'/storage/app/private-documents', 0700, true);
        file_put_contents($this->project.'/database/database.sqlite', 'protected sentinel');
        file_put_contents($this->project.'/storage/app/private-documents/existing.pdf', 'protected document');
        touch($this->run.'/database.sqlite');
    }

    private function configured(): array
    {
        $guard = new BrowserQaEnvironment($this->project, $this->run);
        $app = new Application($this->project);
        $guard->configure($app);
        $app->bootstrapWith([LoadConfiguration::class]);

        return [$guard, $app];
    }

    public function test_safe_paths_and_both_document_types_write_only_inside_qa_storage(): void
    {
        [$guard, $app] = $this->configured();
        $guard->verifyEffective($app);
        $disk = (new FilesystemManager($app))->disk('documents');
        foreach (['curriculum', 'ratification_decree'] as $type) {
            $this->assertTrue($disk->put($type.'.pdf', '%PDF-1.4 QA'));
            $this->assertFileExists($this->run.'/storage/app/private-documents/'.$type.'.pdf');
            $this->assertFileDoesNotExist($this->project.'/storage/app/private-documents/'.$type.'.pdf');
            $disk->delete($type.'.pdf');
        }
        $this->assertSame('protected document', file_get_contents($this->project.'/storage/app/private-documents/existing.pdf'));
        $this->assertSame('protected sentinel', file_get_contents($this->project.'/database/database.sqlite'));
        $this->assertFalse(method_exists($guard, 'cleanup'), 'QA guard must not provide recursive deletion.');
        try {
            $disk->delete('../../../../../../app/private-documents/existing.pdf');
            $this->fail('Unsafe cleanup path accepted');
        } catch (PathTraversalDetected) {
            $this->assertSame('protected document', file_get_contents($this->project.'/storage/app/private-documents/existing.pdf'));
        }

    }

    public static function unsafeKeys(): array
    {
        return [['database.connections.sqlite.database', 'database/database.sqlite'],
            ['filesystems.disks.documents.root', 'storage/app/private-documents'],
            ['filesystems.disks.local.root', 'storage/app/private-documents'],
            ['session.files', 'storage/app/private-documents'],
            ['cache.stores.file.lock_path', 'storage/app/private-documents'],
            ['view.compiled', 'storage/app/private-documents']];
    }

    #[DataProvider('unsafeKeys')]
    public function test_effective_protected_resource_override_is_rejected_before_writes(string $key, string $relative): void
    {
        [$guard, $app] = $this->configured();
        $app['config']->set($key, $this->project.'/'.$relative);
        try {
            $guard->verifyEffective($app);
            $this->fail('Unsafe path accepted');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Unsafe effective QA resource', $exception->getMessage());
        }
        $this->assertSame('protected sentinel', file_get_contents($this->project.'/database/database.sqlite'));
        $this->assertSame('protected document', file_get_contents($this->project.'/storage/app/private-documents/existing.pdf'));
    }

    public function test_cached_configuration_is_rejected_without_executing_it(): void
    {
        $marker = $this->project.'/protected-marker';
        file_put_contents($this->project.'/bootstrap/cache/config.php', '<?php file_put_contents('.var_export($marker, true).', "unsafe"); return [];');
        try {
            (new BrowserQaEnvironment($this->project, $this->run))->verifyPaths();
            $this->fail('Cached configuration accepted');
        } catch (RuntimeException) {
            $this->assertFileDoesNotExist($marker);
        }
    }

    public function test_traversal_and_missing_paths_are_rejected(): void
    {
        foreach ([$this->project.'/storage/logs/qa-runs/../../../app/private-documents', $this->run.'/missing', 'relative/run'] as $path) {
            try {
                (new BrowserQaEnvironment($this->project, $path))->verifyPaths();
                $this->fail('Unsafe run accepted');
            } catch (RuntimeException) {
                $this->assertSame('protected sentinel', file_get_contents($this->project.'/database/database.sqlite'));
            }
        }
    }

    public function test_path_alias_to_protected_fixture_is_rejected(): void
    {
        $alias = $this->run.'/alias';
        if (PHP_OS_FAMILY === 'Windows') {
            $process = new Process(['cmd', '/c', 'mklink', '/J', str_replace('/', '\\', $alias), str_replace('/', '\\', $this->project.'/storage/app/private-documents')]);
            $process->mustRun();
        } else {
            symlink($this->project.'/storage/app/private-documents', $alias);
        }
        $this->expectException(RuntimeException::class);
        (new BrowserQaEnvironment($this->project, $this->run))->verifyPaths();
    }

    public function test_console_inspection_is_isolated_and_rejects_execution_commands(): void
    {
        $project = dirname(__DIR__, 2);
        $run = $project.'/storage/logs/qa-runs/console-test-'.bin2hex(random_bytes(6));
        foreach (['storage/app/private-documents', 'storage/app/private', 'storage/app/public', 'storage/framework/views',
            'storage/framework/sessions', 'storage/framework/cache/data', 'storage/logs', 'tmp', 'cache'] as $relative) {
            mkdir($run.'/'.$relative, 0700, true);
        }
        touch($run.'/database.sqlite');
        $before = hash_file('sha256', $run.'/database.sqlite');
        foreach (['package:discover', 'route:list', 'schedule:list'] as $command) {
            $process = new Process([PHP_BINARY, $project.'/tests/qa-console.php', $run, $command], $project);
            $process->mustRun();
            $this->assertSame($before, hash_file('sha256', $run.'/database.sqlite'));
            if ($command === 'schedule:list') {
                $this->assertStringContainsString('curriculum:send-monev-reminders', $process->getOutput());
                $this->assertStringContainsString('0 8 * * *', $process->getOutput());
            }
        }
        $this->assertFileExists($run.'/cache/packages.php');
        $process = new Process([PHP_BINARY, $project.'/tests/qa-console.php', $run, 'schedule:run'], $project);
        $process->run();
        $this->assertSame(1, $process->getExitCode());
        $this->assertSame($before, hash_file('sha256', $run.'/database.sqlite'));
        $process = new Process([PHP_BINARY, $project.'/tests/qa-console.php', $this->project.'/storage/app/private-documents', 'schedule:list'], $project);
        $process->run();
        $this->assertSame(1, $process->getExitCode());
        $this->assertSame('protected document', file_get_contents($this->project.'/storage/app/private-documents/existing.pdf'));
    }
}
