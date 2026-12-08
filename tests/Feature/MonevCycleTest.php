<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Enums\CurriculumUpdateType;
use App\Enums\UserRole;
use App\Models\Curriculum;
use App\Models\MonevCycle;
use App\Models\MonevObligation;
use App\Models\StudyProgram;
use App\Models\User;
use App\Services\Curriculum\CurriculumPublicationService;
use App\Services\Curriculum\MonevCycleService;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MonevCycleTest extends TestCase
{
    use RefreshDatabase;

    private function anchor(array $attributes = []): Curriculum
    {
        return Curriculum::factory()->withRatification()->create(array_replace([
            'status' => CurriculumStatus::PUBLISHED, 'published_at' => '2024-03-01 17:30:00', 'ratified_at' => '2024-02-29',
        ], $attributes));
    }

    public function test_initial_publication_creates_an_idempotent_cycle_with_wita_calendar_deadlines(): void
    {
        $user = User::factory()->create(['role' => UserRole::UNIVERSITY_ADMIN, 'is_active' => true]);
        $approved = Curriculum::factory()->readyForReview()->create([
            'status' => CurriculumStatus::APPROVED, 'ratified_at' => '2024-02-29',
        ]);
        $cycles = app(MonevCycleService::class);
        $this->assertNull($cycles->initialize($approved->studyProgram, $approved));

        $this->actingAs($user)->post(route('university-admin.publications.store', $approved), ['confirm' => '1'])
            ->assertRedirect(route('university-admin.publications.index'));
        $cycle = $cycles->current($approved->studyProgram);
        $this->assertSame($cycle->id, $cycles->initialize($approved->studyProgram, $approved)->id);
        $this->assertSame($approved->id, $cycle->anchor_curriculum_id);
        $this->assertSame('2024-02-29', $cycle->getRawOriginal('anchor_on'));
        $this->assertSame(['minor' => '2026-02-28', 'reconstruction' => '2028-02-29'],
            $cycle->obligations->mapWithKeys(fn (MonevObligation $item): array => [$item->type->value => $item->getRawOriginal('due_on')])->all());
        $minor = $cycle->obligations->firstWhere('type.value', 'minor');
        $this->assertFalse($minor->isDue(CarbonImmutable::parse('2026-02-27 15:59:59', 'UTC')));
        $this->assertTrue($minor->isDue(CarbonImmutable::parse('2026-02-27 16:00:00', 'UTC')));
        $this->assertTrue($minor->isDue(CarbonImmutable::parse('2026-03-01 00:00:00', 'UTC')));
        $this->assertDatabaseCount('monev_cycles', 1);
        $this->assertDatabaseCount('monev_obligations', 2);
    }

    public function test_missing_anchor_evidence_and_cross_program_initialization_are_safe(): void
    {
        $candidate = $this->anchor(['ratified_at' => null]);
        $service = app(MonevCycleService::class);
        $this->assertNull($service->initialize($candidate->studyProgram, $candidate));
        $this->assertStringContainsString('SK', $service->unresolvedReason($candidate->studyProgram));
        $this->assertDatabaseCount('monev_cycles', 0);

        $this->expectException(DomainException::class);
        $service->initialize(StudyProgram::factory()->create(), $candidate);
    }

    public function test_failed_obligation_creation_rolls_back_publication_and_retries_cleanly(): void
    {
        $actor = User::factory()->create(['role' => UserRole::UNIVERSITY_ADMIN, 'is_active' => true]);
        $target = Curriculum::factory()->readyForReview()->create(['status' => CurriculumStatus::APPROVED]);
        $service = app(CurriculumPublicationService::class);
        DB::unprepared("CREATE TRIGGER fail_phase14d_obligation BEFORE INSERT ON monev_obligations WHEN NEW.type = 'reconstruction' BEGIN SELECT RAISE(ABORT, 'Phase 14D injected failure'); END");
        try {
            $service->publish($actor, $target);
            $this->fail('Expected the second obligation to fail.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('Phase 14D injected failure', $exception->getMessage());
        } finally {
            DB::unprepared('DROP TRIGGER fail_phase14d_obligation');
        }
        $this->assertSame(CurriculumStatus::APPROVED, $target->fresh()->status);
        foreach (['monev_cycles', 'monev_obligations', 'audit_logs', 'notifications'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }

        $this->assertSame(CurriculumStatus::PUBLISHED, $service->publish($actor, $target)->status);
        $this->assertDatabaseCount('monev_obligations', 2);
    }

    public function test_regular_publication_preserves_the_cycle_after_an_academic_year_change(): void
    {
        $anchor = $this->anchor(['year' => 2024, 'effective_year' => 2024]);
        $actor = User::factory()->create(['role' => UserRole::UNIVERSITY_ADMIN, 'is_active' => true]);
        $service = app(MonevCycleService::class);
        $cycle = $service->initialize($anchor->studyProgram, $anchor);
        $before = $cycle->obligations()->orderBy('id')->get()->map->getAttributes()->all();
        $next = Curriculum::factory()->readyForReview()->create([
            'study_program_id' => $anchor->study_program_id, 'source_curriculum_id' => $anchor->id,
            'update_type' => CurriculumUpdateType::REGULAR, 'update_reason' => 'Perubahan tahun akademik.',
            'status' => CurriculumStatus::APPROVED, 'year' => 2027, 'effective_year' => 2028,
        ]);

        $published = app(CurriculumPublicationService::class)->publish($actor, $next);
        $this->assertSame([2027, 2028], [$published->year, $published->effective_year]);
        $this->assertNull($published->monev_obligation_id);
        $this->assertSame($cycle->id, $service->current($anchor->studyProgram)->id);
        $this->assertSame(CurriculumStatus::ARCHIVED, $cycle->anchorCurriculum->status);
        $this->assertSame($before, $cycle->obligations()->orderBy('id')->get()->map->getAttributes()->all());
    }

    public static function associations(): array
    {
        return [['monev_minor', 'minor'], ['reconstruction', 'reconstruction']];
    }

    #[DataProvider('associations')]
    public function test_linked_updates_can_be_prepared_before_due_but_cannot_publish(string $updateType, string $kind): void
    {
        $this->travelTo(CarbonImmutable::parse('2025-01-01', 'Asia/Makassar'));
        $source = $this->anchor(['year' => 2024, 'effective_year' => 2024]);
        $actor = User::factory()->create(['role' => UserRole::STUDY_PROGRAM_ADMIN, 'is_active' => true, 'study_program_id' => $source->study_program_id]);
        $service = app(MonevCycleService::class);
        $cycle = $service->initialize($source->studyProgram, $source);
        $obligation = $cycle->obligations()->where('type', $kind)->sole();
        $other = $this->anchor();
        $foreign = $service->initialize($other->studyProgram, $other)->obligations()->where('type', $kind)->sole();
        $stale = MonevCycle::factory()->create([
            'study_program_id' => $source->study_program_id,
            'anchor_curriculum_id' => Curriculum::factory()->create(['study_program_id' => $source->study_program_id, 'status' => 'archived'])->id,
            'closed_at' => now(),
        ]);
        $staleId = MonevObligation::factory()->for($stale, 'cycle')->create(['type' => $obligation->type])->id;
        $wrong = $cycle->obligations()->where('type', '!=', $kind)->sole();
        $url = route('admin.curricula.update-draft.store', $source);
        $this->actingAs($actor)->get(route('admin.curricula.update-draft.confirm', $source))
            ->assertOk()->assertSee($obligation->type->label())->assertDontSee('Upload Laporan Monev');
        $payload = ['update_type' => $updateType, 'update_reason' => 'Usulan pembaruan akademik.'];
        foreach ([null, 999999, $wrong->id, $foreign->id, $staleId] as $invalidId) {
            $this->postJson($url, [...$payload, 'monev_obligation_id' => $invalidId])
                ->assertUnprocessable()->assertJsonValidationErrors('monev_obligation_id');
        }
        $this->postJson($url, [...$payload, 'update_type' => 'regular', 'monev_obligation_id' => $obligation->id])
            ->assertUnprocessable()->assertJsonValidationErrors('monev_obligation_id');
        $this->post($url, [...$payload, 'monev_obligation_id' => $obligation->id])->assertRedirect();
        $draft = $obligation->curriculumUpdates()->sole();
        $this->assertSame([2024, 2024], [$draft->year, $draft->effective_year]);
        $this->assertSame(CurriculumStatus::DRAFT, $draft->status);
        $draft->update(['status' => CurriculumStatus::APPROVED]);
        $publisher = User::factory()->create(['role' => UserRole::UNIVERSITY_ADMIN, 'is_active' => true]);
        $this->actingAs($publisher)->post(route('university-admin.publications.store', $draft), ['confirm' => '1'])
            ->assertRedirect(route('university-admin.publications.show', $draft))->assertSessionHasErrors('publication');
        $this->assertSame(CurriculumStatus::APPROVED, $draft->fresh()->status);
        $this->assertSame(CurriculumStatus::PUBLISHED, $source->fresh()->status);
        $this->assertSame($cycle->id, $service->current($source->studyProgram)->id);
        $this->assertFalse($obligation->isDue());
    }

    public function test_legacy_unlinked_classified_work_cannot_bypass_the_publication_gate(): void
    {
        $target = Curriculum::factory()->readyForReview()->create([
            'status' => CurriculumStatus::APPROVED, 'update_type' => CurriculumUpdateType::MONEV_MINOR,
        ]);
        $this->assertNull($target->monev_obligation_id);
        $this->expectExceptionMessage('Hubungi LPMPP dengan nomor versi dan riwayat persetujuan Kaprodi');
        app(CurriculumPublicationService::class)->publish(User::factory()->create(['role' => UserRole::UNIVERSITY_ADMIN, 'is_active' => true]), $target);
    }

    public function test_reconstruction_transition_preserves_an_anchor_before_the_publication_date(): void
    {
        $source = $this->anchor();
        $service = app(MonevCycleService::class);
        $cycle = $service->initialize($source->studyProgram, $source);
        $obligation = $cycle->obligations()->where('type', 'reconstruction')->sole();
        $published = $this->anchor([
            'study_program_id' => $source->study_program_id, 'status' => 'approved',
            'update_type' => CurriculumUpdateType::RECONSTRUCTION, 'source_curriculum_id' => $source->id,
            'monev_obligation_id' => $obligation->id, 'ratified_at' => '2028-02-29', 'published_at' => null,
        ]);
        try {
            $service->planReconstructionRollover($cycle, $published);
            $this->fail('An unpublished reconstruction cannot be a rollover candidate.');
        } catch (DomainException) {
            $this->assertNull($cycle->fresh()->closed_at);
        }
        // This synthetic fixture tests the academic transition in isolation from future report verification.
        $source->update(['status' => 'archived', 'archived_at' => '2031-03-01 09:30:00']);
        $published->update(['status' => 'published', 'published_at' => '2031-03-01 09:30:00']);
        $plan = $service->planReconstructionRollover($cycle, $published);
        $this->assertSame($cycle->id, $plan['close_cycle_id']);
        $this->assertSame('2031-03-01 09:30:00', $plan['closed_at']->toDateTimeString());
        $this->assertSame($published->id, $plan['anchor_curriculum_id']);
        $this->assertSame('2028-02-29', $plan['anchor_on']);
        $this->assertSame(['minor' => '2030-02-28', 'reconstruction' => '2032-02-29'], $plan['deadlines']);
        $this->assertDatabaseCount('monev_cycles', 1);
        $this->assertSame($obligation->id, $published->fresh()->monevObligation->id);

        DB::transaction(function () use ($cycle, $published, $plan): void {
            StudyProgram::query()->lockForUpdate()->findOrFail($cycle->study_program_id);
            $cycle->forceFill(['closed_at' => $plan['closed_at']])->save();
            $successor = MonevCycle::factory()->create([
                'study_program_id' => $cycle->study_program_id,
                'anchor_curriculum_id' => $published->id,
                'anchor_on' => $plan['anchor_on'],
            ]);
            foreach ($plan['deadlines'] as $type => $dueOn) {
                MonevObligation::factory()->for($successor, 'cycle')->create(['type' => $type, 'due_on' => $dueOn]);
            }
        });
        $next = $service->current($source->studyProgram);
        $this->assertSame($published->id, $next->anchor_curriculum_id);
        $this->assertSame('2030-02-28', $next->obligations->firstWhere('type.value', 'minor')->due_on->toDateString());
        $this->assertNull($cycle->fresh()->current_slot);
        $this->assertSame($cycle->id, $published->fresh()->monevObligation->cycle->id);
        $this->assertDatabaseCount('monev_obligations', 4);
    }

    public function test_cycle_routes_enforce_active_role_and_program_scope(): void
    {
        $source = $this->anchor(['name' => 'Kurikulum Acuan Sintetis']);
        $program = $source->studyProgram;
        app(MonevCycleService::class)->initialize($program, $source);
        $url = route('internal.monev-cycles.show', $program);
        $this->get($url)->assertRedirect(route('login'));
        $other = StudyProgram::factory()->create();
        foreach ([
            [UserRole::STUDY_PROGRAM_ADMIN, $program, true], [UserRole::HEAD_OF_STUDY_PROGRAM, $program, true],
            [UserRole::FACULTY_ADMIN, $program, true], [UserRole::UNIVERSITY_ADMIN, $other, true],
            [UserRole::STUDY_PROGRAM_ADMIN, $other, false], [UserRole::HEAD_OF_STUDY_PROGRAM, $other, false],
            [UserRole::FACULTY_ADMIN, $other, false],
        ] as [$role, $assignment, $allowed]) {
            $user = User::factory()->create(['role' => $role, 'is_active' => true, 'study_program_id' => $assignment->id, 'faculty_id' => $assignment->faculty_id]);
            $response = $this->actingAs($user)->get($url);
            if ($allowed) {
                $response->assertOk()->assertSee('Kurikulum Acuan Sintetis')->assertSee('28 Februari 2026');
            } else {
                $response->assertForbidden();
            }
        }
        $this->patch($url, ['anchor_on' => '2044-02-29'])->assertMethodNotAllowed();
        $this->actingAs(User::factory()->create(['is_active' => false, 'role' => UserRole::UNIVERSITY_ADMIN]))->get($url)->assertForbidden();
        $this->get(route('monitoring.index'))->assertOk()->assertDontSee('Bukti Siklus Perlu Ditinjau');
    }

    public function test_database_rejects_duplicate_open_cycles_duplicate_types_and_cross_program_anchors(): void
    {
        $source = $this->anchor();
        $other = $this->anchor();
        $cycle = app(MonevCycleService::class)->initialize($source->studyProgram, $source);
        $archived = Curriculum::factory()->create(['study_program_id' => $source->study_program_id, 'status' => 'archived']);
        foreach ([
            fn () => DB::table('monev_cycles')->insert(['study_program_id' => $source->study_program_id, 'anchor_curriculum_id' => $archived->id, 'anchor_on' => '2024-02-29']),
            fn () => DB::table('monev_cycles')->insert(['study_program_id' => $source->study_program_id, 'anchor_curriculum_id' => $other->id, 'anchor_on' => '2024-02-29', 'closed_at' => now()]),
            fn () => DB::table('monev_obligations')->insert(['monev_cycle_id' => $cycle->id, 'type' => 'minor', 'due_on' => '2026-02-28']),
        ] as $invalidWrite) {
            try {
                $invalidWrite();
                $this->fail('Expected a database constraint violation.');
            } catch (QueryException $exception) {
                $this->assertSame('23000', $exception->errorInfo[0]);
            }
        }
        $obligation = $cycle->obligations()->firstOrFail();
        $this->expectException(DomainException::class);
        $obligation->forceFill(['due_on' => '2044-02-29'])->save();
    }
}
