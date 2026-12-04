<?php

/** Standalone, opt-in MySQL contention rehearsal. Never loaded by PHPUnit. */
require __DIR__.'/../vendor/autoload.php';

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Curriculum;
use App\Models\Document;
use App\Models\Notification;
use App\Models\StudyProgram;
use App\Models\User;
use App\Services\Curriculum\CurriculumPublicationService;
use App\Services\Curriculum\FacultyReminderService;
use App\Services\Curriculum\MonevReminderService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

function verify(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

$root = realpath(__DIR__.'/..');
$runtime = $root.'/storage/logs/phase12d-mysql';
verify(PHP_SAPI === 'cli' && ! is_file($root.'/bootstrap/cache/config.php'), 'CLI and uncached configuration required.');
$pdo = new PDO('mysql:host=127.0.0.1;port=33316;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$identity = $pdo->query('SELECT @@datadir AS datadir, @@port AS port, VERSION() AS version, CONNECTION_ID() AS connection_id')->fetch(PDO::FETCH_ASSOC);
$normalize = fn (string $path): string => strtolower(rtrim(str_replace('\\', '/', $path), '/'));
verify($normalize($identity['datadir']) === $normalize($runtime.'/data') && (int) $identity['port'] === 33316, 'Refusing non-disposable server.');
$worker = ($argv[1] ?? '') === 'worker';
$database = $worker ? ($argv[2] ?? '') : 'simkur_phase12d_'.bin2hex(random_bytes(6));
verify((bool) preg_match('/^simkur_phase12d_[a-f0-9]{12}$/D', $database), 'Invalid disposable database name.');
if (! $worker) {
    $pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
}
$_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'testing';
$isolated = $runtime.'/'.$database;
foreach (['cache', 'storage/logs', 'storage/app/private-documents', 'storage/app/private', 'storage/app/public', 'storage/framework/views'] as $relative) {
    $directory = $isolated.'/'.$relative;
    if (! is_dir($directory)) {
        mkdir($directory, 0700, true);
    }
    verify($normalize(realpath($directory)) === $normalize($directory), 'Aliased MySQL QA path rejected.');
}
foreach (['APP_CONFIG_CACHE' => 'config.php', 'APP_SERVICES_CACHE' => 'services.php', 'APP_PACKAGES_CACHE' => 'packages.php', 'APP_ROUTES_CACHE' => 'routes.php', 'APP_EVENTS_CACHE' => 'events.php'] as $key => $file) {
    $_ENV[$key] = $_SERVER[$key] = 'storage/logs/phase12d-mysql/'.$database.'/cache/'.$file;
}
verify(! is_file($isolated.'/cache/config.php'), 'MySQL QA config cache rejected.');
$app = require $root.'/bootstrap/app.php';
$app->useStoragePath($isolated.'/storage');
$app->afterBootstrapping(LoadConfiguration::class, function (Application $app) use ($database, $isolated): void {
    $app['config']->set('app.env', 'testing');
    $app['config']->set('database.default', 'mysql');
    $app['config']->set('database.connections', ['mysql' => [
        'driver' => 'mysql', 'host' => '127.0.0.1', 'port' => 33316, 'database' => $database,
        'username' => 'root', 'password' => '', 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci',
        'prefix' => '', 'strict' => true, 'engine' => 'InnoDB',
    ]]);
    $app['config']->set('cache.default', 'array');
    $app['config']->set('session.driver', 'array');
    $app['config']->set('filesystems.disks.documents.root', $isolated.'/storage/app/private-documents');
    $app['config']->set('filesystems.disks.local.root', $isolated.'/storage/app/private');
    $app['config']->set('filesystems.disks.public.root', $isolated.'/storage/app/public');
    $app['config']->set('view.compiled', $isolated.'/storage/framework/views');
    $app['config']->set('logging.default', 'single');
    $app['config']->set('logging.channels.single.path', $isolated.'/storage/logs/laravel.log');
});
$app->make(Kernel::class)->bootstrap();
set_exception_handler(function (Throwable $exception): never {
    fwrite(STDERR, get_class($exception).': '.$exception->getMessage().PHP_EOL);
    exit(1);
});
Carbon::setTestNow(Carbon::parse('2026-11-29 12:00:00', 'Asia/Makassar'));
if ($worker) {
    [$script, $mode, $database, $scenario, $actorId, $targetId, $run] = $argv;
    verify((bool) preg_match('/^[a-f0-9]{12}$/D', $run), 'Invalid barrier.');
    $barrier = $runtime.'/'.$run;
    $id = DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
    file_put_contents($barrier.'/ready-'.$actorId, (string) $id);
    $deadline = microtime(true) + 15;
    while (! is_file($barrier.'/go')) {
        verify(microtime(true) < $deadline, 'Barrier timeout');
        usleep(20000);
    }
    try {
        match ($scenario) {
            'publication' => app(CurriculumPublicationService::class)->publish(User::findOrFail($actorId), Curriculum::findOrFail($targetId)),
            'manual' => app(FacultyReminderService::class)->send(User::findOrFail($actorId), StudyProgram::findOrFail($targetId), [
                'reminder_type' => 'curriculum_missing', 'title' => 'Reminder', 'message' => 'Different message '.$actorId,
            ]),
            'monev' => app(MonevReminderService::class)->send(),
        };
        echo json_encode(['result' => 'success', 'connection' => $id]);
    } catch (DomainException|ValidationException $exception) {
        echo json_encode(['result' => 'rejected', 'connection' => $id, 'reason' => $exception->getMessage()]);
    }
    exit;
}
verify(Artisan::call('migrate', ['--force' => true, '--no-interaction' => true]) === 0, Artisan::output());
verify(DB::table('migrations')->count() === 18, 'Fresh migration count');
function actor(UserRole $role, StudyProgram $program): User
{
    return User::factory()->create(['role' => $role, 'is_active' => true,
        'faculty_id' => $role === UserRole::UNIVERSITY_ADMIN ? null : $program->faculty_id,
        'study_program_id' => in_array($role, [UserRole::STUDY_PROGRAM_ADMIN, UserRole::HEAD_OF_STUDY_PROGRAM], true) ? $program->id : null]);
}
function compete(string $scenario, StudyProgram $program, array $actors, array $targets): array
{
    global $runtime, $database, $pdo;
    $run = bin2hex(random_bytes(6));
    $barrier = $runtime.'/'.$run;
    mkdir($barrier);
    DB::beginTransaction();
    StudyProgram::whereKey($program->id)->lockForUpdate()->firstOrFail();
    $processes = [];
    try {
        foreach ($actors as $i => $actor) {
            $process = new Process([PHP_BINARY, __FILE__, 'worker', $database, $scenario, (string) $actor->id, (string) $targets[$i], $run]);
            $process->setTimeout(30)->start();
            $processes[] = $process;
        }
        $deadline = microtime(true) + 15;
        while (count(glob($barrier.'/ready-*')) < 2) {
            verify(microtime(true) < $deadline, 'Worker startup timeout');
            usleep(20000);
        }
        touch($barrier.'/go');
        do {
            $waits = (int) $pdo->query('SELECT COUNT(*) FROM performance_schema.data_lock_waits')->fetchColumn();
            if ($waits >= 2) {
                break;
            }
            usleep(20000);
        } while (microtime(true) < $deadline);
        verify($waits >= 2, 'Did not observe simultaneous independent lock contention');
    } finally {
        DB::rollBack();
    }
    $results = [];
    foreach ($processes as $process) {
        $process->wait();
        verify($process->isSuccessful(), $process->getErrorOutput().$process->getOutput());
        $results[] = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
    }
    verify($results[0]['connection'] !== $results[1]['connection'], 'Connections must be independent');

    return ['workers' => $results, 'simultaneous_lock_waits' => $waits];
}
$program = StudyProgram::factory()->create();
$admins = [actor(UserRole::UNIVERSITY_ADMIN, $program), actor(UserRole::UNIVERSITY_ADMIN, $program)];
actor(UserRole::STUDY_PROGRAM_ADMIN, $program);
actor(UserRole::HEAD_OF_STUDY_PROGRAM, $program);
$old = Curriculum::factory()->create(['study_program_id' => $program->id, 'status' => 'published']);
$target = Curriculum::factory()->readyForReview()->create(['study_program_id' => $program->id, 'status' => 'approved']);
$report = ['engine' => $identity, 'database' => $database, 'fresh_migrations' => 18];
$report['same_publication'] = compete('publication', $program, $admins, [$target->id, $target->id]);
verify(count(array_filter($report['same_publication']['workers'], fn ($r) => $r['result'] === 'success')) === 1, 'Same publication must succeed once');
verify($old->fresh()->status->value === 'archived', 'Previous publication not archived');
$next = Curriculum::factory()->readyForReview()->count(2)->create(['study_program_id' => $program->id, 'status' => 'approved']);
$report['different_publications'] = compete('publication', $program, $admins, $next->modelKeys());
verify(array_column($report['different_publications']['workers'], 'result') === ['success', 'success'], 'Different publications must serialize');
verify($program->curricula()->where('status', 'published')->count() === 1, 'Multiple published records');
verify(AuditLog::where('action', 'curriculum.published')->count() === 3 && AuditLog::where('action', 'curriculum.archived')->count() === 3, 'Publication audit mismatch');
verify(Notification::where('type', 'curriculum_published')->count() === 6, 'Publication notifications mismatch');
$missing = StudyProgram::factory()->create();
$senders = [actor(UserRole::FACULTY_ADMIN, $missing), actor(UserRole::FACULTY_ADMIN, $missing)];
actor(UserRole::STUDY_PROGRAM_ADMIN, $missing);
$report['manual'] = compete('manual', $missing, $senders, [$missing->id, $missing->id]);
verify(count(array_filter($report['manual']['workers'], fn ($r) => $r['result'] === 'success')) === 1, 'Manual dispatch duplicated');
verify(AuditLog::where('action', FacultyReminderService::ACTION)->count() === 1 && Notification::where('type', 'curriculum_missing')->count() === 1, 'Manual group duplicated');
$due = StudyProgram::factory()->create();
$recipients = [actor(UserRole::FACULTY_ADMIN, $due), actor(UserRole::STUDY_PROGRAM_ADMIN, $due), actor(UserRole::HEAD_OF_STUDY_PROGRAM, $due)];
Curriculum::factory()->create(['study_program_id' => $due->id, 'status' => 'published', 'ratified_at' => '2020-01-01']);
$report['monev'] = compete('monev', $due, array_slice($recipients, 0, 2), [$due->id, $due->id]);
verify(Notification::whereIn('type', ['monev_minor_due', 'reconstruction_due'])->count() === 6, 'Monev duplicates or missing recipients');
foreach ($recipients as $recipient) {
    verify(Notification::where('user_id', $recipient->id)->count() === 2, 'Milestone count mismatch');
}
$legacy = Curriculum::factory()->create(['status' => 'published', 'published_at' => '2020-01-02 03:04:05']);
$document = Document::factory()->create(['curriculum_id' => $legacy->id]);
$metadata = require database_path('migrations/2026_11_11_060201_add_monitoring_fields_to_curricula_table.php');
$type = require database_path('migrations/2026_11_17_134305_add_document_type_to_documents_table.php');
$type->down();
$metadata->down();
$oldCurriculum = (array) DB::table('curricula')->find($legacy->id);
$oldDocument = (array) DB::table('documents')->find($document->id);
$metadata->up();
$type->up();
verify([...$oldCurriculum, 'ratified_at' => null, 'external_document_url' => null] == (array) DB::table('curricula')->find($legacy->id), 'Legacy metadata changed');
verify([...$oldDocument, 'document_type' => 'curriculum'] == (array) DB::table('documents')->find($document->id), 'Legacy document changed');
$report['additive_upgrade'] = 'PASS: existing records, dates and document default preserved';
$rollbackProgram = StudyProgram::factory()->create(['faculty_id' => $missing->faculty_id]);
actor(UserRole::STUDY_PROGRAM_ADMIN, $rollbackProgram);
$counts = [AuditLog::count(), Notification::count()];
$dispatcher = AuditLog::getEventDispatcher();
AuditLog::setEventDispatcher(clone $dispatcher);
AuditLog::creating(function (): void {
    throw new RuntimeException('Injected audit failure');
});
try {
    app(FacultyReminderService::class)->send($senders[0], $rollbackProgram, ['reminder_type' => 'curriculum_missing', 'title' => 'Rollback', 'message' => 'Rollback']);
    throw new LogicException('Expected audit failure');
} catch (RuntimeException $exception) {
    verify($exception->getMessage() === 'Injected audit failure', $exception->getMessage());
} finally {
    AuditLog::setEventDispatcher($dispatcher);
}
verify($counts === [AuditLog::count(), Notification::count()], 'Partial manual transaction persisted');
app(FacultyReminderService::class)->send($senders[0], $rollbackProgram, ['reminder_type' => 'curriculum_missing', 'title' => 'Retry', 'message' => 'Retry']);
verify(AuditLog::count() === $counts[0] + 1 && Notification::count() === $counts[1] + 1, 'Rollback poisoned retry');
$report['audit_failure_rollback_retry'] = 'PASS';
$report['result'] = 'PASS';
file_put_contents($isolated.'/result.json', json_encode($report, JSON_PRETTY_PRINT));
echo json_encode($report, JSON_PRETTY_PRINT).PHP_EOL;
