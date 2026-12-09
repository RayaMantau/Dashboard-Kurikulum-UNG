<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Enums\CurriculumUpdateType;
use App\Enums\MonevObligationType;
use App\Enums\UserRole;
use App\Models\Curriculum;
use App\Models\MonevCompletion;
use App\Models\MonevReportAttempt;
use App\Models\MonevVerification;
use App\Models\StudyProgram;
use App\Models\User;
use App\Services\Curriculum\MonevCycleService;
use App\Services\Curriculum\MonevProgressService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MonevProgressTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_authorized_surfaces_keep_calendar_report_completion_and_public_privacy_distinct(): void
    {
        $this->travelTo(CarbonImmutable::parse('2029-01-01', 'Asia/Makassar'));
        $initial = Curriculum::factory()->withRatification()->create(['status' => CurriculumStatus::PUBLISHED, 'published_at' => '2023-05-10', 'ratified_at' => '2023-05-06']);
        $program = $initial->studyProgram;
        $cycle = app(MonevCycleService::class)->initialize($program, $initial);
        $minor = $cycle->obligations()->where('type', MonevObligationType::MINOR)->sole();
        $reconstruction = $cycle->obligations()->where('type', MonevObligationType::RECONSTRUCTION)->sole();
        $minorReport = MonevReportAttempt::factory()->create(['monev_obligation_id' => $minor->id, 'notes' => 'RAHASIA-PRODI']);
        $verification = MonevVerification::factory()->create(['id' => $minorReport->id]);
        MonevCompletion::factory()->create(['monev_verification_id' => $verification->id]);
        MonevReportAttempt::factory()->create(['monev_obligation_id' => $reconstruction->id, 'outcome' => 'reconstruction', 'notes' => 'RAHASIA-REKONSTRUKSI']);
        $initial->forceFill(['status' => CurriculumStatus::ARCHIVED, 'archived_at' => now()])->save();
        $current = Curriculum::factory()->create([
            'study_program_id' => $program->id, 'status' => CurriculumStatus::PUBLISHED, 'published_at' => now(),
            'ratified_at' => '2028-07-10', 'update_type' => CurriculumUpdateType::REGULAR, 'source_curriculum_id' => $initial->id,
        ]);
        $outside = Curriculum::factory()->create(['status' => CurriculumStatus::PUBLISHED, 'name' => 'PRODI-LAIN-UNRESOLVED']);

        foreach ([
            UserRole::STUDY_PROGRAM_ADMIN->value => [route('dashboard'), route('admin.curricula.index')],
            UserRole::HEAD_OF_STUDY_PROGRAM->value => [route('dashboard'), route('kaprodi.submissions.index')],
            UserRole::FACULTY_ADMIN->value => [route('dashboard'), route('faculty-admin.monitoring.index'), route('faculty-admin.monitoring.show', $program)],
            UserRole::UNIVERSITY_ADMIN->value => [route('university-admin.monitoring.index', ['monev' => 'pending'])],
        ] as $role => $urls) {
            $actor = User::factory()->create(['role' => $role, 'is_active' => true, 'study_program_id' => $program->id, 'faculty_id' => $program->faculty_id]);
            foreach ($urls as $url) {
                $this->actingAs($actor)->get($url)->assertOk()->assertSee('6 Mei 2025')->assertSee('6 Mei 2027')
                    ->assertSee('Menunggu Verifikasi')->assertSee('Terlambat')->assertSee('Selesai')
                    ->assertDontSee('6 Mei 2032')->assertDontSee('RAHASIA-PRODI')->assertDontSee('RAHASIA-REKONSTRUKSI')
                    ->assertDontSee($outside->name);
            }
        }

        $this->get(route('dashboard'))->assertOk()->assertSee('1 kewajiban')->assertSee('1 Program Studi')
            ->assertViewHas('content', fn (array $data): bool => $data['monevCounts'] === [
                'minor' => 1, 'reconstruction' => 1, 'awaiting_report' => 0, 'pending' => 1, 'revision' => 0, 'revoked' => 0,
                'awaiting_publication' => 0, 'completed' => 1, 'overdue' => 1, 'unresolved' => 1,
            ]);
        $this->get(route('university-admin.monitoring.index', ['monev' => 'unresolved']))->assertOk()->assertSee($outside->name)
            ->assertDontSee($current->name)->assertSee('Perlu Resolusi LPMPP');

        auth()->logout();
        foreach ([route('home'), route('monitoring.index'), route('study-programs.curricula.show', [$program->slug, $current->id]),
            route('study-programs.curricula.show', [$program->slug, $initial->id])] as $url) {
            $this->get($url)->assertOk()->assertSee('6 Mei 2027')->assertDontSee('10 Juli 2032')
                ->assertDontSee('Menunggu Verifikasi')->assertDontSee('Perlu Resolusi LPMPP')
                ->assertDontSee('RAHASIA')->assertDontSee(route('internal.monev-reports.show', [$program, $reconstruction]), false);
        }
        $this->get(route('home', ['study_program_id' => $outside->study_program_id]))
            ->assertOk()->assertSee('Belum dapat dihitung')->assertDontSee('Perlu Resolusi LPMPP');
    }

    public function test_verified_changes_are_incomplete_and_queries_are_batched(): void
    {
        $this->travelTo(CarbonImmutable::parse('2030-01-01', 'Asia/Makassar'));
        $service = app(MonevProgressService::class);
        foreach (range(1, 8) as $number) {
            $anchor = Curriculum::factory()->withRatification()->create(['status' => CurriculumStatus::PUBLISHED,
                'ratified_at' => '2024-01-01', 'published_at' => now()->subYears(5)]);
            $cycle = app(MonevCycleService::class)->initialize($anchor->studyProgram, $anchor);
            $report = MonevReportAttempt::factory()->create(['monev_obligation_id' => $cycle->obligations()->where('type', 'minor')->sole()->id, 'outcome' => 'improvement']);
            MonevVerification::factory()->create(['id' => $report->id]);
        }

        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $counts = $service->counts(StudyProgram::query());
            $this->assertLessThanOrEqual(7, count(DB::getQueryLog()));
        } finally {
            DB::disableQueryLog();
        }

        $this->assertSame(8, $counts['awaiting_publication']);
        $this->assertSame(8, $counts['awaiting_report']);
        $this->assertSame(0, $counts['completed']);
        $this->assertSame(16, $counts['overdue']);
        $this->assertSame(8, $service->filter(StudyProgram::query(), 'awaiting_publication')->count());
        $this->assertSame(0, $service->filter(StudyProgram::query(), 'completed')->count());
    }
}
