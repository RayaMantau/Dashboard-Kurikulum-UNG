<?php

namespace App\Services\Curriculum;

use App\Enums\CurriculumStatus;
use App\Enums\CurriculumUpdateType;
use App\Enums\MonevObligationType;
use App\Models\Curriculum;
use App\Models\Document;
use App\Models\MonevCycle;
use App\Models\MonevObligation;
use App\Models\StudyProgram;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MonevCycleService
{
    public function current(StudyProgram $program): ?MonevCycle
    {
        return $program->monevCycles()->where('current_slot', 1)
            ->with(['anchorCurriculum', 'obligations.currentReport.verification', 'obligations.completion', 'obligations.curriculumUpdates'])->first();
    }

    public function initialize(StudyProgram $program, Curriculum $curriculum): ?MonevCycle
    {
        if ($curriculum->study_program_id !== $program->id) {
            throw new DomainException('Kurikulum acuan harus berasal dari Program Studi yang sama.');
        }

        return DB::transaction(function () use ($program, $curriculum): ?MonevCycle {
            $program = StudyProgram::query()->lockForUpdate()->findOrFail($program->id);
            $anchor = $program->curricula()->lockForUpdate()->findOrFail($curriculum->id);
            $current = $program->monevCycles()->where('current_slot', 1)->lockForUpdate()->first();
            if ($current !== null) {
                return $current->anchor_curriculum_id === $anchor->id ? $current : null;
            }

            if ($program->monevCycles()->lockForUpdate()->first() !== null
                || $anchor->getRawOriginal('status') !== CurriculumStatus::PUBLISHED->value
                || $anchor->getRawOriginal('update_type') !== null
                || $anchor->source_curriculum_id !== null || $anchor->archived_at !== null
                || $this->publicationHistory($program)->whereKeyNot($anchor->id)->lockForUpdate()->first() !== null) {
                return null;
            }

            $date = $this->anchorDate($anchor);
            if ($date === null) {
                return null;
            }

            $cycle = $program->monevCycles()->make();
            $cycle->forceFill(['anchor_curriculum_id' => $anchor->id, 'anchor_on' => $date->toDateString()])->save();

            foreach ($this->deadlines($date) as $type => $dueOn) {
                $obligation = $cycle->obligations()->make();
                $obligation->forceFill(['type' => $type, 'due_on' => $dueOn])->save();
            }

            return $cycle;
        }, 3);
    }

    /** @return array{minor: string, reconstruction: string} */
    private function deadlines(CarbonImmutable $anchor): array
    {
        return [
            'minor' => $anchor->addYearsNoOverflow(MonevObligationType::MINOR->yearsAfterAnchor())->toDateString(),
            'reconstruction' => $anchor->addYearsNoOverflow(MonevObligationType::RECONSTRUCTION->yearsAfterAnchor())->toDateString(),
        ];
    }

    private function anchorDate(Curriculum $curriculum): ?CarbonImmutable
    {
        $value = (string) $curriculum->getRawOriginal('ratified_at');
        $date = substr($value, 0, 10);
        if ($curriculum->published_at === null
            || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})(?: 00:00:00)?$/D', $value, $parts)
            || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
            || $date < '1000-01-01' || $date > '9995-12-31'
            || ! $curriculum->documents()->where('document_type', Document::RATIFICATION_DECREE)->exists()) {
            return null;
        }

        return CarbonImmutable::parse($date, MonevObligation::TIMEZONE);
    }

    /** @return Builder<Curriculum> */
    private function publicationHistory(StudyProgram $program): Builder
    {
        return Curriculum::query()->where('study_program_id', $program->id)
            ->where(fn (Builder $query): Builder => $query->whereIn('status', [CurriculumStatus::PUBLISHED, CurriculumStatus::ARCHIVED])
                ->orWhereNotIn('status', CurriculumStatus::unfinished())
                ->orWhereNotNull('published_at')->orWhereNotNull('archived_at'));
    }

    public function unresolvedReason(StudyProgram $program): ?string
    {
        $history = $this->publicationHistory($program)->orderBy('id')->limit(2)->get();
        if ($history->isEmpty()) {
            return null;
        }

        $candidate = $history->first();
        if ($history->count() !== 1 || $candidate->getRawOriginal('status') !== CurriculumStatus::PUBLISHED->value
            || $candidate->archived_at !== null || $candidate->source_curriculum_id !== null || $candidate->getRawOriginal('update_type') !== null) {
            return 'Riwayat publikasi perlu ditelusuri untuk menentukan kurikulum pembuka siklus.';
        }

        return $this->anchorDate($candidate) === null
            ? 'Tanggal pengesahan, dokumen SK, dan bukti publikasi perlu dikonfirmasi.'
            : 'Bukti kurikulum pembuka perlu diperiksa sebelum siklus ditetapkan.';
    }

    /** Caller holds the Study Program lock. */
    public function validateAssociation(StudyProgram $program, CurriculumUpdateType $type, ?int $obligationId): void
    {
        $expected = match ($type) {
            CurriculumUpdateType::REGULAR => null,
            CurriculumUpdateType::MONEV_MINOR => MonevObligationType::MINOR,
            CurriculumUpdateType::RECONSTRUCTION => MonevObligationType::RECONSTRUCTION,
        };
        if ($expected === null && $obligationId === null) {
            return;
        }

        if ($expected !== null && $obligationId !== null) {
            $obligation = MonevObligation::query()->where('type', $expected)
                ->whereHas('cycle', fn (Builder $query): Builder => $query->where('study_program_id', $program->id)->where('current_slot', 1))
                ->lockForUpdate()->find($obligationId);

            if ($obligation !== null) {
                if (! $obligation->acceptsCurriculumUpdate()) {
                    throw ValidationException::withMessages([
                        'monev_obligation_id' => 'Kewajiban sudah selesai atau memiliki laporan tanpa perubahan akademik. Hubungi LPMPP untuk mengklarifikasi hasil laporan.',
                    ]);
                }

                return;
            }
        }

        throw ValidationException::withMessages([
            'monev_obligation_id' => $expected === null
                ? 'Pembaruan reguler tidak terkait dengan kewajiban Monev.'
                : 'Pilih kewajiban yang sesuai pada siklus Monev aktif. Hubungi LPMPP jika siklus belum tersedia.',
        ]);
    }

    /**
     * Caller validates the verified report under the Prodi lock before applying this transition.
     *
     * @return array{close_cycle_id: int, closed_at: CarbonImmutable, anchor_curriculum_id: int, anchor_on: string, deadlines: array{minor: string, reconstruction: string}}
     */
    public function planReconstructionRollover(MonevCycle $current, Curriculum $published): array
    {
        $obligation = $published->monevObligation;
        $anchor = $this->anchorDate($published);
        if ($current->closed_at !== null || $published->study_program_id !== $current->study_program_id
            || $published->status !== CurriculumStatus::PUBLISHED || $published->update_type !== CurriculumUpdateType::RECONSTRUCTION
            || $obligation?->type !== MonevObligationType::RECONSTRUCTION || $obligation->monev_cycle_id !== $current->id
            || $anchor === null) {
            throw new DomainException('Publikasi dan kewajiban rekonstruksi tidak sesuai dengan siklus Monev aktif.');
        }

        return [
            'close_cycle_id' => $current->id,
            'closed_at' => $published->published_at->toImmutable(),
            'anchor_curriculum_id' => $published->id,
            'anchor_on' => $anchor->toDateString(),
            'deadlines' => $this->deadlines($anchor),
        ];
    }
}
