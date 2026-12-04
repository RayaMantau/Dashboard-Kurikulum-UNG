<?php

/** Start with php -d upload_tmp_dir=<run>/tmp -d sys_temp_dir=<run>/tmp -S 127.0.0.1:<port> -t public tests/browser-qa-router.php */
require dirname(__DIR__).'/vendor/autoload.php';

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Tests\BrowserQaEnvironment;

try {
    if (PHP_SAPI !== 'cli-server' || ! in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
        throw new RuntimeException('QA router is loopback only.');
    }
    $project = dirname(__DIR__);
    $run = getenv('SIMKUR_QA_ROOT') ?: '';
    $guard = new BrowserQaEnvironment($project, $run);
    $guard->prepareBootstrapCaches();
    foreach (['upload_tmp_dir', 'sys_temp_dir'] as $key) {
        if (realpath(ini_get($key)) !== realpath($run.'/tmp')) {
            throw new RuntimeException('QA temp path mismatch.');
        }
    }
    $app = require $project.'/bootstrap/app.php';
    $guard->configure($app);
    $kernel = $app->make(Kernel::class);
    $kernel->bootstrap();
    $guard->verifyEffective($app);
    $uri = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');
    $static = realpath($project.'/public'.$uri);
    if ($static && str_starts_with(str_replace('\\', '/', $static), str_replace('\\', '/', $project).'/public/')
        && is_file($static) && in_array(strtolower(pathinfo($static, PATHINFO_EXTENSION)), ['css', 'js', 'png', 'ico', 'svg', 'woff2'], true)) {
        return false;
    }
    $request = Request::capture();
    $response = $kernel->handle($request);
    $response->send();
    $kernel->terminate($request, $response);
} catch (Throwable $exception) {
    error_log('QA startup rejected: '.$exception->getMessage());
    http_response_code(503);
    echo 'QA isolation verification failed.';
}
