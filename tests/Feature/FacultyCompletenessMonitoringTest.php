<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Enums\UserRole;
use App\Models\Curriculum;
use App\Models\CurriculumReview;
use App\Models\Document;
use App\Models\Faculty;
use App\Models\StudyProgram;
use App\Models\User;
use App\Services\Curriculum\CurriculumSubmissionService;
use App\Services\Curriculum\FacultyCompletenessService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FacultyCompletenessMonitoringTest extends TestCase
{
    use RefreshDatabase;

    private function actor(?Faculty $faculty = null): User
    {
        return User::factory()->create(['role' => UserRole::FACULTY_ADMIN, 'is_active' => true,
            'faculty_id' => ($faculty ?? Faculty::factory()->create(['is_active' => true]))->id]);
    }

    private function program(User $actor, array $attributes = []): StudyProgram
    {
        return StudyProgram::factory()->create(['faculty_id' => $actor->faculty_id, 'is_active' => true, ...$attributes]);
    }

    private function index(array $filters = []): string
    {
        return route('faculty-admin.monitoring.index', $filters);
    }

    private function detail(StudyProgram $program, array $filters = []): string
    {
        return route('faculty-admin.monitoring.show', ['studyProgram' => $program, ...$filters]);
    }

    public function test_scope_no_curriculum_inactive_units_forged_filters_and_read_only_routes(): void
    {
        $actor = $this->actor();
        $own = $this->program($actor);
        $other = StudyProgram::factory()->create();
        $inactive = $this->program($actor, ['is_active' => false]);
        $this->get($this->index())->assertRedirect(route('login'));
        $this->get($this->detail($own))->assertRedirect(route('login'));
        $response = $this->actingAs($actor)->get($this->index(['faculty_id' => $other->faculty_id, 'study_program_id' => $other->id]))
            ->assertOk()->assertSee($own->name)->assertDontSee($other->name)->assertDontSee($inactive->name)->assertSee('0%');
        $this->assertSame(1, $response->viewData('summary')['none']);
        $this->get($this->detail($own))->assertOk()->assertSee('Belum Ada Kurikulum');
        $this->get($this->detail($other))->assertForbidden();
        $this->get($this->detail($inactive))->assertForbidden();
        foreach (['post', 'put', 'patch', 'delete'] as $method) {
            $this->{$method}($this->detail($own))->assertStatus(405);
        }
        $actor->faculty->update(['is_active' => false]);
        $this->get($this->index())->assertForbidden();
        $this->get($this->detail($own))->assertForbidden();
        $actor->update(['faculty_id' => null]);
        $this->get($this->index())->assertForbidden();
        $this->get($this->index(['status' => 'invalid']))->assertForbidden();
    }

    public function test_inactive_users_and_other_roles_cannot_use_faculty_monitoring(): void
    {
        $owner = $this->actor();
        $program = $this->program($owner);
        foreach (UserRole::cases() as $role) {
            if ($role === UserRole::FACULTY_ADMIN) {
                continue;
            }
            $actor = User::factory()->create(['role' => $role, 'faculty_id' => $program->faculty_id, 'is_active' => true]);
            $this->actingAs($actor)->get($this->index())->assertForbidden();
            $this->get($this->detail($program))->assertForbidden();
        }
        $owner->update(['is_active' => false]);
        $this->actingAs($owner)->get($this->index())->assertForbidden();
        $this->get($this->detail($program))->assertForbidden();
    }

    public static function missingRequirements(): array
    {
        return [
            'name' => ['name', 'Nama kurikulum wajib', 75],
            'year' => ['year', 'Tahun kurikulum wajib', 75],
            'zero SKS' => ['sks', 'Total SKS kurikulum harus lebih', 75],
            'ratification date' => ['date', 'Tanggal pengesahan wajib', 75],
            'external URL' => ['url', 'Link file kurikulum HTTP/HTTPS wajib', 75],
            'unsafe URL' => ['unsafe', 'Link file kurikulum HTTP/HTTPS wajib', 75],
            'SK' => ['sk', 'SK pengesahan kurikulum wajib', 75],
            'ordinary document' => ['document', 'Dokumen kurikulum resmi wajib', 75],
            'semester structure' => ['semester', 'Struktur semester harus lengkap', 75],
            'no courses' => ['courses', 'Minimal harus terdapat satu mata kuliah', 75],
            'no semesters or courses' => ['empty_structure', 'Minimal harus terdapat satu semester', 50],
        ];
    }

    #[DataProvider('missingRequirements')]
    public function test_checklist_matches_authoritative_submission_rules(string $missing, string $message, int $percentage): void
    {
        $actor = $this->actor();
        $program = $this->program($actor);
        $version = Curriculum::factory()->readyForReview()->create(['study_program_id' => $program->id]);
        match ($missing) {
            'name' => $version->update(['name' => ' ']),
            'year' => $version->update(['year' => 0]),
            'sks' => $version->update(['total_sks' => 0]),
            'date' => $version->update(['ratified_at' => null]),
            'url' => $version->update(['external_document_url' => null]),
            'unsafe' => $version->update(['external_document_url' => 'javascript:alert(1)']),
            'sk' => $version->documents()->where('document_type', Document::RATIFICATION_DECREE)->delete(),
            'document' => $version->documents()->where('document_type', Document::CURRICULUM)->delete(),
            'semester' => $version->update(['total_semesters' => 2]),
            'courses' => $version->curriculumCourses()->delete(),
            'empty_structure' => $version->semesters()->delete(),
        };
        $service = app(CurriculumSubmissionService::class);
        $fresh = $service->readiness($version->fresh());
        $batch = $service->readiness($service->withReadiness(Curriculum::query())->findOrFail($version->id));
        $this->assertSame($fresh, $batch);
        $this->assertFalse($fresh['is_ready']);
        $this->assertSame($percentage, $fresh['percentage']);
        try {
            $service->validateCompleteness($version->fresh());
            $this->fail('Incomplete curriculum was accepted.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString($message, $exception->getMessage());
        }
        $this->actingAs($actor)->get($this->detail($program))->assertOk()->assertSee($message)->assertSee($percentage.'%')->assertDontSee('javascript:alert');
        $response = $this->get($this->index(['completeness' => 'incomplete']))->assertOk();
        $this->assertSame([$program->id], $response->viewData('programs')->pluck('id')->all());
    }

    public static function statuses(): array
    {
        return array_map(fn (CurriculumStatus $status): array => [$status], CurriculumStatus::cases());
    }

    #[DataProvider('statuses')]
    public function test_all_statuses_are_assessable_without_workflow_state_becoming_a_missing_requirement(CurriculumStatus $status): void
    {
        $actor = $this->actor();
        $program = $this->program($actor);
        $version = Curriculum::factory()->readyForReview()->create(['study_program_id' => $program->id, 'status' => $status]);
        $response = $this->actingAs($actor)->get($this->index(['status' => $status->value, 'completeness' => 'complete']))->assertOk();
        $this->assertSame([$program->id], $response->viewData('programs')->pluck('id')->all());
        $row = $response->viewData('rows')[$program->id];
        $this->assertSame(100, $row['assessment']['percentage']);
        $this->assertSame(in_array($status, [CurriculumStatus::DRAFT, CurriculumStatus::REVISION], true), $row['flags']['unsubmitted']);
        $this->get($this->detail($program))->assertOk()->assertSee($status->label())->assertSee('100%');
        $this->assertSame($status, $version->fresh()->status);
    }

    public function test_published_and_multiple_pending_versions_are_not_hidden_by_the_representative(): void
    {
        $actor = $this->actor();
        $program = $this->program($actor);
        $published = Curriculum::factory()->readyForReview()->create(['study_program_id' => $program->id, 'status' => CurriculumStatus::PUBLISHED, 'year' => 2022]);
        $old = Curriculum::factory()->create(['study_program_id' => $program->id, 'year' => 2025, 'name' => 'Draft lama belum lengkap']);
        $revision = Curriculum::factory()->legacyUnfinished()->readyForReview()->create(['study_program_id' => $program->id, 'status' => CurriculumStatus::REVISION, 'year' => 2026]);
        $approved = Curriculum::factory()->legacyUnfinished()->readyForReview()->create(['study_program_id' => $program->id, 'status' => CurriculumStatus::APPROVED, 'year' => 2026]);
        $response = $this->actingAs($actor)->get($this->index(['completeness' => 'incomplete']))->assertOk()->assertSee($published->name)->assertSee($approved->name)->assertSee('3 versi pengembangan');
        $row = $response->viewData('rows')[$program->id];
        $this->assertSame($approved->id, $row['representative']->id);
        $this->assertSame($published->id, $row['current']->id);
        $this->assertSame(1, $row['pending_incomplete']);
        $this->assertSame(1, $row['unsubmitted_count']);
        foreach (['incomplete', 'revision', 'approved', 'published', 'unsubmitted'] as $key) {
            $this->assertSame(1, $response->viewData('summary')[$key]);
        }
        $this->get($this->detail($program))->assertOk()->assertSee($old->name)->assertSee($revision->name)->assertSee($approved->name)->assertSee('Belum Mengajukan Ulang');
        $this->get($this->index(['status' => 'draft']))->assertViewHas('programs', fn ($programs) => $programs->total() === 1);
        $this->get(route('home'))->assertOk()->assertDontSee($old->name);
    }

    public function test_published_and_incomplete_draft_and_archive_only_states_are_distinct(): void
    {
        $actor = $this->actor();
        $program = $this->program($actor);
        $archivedProgram = $this->program($actor);
        $published = Curriculum::factory()->readyForReview()->create(['study_program_id' => $program->id, 'status' => CurriculumStatus::PUBLISHED]);
        $draft = Curriculum::factory()->create(['study_program_id' => $program->id, 'year' => 2026]);
        Curriculum::factory()->readyForReview()->create(['study_program_id' => $archivedProgram->id, 'status' => CurriculumStatus::ARCHIVED]);
        $result = app(FacultyCompletenessService::class)->listing($actor, []);
        $this->assertSame($draft->id, $result['rows'][$program->id]['representative']->id);
        $this->assertSame($published->id, $result['rows'][$program->id]['current']->id);
        $this->assertNull($result['rows'][$archivedProgram->id]['current']);
        $this->assertSame(0, $result['rows'][$archivedProgram->id]['pending_count']);
        $this->assertFalse($result['rows'][$archivedProgram->id]['flags']['none']);
        $this->actingAs($actor)->get($this->detail($archivedProgram))->assertOk()->assertSee('Belum ada kurikulum aktif')->assertSee('Diarsipkan');
    }

    public function test_search_filters_pagination_stable_order_and_summary_not_limited_to_page(): void
    {
        $actor = $this->actor();
        $programs = StudyProgram::factory()->count(17)->create(['faculty_id' => $actor->faculty_id, 'is_active' => true, 'name' => 'Program Sama']);
        foreach ($programs as $program) {
            Curriculum::factory()->readyForReview()->create(['study_program_id' => $program->id]);
        }
        $this->program($actor, ['name' => 'Tanpa Versi']);
        $this->actingAs($actor);
        $filters = ['search' => '  Program Sama  ', 'status' => 'unsubmitted', 'completeness' => 'complete'];
        $response = $this->get($this->index($filters))->assertOk();
        $page = $response->viewData('programs');
        $this->assertCount(15, $page);
        $this->assertSame(17, $page->total());
        $this->assertSame($programs->take(15)->pluck('id')->all(), $page->pluck('id')->all());
        $this->assertSame(18, $response->viewData('summary')['total']);
        $this->assertSame(17, $response->viewData('summary')['unsubmitted']);
        foreach (['search=', 'status=unsubmitted', 'completeness=complete'] as $query) {
            $this->assertStringContainsString($query, $page->nextPageUrl());
        }
        $this->get($this->index([...$filters, 'page' => 2]))->assertViewHas('programs', fn ($page) => $page->count() === 2);
        $this->get($this->index(['search' => $programs->first()->code]))->assertViewHas('programs', fn ($page) => $page->pluck('id')->all() === [$programs->first()->id]);
        $this->get($this->index(['search' => 'absent']))->assertOk()->assertSee('Tidak ada Program Studi');
        $this->get($this->index(['search' => [], 'status' => 'invalid', 'completeness' => 'unsafe', 'page' => 0]))->assertSessionHasErrors(['status', 'completeness', 'page']);
    }

    public function test_detail_paginates_all_versions_and_escapes_notes_without_document_privilege_or_mutations(): void
    {
        $actor = $this->actor();
        $program = $this->program($actor);
        $revision = Curriculum::factory()->legacyUnfinished()->readyForReview()->create(['study_program_id' => $program->id, 'year' => 2030, 'status' => CurriculumStatus::REVISION]);
        CurriculumReview::create(['reviewer_id' => User::factory()->create(['role' => UserRole::HEAD_OF_STUDY_PROGRAM, 'study_program_id' => $program->id])->id, 'curriculum_id' => $revision->id, 'status' => CurriculumStatus::REVISION, 'notes' => '<script>private-note</script>']);
        Curriculum::factory()->legacyUnfinished()->count(16)->create(['study_program_id' => $program->id, 'year' => 2024]);
        $before = [];
        foreach (['curricula', 'curriculum_courses', 'documents', 'notifications', 'audit_logs', 'curriculum_reviews'] as $table) {
            $before[$table] = DB::table($table)->orderBy('id')->get()->toJson();
        }
        $response = $this->actingAs($actor)->get($this->detail($program))->assertOk()->assertSee('&lt;script&gt;private-note&lt;/script&gt;', false)->assertDontSee('<script>private-note', false)
            ->assertSee('&#10003;', false)->assertSee('&mdash;', false)->assertDontSee('Kirim Notifikasi')->assertDontSee('Edit Kurikulum')->assertDontSee('Kelola Semester')->assertDontSee('Publikasikan Kurikulum');
        $this->assertCount(15, $response->viewData('versions'));
        $this->assertSame(17, $response->viewData('versions')->total());
        $this->get($this->detail($program, ['page' => 2]))->assertViewHas('versions', fn ($page) => $page->count() === 2);
        foreach ($revision->documents as $document) {
            $response->assertDontSee($document->file_path);
            $this->get(route('admin.curricula.documents.download', [$revision, $document]))->assertForbidden();
            $this->get(route('study-programs.curricula.documents.download', [$program->slug, $revision, $document]))->assertNotFound();
        }
        foreach ($before as $table => $json) {
            $this->assertSame($json, DB::table($table)->orderBy('id')->get()->toJson());
        }
    }

    public function test_queries_do_not_grow_per_program_or_version_and_do_not_load_private_files(): void
    {
        $actor = $this->actor();
        $program = $this->program($actor);
        Curriculum::factory()->legacyUnfinished()->readyForReview()->create(['study_program_id' => $program->id]);
        $service = app(FacultyCompletenessService::class);
        DB::enableQueryLog();
        $service->listing($actor, []);
        $first = count(DB::getQueryLog());
        DB::disableQueryLog();
        for ($i = 0; $i < 14; $i++) {
            $extra = $this->program($actor);
            Curriculum::factory()->legacyUnfinished()->readyForReview()->count(2)->create(['study_program_id' => $extra->id]);
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        $service->listing($actor, []);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertSame($first, count($queries));
        $this->assertLessThan(15, count($queries));
        $this->assertStringNotContainsString('file_path', implode(' ', array_column($queries, 'query')));
    }

    public function test_summary_and_filters_include_versions_across_batches_without_loading_them_on_the_page(): void
    {
        $actor = $this->actor();
        $program = $this->program($actor);
        Curriculum::factory()->legacyUnfinished()->count(201)->create(['study_program_id' => $program->id, 'year' => 2020]);
        $latest = Curriculum::factory()->legacyUnfinished()->readyForReview()->create(['study_program_id' => $program->id, 'year' => 2030, 'status' => CurriculumStatus::APPROVED]);
        $response = $this->actingAs($actor)->get($this->index(['completeness' => 'incomplete']))->assertOk();
        $row = $response->viewData('rows')[$program->id];
        $this->assertSame(202, $row['pending_count']);
        $this->assertSame(201, $row['pending_incomplete']);
        $this->assertSame($latest->id, $row['representative']->id);
        $this->assertSame(1, $response->viewData('summary')['incomplete']);
        $this->assertSame(1, $response->viewData('summary')['approved']);
        $this->assertFalse($response->viewData('programs')->first()->relationLoaded('curricula'));
    }
}
