<?php

/** Local browser QA launcher; requires a pre-created disposable run directory. */
require dirname(__DIR__).'/vendor/autoload.php';

use Symfony\Component\Process\Process;
use Tests\BrowserQaEnvironment;

try {
    $project = dirname(__DIR__);
    $run = $argv[1] ?? '';
    (new BrowserQaEnvironment($project, $run))->verifyPaths();
    foreach (['APP_CONFIG_CACHE', 'APP_ROUTES_CACHE'] as $key) {
        if (getenv($key)) {
            throw new RuntimeException('External QA cache override rejected.');
        }
    }
    $process = new Process([PHP_BINARY, '-d', 'upload_tmp_dir='.$run.'/tmp', '-d', 'sys_temp_dir='.$run.'/tmp',
        '-S', '127.0.0.1:8129', '-t', $project.'/public', __DIR__.'/browser-qa-router.php'], $project, ['SIMKUR_QA_ROOT' => $run]);
    $process->setTimeout(null);
    exit($process->run(function (string $type, string $buffer): void {
        echo $buffer;
    }));
} catch (Throwable $exception) {
    fwrite(STDERR, 'QA startup rejected: '.$exception->getMessage().PHP_EOL);
    exit(1);
}
