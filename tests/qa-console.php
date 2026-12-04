<?php

/** Isolated inspection/package discovery only; never invoke normal Artisan for QA. */
require dirname(__DIR__).'/vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\ConsoleOutput;
use Tests\BrowserQaEnvironment;

try {
    if (PHP_SAPI !== 'cli' || ! in_array($argv[2] ?? '', ['schedule:list', 'route:list', 'package:discover'], true)) {
        throw new RuntimeException('Only QA inspection and package discovery commands are allowed.');
    }
    $project = dirname(__DIR__);
    $guard = new BrowserQaEnvironment($project, $argv[1] ?? '');
    $guard->prepareBootstrapCaches();
    $app = require $project.'/bootstrap/app.php';
    $guard->configure($app);
    $kernel = $app->make(Kernel::class);
    $kernel->bootstrap();
    $guard->verifyEffective($app);
    $input = new ArgvInput([$argv[0], ...array_slice($argv, 2), '--no-interaction']);
    $status = $kernel->handle($input, new ConsoleOutput);
    $kernel->terminate($input, $status);
    exit($status);
} catch (Throwable $exception) {
    fwrite(STDERR, 'QA console rejected: '.$exception->getMessage().PHP_EOL);
    exit(1);
}
