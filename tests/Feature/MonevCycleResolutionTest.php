<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Curriculum;
use App\Models\MonevCycle;
use App\Models\StudyProgram;
use App\Models\User;
use App\Services\Curriculum\MonevCycleService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class MonevCycleResolutionTest extends TestCase
{
    use RefreshDatabase;

    private function anchor(): Curriculum
    {
        $anchor = Curriculum::factory()->withRatification()->create([
            'status' => CurriculumStatus::ARCHIVED, 'ratified_at' => '2020-02-29',
            'published_at' => '2020-03-01 00:00:00', 'archived_at' => '2025-01-01 00:00:00',
        ]);
        Curriculum::factory()->create([
            'study_program_id' => $anchor->study_program_id, 'status' => CurriculumStatus::PUBLISHED,
            'published_at' => '2025-01-01 00:00:00', 'ratified_at' => '2024-09-30',
        ]);

        return $anchor;
    }

    private function data(Curriculum $anchor): array
    {
        return ['anchor_curriculum_id' => $anchor->id, 'ratified_on' => '2020-02-29',
            'reason' => 'SK dan arsip publikasi mengonfirmasi siklus awal.', 'confirmed' => '1'];
    }

    private function universityAdmin(bool $active = true): User
    {
        return User::factory()->create(['role' => UserRole::UNIVERSITY_ADMIN, 'is_active' => $active]);
    }

    public function test_lpmpp_can_resolve_historical_anchor_once_with_audit_and_immutable_academic_evidence(): void
    {
        Storage::fake('documents');
        $anchor = $this->anchor();
        $path = $anchor->documents()->firstOrFail()->file_path;
        Storage::disk('documents')->put($path, 'synthetic SK');
        $curricula = Curriculum::query()->orderBy('id')->get()->map->getRawOriginal()->all();
        $program = $anchor->studyProgram;
        $admin = $this->universityAdmin();
        $detail = route('internal.monev-cycles.show', $program);
        $url = route('internal.monev-cycles.resolve', $program);

        $this->actingAs($admin)->get($detail)->assertOk()->assertSee('Perlu Resolusi LPMPP')->assertSee('Tetapkan Siklus Monev');
        $this->post($url, $this->data($anchor))->assertRedirect($detail);
        $cycle = $program->currentMonevCycle()->firstOrFail();
        $this->assertSame($anchor->id, $cycle->anchor_curriculum_id);
        $this->assertSame('2020-02-29', $cycle->anchor_on->toDateString());
        $this->assertEqualsCanonicalizing(['2022-02-28', '2024-02-29'], $cycle->obligations->map(fn ($obligation) => $obligation->due_on->toDateString())->all());
        $audit = AuditLog::query()->where('action', 'monev.historical_cycle_resolved')->sole();
        $this->assertSame($admin->id, $audit->user_id);
        $this->assertSame($cycle->id, $audit->entity_id);
        $this->assertSame($this->data($anchor)['reason'], $audit->new_values['reason']);
        $this->assertTrue($audit->new_values['attested']);
        $this->from($detail)->post($url, $this->data($anchor))->assertSessionHasErrors('anchor_curriculum_id');
        $this->assertDatabaseCount('monev_cycles', 1);
        $this->assertDatabaseCount('monev_obligations', 2);
        $this->assertDatabaseCount('audit_logs', 1);
        $this->assertSame($curricula, Curriculum::query()->orderBy('id')->get()->map->getRawOriginal()->all());
        $this->assertSame('synthetic SK', Storage::disk('documents')->get($path));
    }

    public function test_resolution_denies_roles_inactive_actor_wrong_context_and_invalid_evidence(): void
    {
        $anchor = $this->anchor();
        $program = $anchor->studyProgram;
        $url = route('internal.monev-cycles.resolve', $program);
        $this->post($url, $this->data($anchor))->assertRedirect(route('login'));
        foreach ([UserRole::STUDY_PROGRAM_ADMIN, UserRole::HEAD_OF_STUDY_PROGRAM, UserRole::FACULTY_ADMIN] as $role) {
            $user = User::factory()->create(['role' => $role, 'is_active' => true, 'study_program_id' => $program->id, 'faculty_id' => $program->faculty_id]);
            $this->actingAs($user)->get(route('internal.monev-cycles.show', $program))->assertOk()->assertDontSee('Tetapkan Siklus Monev');
            $this->post($url, $this->data($anchor))->assertForbidden();
        }
        $inactive = $this->universityAdmin(false);
        $this->actingAs($inactive)->post($url, $this->data($anchor))->assertForbidden();
        try {
            app(MonevCycleService::class)->resolve($inactive, $program, $anchor->id, '2020-02-29', 'SK', true);
            $this->fail('Inactive actor must be rejected inside the transaction.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('monev_cycles', 0);
        }

        $other = StudyProgram::factory()->create();
        $this->actingAs($this->universityAdmin())->post(route('internal.monev-cycles.resolve', $other), $this->data($anchor))
            ->assertSessionHasErrors('anchor_curriculum_id');
        $this->post($url, [])->assertSessionHasErrors(['anchor_curriculum_id', 'ratified_on', 'reason', 'confirmed']);
        $this->post($url, [...$this->data($anchor), 'ratified_on' => '2020-02-28'])->assertSessionHasErrors('anchor_curriculum_id');
        $invalid = $program->curricula()->where('status', CurriculumStatus::PUBLISHED)->sole();
        $this->post($url, [...$this->data($anchor), 'anchor_curriculum_id' => $invalid->id])->assertSessionHasErrors('anchor_curriculum_id');
        $this->assertDatabaseCount('monev_cycles', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_audit_failure_rolls_back_cycle_and_obligations_and_allows_retry(): void
    {
        $anchor = $this->anchor();
        $actor = $this->universityAdmin();
        $dispatcher = AuditLog::getEventDispatcher();
        AuditLog::setEventDispatcher(clone $dispatcher);
        AuditLog::creating(fn () => throw new RuntimeException('Audit insert unavailable'));

        try {
            app(MonevCycleService::class)->resolve($actor, $anchor->studyProgram, $anchor->id, '2020-02-29', 'SK', true);
            $this->fail('The audit failure must propagate.');
        } catch (RuntimeException $error) {
            $this->assertSame('Audit insert unavailable', $error->getMessage());
        } finally {
            AuditLog::setEventDispatcher($dispatcher);
        }
        $this->assertDatabaseCount('monev_cycles', 0);
        $this->assertDatabaseCount('monev_obligations', 0);
        $this->assertDatabaseCount('audit_logs', 0);
        $this->assertInstanceOf(MonevCycle::class, app(MonevCycleService::class)->resolve($actor, $anchor->studyProgram, $anchor->id, '2020-02-29', 'SK', true));
        $this->assertDatabaseCount('monev_obligations', 2);
    }
}
