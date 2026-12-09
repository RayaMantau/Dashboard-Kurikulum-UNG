<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Curriculum;
use App\Models\CurriculumCourse;
use App\Models\CurriculumReview;
use App\Models\Document;
use App\Models\Faculty;
use App\Models\Notification;
use App\Models\Semester;
use App\Models\StudyProgram;
use App\Models\User;
use App\Services\Curriculum\CurriculumSubmissionService;
use App\Services\Curriculum\FacultyCompletenessService;
use App\Services\Curriculum\FacultyReminderService;
use App\Services\Curriculum\MonevCycleService;
use App\Services\NotificationTargetResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class Phase12IntegrationTest extends TestCase
{
    use RefreshDatabase;

    private array $uploads = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('documents');
    }

    private function actor(UserRole $role, StudyProgram $program): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true, 'password' => 'Integration-password-123',
            'faculty_id' => $role === UserRole::UNIVERSITY_ADMIN ? null : $program->faculty_id,
            'study_program_id' => in_array($role, [UserRole::STUDY_PROGRAM_ADMIN, UserRole::HEAD_OF_STUDY_PROGRAM], true) ? $program->id : null]);
    }

    private function login(User $user): void
    {
        if (auth()->check()) {
            $this->post(route('logout'))->assertRedirect(route('home'));
            $this->assertGuest();
        }
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'Integration-password-123'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    private function pdf(): UploadedFile
    {
        $file = UploadedFile::fake()->createWithContent('dokumen.pdf', "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF");
        $this->uploads[] = $file;

        return new UploadedFile($file->getPathname(), 'dokumen.pdf', 'application/pdf', null, true);
    }

    private function metadata(array $changes = []): array
    {
        return ['name' => 'Kurikulum Integrasi 2026', 'year' => 2026, 'effective_year' => 2026, 'total_sks' => 3,
            'total_semesters' => 1, 'description' => 'Integrasi lintas role', 'ratified_at' => '2026-11-01',
            'external_document_url' => 'https://example.test/kurikulum.pdf', ...$changes];
    }

    public static function cycles(): array
    {
        return ['direct approval' => [0], 'two revision cycles' => [2]];
    }

    #[DataProvider('cycles')]
    public function test_http_workflow_from_login_uploads_structure_revision_through_publication(int $cycles): void
    {
        $program = StudyProgram::factory()->create();
        $editor = $this->actor(UserRole::STUDY_PROGRAM_ADMIN, $program);
        $head = $this->actor(UserRole::HEAD_OF_STUDY_PROGRAM, $program);
        $faculty = $this->actor(UserRole::FACULTY_ADMIN, $program);
        $publisher = $this->actor(UserRole::UNIVERSITY_ADMIN, $program);
        $old = Curriculum::factory()->create(['study_program_id' => $program->id, 'status' => CurriculumStatus::PUBLISHED, 'published_at' => now()->subYear()]);
        $oldPublication = $old->published_at;
        $this->login($editor);
        $curriculum = Curriculum::factory()->create(['study_program_id' => $program->id, 'created_by' => $editor->id, 'total_semesters' => 1]);
        $this->put(route('admin.curricula.update', $curriculum), $this->metadata(['sk' => $this->pdf(), 'status' => 'published', 'study_program_id' => 999]))
            ->assertSessionHasNoErrors()->assertRedirect();
        $curriculum->refresh();
        $this->assertSame('Kurikulum Integrasi 2026', $curriculum->name);
        $this->assertSame($editor->id, $curriculum->created_by);
        $this->assertSame($program->id, $curriculum->study_program_id);
        $this->assertSame(CurriculumStatus::DRAFT, $curriculum->status);
        $sk = $curriculum->documents()->where('document_type', Document::RATIFICATION_DECREE)->sole();
        Storage::disk('documents')->assertExists($sk->file_path);
        $this->post(route('admin.curricula.documents.store', $curriculum), ['title' => 'Dokumen Resmi', 'file' => $this->pdf(), 'visibility' => 'public'])->assertSessionHasNoErrors();
        $this->post(route('admin.curricula.semesters.store', $curriculum), ['semester_number' => 1, 'total_sks' => 3])->assertSessionHasNoErrors();
        $semester = Semester::where('curriculum_id', $curriculum->id)->sole();
        $this->post(route('admin.courses.store'), ['code' => 'IF101', 'name' => 'Algoritma', 'description' => 'Dasar'])->assertSessionHasNoErrors();
        $course = Course::where('study_program_id', $program->id)->sole();
        $this->post(route('admin.curricula.courses.store', $curriculum), ['course_id' => $course->id, 'semester_id' => $semester->id,
            'sks' => 3, 'course_type' => 'wajib'])->assertSessionHasNoErrors();
        $snapshot = CurriculumCourse::where('curriculum_id', $curriculum->id)->sole()->getAttributes();
        $this->assertTrue(app(CurriculumSubmissionService::class)->readiness($curriculum->fresh())['is_ready']);
        $monitor = app(FacultyCompletenessService::class);
        $this->assertSame(1, $monitor->listing($faculty, [])['summary']['unsubmitted']);
        $this->post(route('admin.curricula.submit.store', $curriculum))->assertSessionHasNoErrors();
        $this->assertNotNull($curriculum->fresh()->submitted_at);
        $this->assertSame(1, $monitor->listing($faculty, [])['summary']['submitted']);
        $this->assertEquals([$head->id], Notification::where('type', 'curriculum_submitted')->pluck('user_id')->unique()->all());
        for ($cycle = 1; $cycle <= $cycles; $cycle++) {
            $this->login($head);
            $this->get(route('kaprodi.submissions.show', $curriculum))->assertOk();
            $this->post(route('kaprodi.submissions.revision', $curriculum), ['notes' => '   '])->assertSessionHasErrors('notes');
            $note = 'Revisi '.$cycle.' <script>unsafe</script>';
            $this->post(route('kaprodi.submissions.revision', $curriculum), ['notes' => $note])->assertSessionHasNoErrors();
            $this->assertSame(CurriculumStatus::REVISION, $curriculum->fresh()->status);
            $this->assertDatabaseHas('notifications', ['user_id' => $editor->id, 'type' => 'curriculum_revision_requested']);
            $this->login($publisher);
            $this->post(route('university-admin.publications.store', $curriculum), ['confirm' => '1'])->assertForbidden();
            $this->login($editor);
            $this->get(route('admin.curricula.index'))->assertOk()->assertSee($note)->assertDontSee('<script>unsafe</script>', false);
            $this->put(route('admin.curricula.update', $curriculum), $this->metadata(['total_sks' => 0]))->assertSessionHasNoErrors();
            $this->post(route('admin.curricula.submit.store', $curriculum))->assertSessionHasErrors('submission');
            $this->put(route('admin.curricula.update', $curriculum), $this->metadata(['description' => 'Perbaikan '.$cycle]))->assertSessionHasNoErrors();
            $this->post(route('admin.curricula.submit.store', $curriculum))->assertSessionHasNoErrors();
            $this->get(route('admin.curricula.index'))->assertOk()->assertDontSee($note);
            $this->get(route('internal.curricula.history', $curriculum))->assertOk()->assertSee($note);
        }
        $this->login($head);
        $this->get(route('kaprodi.submissions.show', $curriculum))->assertOk();
        $this->post(route('kaprodi.submissions.approve', $curriculum))->assertSessionHasNoErrors();
        $this->assertSame(CurriculumStatus::APPROVED, $curriculum->fresh()->status);
        $this->assertNotNull($curriculum->fresh()->approved_at);
        $this->assertSame(1, $monitor->listing($faculty, [])['summary']['approved']);
        $this->assertEquals([$publisher->id], Notification::where('type', 'curriculum_approved')->pluck('user_id')->all());
        $this->login($publisher);
        $this->get(route('university-admin.publications.show', $curriculum))->assertOk()->assertSee('Dokumen Resmi');
        $this->get(route('university-admin.publications.documents.download', [$curriculum, $sk]))->assertOk();
        $this->post(route('university-admin.publications.store', $curriculum))->assertSessionHasErrors('confirm');
        $this->post(route('university-admin.publications.store', $curriculum), ['confirm' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(CurriculumStatus::PUBLISHED, $curriculum->fresh()->status);
        $this->assertNotNull($curriculum->fresh()->published_at);
        $this->assertSame(CurriculumStatus::ARCHIVED, $old->fresh()->status);
        $this->assertEquals($oldPublication, $old->fresh()->published_at);
        $this->assertNotNull($old->fresh()->archived_at);
        $this->assertEqualsCanonicalizing([$editor->id, $head->id], Notification::where('type', 'curriculum_published')->pluck('user_id')->all());
        $this->assertDatabaseHas('audit_logs', ['action' => 'curriculum.published', 'user_id' => $publisher->id, 'entity_id' => $curriculum->id]);
        $this->assertSame($cycles + 1, CurriculumReview::where('curriculum_id', $curriculum->id)->count());
        $this->assertSame($snapshot, CurriculumCourse::where('curriculum_id', $curriculum->id)->sole()->getAttributes());
        $this->assertSame($curriculum->id, $monitor->listing($faculty, [])['rows'][$program->id]['current']->id);
        $this->post(route('logout'))->assertRedirect(route('home'));
        $this->get(route('home'))->assertOk()->assertSee($program->name)->assertSee(route('study-programs.curricula.show', [$program->slug, $curriculum->id]), false)->assertDontSee($sk->file_path);
        $this->get(route('study-programs.curricula.documents.download', [$program->slug, $curriculum, $sk]))->assertNotFound();
        $document = $curriculum->documents()->where('document_type', Document::CURRICULUM)->sole();
        $this->get(route('study-programs.curricula.documents.download', [$program->slug, $curriculum, $document]))->assertOk();
    }

    public function test_all_monitoring_scenarios_and_manual_automatic_reminders_coexist(): void
    {
        $faculty = Faculty::factory()->create();
        $targets = [];
        foreach (['missing', 'incomplete', 'ready', 'revision', 'submitted', 'approved', 'published', 'published_developing', 'multiple', 'archived'] as $scenario) {
            $program = StudyProgram::factory()->create(['faculty_id' => $faculty->id]);
            $admin = $this->actor(UserRole::STUDY_PROGRAM_ADMIN, $program);
            if ($scenario === 'missing') {
                $targets[] = [$program, null, 'curriculum_missing', $admin];

                continue;
            }
            $status = match ($scenario) {
                'revision', 'submitted', 'approved', 'published', 'archived' => $scenario, default => 'draft'
            };
            $factory = Curriculum::factory();
            $curriculum = ($scenario === 'ready' ? $factory->readyForReview() : $factory)->create(['study_program_id' => $program->id, 'status' => $status]);
            if (in_array($scenario, ['incomplete', 'ready', 'revision', 'published_developing', 'multiple'], true)) {
                $type = FacultyReminderService::reason($curriculum, app(CurriculumSubmissionService::class)->readiness($curriculum));
                $targets[] = [$program, $curriculum, $type, $admin];
            }
            if ($scenario === 'published_developing') {
                $published = Curriculum::factory()->withRatification()->create(['study_program_id' => $program->id,
                    'status' => 'published', 'ratified_at' => '2020-01-01', 'published_at' => '2020-01-02 00:00:00']);
                app(MonevCycleService::class)->initialize($program, $published);
                $head = $this->actor(UserRole::HEAD_OF_STUDY_PROGRAM, $program);
            }
            if ($scenario === 'multiple') {
                $ready = Curriculum::factory()->legacyUnfinished()->readyForReview()->create(['study_program_id' => $program->id]);
                $targets[] = [$program, $ready, 'curriculum_not_submitted', $admin];
            }
        }
        $sender = $this->actor(UserRole::FACULTY_ADMIN, $program);
        $summary = app(FacultyCompletenessService::class)->listing($sender, [])['summary'];
        $this->assertSame(['total' => 10, 'none' => 1, 'incomplete' => 8, 'unsubmitted' => 2, 'submitted' => 1, 'revision' => 1, 'approved' => 1, 'published' => 2], $summary);
        foreach ($targets as [$targetProgram, $target, $type, $admin]) {
            $payload = ['curriculum_id' => $target?->id, 'reminder_type' => $type, 'title' => 'Pengingat integrasi', 'message' => 'Lengkapi sesuai checklist.', 'confirmation' => 1];
            $url = route('faculty-admin.monitoring.reminders.store', $targetProgram);
            $this->actingAs($sender)->post($url, $payload)->assertSessionHasNoErrors();
            $this->post($url, $payload)->assertSessionHasErrors('cooldown');
            $notification = Notification::where('user_id', $admin->id)->latest('id')->first();
            $this->assertSame($target?->id, $notification->data['curriculum_id']);
            $links = app(NotificationTargetResolver::class)->resolve($admin, collect([$notification]));
            $this->actingAs($admin)->get($links[$notification->id])->assertOk();
        }
        $this->assertSame(7, AuditLog::where('action', FacultyReminderService::ACTION)->count());
        $manual = Notification::where('data->source', FacultyReminderService::SOURCE)->get()->toJson();
        $this->travelTo(now()->setDate(2026, 11, 29));
        $this->artisan('curriculum:send-monev-reminders')->assertSuccessful();
        $this->artisan('curriculum:send-monev-reminders')->assertSuccessful();
        $this->assertSame(6, Notification::whereIn('type', ['monev_minor_due', 'reconstruction_due'])->count());
        $this->assertSame($manual, Notification::where('data->source', FacultyReminderService::SOURCE)->get()->toJson());
        [$program, $ready, $type, $admin] = $targets[2];
        $this->actingAs($admin)->post(route('admin.curricula.submit.store', $ready))->assertSessionHasNoErrors();
        $this->actingAs($sender)->post(route('faculty-admin.monitoring.reminders.store', $program), ['curriculum_id' => $ready->id, 'reminder_type' => $type, 'title' => 'Stale', 'message' => 'Stale', 'confirmation' => 1])->assertSessionHasErrors('reminder_type');
        $this->assertSame(2, app(FacultyCompletenessService::class)->listing($sender, [])['summary']['submitted']);
    }
}
