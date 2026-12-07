<?php

namespace App\Services\Curriculum;

use App\Enums\CurriculumStatus;
use App\Enums\CurriculumUpdateType;
use App\Enums\MonevObligationType;
use App\Models\AuditLog;
use App\Models\Curriculum;
use App\Models\Document;
use App\Models\MonevCycle;
use App\Models\MonevObligation;
use App\Models\StudyProgram;
use App\Models\User;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class MonevCycleService
{
    public function current(StudyProgram $program): ?MonevCycle
    {
        return $program->currentMonevCycle()->with(MonevProgressService::CYCLE_RELATIONS)->first()?->setRelation('studyProgram', $program);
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
                || $program->publicationHistory()->whereKeyNot($anchor->id)->lockForUpdate()->first() !== null) {
                return null;
            }

            $date = $this->anchorDate($anchor);
            if ($date === null) {
                return null;
            }

            return $this->createCycle($program, $anchor, $date);
        }, 3);
    }

    /** @return Collection<int, Curriculum> */
    public function resolutionCandidates(StudyProgram $program): Collection
    {
        if ($program->curricula()->where('status', CurriculumStatus::PUBLISHED)->count() !== 1) {
            return new Collection;
        }

        return $this->anchorEvidence($program)->orderBy('published_at')->orderBy('id')->get()
            ->filter(fn (Curriculum $candidate): bool => $this->ratificationDate($candidate) !== null);
    }

    /** @return Builder<Curriculum> */
    private function anchorEvidence(StudyProgram $program): Builder
    {
        return $program->curricula()->getQuery()
            ->whereIn('status', [CurriculumStatus::PUBLISHED, CurriculumStatus::ARCHIVED])
            ->whereNotNull('ratified_at')->whereNotNull('published_at')
            ->whereNull('update_type')->whereNull('source_curriculum_id')
            ->whereHas('documents', fn (Builder $query) => $query->where('document_type', Document::RATIFICATION_DECREE));
    }

    public function resolve(User $actor, StudyProgram $program, int $anchorId, string $ratifiedOn, string $reason, bool $confirmed): MonevCycle
    {
        return DB::transaction(function () use ($actor, $program, $anchorId, $ratifiedOn, $reason, $confirmed): MonevCycle {
            $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
            $program = StudyProgram::query()->lockForUpdate()->findOrFail($program->id);
            Gate::forUser($actor)->authorize('resolveForProgram', [MonevCycle::class, $program]);

            $reason = trim($reason);
            if (! $confirmed || $reason === '' || mb_strlen($reason) > 10000) {
                throw ValidationException::withMessages(['reason' => 'Isi alasan resolusi dan konfirmasi bukti kurikulum pembuka.']);
            }
            if ($program->monevCycles()->lockForUpdate()->first() !== null) {
                throw ValidationException::withMessages(['anchor_curriculum_id' => 'Riwayat siklus sudah ada. Perubahan memerlukan proses koreksi yang disetujui.']);
            }

            $anchor = $this->anchorEvidence($program)->lockForUpdate()->find($anchorId);
            $history = $program->publicationHistory();
            $published = $program->curricula()->where('status', CurriculumStatus::PUBLISHED)->orderBy('id')->lockForUpdate()->get();
            $date = $anchor ? $this->ratificationDate($anchor) : null;
            if ($date === null || $date->toDateString() !== $ratifiedOn || $published->count() !== 1
                || ($anchor->status === CurriculumStatus::ARCHIVED && ($anchor->archived_at === null || $anchor->archived_at->lt($anchor->published_at)))
                || ($anchor->status === CurriculumStatus::PUBLISHED && $anchor->archived_at !== null)
                || $history->whereKeyNot($anchorId)->where(fn (Builder $query) => $query
                    ->where('published_at', '<', $anchor->published_at)
                    ->orWhere('update_type', CurriculumUpdateType::RECONSTRUCTION))->lockForUpdate()->first() !== null) {
                throw ValidationException::withMessages(['anchor_curriculum_id' => 'Bukti pengesahan dan riwayat publikasi belum mendukung penetapan siklus ini.']);
            }

            $cycle = $this->createCycle($program, $anchor, $date);
            AuditLog::create([
                'user_id' => $actor->id,
                'action' => 'monev.historical_cycle_resolved',
                'entity_type' => MonevCycle::class,
                'entity_id' => $cycle->id,
                'new_values' => ['study_program_id' => $program->id, 'anchor_curriculum_id' => $anchor->id,
                    'anchor_on' => $ratifiedOn, 'reason' => $reason, 'attested' => true],
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
                'created_at' => now(),
            ]);

            return $cycle;
        }, 3);
    }

    private function createCycle(StudyProgram $program, Curriculum $anchor, CarbonImmutable $date): MonevCycle
    {
        $cycle = $program->monevCycles()->make();
        $cycle->forceFill(['anchor_curriculum_id' => $anchor->id, 'anchor_on' => $date->toDateString()])->save();

        foreach ($this->deadlines($date) as $type => $dueOn) {
            $obligation = $cycle->obligations()->make();
            $obligation->forceFill(['type' => $type, 'due_on' => $dueOn])->save();
        }

        return $cycle;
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
        if ($curriculum->published_at === null || ! $curriculum->documents()->where('document_type', Document::RATIFICATION_DECREE)->exists()) {
            return null;
        }

        return $this->ratificationDate($curriculum);
    }

    private function ratificationDate(Curriculum $curriculum): ?CarbonImmutable
    {
        $value = (string) $curriculum->getRawOriginal('ratified_at');
        $date = substr($value, 0, 10);
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})(?: 00:00:00)?$/D', $value, $parts)
            || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
            || $date < '1000-01-01' || $date > '9995-12-31') {
            return null;
        }

        return CarbonImmutable::parse($date, MonevObligation::TIMEZONE);
    }

    public function unresolvedReason(StudyProgram $program): ?string
    {
        $history = $program->publicationHistory()->orderBy('id')->limit(2)->get();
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
