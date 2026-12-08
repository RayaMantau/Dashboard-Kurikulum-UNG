<?php

/** Standalone, opt-in MySQL or MariaDB contention rehearsal. Never loaded by PHPUnit. */
require __DIR__.'/../vendor/autoload.php';

use App\Enums\CurriculumUpdateType;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Curriculum;
use App\Models\CurriculumReview;
use App\Models\Document;
use App\Models\MonevObligation;
use App\Models\MonevReportAttempt;
use App\Models\Notification;
use App\Models\StudyProgram;
use App\Models\User;
use App\Services\Curriculum\CurriculumPublicationService;
use App\Services\Curriculum\CurriculumReviewService;
use App\Services\Curriculum\CurriculumService;
use App\Services\Curriculum\CurriculumUpdateService;
use App\Services\Curriculum\FacultyReminderService;
use App\Services\Curriculum\MonevCycleService;
use App\Services\Curriculum\MonevReminderService;
use App\Services\Curriculum\MonevReportService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Process\Process;

function verify(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

$root = realpath(__DIR__.'/..');
$worker = ($argv[1] ?? '') === 'worker';
$engineOption = $argv[$worker ? 7 : 1] ?? '';
verify(in_array($engineOption, ['', '--mariadb', '--mariadb-mysql-driver'], true), 'Unknown engine option.');
$mariaDb = $engineOption !== '';
$connection = $engineOption === '--mariadb' ? 'mariadb' : 'mysql';
$port = $mariaDb ? 33327 : 33326;
$runtimeRelative = $mariaDb ? 'storage/logs/phase14g-mariadb' : 'storage/logs/phase14g-mysql';
$runtime = $root.'/'.$runtimeRelative;
$databasePrefix = 'simkur_phase14g_';
$password = $mariaDb ? getenv('SIMKUR_MARIADB_TEST_PASSWORD') : '';
verify(PHP_SAPI === 'cli' && ! is_file($root.'/bootstrap/cache/config.php'), 'CLI and uncached configuration required.');
verify(! $mariaDb || (is_string($password) && $password !== ''), 'MariaDB requires a disposable server password.');
$pdo = new PDO('mysql:host=127.0.0.1;port='.$port.';charset=utf8mb4', 'root', $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$identity = $pdo->query('SELECT @@datadir AS datadir, @@port AS port, VERSION() AS version, CONNECTION_ID() AS connection_id')->fetch(PDO::FETCH_ASSOC);
$normalize = fn (string $path): string => strtolower(rtrim(str_replace('\\', '/', $path), '/'));
verify($normalize($identity['datadir']) === $normalize($runtime.'/data') && (int) $identity['port'] === $port
    && $normalize(realpath($runtime.'/data') ?: '') === $normalize($runtime.'/data'), 'Refusing non-disposable server.');
$versionPattern = $mariaDb ? '/^10\.11\.\d+-MariaDB\b/i' : '/^8\.0\.\d+(?:$|[-+])/';
verify((bool) preg_match($versionPattern, $identity['version']), 'Unexpected database engine or version: '.$identity['version']);
$database = $worker ? ($argv[2] ?? '') : $databasePrefix.bin2hex(random_bytes(6));
verify((bool) preg_match('/^'.$databasePrefix.'[a-f0-9]{12}$/D', $database), 'Invalid disposable database name.');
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
    $_ENV[$key] = $_SERVER[$key] = $runtimeRelative.'/'.$database.'/cache/'.$file;
}
$_ENV['APP_TIMEZONE'] = $_SERVER['APP_TIMEZONE'] = 'Asia/Makassar';
$_ENV['APP_KEY'] = $_SERVER['APP_KEY'] = 'base64:'.base64_encode(random_bytes(32));
verify(! is_file($isolated.'/cache/config.php'), 'MySQL QA config cache rejected.');
$app = require $root.'/bootstrap/app.php';
$app->useStoragePath($isolated.'/storage');
$app->afterBootstrapping(LoadConfiguration::class, function (Application $app) use ($connection, $port, $password, $database, $isolated): void {
    $app['config']->set('app.env', 'testing');
    $app['config']->set('database.default', $connection);
    $app['config']->set('database.connections', [$connection => [
        'driver' => $connection, 'host' => '127.0.0.1', 'port' => $port, 'database' => $database,
        'username' => 'root', 'password' => $password, 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci',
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
$effective = DB::selectOne('SELECT DATABASE() AS db, VERSION() AS version, @@datadir AS datadir, @@port AS port, @@session.time_zone AS time_zone');
verify($effective->db === $database && $effective->version === $identity['version']
    && $normalize($effective->datadir) === $normalize($identity['datadir']) && (int) $effective->port === $port, 'Laravel connected to an unexpected server or database.');
verify(! $mariaDb || ($effective->time_zone === '+07:00' && config('app.timezone') === 'Asia/Makassar'), 'Expected WIB database session and WITA application timezones.');
Carbon::setTestNow(Carbon::parse('2026-11-29 12:00:00', 'Asia/Makassar'));
function submitReport(User $actor, MonevObligation $obligation, int $expected = 0, string $outcome = 'no_changes'): MonevReportAttempt
{
    return app(MonevReportService::class)->submit($actor, $obligation->cycle->studyProgram, $obligation, [
        'expected_attempt' => $expected, 'outcome' => $outcome, 'activity_on' => '2026-11-20',
        'primary' => UploadedFile::fake()->createWithContent('qa-report.pdf', "%PDF-1.4\n%%EOF\n"),
        'attachments' => [UploadedFile::fake()->createWithContent('qa-evidence.pdf', "%PDF-1.4\n%%EOF\n")],
    ]);
}

function decideReport(User $actor, MonevReportAttempt $attempt, string $decision): void
{
    $obligation = $attempt->obligation;
    app(MonevReportService::class)->verify($actor, $obligation->cycle->studyProgram, $obligation, $attempt, $decision, 'QA synthetic decision');
}

function revokeReport(User $actor, MonevReportAttempt $attempt): void
{
    $obligation = $attempt->obligation;
    app(MonevReportService::class)->revoke($actor, $obligation->cycle->studyProgram, $obligation, $attempt, 'QA synthetic historical reason');
}

if ($worker) {
    [$script, $mode, $database, $scenario, $actorId, $targetId, $run] = $argv;
    verify((bool) preg_match('/^[a-f0-9]{12}$/D', $run), 'Invalid barrier.');
    $barrier = $runtime.'/'.$run;
    $id = DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
    file_put_contents($barrier.'/ready-'.$actorId, (string) $id);
    $deadline = microtime(true) + 15;
    while (! is_file($barrier.'/go') && ! is_file($barrier.'/go-'.$actorId)) {
        verify(microtime(true) < $deadline, 'Barrier timeout');
        usleep(20000);
    }
    try {
        match ($scenario) {
            'initial' => app(CurriculumService::class)->saveMetadata(User::findOrFail($actorId), [
                'name' => 'Initial curriculum '.$actorId,
                'year' => 2026, 'effective_year' => 2027, 'total_sks' => 144, 'total_semesters' => 8,
                'ratified_at' => '2026-01-01', 'external_document_url' => 'https://example.test/curriculum.pdf',
                'sk' => UploadedFile::fake()->createWithContent('qa-decree.pdf', "%PDF-1.4\n%%EOF\n"),
            ]),
            'update' => app(CurriculumUpdateService::class)->create(
                User::findOrFail($actorId), Curriculum::findOrFail($targetId), CurriculumUpdateType::REGULAR, 'Concurrent curriculum update.'
            ),
            'minor-update', 'reconstruction-update' => (function () use ($actorId, $targetId, $scenario): Curriculum {
                $obligation = MonevObligation::findOrFail($targetId);

                return app(CurriculumUpdateService::class)->create(
                    User::findOrFail($actorId),
                    $obligation->cycle->anchorCurriculum,
                    $scenario === 'minor-update' ? CurriculumUpdateType::MONEV_MINOR : CurriculumUpdateType::RECONSTRUCTION,
                    'Concurrent linked update.',
                    $obligation->id,
                );
            })(),
            'publication' => app(CurriculumPublicationService::class)->publish(User::findOrFail($actorId), Curriculum::findOrFail($targetId)),
            'manual' => app(FacultyReminderService::class)->send(User::findOrFail($actorId), StudyProgram::findOrFail($targetId), [
                'reminder_type' => 'curriculum_missing', 'title' => 'Reminder', 'message' => 'Different message '.$actorId,
            ]),
            'monev' => app(MonevReminderService::class)->send(),
            'cycle' => verify(app(MonevCycleService::class)->initialize(
                Curriculum::findOrFail($targetId)->studyProgram, Curriculum::findOrFail($targetId)
            ) !== null, 'Cycle initialization must return the current cycle.'),
            'cycle-or-publish' => app(MonevCycleService::class)->initialize(Curriculum::findOrFail($targetId)->studyProgram, Curriculum::findOrFail($targetId)),
            'report-submit', 'report-resubmit', 'report-failure' => submitReport(
                User::findOrFail($actorId), MonevObligation::findOrFail($targetId), $scenario === 'report-resubmit' ? 1 : 0,
            ),
            'report-verify', 'report-revise' => decideReport(
                User::findOrFail($actorId), MonevReportAttempt::findOrFail($targetId), $scenario === 'report-verify' ? 'verified' : 'revision',
            ),
            'report-revoke' => revokeReport(User::findOrFail($actorId), MonevReportAttempt::findOrFail($targetId)),
            'report-resubmit-improvement' => submitReport(User::findOrFail($actorId), MonevObligation::findOrFail($targetId), 1, 'improvement'),
            'reminder-match', 'reminder-unrelated' => (function () use ($actorId, $targetId, $scenario): void {
                [$notificationId, $obligationId] = explode(':', $targetId);
                $obligation = MonevObligation::findOrFail($obligationId);
                app(MonevReminderService::class)->reconcile(
                    User::findOrFail($actorId), $obligation->cycle->studyProgram, $obligation, Notification::findOrFail($notificationId),
                    $scenario === 'reminder-match' ? 'matched' : 'unrelated', 'QA synthetic reminder register.',
                );
            })(),
        };
        echo json_encode(['result' => 'success', 'connection' => $id]);
    } catch (QueryException $exception) {
        verify(in_array($scenario, ['update', 'report-failure'], true) && ($exception->errorInfo[0] ?? null) === '45000', $exception->getMessage());
        echo json_encode(['result' => 'rejected', 'connection' => $id, 'reason' => 'Simulated audit failure']);
    } catch (AuthorizationException|DomainException|ValidationException|HttpException $exception) {
        if ($exception instanceof HttpException && ! in_array($exception->getStatusCode(), [403, 409], true)) {
            throw $exception;
        }
        echo json_encode(['result' => 'rejected', 'connection' => $id, 'reason' => $exception->getMessage()]);
    }
    exit;
}
verify(Artisan::call('migrate', ['--force' => true, '--no-interaction' => true]) === 0, Artisan::output());
verify(DB::table('migrations')->count() === 25, 'Fresh migration count');
function actor(UserRole $role, StudyProgram $program): User
{
    return User::factory()->create(['role' => $role, 'is_active' => true,
        'faculty_id' => $role === UserRole::UNIVERSITY_ADMIN ? null : $program->faculty_id,
        'study_program_id' => in_array($role, [UserRole::STUDY_PROGRAM_ADMIN, UserRole::HEAD_OF_STUDY_PROGRAM], true) ? $program->id : null]);
}
function compete(string|array $scenario, StudyProgram $program, array $actors, array $targets, bool $queueFirstWorker = false): array
{
    global $runtime, $database, $pdo, $mariaDb, $engineOption;
    $run = bin2hex(random_bytes(6));
    $barrier = $runtime.'/'.$run;
    mkdir($barrier);
    DB::beginTransaction();
    StudyProgram::whereKey($program->id)->lockForUpdate()->firstOrFail();
    $processes = [];
    try {
        foreach ($actors as $i => $actor) {
            $command = [PHP_BINARY, __FILE__, 'worker', $database, is_array($scenario) ? $scenario[$i] : $scenario, (string) $actor->id, (string) $targets[$i], $run];
            if ($mariaDb) {
                $command[] = $engineOption;
            }
            $process = new Process($command);
            $process->setTimeout(30)->start();
            $processes[] = $process;
        }
        $deadline = microtime(true) + 15;
        while (count(glob($barrier.'/ready-*')) < 2) {
            verify(microtime(true) < $deadline, 'Worker startup timeout');
            usleep(20000);
        }
        $workerConnections = array_map(fn (User $actor): int => (int) file_get_contents($barrier.'/ready-'.$actor->id), $actors);
        $blocker = (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
        verify(count(array_unique([...$workerConnections, $blocker])) === 3, 'Workers and blocker must use independent connections');
        $waitQuery = $mariaDb ? $pdo->prepare('SELECT COUNT(DISTINCT waiter.trx_mysql_thread_id)
            FROM information_schema.INNODB_LOCK_WAITS waits
            JOIN information_schema.INNODB_TRX waiter ON waiter.trx_id = waits.requesting_trx_id
            JOIN information_schema.INNODB_TRX blocker ON blocker.trx_id = waits.blocking_trx_id
            WHERE waiter.trx_mysql_thread_id IN (?, ?) AND blocker.trx_mysql_thread_id IN (?, ?, ?)') : $pdo->prepare('SELECT COUNT(DISTINCT waiter.PROCESSLIST_ID)
            FROM performance_schema.data_lock_waits waits
            JOIN performance_schema.threads waiter ON waiter.THREAD_ID = waits.REQUESTING_THREAD_ID
            JOIN performance_schema.threads blocker ON blocker.THREAD_ID = waits.BLOCKING_THREAD_ID
            WHERE waiter.PROCESSLIST_ID IN (?, ?) AND blocker.PROCESSLIST_ID IN (?, ?, ?)');
        if ($queueFirstWorker) {
            touch($barrier.'/go-'.$actors[0]->id);
            do {
                $waitQuery->execute([...$workerConnections, ...$workerConnections, $blocker]);
                $firstWait = (int) $waitQuery->fetchColumn();
                if ($firstWait === 1) {
                    break;
                }
                usleep($mariaDb ? 150000 : 20000);
            } while (microtime(true) < $deadline);
            verify($firstWait === 1, 'First worker did not reach the parent lock');
        }
        touch($barrier.'/go');
        do {
            $waitQuery->execute([...$workerConnections, ...$workerConnections, $blocker]);
            $waits = (int) $waitQuery->fetchColumn();
            if ($waits >= 2) {
                break;
            }
            // MariaDB caches InnoDB lock snapshots when reads are less than 100 ms apart.
            usleep($mariaDb ? 150000 : 20000);
        } while (microtime(true) < $deadline);
        if ($waits < 2) {
            $workerErrors = array_map(fn (Process $process): string => $process->getErrorOutput().$process->getOutput(), $processes);
            throw new RuntimeException('Did not observe simultaneous independent lock contention in '.json_encode($scenario).': '.json_encode($workerErrors));
        }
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
$reviewer = actor(UserRole::HEAD_OF_STUDY_PROGRAM, $program);
$old = Curriculum::factory()->create(['study_program_id' => $program->id, 'status' => 'published']);
$target = Curriculum::factory()->readyForReview()->create(['study_program_id' => $program->id, 'status' => 'approved']);
$engines = DB::table('information_schema.TABLES')->where('TABLE_SCHEMA', $database)->pluck('ENGINE');
verify($engines->count() === 28 && $engines->every(fn (string $engine): bool => $engine === 'InnoDB'), 'Expected 28 InnoDB tables');
$report = ['engine' => $identity, 'driver' => $connection, 'database' => $database, 'fresh_migrations' => 25, 'innodb_tables' => $engines->count(), 'session_timezone' => $effective->time_zone];
$initialProgram = StudyProgram::factory()->create();
$initialActors = [actor(UserRole::STUDY_PROGRAM_ADMIN, $initialProgram), actor(UserRole::STUDY_PROGRAM_ADMIN, $initialProgram)];
$report['initial_creation'] = compete('initial', $initialProgram, $initialActors, [$initialProgram->id, $initialProgram->id]);
verify(count(array_filter($report['initial_creation']['workers'], fn ($r) => $r['result'] === 'success')) === 1, 'Initial creation must succeed once');
$initial = $initialProgram->curricula()->sole();
verify($initial->version_number === 1 && (int) $initial->unfinished_slot === 1 && $initial->documents()->count() === 1, 'Initial version or decree duplicated');
foreach ([['archived', 1], ['draft', 2]] as [$status, $version]) {
    try {
        DB::table('curricula')->insert([
            'study_program_id' => $initialProgram->id, 'created_by' => $initialActors[0]->id,
            'name' => 'Duplicate constraint probe', 'year' => 2026, 'status' => $status, 'version_number' => $version,
        ]);
        throw new LogicException('Expected version constraint violation');
    } catch (QueryException $exception) {
        verify((int) ($exception->errorInfo[1] ?? 0) === 1062, 'Unexpected version constraint error');
    }
}
$report['version_constraints'] = 'PASS: duplicate ordinal and duplicate unfinished slot rejected';
$report['same_publication'] = compete('publication', $program, $admins, [$target->id, $target->id]);
verify(count(array_filter($report['same_publication']['workers'], fn ($r) => $r['result'] === 'success')) === 1, 'Same publication must succeed once');
verify($old->fresh()->status->value === 'archived', 'Previous publication not archived');
$primary = Curriculum::factory()->readyForReview()->create(['study_program_id' => $program->id, 'status' => 'approved']);
$grandfathered = Curriculum::factory()->readyForReview()->legacyUnfinished()->create(['study_program_id' => $program->id, 'status' => 'approved']);
$report['different_publications'] = compete('publication', $program, $admins, [$primary->id, $grandfathered->id]);
verify(array_column($report['different_publications']['workers'], 'result') === ['success', 'success'], 'Different publications must serialize');
verify($program->curricula()->where('status', 'published')->count() === 1, 'Multiple published records');
verify(AuditLog::where('action', 'curriculum.published')->count() === 3 && AuditLog::where('action', 'curriculum.archived')->count() === 3, 'Publication audit mismatch');
verify(Notification::where('type', 'curriculum_published')->count() === 6, 'Publication notifications mismatch');
$missing = StudyProgram::factory()->create();
$senders = [actor(UserRole::FACULTY_ADMIN, $missing), actor(UserRole::FACULTY_ADMIN, $missing)];
$manualRecipient = actor(UserRole::STUDY_PROGRAM_ADMIN, $missing);
$report['manual'] = compete('manual', $missing, $senders, [$missing->id, $missing->id]);
verify(count(array_filter($report['manual']['workers'], fn ($r) => $r['result'] === 'success')) === 1, 'Manual dispatch duplicated');
verify(AuditLog::where('action', FacultyReminderService::ACTION)->count() === 1 && Notification::where('type', 'curriculum_missing')->count() === 1, 'Manual group duplicated');
$due = StudyProgram::factory()->create();
$recipients = [actor(UserRole::FACULTY_ADMIN, $due), actor(UserRole::STUDY_PROGRAM_ADMIN, $due), actor(UserRole::HEAD_OF_STUDY_PROGRAM, $due)];
$dueCurriculum = Curriculum::factory()->withRatification()->create([
    'study_program_id' => $due->id, 'status' => 'published', 'ratified_at' => '2020-01-01', 'published_at' => '2020-01-02 00:00:00',
]);
$dueCycle = app(MonevCycleService::class)->initialize($due, $dueCurriculum);
$report['monev'] = compete('monev', $due, array_slice($recipients, 0, 2), [$due->id, $due->id]);
verify(Notification::whereIn('type', ['monev_minor_due', 'reconstruction_due'])->count() === 6, 'Monev duplicates or missing recipients');
foreach ($recipients as $recipient) {
    $milestones = $recipient->notifications()->whereIn('data->monev_obligation_id', $dueCycle->obligations->modelKeys())->pluck('type')->sort()->values()->all();
    verify($milestones === ['monev_minor_due', 'reconstruction_due'], 'Milestone count mismatch');
}
$cycleProgram = StudyProgram::factory()->create();
$cycleActors = [actor(UserRole::UNIVERSITY_ADMIN, $cycleProgram), actor(UserRole::UNIVERSITY_ADMIN, $cycleProgram)];
$cycleAnchor = Curriculum::factory()->withRatification()->create([
    'study_program_id' => $cycleProgram->id, 'status' => 'published', 'published_at' => now(), 'ratified_at' => '2024-02-29',
]);
$report['cycle_initialization'] = compete('cycle', $cycleProgram, $cycleActors, [$cycleAnchor->id, $cycleAnchor->id]);
$cycle = $cycleProgram->monevCycles()->sole();
verify(array_column($report['cycle_initialization']['workers'], 'result') === ['success', 'success']
    && DB::table('monev_obligations')->where('monev_cycle_id', $cycle->id)->orderBy('due_on')->pluck('due_on')->all() === ['2026-02-28', '2028-02-29'], 'Duplicate cycle or shifted calendar dates');
$firstPublicationProgram = StudyProgram::factory()->create();
$firstPublication = Curriculum::factory()->readyForReview()->create(['study_program_id' => $firstPublicationProgram->id, 'status' => 'approved']);
$report['cycle_vs_publication'] = compete(['cycle-or-publish', 'publication'], $firstPublicationProgram, $cycleActors, [$firstPublication->id, $firstPublication->id]);
verify(array_column($report['cycle_vs_publication']['workers'], 'result') === ['success', 'success']
    && $firstPublicationProgram->monevCycles()->sole()->obligations()->count() === 2
    && $firstPublication->fresh()->status->value === 'published', 'Initial publication and cycle initialization became inconsistent');
$archivedCycleVersion = Curriculum::factory()->create(['study_program_id' => $cycleProgram->id, 'status' => 'archived']);
$foreignCycleVersion = Curriculum::factory()->create(['status' => 'archived']);
foreach ([
    1062 => fn () => DB::table('monev_cycles')->insert(['study_program_id' => $cycleProgram->id, 'anchor_curriculum_id' => $archivedCycleVersion->id, 'anchor_on' => '2026-01-01']),
    1452 => fn () => DB::table('monev_cycles')->insert(['study_program_id' => $cycleProgram->id, 'anchor_curriculum_id' => $foreignCycleVersion->id, 'anchor_on' => '2026-01-01', 'closed_at' => now()]),
] as $errno => $write) {
    try {
        $write();
        throw new LogicException('Expected cycle constraint rejection');
    } catch (QueryException $exception) {
        verify((int) ($exception->errorInfo[1] ?? 0) === $errno, $exception->getMessage());
    }
}
try {
    DB::table('monev_obligations')->insert(['monev_cycle_id' => $cycle->id, 'type' => 'minor', 'due_on' => '2026-02-28']);
    throw new LogicException('Expected the duplicate obligation to fail');
} catch (QueryException $exception) {
    verify((int) ($exception->errorInfo[1] ?? 0) === 1062, $exception->getMessage());
}
$report['cycle_constraints'] = 'PASS: current slot, same-program anchor and obligation uniqueness';
$cycleEditors = [actor(UserRole::STUDY_PROGRAM_ADMIN, $cycleProgram), actor(UserRole::STUDY_PROGRAM_ADMIN, $cycleProgram)];
$cycleObligations = $cycle->obligations()->orderBy('due_on')->get();
$report['linked_update_contention'] = compete(['minor-update', 'reconstruction-update'], $cycleProgram, $cycleEditors, $cycleObligations->modelKeys());
$linkedDraft = $cycleProgram->curricula()->where('unfinished_slot', 1)->sole();
verify(count(array_filter($report['linked_update_contention']['workers'], fn ($worker) => $worker['result'] === 'success')) === 1
    && $linkedDraft->monevObligation->cycle->id === $cycle->id
    && $cycle->obligations()->count() === 2, 'Linked update contention changed the cycle or created extra drafts');

$updateProgram = StudyProgram::factory()->create();
$updateAdmins = [actor(UserRole::STUDY_PROGRAM_ADMIN, $updateProgram), actor(UserRole::STUDY_PROGRAM_ADMIN, $updateProgram)];
$source = Curriculum::factory()->readyForReview()->create(['study_program_id' => $updateProgram->id, 'status' => 'published', 'year' => 2024]);
$sourcePdf = $source->documents()->where('document_type', Document::CURRICULUM)->sole();
$sourcePath = 'curricula/'.$source->id.'/documents/'.Str::uuid().'.pdf';
$sourcePdf->update(['file_path' => $sourcePath]);
Storage::disk('documents')->put($sourcePath, "%PDF-1.4\n%%EOF\n");
$priorFiles = Storage::disk('documents')->allFiles();
$updateTargets = [$source->id, $source->id];
DB::unprepared("CREATE TRIGGER phase14c_qa_audit_failure BEFORE INSERT ON audit_logs FOR EACH ROW BEGIN IF NEW.action = 'curriculum.update_draft_created' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'QA audit failure'; END IF; END");
try {
    $report['failed_updates'] = compete('update', $updateProgram, $updateAdmins, $updateTargets);
    verify(array_column($report['failed_updates']['workers'], 'reason') === ['Simulated audit failure', 'Simulated audit failure'], 'Both workers must reach the forced database rejection');
    verify($updateProgram->curricula()->count() === 1 && Storage::disk('documents')->allFiles() === $priorFiles, 'Failed concurrent update leaked drafts or files');
    verify(AuditLog::where('action', 'curriculum.update_draft_created')->whereIn('user_id', array_map(fn (User $actor): int => $actor->id, $updateAdmins))->doesntExist(), 'Failed concurrent update left a successful audit');
} finally {
    DB::unprepared('DROP TRIGGER phase14c_qa_audit_failure');
}
$report['duplicate_updates'] = compete('update', $updateProgram, $updateAdmins, $updateTargets);
verify(count(array_filter($report['duplicate_updates']['workers'], fn ($r) => $r['result'] === 'success')) === 1, 'Concurrent updates must succeed once');
$draft = $updateProgram->curricula()->where('unfinished_slot', 1)->sole();
verify($draft->version_number === 2 && $draft->source_curriculum_id === $source->id && $draft->year === $source->year, 'Wrong version identity after retry');
$copy = $draft->documents()->sole();
verify(Storage::disk('documents')->get($copy->file_path) === Storage::disk('documents')->get($sourcePath)
    && count(Storage::disk('documents')->allFiles()) === count($priorFiles) + 1, 'Concurrent updates did not preserve independent PDFs');

$raceProgram = StudyProgram::factory()->create();
$editor = actor(UserRole::STUDY_PROGRAM_ADMIN, $raceProgram);
$publisher = actor(UserRole::UNIVERSITY_ADMIN, $raceProgram);
$raceSource = Curriculum::factory()->create(['study_program_id' => $raceProgram->id, 'status' => 'published']);
$replacement = Curriculum::factory()->readyForReview()->create(['study_program_id' => $raceProgram->id, 'status' => 'approved']);
$report['stale_update_vs_publication'] = compete(['update', 'publication'], $raceProgram, [$editor, $publisher], [$raceSource->id, $replacement->id]);
verify(array_column($report['stale_update_vs_publication']['workers'], 'result') === ['rejected', 'success']
    && $raceSource->fresh()->status->value === 'archived' && $replacement->fresh()->status->value === 'published'
    && $raceProgram->curricula()->count() === 2, 'Stale update crossed publication lock');

$mixedProgram = StudyProgram::factory()->create();
$mixedActors = [actor(UserRole::STUDY_PROGRAM_ADMIN, $mixedProgram), actor(UserRole::STUDY_PROGRAM_ADMIN, $mixedProgram)];
$mixedSource = Curriculum::factory()->create(['study_program_id' => $mixedProgram->id, 'status' => 'published']);
$report['initial_vs_update'] = compete(['initial', 'update'], $mixedProgram, $mixedActors, [$mixedProgram->id, $mixedSource->id]);
verify(array_column($report['initial_vs_update']['workers'], 'result') === ['rejected', 'success']
    && $mixedProgram->curricula()->count() === 2, 'Independent initial version created alongside an update');

$legacy = Curriculum::factory()->create(['status' => 'published', 'published_at' => '2020-01-02 03:04:05']);
$document = Document::factory()->create(['curriculum_id' => $legacy->id]);
$revision = Curriculum::factory()->create(['study_program_id' => $legacy->study_program_id, 'status' => 'revision', 'year' => $legacy->year]);
$legacyConflict = Curriculum::factory()->legacyUnfinished()->create(['study_program_id' => $legacy->study_program_id, 'status' => 'draft']);
verify(Artisan::call('migrate:rollback', ['--step' => 9, '--force' => true, '--no-interaction' => true]) === 0, Artisan::output());
verify(DB::table('migrations')->count() === 16, 'Representative schema must have 16 migrations');
$oldCurriculum = (array) DB::table('curricula')->find($legacy->id);
$oldDocument = (array) DB::table('documents')->find($document->id);
verify(! array_key_exists('ratified_at', $oldCurriculum) && ! array_key_exists('document_type', $oldDocument), 'Expected legacy schema');
verify(Artisan::call('migrate', ['--force' => true, '--no-interaction' => true]) === 0, Artisan::output());
verify(DB::table('migrations')->count() === 25, 'Upgrade did not apply all nine pending migrations');
$upgraded = (array) DB::table('curricula')->find($legacy->id);
verify([...$oldCurriculum, 'ratified_at' => null, 'external_document_url' => null] == array_intersect_key($upgraded, array_flip([...array_keys($oldCurriculum), 'ratified_at', 'external_document_url'])), 'Legacy metadata changed');
verify($legacy->fresh()->version_number === 1 && $legacy->fresh()->status->value === 'published'
    && $revision->fresh()->version_number === 2 && $revision->fresh()->status->value === 'revision' && (int) $revision->fresh()->unfinished_slot === 1
    && $legacyConflict->fresh()->version_number === 3 && $legacyConflict->fresh()->status->value === 'draft' && $legacyConflict->fresh()->unfinished_slot === null
    && $revision->fresh()->source_curriculum_id === null, 'Legacy version backfill changed workflow or invented source lineage');
verify($upgraded['update_type'] === null && $upgraded['update_reason'] === null, 'Legacy update metadata must remain null');
verify([...$oldDocument, 'document_type' => 'curriculum', 'copied_for_update' => 0] == (array) DB::table('documents')->find($document->id), 'Legacy document changed');
$report['additive_upgrade'] = 'PASS: existing records, dates and document default preserved';
verify(Artisan::call('migrate:rollback', ['--step' => 5, '--force' => true, '--no-interaction' => true]) === 0, Artisan::output());
verify(DB::table('migrations')->count() === 20, 'Expected Phase 14C schema');
$migration14d = require database_path('migrations/2026_12_07_203855_create_monev_cycles_and_obligations.php');
$migration14d->up();
DB::statement('ALTER TABLE curricula DROP FOREIGN KEY curricula_monev_obligation_id_foreign');
$retryAnchor = Curriculum::factory()->withRatification()->create(['status' => 'published', 'published_at' => now(), 'ratified_at' => '2024-02-29']);
$before14d = $retryAnchor->fresh()->getRawOriginal();
DB::unprepared("CREATE TRIGGER phase14d_qa_backfill_failure BEFORE INSERT ON monev_obligations FOR EACH ROW BEGIN IF NEW.type = 'reconstruction' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Phase 14D backfill failure'; END IF; END");
try {
    $migration14d->up();
    throw new LogicException('Expected an injected backfill failure');
} catch (QueryException $exception) {
    verify(($exception->errorInfo[0] ?? null) === '45000', $exception->getMessage());
    verify($retryAnchor->studyProgram->monevCycles()->doesntExist(), 'Cycle survived failed backfill');
} finally {
    DB::unprepared('DROP TRIGGER phase14d_qa_backfill_failure');
}
verify(Artisan::call('migrate', ['--force' => true, '--no-interaction' => true]) === 0, Artisan::output());
verify($retryAnchor->fresh()->getRawOriginal() === $before14d
    && $retryAnchor->studyProgram->monevCycles()->sole()->obligations()->count() === 2
    && DB::table('migrations')->count() === 25, 'Phase 14D retry did not preserve legacy data and reconstruct both obligations');
$report['phase14d_upgrade_and_recovery'] = 'PASS: Phase 14C rollback, durable schema, injected obligation failure and retry';

verify(Artisan::call('migrate:rollback', ['--step' => 4, '--force' => true, '--no-interaction' => true]) === 0, Artisan::output());
verify(DB::table('migrations')->count() === 21, 'Expected Phase 14D schema');
$priorObligations = DB::table('monev_obligations')->orderBy('id')->get()->toJson();
$failReportDdl = true;
DB::connection()->beforeExecuting(function (string $query) use (&$failReportDdl): void {
    if ($failReportDdl && str_contains($query, 'monev_file_attempt_fk')) {
        throw new RuntimeException('Injected report foreign key failure');
    }
});
try {
    $migration14e = require database_path('migrations/2026_12_07_210801_create_monev_reports.php');
    $migration14e->up();
    throw new LogicException('Expected partial report DDL failure');
} catch (RuntimeException $exception) {
    verify($exception->getMessage() === 'Injected report foreign key failure', $exception->getMessage());
} finally {
    $failReportDdl = false;
}
verify(Artisan::call('migrate', ['--force' => true, '--no-interaction' => true]) === 0, Artisan::output());
verify(DB::table('migrations')->count() === 25 && DB::table('monev_obligations')->orderBy('id')->get()->toJson() === $priorObligations
    && DB::table('monev_report_attempts')->doesntExist(), 'Report upgrade changed obligations or fabricated reports');
$report['phase14e_upgrade_and_recovery'] = 'PASS: Phase 14D rollback, injected partial DDL failure, verified retry and preserved obligations';

$beforeNotices = Notification::query()->orderBy('id')->get()->toJson();
verify(Artisan::call('migrate:rollback', ['--step' => 3, '--force' => true, '--no-interaction' => true]) === 0, Artisan::output());
verify(DB::table('migrations')->count() === 22, 'Expected Phase 14E schema');
$failDeliveryDdl = true;
DB::connection()->beforeExecuting(function (string $query) use (&$failDeliveryDdl): void {
    if ($failDeliveryDdl && str_contains($query, 'monev_delivery_notice_fk')) {
        throw new RuntimeException('Injected delivery foreign key failure');
    }
});
try {
    (require database_path('migrations/2026_12_08_061429_create_monev_reminder_deliveries_table.php'))->up();
    throw new LogicException('Expected partial reminder DDL failure');
} catch (RuntimeException $exception) {
    verify($exception->getMessage() === 'Injected delivery foreign key failure', $exception->getMessage());
} finally {
    $failDeliveryDdl = false;
}
verify(Artisan::call('migrate', ['--force' => true, '--no-interaction' => true]) === 0, Artisan::output());
verify(DB::table('migrations')->count() === 25 && Notification::query()->orderBy('id')->get()->toJson() === $beforeNotices
    && DB::table('monev_reminder_deliveries')->doesntExist(), 'Delivery migration changed historical notifications');
$report['phase14f_upgrade_and_recovery'] = 'PASS: Phase 14E rollback, injected partial DDL failure, retry and notice preservation';

verify(Artisan::call('migrate:rollback', ['--step' => 2, '--force' => true, '--no-interaction' => true]) === 0, Artisan::output());
verify(DB::table('migrations')->count() === 23, 'Expected Phase 14F schema');
$failRevocationDdl = true;
DB::connection()->beforeExecuting(function (string $query) use (&$failRevocationDdl): void {
    if ($failRevocationDdl && str_contains($query, 'monev_verification_revocations_revoked_by_foreign')) {
        throw new RuntimeException('Injected revocation foreign key failure');
    }
});
try {
    (require database_path('migrations/2026_12_08_074941_create_monev_verification_revocations_table.php'))->up();
    throw new LogicException('Expected partial revocation DDL failure');
} catch (RuntimeException $exception) {
    verify($exception->getMessage() === 'Injected revocation foreign key failure', $exception->getMessage());
} finally {
    $failRevocationDdl = false;
}
verify(Artisan::call('migrate', ['--force' => true, '--no-interaction' => true]) === 0, Artisan::output());
verify(DB::table('migrations')->count() === 25 && Notification::query()->orderBy('id')->get()->toJson() === $beforeNotices
    && DB::table('monev_verification_revocations')->doesntExist() && DB::table('monev_reminder_reconciliations')->doesntExist(),
    'Phase 14G retry created synthetic evidence or changed historical notifications');
$report['phase14g_upgrade_and_recovery'] = 'PASS: Phase 14F rollback, partial DDL recovery and preservation';

$reportProgram = StudyProgram::factory()->create();
$reportEditors = [actor(UserRole::STUDY_PROGRAM_ADMIN, $reportProgram), actor(UserRole::STUDY_PROGRAM_ADMIN, $reportProgram)];
$reportHead = actor(UserRole::HEAD_OF_STUDY_PROGRAM, $reportProgram);
$reportSource = Curriculum::factory()->withRatification()->create([
    'study_program_id' => $reportProgram->id, 'status' => 'published', 'published_at' => now(), 'ratified_at' => '2024-02-29',
]);
$reportCycle = app(MonevCycleService::class)->initialize($reportProgram, $reportSource);
$minor = $reportCycle->obligations()->where('type', 'minor')->sole();
$reconstruction = $reportCycle->obligations()->where('type', 'reconstruction')->sole();
$minorTargets = [$minor->id, $minor->id];
$files = fn (): array => Storage::disk('documents')->allFiles('monev-reports');
DB::unprepared("CREATE TRIGGER phase14e_report_failure BEFORE INSERT ON audit_logs FOR EACH ROW BEGIN IF NEW.action = 'monev.report_submitted' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Phase 14E report failure'; END IF; END");
try {
    $report['concurrent_failed_report_writes'] = compete('report-failure', $reportProgram, $reportEditors, $minorTargets);
    verify(array_column($report['concurrent_failed_report_writes']['workers'], 'result') === ['rejected', 'rejected']
        && $minor->reportAttempts()->doesntExist() && $files() === [], 'Failed concurrent report writes left rows or files');
} finally {
    DB::unprepared('DROP TRIGGER phase14e_report_failure');
}

$oneWinner = function (array $race): void {
    $results = array_column($race['workers'], 'result');
    sort($results);
    verify($results === ['rejected', 'success'], 'Expected one winner per report operation');
};
$report['concurrent_report_submission'] = compete('report-submit', $reportProgram, $reportEditors, $minorTargets);
$oneWinner($report['concurrent_report_submission']);
$firstReport = $minor->reportAttempts()->sole();
verify(count($files()) === 2 && $firstReport->attempt_number === 1, 'Duplicate report or report files created');
decideReport($admins[0], $firstReport, 'revision');
$historicalFiles = array_combine($files(), array_map(fn (string $path): string => hash('sha256', Storage::disk('documents')->get($path)), $files()));
$report['concurrent_report_resubmission'] = compete('report-resubmit', $reportProgram, $reportEditors, $minorTargets);
$oneWinner($report['concurrent_report_resubmission']);
$currentReport = $minor->reportAttempts()->where('attempt_number', 2)->sole();
verify($minor->reportAttempts()->count() === 2 && count($files()) === 4, 'Retry duplicated the new attempt or files');
foreach ($historicalFiles as $path => $hash) {
    verify(hash('sha256', Storage::disk('documents')->get($path)) === $hash, 'Retry changed old report bytes');
}
$report['concurrent_report_accept_vs_revision'] = compete(['report-verify', 'report-revise'], $reportProgram, $admins, [$currentReport->id, $currentReport->id]);
$oneWinner($report['concurrent_report_accept_vs_revision']);
verify($currentReport->verification()->count() === 1 && $firstReport->verification()->sole()->decision === 'revision', 'Verification race changed history');

$reconstructionReport = submitReport($reportEditors[0], $reconstruction);
$target = Curriculum::factory()->readyForReview()->create([
    'study_program_id' => $reportProgram->id, 'status' => 'submitted', 'source_curriculum_id' => $reportSource->id,
    'monev_obligation_id' => $reconstruction->id, 'update_type' => CurriculumUpdateType::RECONSTRUCTION,
    'ratified_at' => '2026-11-20',
]);
app(CurriculumReviewService::class)->approve($reportHead, $target);
$target = $target->fresh();

// Exercise verification vs publication while completion of the old Minor is still controlled.
$report['concurrent_verification_vs_publication'] = compete(['report-verify', 'publication'], $reportProgram, $admins, [$reconstructionReport->id, $target->id]);
verify($report['concurrent_verification_vs_publication']['workers'][0]['result'] === 'success'
    && $reconstructionReport->verification()->sole()->decision === 'verified', 'Verification did not persist during publication contention');
verify($report['concurrent_verification_vs_publication']['workers'][1]['result'] === 'success'
    ? $reconstruction->completion()->sole()->curriculum_id === $target->id && $reportProgram->monevCycles()->count() === 2
    : $reconstruction->completion()->doesntExist() && $target->fresh()->status->value === 'approved',
    'Verification vs publication left inconsistent completion');

// A separate old cycle always has a pending Minor when the reconstruction publication races its completion.
$rolloverProgram = StudyProgram::factory()->create();
$rolloverEditor = actor(UserRole::STUDY_PROGRAM_ADMIN, $rolloverProgram);
$rolloverHead = actor(UserRole::HEAD_OF_STUDY_PROGRAM, $rolloverProgram);
$rolloverSource = Curriculum::factory()->withRatification()->create([
    'study_program_id' => $rolloverProgram->id, 'status' => 'published', 'published_at' => now(), 'ratified_at' => '2024-02-29',
]);
$rolloverCycle = app(MonevCycleService::class)->initialize($rolloverProgram, $rolloverSource);
$pendingMinor = submitReport($rolloverEditor, $rolloverCycle->obligations()->where('type', 'minor')->sole());
$rolloverObligation = $rolloverCycle->obligations()->where('type', 'reconstruction')->sole();
$rolloverReport = submitReport($rolloverEditor, $rolloverObligation);
decideReport($admins[0], $rolloverReport, 'verified');
$rolloverTarget = Curriculum::factory()->readyForReview()->create([
    'study_program_id' => $rolloverProgram->id, 'status' => 'submitted', 'source_curriculum_id' => $rolloverSource->id,
    'monev_obligation_id' => $rolloverObligation->id, 'update_type' => CurriculumUpdateType::RECONSTRUCTION,
    'ratified_at' => '2026-11-20',
]);
app(CurriculumReviewService::class)->approve($rolloverHead, $rolloverTarget);
$report['concurrent_completion_vs_rollover'] = compete(['report-verify', 'publication'], $rolloverProgram, $admins, [$pendingMinor->id, $rolloverTarget->id]);
verify($pendingMinor->obligation->completion()->exists(), 'Minor completion was lost during rollover contention');
if ($report['concurrent_completion_vs_rollover']['workers'][1]['result'] === 'rejected') {
    app(CurriculumPublicationService::class)->publish($admins[1], $rolloverTarget->fresh());
}
$successor = app(MonevCycleService::class)->current($rolloverProgram);
verify($rolloverCycle->fresh()->closed_at !== null && $successor->anchor_on->toDateString() === '2026-11-20'
    && $successor->obligations()->count() === 2 && $rolloverProgram->monevCycles()->count() === 2, 'Rollover race produced invalid successor');

// Ensure this race has an approved unpublished target regardless of which report decision won.
if ($target->fresh()->status->value === 'approved') {
    $currentReport = $currentReport->fresh();
    if ($currentReport->verificationState() === 'revision') {
        $currentReport = submitReport($reportEditors[0], $minor, 2);
        decideReport($admins[0], $currentReport, 'verified');
    }
    $duplicateProgram = $reportProgram;
    $duplicateTarget = $target;
} else {
    // If verification won both earlier races, use a fresh cycle for the duplicate publish contest.
    $duplicateProgram = StudyProgram::factory()->create();
    $duplicateEditor = actor(UserRole::STUDY_PROGRAM_ADMIN, $duplicateProgram);
    $duplicateHead = actor(UserRole::HEAD_OF_STUDY_PROGRAM, $duplicateProgram);
    $duplicateSource = Curriculum::factory()->withRatification()->create([
        'study_program_id' => $duplicateProgram->id, 'status' => 'published', 'published_at' => now(), 'ratified_at' => '2024-02-29',
    ]);
    $duplicateCycle = app(MonevCycleService::class)->initialize($duplicateProgram, $duplicateSource);
    decideReport($admins[0], submitReport($duplicateEditor, $duplicateCycle->obligations()->where('type', 'minor')->sole()), 'verified');
    $duplicateObligation = $duplicateCycle->obligations()->where('type', 'reconstruction')->sole();
    decideReport($admins[0], submitReport($duplicateEditor, $duplicateObligation), 'verified');
    $duplicateTarget = Curriculum::factory()->readyForReview()->create([
        'study_program_id' => $duplicateProgram->id, 'status' => 'submitted', 'source_curriculum_id' => $duplicateSource->id,
        'monev_obligation_id' => $duplicateObligation->id, 'update_type' => CurriculumUpdateType::RECONSTRUCTION,
        'ratified_at' => '2026-11-20',
    ]);
    app(CurriculumReviewService::class)->approve($duplicateHead, $duplicateTarget);
}
$report['concurrent_duplicate_reconstruction_publication'] = compete('publication', $duplicateProgram, $admins, [$duplicateTarget->id, $duplicateTarget->id]);
$oneWinner($report['concurrent_duplicate_reconstruction_publication']);
verify($duplicateProgram->monevCycles()->count() === 2
    && $duplicateTarget->monevObligation->completion()->sole()->curriculum_id === $duplicateTarget->id, 'Duplicate publishing created an invalid completion');

$revocationFixture = function (bool $reconstruct = false) use ($admins): array {
    $prodi = StudyProgram::factory()->create();
    $editor = actor(UserRole::STUDY_PROGRAM_ADMIN, $prodi);
    $head = actor(UserRole::HEAD_OF_STUDY_PROGRAM, $prodi);
    $source = Curriculum::factory()->withRatification()->create([
        'study_program_id' => $prodi->id, 'status' => 'published', 'published_at' => now(), 'ratified_at' => '2024-02-29',
    ]);
    $cycle = app(MonevCycleService::class)->initialize($prodi, $source);
    if ($reconstruct) {
        decideReport($admins[0], submitReport($editor, $cycle->obligations()->where('type', 'minor')->sole()), 'verified');
    }
    $obligation = $cycle->obligations()->where('type', $reconstruct ? 'reconstruction' : 'minor')->sole();
    $attempt = submitReport($editor, $obligation, 0, 'improvement');
    decideReport($admins[0], $attempt, 'verified');
    $candidate = Curriculum::factory()->readyForReview()->create([
        'study_program_id' => $prodi->id, 'status' => 'submitted', 'source_curriculum_id' => $source->id,
        'monev_obligation_id' => $obligation->id, 'ratified_at' => '2026-11-20',
        'update_type' => $reconstruct ? CurriculumUpdateType::RECONSTRUCTION : CurriculumUpdateType::MONEV_MINOR,
    ]);
    app(CurriculumReviewService::class)->approve($head, $candidate);

    return [$prodi, $obligation, $attempt, $candidate, $editor];
};
foreach ([false, true] as $reconstruct) {
    foreach ([true, false] as $revocationFirst) {
        [$prodi, $obligation, $attempt, $candidate] = $revocationFixture($reconstruct);
        $name = ($reconstruct ? 'rollover' : 'publication').($revocationFirst ? '_revocation_queued_first' : '_publication_queued_first');
        $operations = $revocationFirst ? ['report-revoke', 'publication'] : ['publication', 'report-revoke'];
        $targets = $revocationFirst ? [$attempt->id, $candidate->id] : [$candidate->id, $attempt->id];
        $report[$name] = compete($operations, $prodi, $admins, $targets, true);
        $oneWinner($report[$name]);
        $revoked = $attempt->fresh()->verificationState() === 'revoked';
        $consumed = $obligation->completion()->where('monev_verification_id', $attempt->id)->exists();
        verify($revoked !== $consumed && $candidate->fresh()->status->value === ($consumed ? 'published' : 'approved')
            && $prodi->monevCycles()->count() === ($reconstruct && $consumed ? 2 : 1), 'Revocation and consumption invariant failed');
        $report[$name]['outcome'] = $revoked ? 'revocation' : 'consumption';
    }
}
[$prodi, $obligation, $attempt, $candidate, $editor] = $revocationFixture();
$report['duplicate_revocation'] = compete('report-revoke', $prodi, $admins, [$attempt->id, $attempt->id]);
$oneWinner($report['duplicate_revocation']);
verify(DB::table('monev_verification_revocations')->where('id', $attempt->id)->count() === 1
    && AuditLog::where('entity_id', $obligation->id)->where('action', 'monev.report_verification_revoked')->count() === 1,
    'Duplicate revocation produced duplicate evidence');
[$prodi, $obligation, $attempt, $candidate, $editor] = $revocationFixture();
$report['revocation_vs_resubmission'] = compete(['report-revoke', 'report-resubmit-improvement'], $prodi, [$admins[0], $editor], [$attempt->id, $obligation->id], true);
$resubmitted = $report['revocation_vs_resubmission']['workers'][1]['result'] === 'success';
verify($attempt->fresh()->verificationState() === 'revoked' && $obligation->reportAttempts()->count() === ($resubmitted ? 2 : 1),
    'Resubmission did not respect current evidence');

$pendingProgram = StudyProgram::factory()->create();
$pendingEditor = actor(UserRole::STUDY_PROGRAM_ADMIN, $pendingProgram);
$pendingSource = Curriculum::factory()->withRatification()->create([
    'study_program_id' => $pendingProgram->id, 'status' => 'published', 'published_at' => now(), 'ratified_at' => '2024-02-29',
]);
$pendingObligation = app(MonevCycleService::class)->initialize($pendingProgram, $pendingSource)->obligations()->where('type', 'minor')->sole();
$pendingAttempt = submitReport($pendingEditor, $pendingObligation);
$report['revocation_vs_immediate_completion'] = compete(['report-revoke', 'report-verify'], $pendingProgram, $admins, [$pendingAttempt->id, $pendingAttempt->id]);
verify(array_column($report['revocation_vs_immediate_completion']['workers'], 'result') === ['rejected', 'success']
    && $pendingObligation->completion()->sole()->monev_verification_id === $pendingAttempt->id
    && $pendingAttempt->fresh()->verificationState() === 'verified', 'Revocation crossed immediate completion');

$reminderProgram = StudyProgram::factory()->create();
$reminderSource = Curriculum::factory()->withRatification()->create([
    'study_program_id' => $reminderProgram->id, 'status' => 'published', 'published_at' => now(), 'ratified_at' => '2024-02-29',
]);
$reminderObligation = app(MonevCycleService::class)->initialize($reminderProgram, $reminderSource)->obligations()->where('type', 'minor')->sole();
$noticeFor = function (User $recipient) use ($reminderProgram): Notification {
    return Notification::create([
        'user_id' => $recipient->id, 'type' => 'monev_minor_due', 'title' => 'QA ambiguous reminder', 'message' => 'QA',
        'data' => ['study_program_id' => $reminderProgram->id], 'read_at' => now(),
    ]);
};
$ambiguousNotice = $noticeFor(actor(UserRole::STUDY_PROGRAM_ADMIN, $reminderProgram))->fresh();
$targetPair = $ambiguousNotice->id.':'.$reminderObligation->id;
$report['reconciliation_vs_scheduler'] = compete(['reminder-unrelated', 'monev'], $reminderProgram, $admins, [$targetPair, $reminderObligation->id]);
verify(array_column($report['reconciliation_vs_scheduler']['workers'], 'result') === ['success', 'success'], 'Reconciliation or scheduler transaction failed');
app(MonevReminderService::class)->send();
verify($ambiguousNotice->getRawOriginal() === $ambiguousNotice->fresh()->getRawOriginal()
    && DB::table('monev_reminder_deliveries')->where('monev_obligation_id', $reminderObligation->id)
        ->where('recipient_id', $ambiguousNotice->user_id)->count() === 1
    && DB::table('monev_reminder_deliveries')->where('notification_id', $ambiguousNotice->id)->doesntExist(),
    'Unrelated reconciliation changed the original or created duplicate delivery');
$conflictNotice = $noticeFor(actor(UserRole::HEAD_OF_STUDY_PROGRAM, $reminderProgram));
$targetPair = $conflictNotice->id.':'.$reminderObligation->id;
$report['conflicting_reconciliation'] = compete(['reminder-match', 'reminder-unrelated'], $reminderProgram, $admins, [$targetPair, $targetPair]);
$oneWinner($report['conflicting_reconciliation']);
verify(DB::table('monev_reminder_reconciliations')->where('monev_obligation_id', $reminderObligation->id)
    ->where('notification_id', $conflictNotice->id)->count() === 1, 'Conflicting reconciliation wrote multiple decisions');

$rollbackProgram = StudyProgram::factory()->create(['faculty_id' => $missing->faculty_id]);
actor(UserRole::STUDY_PROGRAM_ADMIN, $rollbackProgram);
$rollbackTarget = Curriculum::factory()->readyForReview()->create(['study_program_id' => $program->id, 'status' => 'approved']);
$current = $program->curricula()->where('status', 'published')->sole();
$publicationBeforeFailure = [$current->getRawOriginal(), $rollbackTarget->fresh()->getRawOriginal()];
$counts = [AuditLog::count(), Notification::count()];
$dispatcher = AuditLog::getEventDispatcher();
AuditLog::setEventDispatcher(clone $dispatcher);
AuditLog::creating(function (AuditLog $audit): void {
    if ($audit->action !== 'curriculum.archived') {
        throw new RuntimeException('Injected audit failure');
    }
});
try {
    $operations = [
        fn () => app(FacultyReminderService::class)->send($senders[0], $rollbackProgram, ['reminder_type' => 'curriculum_missing', 'title' => 'Rollback', 'message' => 'Rollback']),
        fn () => app(CurriculumPublicationService::class)->publish($admins[0], $rollbackTarget),
    ];
    foreach ($operations as $operation) {
        try {
            $operation();
            throw new LogicException('Expected audit failure');
        } catch (RuntimeException $exception) {
            verify($exception->getMessage() === 'Injected audit failure', $exception->getMessage());
        }
        verify($counts === [AuditLog::count(), Notification::count()], 'Partial transaction persisted');
    }
} finally {
    AuditLog::setEventDispatcher($dispatcher);
}
verify($publicationBeforeFailure === [$current->fresh()->getRawOriginal(), $rollbackTarget->fresh()->getRawOriginal()], 'Partial publication state persisted');
app(FacultyReminderService::class)->send($senders[0], $rollbackProgram, ['reminder_type' => 'curriculum_missing', 'title' => 'Retry', 'message' => 'Retry']);
verify(AuditLog::count() === $counts[0] + 1 && Notification::count() === $counts[1] + 1, 'Rollback poisoned reminder retry');
app(CurriculumPublicationService::class)->publish($admins[0], $rollbackTarget);
verify($rollbackTarget->fresh()->status->value === 'published' && $current->fresh()->status->value === 'archived', 'Rollback poisoned publication retry');
$report['audit_failure_rollback_retry'] = 'PASS: manual reminder and publication rolled back';

if ($mariaDb) {
    $semester = (array) DB::table('semesters')->where('curriculum_id', $target->id)->first();
    unset($semester['id']);
    foreach ([1062 => $semester, 1452 => [...$semester, 'curriculum_id' => 0]] as $error => $row) {
        try {
            DB::table('semesters')->insert($row);
            throw new LogicException('Expected unique index or foreign key violation');
        } catch (QueryException $exception) {
            verify((int) $exception->errorInfo[1] === $error, 'Unexpected constraint error: '.$exception->getMessage());
        }
    }
    $report['foreign_key_and_unique_index'] = 'PASS';

    $reminders = app(FacultyReminderService::class);
    $dispatch = $reminders->dispatches()->where('entity_id', $missing->id)->sole();
    $manualNotice = $manualRecipient->notifications()->where('type', 'curriculum_missing')->sole();
    verify($dispatch->new_values === $manualNotice->data && $dispatch->new_values['sent_at'] === '2026-11-29T12:00:00+08:00'
        && $dispatch->getRawOriginal('created_at') === $manualNotice->getRawOriginal('created_at'), 'Audit and notification timestamps or JSON differ');
    $nextAllowed = $reminders->preview($senders[1], $missing, null, 'curriculum_missing')['next'];
    verify($nextAllowed?->toIso8601String() === '2026-11-30T12:00:00+08:00', 'Preview lost 24-hour cooldown');
    $manual = ['reminder_type' => 'curriculum_missing', 'title' => 'Cooldown QA', 'message' => 'Exact boundary'];
    Carbon::setTestNow($nextAllowed->copy()->subSecond());
    try {
        $reminders->send($senders[1], $missing, $manual);
        throw new LogicException('Cooldown ended early');
    } catch (ValidationException $exception) {
        verify(isset($exception->errors()['cooldown']), $exception->getMessage());
    }
    Carbon::setTestNow($nextAllowed);
    $reminders->send($senders[1], $missing, $manual);
    verify($reminders->dispatches()->where('entity_id', $missing->id)->count() === 2, 'Cooldown did not end at 24 hours');

    $render = function (User $user, string $url, string $expected): void {
        Auth::guard('web')->setUser($user);
        $response = app(HttpKernel::class)->handle(Request::create($url));
        verify($response->getStatusCode() === 200 && str_contains($response->getContent(), $expected), 'Unexpected response for '.$url.' ('.$response->getStatusCode().')');
    };
    $reviewTarget = Curriculum::factory()->readyForReview()->create(['study_program_id' => $program->id, 'status' => 'submitted']);
    app(CurriculumReviewService::class)->approve($reviewer, $reviewTarget, 'MariaDB QA');
    $render($senders[0], route('faculty-admin.monitoring.index'), e($missing->name));
    $render($senders[0], route('faculty-admin.monitoring.show', $missing), 'Cooldown QA');
    $render($admins[0], route('university-admin.publications.index', ['search' => $program->name]), e($reviewTarget->name));
    $render($admins[0], route('university-admin.publications.show', $reviewTarget), e($reviewTarget->name));
    $render($manualRecipient, route('notifications.index'), '2026-11-29T12:00:00+08:00');
    $report['application_routes'] = 'PASS: faculty monitoring, reminder history, publication queue and readiness, notification center';
    $published = app(CurriculumPublicationService::class)->publish($admins[0], $reviewTarget);
    $review = CurriculumReview::where('curriculum_id', $reviewTarget->id)->sole();
    foreach ([$review->reviewed_at, $published->approved_at, $published->published_at] as $timestamp) {
        verify($timestamp->toIso8601String() === $nextAllowed->toIso8601String(), 'Review/publication timestamp mismatch');
    }
    foreach (['curriculum.approved', 'curriculum.published'] as $action) {
        $audit = AuditLog::where('action', $action)->where('entity_id', $reviewTarget->id)->sole();
        verify($audit->created_at->toIso8601String() === $nextAllowed->toIso8601String(), 'Workflow audit timestamp mismatch');
    }
    $nativeEpoch = (int) DB::table('curricula')->where('id', $published->id)->selectRaw('UNIX_TIMESTAMP(published_at) AS epoch')->value('epoch');
    verify($nativeEpoch - $published->published_at->timestamp === 3600, 'Unexpected SQL vs application timestamp interpretation');

    $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains($event->command ?? '', 'curriculum:send-monev-reminders'));
    verify($event?->timezone === 'Asia/Makassar', 'Missing WITA scheduler timezone');
    foreach (['2026-11-29 23:59:00' => false, '2026-11-30 00:00:00' => true, '2026-11-30 08:00:00' => false] as $utc => $expected) {
        Carbon::setTestNow(Carbon::parse($utc, 'UTC'));
        verify($event->isDue($app) === $expected, 'Unexpected scheduler boundary at '.$utc.' UTC');
    }
    $boundary = Curriculum::factory()->withRatification()->create([
        'status' => 'published', 'ratified_at' => '2024-02-29', 'published_at' => '2024-03-01 00:00:00',
    ]);
    app(MonevCycleService::class)->initialize($boundary->studyProgram, $boundary);
    $boundaryRecipient = actor(UserRole::STUDY_PROGRAM_ADMIN, $boundary->studyProgram);
    foreach (['2026-02-27 15:59:59' => 0, '2026-02-27 16:00:00' => 1, '2028-02-28 15:59:59' => 1, '2028-02-28 16:00:00' => 2] as $utc => $expected) {
        Carbon::setTestNow(Carbon::parse($utc, 'UTC'));
        app(MonevReminderService::class)->send();
        verify($boundaryRecipient->notifications()->count() === $expected, 'Unexpected Monev boundary at '.$utc.' UTC');
    }
    verify($boundary->fresh()->ratified_at->toDateString() === '2024-02-29'
        && $boundaryRecipient->notifications()->orderBy('id')->get()->map(fn (Notification $notification) => $notification->data['due_date'])->all() === ['2026-02-28', '2028-02-29'], 'Date-only values shifted');
    $report['timezone'] = ['scheduler', 'Monev boundaries', '24-hour cooldown', 'workflow and notification wall times'];
    $report['sql_timestamp_epoch_offset_seconds'] = 3600;

}
verify(Artisan::call('migrate:reset', ['--force' => true, '--no-interaction' => true]) === 0, Artisan::output());
verify(DB::table('information_schema.TABLES')->where('TABLE_SCHEMA', $database)->pluck('TABLE_NAME')->all() === ['migrations']
    && DB::table('migrations')->count() === 0, 'Full rollback left application tables or migration records');
$report['migration_reset'] = 'PASS: all 25 migrations rolled back on disposable database';
$report['result'] = 'PASS';
file_put_contents($isolated.'/result.json', json_encode($report, JSON_PRETTY_PRINT));
echo json_encode($report, JSON_PRETTY_PRINT).PHP_EOL;
