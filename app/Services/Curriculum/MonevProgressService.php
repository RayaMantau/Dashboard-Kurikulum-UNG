<?php

namespace App\Services\Curriculum;

use App\Enums\MonevObligationType;
use App\Models\MonevCycle;
use App\Models\MonevObligation;
use App\Models\StudyProgram;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class MonevProgressService
{
    public const FILTERS = [
        'minor' => 'Kewajiban Minor',
        'reconstruction' => 'Kewajiban Rekonstruksi',
        'awaiting_report' => 'Menunggu Laporan',
        'pending' => 'Menunggu Verifikasi',
        'revision' => 'Perlu Revisi Laporan',
        'revoked' => 'Verifikasi Dibatalkan',
        'awaiting_publication' => 'Menunggu Publikasi Kurikulum',
        'completed' => 'Selesai',
        'overdue' => 'Terlambat dan Belum Selesai',
        'unresolved' => 'Perlu Resolusi LPMPP',
    ];

    public const CYCLE_RELATIONS = [
        'anchorCurriculum:id,study_program_id,name,version_number',
        'obligations.currentReport:id,monev_obligation_id,attempt_number,outcome',
        'obligations.currentReport.verification:id,decision',
        'obligations.currentReport.verification.revocation:id',
        'obligations.completion:id,curriculum_id',
        'obligations.curriculumUpdates:id,monev_obligation_id,study_program_id,version_number,status',
    ];

    /** @param Builder<StudyProgram> $programs */
    public function withCurrent(Builder $programs): Builder
    {
        return $programs->with(['currentMonevCycle' => ['studyProgram.faculty', ...self::CYCLE_RELATIONS]])
            ->withExists('publicationHistory');
    }

    public function forProgram(StudyProgram $program, User $actor): ?StudyProgram
    {
        if (! $actor->can('viewForProgram', [MonevCycle::class, $program])) {
            return null;
        }

        return $this->withCurrent(StudyProgram::query())->with('faculty')->find($program->id);
    }

    /** @param Builder<StudyProgram> $programs */
    public function filter(Builder $programs, ?string $state): Builder
    {
        if ($state === null) {
            return $programs;
        }
        if ($state === 'unresolved') {
            return $programs->doesntHave('currentMonevCycle')->has('publicationHistory');
        }

        $today = CarbonImmutable::today(MonevObligation::TIMEZONE)->toDateString();

        return $programs->whereHas('currentMonevCycle.obligations', function (Builder $query) use ($state, $today): void {
            match ($state) {
                'minor', 'reconstruction' => $query->where('type', $state),
                'completed' => $query->has('completion'),
                'overdue' => $query->doesntHave('completion')->where('due_on', '<', $today),
                'awaiting_report' => $query->doesntHave('completion')->doesntHave('currentReport')->where('due_on', '<=', $today),
                'pending' => $query->doesntHave('completion')->whereHas('currentReport', fn (Builder $report) => $report->doesntHave('verification')),
                'revoked' => $query->doesntHave('completion')->has('currentReport.verification.revocation'),
                'revision', 'awaiting_publication' => $query->doesntHave('completion')->whereHas(
                    'currentReport.verification', fn (Builder $decision) => $decision->where('decision', $state === 'revision' ? 'revision' : 'verified')->doesntHave('revocation')
                ),
            };
        });
    }

    /** @param Builder<StudyProgram> $programs
     * @return array<string, int>
     */
    public function counts(Builder $programs): array
    {
        $totals = array_fill_keys(array_keys(self::FILTERS), 0);
        $programs->select('id')->withExists('publicationHistory')
            ->with(['currentMonevCycle.obligations.currentReport:id,monev_obligation_id,attempt_number',
                'currentMonevCycle.obligations.currentReport.verification:id,decision',
                'currentMonevCycle.obligations.currentReport.verification.revocation:id',
                'currentMonevCycle.obligations.completion:id'])
            ->chunkById(200, function ($programs) use (&$totals): void {
                foreach ($programs as $program) {
                    if ($program->currentMonevCycle === null) {
                        $totals['unresolved'] += (int) $program->publication_history_exists;

                        continue;
                    }
                    foreach ($program->currentMonevCycle->obligations as $obligation) {
                        $totals[$obligation->type->value]++;
                        $state = $obligation->progressState();
                        if ($state !== 'upcoming') {
                            $totals[$state]++;
                        }
                        $totals['overdue'] += (int) ($state !== 'completed' && $obligation->isOverdue());
                    }
                }
            });

        return $totals;
    }

    /** @return array{state: string, label: string, minor: ?CarbonImmutable, reconstruction: ?CarbonImmutable} */
    public function publicSchedule(?MonevCycle $cycle): array
    {
        $obligations = $cycle?->obligations->keyBy(fn (MonevObligation $obligation): string => $obligation->type->value);
        $minor = $obligations?->get(MonevObligationType::MINOR->value);
        $reconstruction = $obligations?->get(MonevObligationType::RECONSTRUCTION->value);
        [$state, $label] = match (true) {
            $minor === null || $reconstruction === null => ['unknown', 'Belum dapat dihitung'],
            $reconstruction->isDue() => ['reconstruction', 'Rekonstruksi Kurikulum'],
            $minor->isDue() => ['minor', 'Monev Minor'],
            default => ['upcoming', 'Belum memasuki periode Monev Minor'],
        };

        return ['state' => $state, 'label' => $label, 'minor' => $minor?->due_on, 'reconstruction' => $reconstruction?->due_on];
    }
}
