<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Enums\UserRole;
use App\Models\Curriculum;
use App\Models\StudyProgram;
use App\Models\User;
use App\Services\Curriculum\CurriculumPublicationService;
use App\Services\Curriculum\CurriculumReviewService;
use App\Services\Curriculum\CurriculumSubmissionService;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CurriculumWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    private function administrator(): User
    {
        return User::factory()->create(['role' => UserRole::STUDY_PROGRAM_ADMIN, 'is_active' => true, 'study_program_id' => StudyProgram::factory()]);
    }

    public static function statuses(): array
    {
        return array_map(fn (CurriculumStatus $status): array => [$status], CurriculumStatus::cases());
    }

    #[DataProvider('statuses')]
    public function test_first_creation_endpoints_reject_any_existing_curriculum(CurriculumStatus $status): void
    {
        $actor = $this->administrator();
        Curriculum::factory()->create(['study_program_id' => $actor->study_program_id, 'status' => $status]);
        $this->actingAs($actor)->get(route('admin.curricula.create'))->assertForbidden();
        $this->postJson(route('admin.curricula.store'), ['study_program_id' => StudyProgram::factory()->create()->id])
            ->assertForbidden()->assertJsonPath('message', 'Program studi telah memiliki data kurikulum. Silakan lanjutkan pengelolaan kurikulum yang tersedia.');
        $this->assertDatabaseCount('curricula', 1);
    }

    public function test_workspace_keeps_active_revision_and_history_distinct(): void
    {
        $actor = $this->administrator();
        $this->actingAs($actor)->get(route('admin.curricula.index'))->assertOk()
            ->assertSee('Buat Kurikulum Awal')->assertSee('Belum ada kurikulum pada Program Studi ini.');
        $active = Curriculum::factory()->create([
            'study_program_id' => $actor->study_program_id, 'status' => CurriculumStatus::PUBLISHED,
            'name' => 'Kurikulum Terbit', 'year' => 2024, 'effective_year' => 2025,
        ]);
        $revision = Curriculum::factory()->create([
            'study_program_id' => $actor->study_program_id, 'status' => CurriculumStatus::REVISION, 'name' => 'Rancangan Revisi',
        ]);
        $foreign = Curriculum::factory()->create(['name' => 'Kurikulum Program Lain']);
        $this->get(route('admin.curricula.index'))->assertOk()
            ->assertSeeInOrder(['Kurikulum Aktif', $active->name, 'Kurikulum dalam Pembaruan', $revision->name, 'Riwayat Kurikulum'])
            ->assertSee('Versi 1')->assertSee('Versi 2')->assertSee('Versi ini belum dipublikasikan.')
            ->assertSee('Lanjutkan Kurikulum')->assertSee(route('admin.curricula.edit', $revision))
            ->assertDontSee(route('admin.curricula.edit', $active))->assertDontSee('Buat Kurikulum Awal')
            ->assertDontSee('Perbarui Kurikulum')->assertDontSee($foreign->name);
        $this->get(route('admin.curricula.show', $active))->assertOk()->assertSee('Versi 1');
        $this->get(route('admin.curricula.show', $foreign))->assertForbidden();
    }

    public function test_conflicting_versions_remain_visible_and_archive_only_remains_readable(): void
    {
        $actor = $this->administrator();
        $first = Curriculum::factory()->create(['study_program_id' => $actor->study_program_id, 'name' => 'Draft Lama']);
        $second = Curriculum::factory()->legacyUnfinished()->create([
            'study_program_id' => $actor->study_program_id, 'status' => CurriculumStatus::REVISION, 'name' => 'Revisi Lama',
        ]);
        $response = $this->actingAs($actor)->get(route('admin.curricula.index'))->assertOk()
            ->assertSee('Terdapat lebih dari satu versi yang belum selesai.')->assertSee($first->name)->assertSee($second->name);
        $this->assertNull($response->viewData('unfinished'));
        $this->get(route('admin.curricula.edit', $second))->assertOk();
        $this->post(route('admin.curricula.store'))->assertForbidden();

        $archiveOwner = $this->administrator();
        $archive = Curriculum::factory()->create(['study_program_id' => $archiveOwner->study_program_id, 'status' => CurriculumStatus::ARCHIVED]);
        $this->actingAs($archiveOwner)->get(route('admin.curricula.index'))->assertOk()
            ->assertSee('Riwayat Arsip')->assertSee(route('admin.curricula.show', $archive))->assertDontSee('Buat Kurikulum Awal');
        $this->get(route('admin.curricula.show', $archive))->assertOk();
    }

    public function test_inconsistent_legacy_publication_and_unknown_status_are_flagged_without_selecting_an_active_version(): void
    {
        $actor = $this->administrator();
        Curriculum::factory()->count(2)->create(['study_program_id' => $actor->study_program_id, 'status' => CurriculumStatus::PUBLISHED]);
        $unknown = Curriculum::factory()->create(['study_program_id' => $actor->study_program_id, 'status' => CurriculumStatus::ARCHIVED]);
        DB::table('curricula')->where('id', $unknown->id)->update(['status' => 'legacy_unknown']);

        $this->actingAs($actor)->get(route('admin.curricula.index'))->assertOk()
            ->assertSee('Terdapat lebih dari satu kurikulum berstatus Dipublikasikan.')
            ->assertSee('Terdapat versi dengan status lama yang perlu diperiksa.')
            ->assertSee('Status perlu ditinjau')->assertViewHas('active', fn ($active): bool => $active === null);
        $this->get(route('admin.curricula.show', $unknown))->assertOk();
        $this->get(route('admin.curricula.edit', $unknown))->assertForbidden();
        $this->assertDatabaseHas('curricula', ['id' => $unknown->id, 'status' => 'legacy_unknown']);
    }

    public function test_database_rejects_a_nonpositive_version_number(): void
    {
        $record = Curriculum::factory()->create();

        $this->expectException(QueryException::class);
        DB::table('curricula')->where('id', $record->id)->update(['version_number' => 0]);
    }

    public function test_version_identity_allows_equal_years_and_independent_program_numbering(): void
    {
        $source = Curriculum::factory()->create(['status' => CurriculumStatus::PUBLISHED, 'year' => 2026]);
        $proposed = Curriculum::factory()->create(['study_program_id' => $source->study_program_id, 'year' => 2026, 'source_curriculum_id' => $source->id]);
        $this->assertSame(1, $source->version_number);
        $this->assertSame(2, $proposed->version_number);
        $this->assertSame(1, Curriculum::factory()->create()->version_number);
        $this->assertTrue($proposed->sourceCurriculum->is($source));

        try {
            $source->forceFill(['version_number' => 7])->save();
            $this->fail('Version identity must remain stable.');
        } catch (DomainException) {
            $this->assertSame(1, $source->fresh()->version_number);
        }

        $this->expectException(QueryException::class);
        DB::table('curricula')->where('id', $proposed->id)->update(['version_number' => 1]);
    }

    public function test_lineage_rejects_foreign_self_and_later_sources(): void
    {
        $source = Curriculum::factory()->create(['status' => CurriculumStatus::ARCHIVED]);
        $other = StudyProgram::factory()->create();
        $invalid = [
            ['study_program_id' => $other->id, 'version_number' => 2, 'source_curriculum_id' => $source->id],
            ['study_program_id' => $source->study_program_id, 'id' => 999, 'source_curriculum_id' => 999],
            ['study_program_id' => $source->study_program_id, 'version_number' => 1, 'source_curriculum_id' => $source->id],
        ];
        foreach ($invalid as $attributes) {
            try {
                Curriculum::factory()->create($attributes);
                $this->fail('Invalid version ancestry was accepted.');
            } catch (DomainException) {
                $this->assertDatabaseCount('curricula', 1);
            }
        }
        $this->assertNull($source->source_curriculum_id);
    }

    public function test_database_guard_tracks_submission_revision_approval_and_publication(): void
    {
        $actor = $this->administrator();
        $program = $actor->studyProgram;
        $draft = Curriculum::factory()->readyForReview()->create(['study_program_id' => $program->id]);
        $head = User::factory()->create(['role' => UserRole::HEAD_OF_STUDY_PROGRAM, 'is_active' => true, 'study_program_id' => $program->id]);
        $publisher = User::factory()->create(['role' => UserRole::UNIVERSITY_ADMIN, 'is_active' => true]);
        $submission = app(CurriculumSubmissionService::class);
        $review = app(CurriculumReviewService::class);
        $this->assertSame(1, (int) $draft->fresh()->unfinished_slot);

        foreach ([
            fn () => $submission->submit($actor, $draft),
            fn () => $review->requestRevision($head, $draft, 'Lengkapi laporan.'),
            fn () => $submission->submit($actor, $draft),
            fn () => $review->approve($head, $draft),
        ] as $transition) {
            $transition();
            $this->assertSame(1, (int) $draft->fresh()->unfinished_slot);
            try {
                DB::table('curricula')->insert([
                    'study_program_id' => $program->id, 'version_number' => 2, 'name' => 'Duplikat',
                    'year' => 2026, 'created_by' => $actor->id, 'status' => 'draft',
                ]);
                $this->fail('Database should reject a second unfinished row.');
            } catch (QueryException) {
                $this->assertDatabaseCount('curricula', 1);
            }
        }

        app(CurriculumPublicationService::class)->publish($publisher, $draft);
        $this->assertNull($draft->fresh()->unfinished_slot);
        $this->assertSame(2, Curriculum::factory()->create(['study_program_id' => $program->id])->version_number);
    }
}
