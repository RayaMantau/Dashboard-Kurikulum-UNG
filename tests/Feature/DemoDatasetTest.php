<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Curriculum;
use App\Models\Document;
use App\Models\Faculty;
use App\Models\Notification;
use App\Models\StudyProgram;
use App\Models\User;
use App\Services\Curriculum\CurriculumSubmissionService;
use App\Services\Curriculum\MonevProgressService;
use App\Services\NotificationTargetResolver;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class DemoDatasetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('documents');
    }

    public function test_demo_dataset_covers_workflow_scope_private_pdfs_and_monev(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->assertDatabaseCount('faculties', 2);
        $this->assertDatabaseCount('study_programs', 7);
        $this->assertDatabaseCount('users', 17);
        $this->assertSame(['approved' => 1, 'archived' => 1, 'draft' => 2, 'published' => 3, 'revision' => 1, 'submitted' => 1], Curriculum::query()->selectRaw('status, count(*) as total')->groupBy('status')->orderBy('status')->pluck('total', 'status')->all());
        $this->assertDatabaseCount('semesters', 64);
        $this->assertDatabaseCount('courses', 225);
        $this->assertDatabaseCount('curriculum_courses', 360);
        $this->assertSame(8, Document::where('document_type', Document::CURRICULUM)->count());
        $this->assertSame(9, Document::where('document_type', Document::RATIFICATION_DECREE)->count());
        $this->assertSame(1, StudyProgram::doesntHave('curricula')->count());
        $this->assertSame(1, Curriculum::all()->filter(fn ($c) => ! app(CurriculumSubmissionService::class)->readiness($c)['is_ready'])->count());
        foreach (Curriculum::has('semesters')->with('semesters', 'curriculumCourses')->get() as $curriculum) {
            $this->assertEquals($curriculum->total_sks, $curriculum->curriculumCourses->sum('sks'));
            $this->assertEquals($curriculum->total_sks, $curriculum->semesters->sum('total_sks'));
            $this->assertCount(8, $curriculum->semesters);
            $this->assertTrue($curriculum->curriculumCourses->every(fn ($course) => filled($course->course_code) && filled($course->course_name)));
        }
        foreach (Document::all() as $document) {
            $content = Storage::disk('documents')->get($document->file_path);
            $this->assertStringStartsWith('%PDF-1.4', $content);
            $this->assertStringContainsString('DATA SIMULASI', $content);
            $this->assertSame('application/pdf', (new \finfo(FILEINFO_MIME_TYPE))->buffer($content));
            preg_match('/startxref\n(\d+)\n/', $content, $match);
            $this->assertSame('xref', substr($content, (int) $match[1], 4));
        }
        $states = StudyProgram::has('currentMonevCycle')->with('currentMonevCycle.obligations')->get()
            ->map(fn (StudyProgram $program) => app(MonevProgressService::class)->publicSchedule($program->currentMonevCycle)['state'])->sort()->values()->all();
        $this->assertSame(['minor', 'reconstruction', 'upcoming'], $states);
        foreach (AuditLog::where('action', 'curriculum.published')->with('user')->get() as $audit) {
            $this->assertSame(UserRole::UNIVERSITY_ADMIN, $audit->user->role);
        }
        $this->assertSame(6, Notification::distinct()->count('type'));
        foreach (User::with('notifications')->get() as $user) {
            $this->assertTrue(Hash::check('password', $user->password));
            $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('dashboard'));
            $this->assertAuthenticatedAs($user);
            $this->post(route('logout'))->assertRedirect(route('home'));
            $this->assertGuest();
            $this->assertCount($user->notifications->count(), app(NotificationTargetResolver::class)->resolve($user, $user->notifications));
        }
        $published = Curriculum::where('status', CurriculumStatus::PUBLISHED)->first();
        $sk = $published->documents()->where('document_type', Document::RATIFICATION_DECREE)->first();
        $this->get(route('study-programs.curricula.documents.download', [$published->studyProgram, $published, $sk]))->assertNotFound();
    }

    public function test_rerun_preserves_all_data_and_private_file_fingerprints(): void
    {
        $unrelated = Faculty::factory()->create(['code' => 'OTHER', 'slug' => 'not-demo']);
        $beforeUnrelated = $unrelated->fresh()->getAttributes();
        $this->seed(DatabaseSeeder::class);
        $before = $this->fingerprint();
        User::where('email', 'admin.prodi@example.test')->update(['name' => 'Manual demo edit']);
        $afterEdit = $this->fingerprint();
        $this->seed(DatabaseSeeder::class);
        $this->assertSame($afterEdit, $this->fingerprint());
        $this->assertNotSame($before, $afterEdit);
        $this->assertSame($beforeUnrelated, $unrelated->fresh()->getAttributes());
    }

    public function test_colliding_non_demo_identity_aborts_without_mutation(): void
    {
        $faculty = Faculty::factory()->create(['code' => 'FT']);
        $before = $this->fingerprint();
        try {
            $this->seed(DatabaseSeeder::class);
            $this->fail('Existing data must not be overwritten.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('bertabrakan', $exception->getMessage());
        }
        $this->assertSame($before, $this->fingerprint());
        $this->assertSame($faculty->name, $faculty->fresh()->name);
        $this->assertSame([], Storage::disk('documents')->allFiles());
    }

    public function test_failure_rolls_back_demo_records_and_new_private_files(): void
    {
        $dispatcher = AuditLog::getEventDispatcher();
        AuditLog::setEventDispatcher(clone $dispatcher);
        AuditLog::creating(function (AuditLog $audit): void {
            if ($audit->action === 'demo.seeded') {
                throw new RuntimeException('Simulated demo failure');
            }
        });
        try {
            $this->seed(DatabaseSeeder::class);
            $this->fail('Failure must propagate.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated demo failure', $exception->getMessage());
        } finally {
            AuditLog::setEventDispatcher($dispatcher);
        }
        foreach (['users', 'faculties', 'curricula', 'audit_logs', 'notifications', 'documents'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertSame([], Storage::disk('documents')->allFiles());
    }

    private function fingerprint(): string
    {
        $data = [];
        foreach (['users', 'faculties', 'study_programs', 'curricula', 'semesters', 'courses', 'curriculum_courses', 'documents', 'curriculum_reviews', 'audit_logs', 'notifications'] as $table) {
            $data[$table] = DB::table($table)->orderBy('id')->get()->toJson();
        }
        foreach (Storage::disk('documents')->allFiles() as $file) {
            $data['file:'.$file] = hash('sha256', Storage::disk('documents')->get($file));
        }

        return hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
    }
}
