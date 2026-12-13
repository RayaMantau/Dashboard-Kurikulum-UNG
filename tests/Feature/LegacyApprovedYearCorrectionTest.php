<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Enums\CurriculumUpdateType;
use App\Enums\DocumentVisibility;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Curriculum;
use App\Models\CurriculumReview;
use App\Models\Document;
use App\Models\MonevCycle;
use App\Models\MonevObligation;
use App\Models\MonevReportAttempt;
use App\Models\MonevVerification;
use App\Models\User;
use App\Services\Curriculum\CurriculumPublicationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class LegacyApprovedYearCorrectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_new_academic_review_allows_publication_after_legacy_year_correction(): void
    {
        $curriculum = Curriculum::factory()->readyForReview()->create([
            'status' => CurriculumStatus::APPROVED, 'approved_at' => now()->subDay(), 'effective_year' => null,
        ]);
        $prodi = User::factory()->create([
            'role' => UserRole::STUDY_PROGRAM_ADMIN, 'is_active' => true, 'study_program_id' => $curriculum->study_program_id,
            'faculty_id' => $curriculum->studyProgram->faculty_id,
        ]);
        $kaprodi = User::factory()->create(['role' => UserRole::HEAD_OF_STUDY_PROGRAM, 'is_active' => true, 'study_program_id' => $curriculum->study_program_id]);
        $admin = User::factory()->create(['role' => UserRole::UNIVERSITY_ADMIN, 'is_active' => true]);
        $review = CurriculumReview::create([
            'curriculum_id' => $curriculum->id, 'reviewer_id' => $kaprodi->id,
            'status' => 'approved', 'notes' => 'Bukti akademik lama.', 'reviewed_at' => now()->subDay(),
        ]);
        $curriculum->documents()->where('document_type', Document::CURRICULUM)->update(['visibility' => DocumentVisibility::INTERNAL]);
        $url = route('university-admin.publications.correct-year', $curriculum);
        $input = ['reason' => 'Tahun belum dicatat pada data lama.', 'confirm' => '1'];
        $publish = route('university-admin.publications.store', $curriculum);

        $this->actingAs($prodi)->postJson($url, $input)->assertForbidden();
        $this->actingAs($admin)->postJson($url, ['reason' => '  '])->assertUnprocessable()->assertJsonValidationErrors(['reason', 'confirm']);
        $this->post($publish, ['confirm' => '1'])->assertSessionHasErrors('publication');
        $this->post($url, $input)->assertRedirect()->assertSessionHasNoErrors();
        $this->postJson($url, $input)->assertConflict();
        $this->postJson($publish, ['confirm' => '1'])->assertForbidden();
        $this->assertSame(CurriculumStatus::REVISION, $curriculum->fresh()->status);
        $this->assertNull($curriculum->fresh()->approved_at);
        $this->assertNull($curriculum->fresh()->effective_year);
        $this->assertDatabaseHas('curriculum_reviews', ['id' => $review->id, 'notes' => $review->notes, 'status' => 'approved']);
        $this->assertDatabaseHas('notifications', ['user_id' => $prodi->id, 'type' => 'curriculum_legacy_year_revision']);
        $this->assertDatabaseMissing('notifications', ['user_id' => $kaprodi->id, 'type' => 'curriculum_legacy_year_revision']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'curriculum.legacy_year_revision_requested', 'user_id' => $admin->id, 'entity_id' => $curriculum->id]);
        $this->assertDatabaseCount('monev_completions', 0);
        $this->assertDatabaseCount('monev_cycles', 0);

        $current = $curriculum->fresh();
        $this->actingAs($prodi)->patch(route('admin.curricula.update', $curriculum), [
            ...$current->only(['name', 'year', 'total_sks', 'total_semesters', 'description', 'external_document_url']),
            'effective_year' => 2026, 'ratified_at' => $current->ratified_at->toDateString(),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('admin.curricula.submit.store', $curriculum), ['confirm' => '1'])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($admin)->postJson($publish, ['confirm' => '1'])->assertForbidden();
        $this->actingAs($kaprodi)->post(route('kaprodi.submissions.approve', $curriculum))->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($admin)->post($publish, ['confirm' => '1'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(CurriculumStatus::PUBLISHED, $curriculum->fresh()->status);
        $this->assertSame(2, $curriculum->reviews()->count());
        $this->assertDatabaseCount('rps_documents', 0);
        $this->get(route('home'))->assertOk()->assertSeeText('PDF belum tersedia');
    }

    public function test_valid_year_and_conflicting_legacy_versions_cannot_enter_the_exception(): void
    {
        $current = Curriculum::factory()->create(['status' => CurriculumStatus::APPROVED]);
        $conflict = Curriculum::factory()->for($current->studyProgram)->legacyUnfinished()->create([
            'status' => CurriculumStatus::APPROVED, 'effective_year' => null,
        ]);
        $this->actingAs(User::factory()->create(['role' => UserRole::UNIVERSITY_ADMIN, 'is_active' => true]));
        foreach ([$current, $conflict] as $version) {
            $this->postJson(route('university-admin.publications.correct-year', $version), ['reason' => 'Pemeriksaan.', 'confirm' => '1'])->assertConflict();
            $this->assertSame(CurriculumStatus::APPROVED, $version->fresh()->status);
        }
        $this->assertDatabaseMissing('audit_logs', ['action' => 'curriculum.legacy_year_revision_requested']);
    }

    public function test_year_correction_keeps_approval_when_the_audit_write_fails(): void
    {
        $curriculum = Curriculum::factory()->create([
            'status' => CurriculumStatus::APPROVED, 'effective_year' => null, 'approved_at' => now()->subDay(),
        ]);
        $originalApproval = $curriculum->fresh()->approved_at->toDateTimeString();
        $actor = User::factory()->create(['role' => UserRole::UNIVERSITY_ADMIN, 'is_active' => true]);
        AuditLog::creating(static function (AuditLog $audit): void {
            if ($audit->action === 'curriculum.legacy_year_revision_requested') {
                throw new RuntimeException('Synthetic audit storage failure');
            }
        });

        try {
            app(CurriculumPublicationService::class)->returnForEffectiveYear($actor, $curriculum, 'Alasan pengujian.');
            $this->fail('An audit failure must abort the correction.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Synthetic audit storage failure', $exception->getMessage());
        }
        $this->assertSame(CurriculumStatus::APPROVED, $curriculum->fresh()->status);
        $this->assertSame($originalApproval, $curriculum->fresh()->approved_at->toDateTimeString());
        $this->assertDatabaseMissing('notifications', ['type' => 'curriculum_legacy_year_revision']);
    }

    public function test_year_correction_preserves_compatible_independently_verified_monev_evidence(): void
    {
        $source = Curriculum::factory()->create(['status' => CurriculumStatus::PUBLISHED, 'published_at' => now()->subYear()]);
        $cycle = MonevCycle::factory()->for($source->studyProgram)->create(['anchor_curriculum_id' => $source->id]);
        $obligation = MonevObligation::factory()->for($cycle, 'cycle')->create();
        $attempt = MonevReportAttempt::factory()->for($obligation, 'obligation')->create(['outcome' => 'improvement']);
        $verification = MonevVerification::factory()->create(['id' => $attempt->id]);
        $curriculum = Curriculum::factory()->for($source->studyProgram)->create([
            'status' => CurriculumStatus::APPROVED, 'approved_at' => now()->subDay(), 'effective_year' => null,
            'source_curriculum_id' => $source->id, 'update_type' => CurriculumUpdateType::MONEV_MINOR,
            'monev_obligation_id' => $obligation->id,
        ]);
        $actor = User::factory()->create(['role' => UserRole::UNIVERSITY_ADMIN, 'is_active' => true]);
        $evidence = [$cycle, $obligation, $attempt, $verification];
        $before = array_map(fn ($model) => $model->fresh()->getAttributes(), $evidence);

        app(CurriculumPublicationService::class)->returnForEffectiveYear($actor, $curriculum, 'Periksa tahun sesuai bukti akademik.');

        $this->assertSame(CurriculumStatus::REVISION, $curriculum->fresh()->status);
        $this->assertSame($obligation->id, $curriculum->fresh()->monev_obligation_id);
        $this->assertSame($before, array_map(fn ($model) => $model->fresh()->getAttributes(), $evidence));
        $this->assertDatabaseCount('monev_verification_revocations', 0);
        $this->assertDatabaseCount('monev_completions', 0);
    }
}
