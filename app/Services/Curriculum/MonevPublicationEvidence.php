<?php

namespace App\Services\Curriculum;

use App\Enums\CurriculumStatus;
use App\Enums\CurriculumUpdateType;
use App\Enums\MonevObligationType;
use App\Models\Curriculum;
use App\Models\Document;
use App\Models\MonevObligation;
use App\Models\MonevVerification;
use App\Models\StudyProgram;
use App\Models\User;
use DomainException;
use Illuminate\Database\Eloquent\Builder;

class MonevPublicationEvidence
{
    public function __construct(private MonevReportService $reports, private MonevCycleService $cycles) {}

    /**
     * For a write, call under the Study Program lock before changing academic state.
     *
     * @return array{MonevObligation, MonevVerification}
     */
    public function validate(Curriculum $curriculum, bool $lock = false): array
    {
        $type = CurriculumUpdateType::tryFrom((string) $curriculum->getRawOriginal('update_type'));
        $expectedType = match ($type) {
            CurriculumUpdateType::MONEV_MINOR => MonevObligationType::MINOR,
            CurriculumUpdateType::RECONSTRUCTION => MonevObligationType::RECONSTRUCTION,
            default => null,
        };
        $programId = $curriculum->study_program_id;
        $obligation = $expectedType === null ? null : MonevObligation::query()->where('type', $expectedType)
            ->whereHas('cycle', fn (Builder $query): Builder => $query->where('study_program_id', $programId)->where('current_slot', 1))
            ->when($lock, fn (Builder $query): Builder => $query->lockForUpdate())
            ->find($curriculum->monev_obligation_id);
        if ($obligation === null) {
            throw new DomainException('Publikasi memerlukan kewajiban yang sesuai pada siklus Monev aktif. Hubungi LPMPP dengan nomor versi dan riwayat persetujuan Kaprodi untuk pemeriksaan.');
        }

        if ($obligation->completion()->exists()) {
            throw new DomainException('Kewajiban Monev ini sudah selesai dan buktinya sudah digunakan.');
        }
        $attempt = $obligation->reportAttempts()->orderByDesc('attempt_number')
            ->when($lock, fn (Builder $query): Builder => $query->lockForUpdate())->first();
        $verification = $attempt?->verification()->first();
        if ($verification?->revocation()->exists()) {
            throw new DomainException('Verifikasi laporan dibatalkan. Admin Prodi perlu mengunggah ulang laporan untuk diverifikasi LPMPP sebelum publikasi.');
        }
        if ($verification?->decision !== 'verified') {
            throw new DomainException('Publikasi pembaruan Monev menunggu laporan terverifikasi.');
        }
        $expectedOutcome = $type === CurriculumUpdateType::RECONSTRUCTION ? 'reconstruction' : 'improvement';
        if ($attempt->outcome !== $expectedOutcome || ! $this->reports->validEvidence($obligation, $attempt)) {
            throw new DomainException('Bukti laporan Monev tidak sesuai dengan jenis pembaruan atau berkas laporannya tidak tersedia.');
        }

        $review = $curriculum->reviews()->orderByDesc('reviewed_at')->orderByDesc('id')->first();
        if ($curriculum->approved_at === null || $review?->status !== CurriculumStatus::APPROVED->value) {
            throw new DomainException('Versi kurikulum ini memerlukan persetujuan Kaprodi.');
        }

        $source = $curriculum->sourceCurriculum()->where('study_program_id', $programId)
            ->where('version_number', '<', $curriculum->version_number)->first();
        if ($source === null || $source->status !== CurriculumStatus::PUBLISHED) {
            throw new DomainException('Kurikulum sumber sudah tidak aktif atau hubungan versi belum terkonfirmasi.');
        }
        $decrees = $curriculum->documents()->where('document_type', Document::RATIFICATION_DECREE)->pluck('file_path');
        if ($decrees->isEmpty() || Document::query()->where('curriculum_id', '!=', $curriculum->id)->whereIn('file_path', $decrees)->exists()) {
            throw new DomainException('Unggah bukti surat keputusan pengesahan khusus untuk versi ini.');
        }

        if ($type === CurriculumUpdateType::RECONSTRUCTION && ! $obligation->cycle->obligations()
            ->where('type', MonevObligationType::MINOR)->whereHas('completion')->exists()) {
            throw new DomainException('Selesaikan kewajiban Monev Minor pada siklus ini sebelum publikasi rekonstruksi. Hubungi LPMPP jika kewajiban Minor belum dapat diselesaikan.');
        }

        return [$obligation, $verification];
    }

    /** Caller holds the Study Program lock and has validated the evidence before publication. */
    public function complete(User $actor, StudyProgram $program, Curriculum $curriculum, MonevObligation $obligation, MonevVerification $verification): void
    {
        $this->reports->complete($actor, $obligation, $verification, $curriculum);
        $this->reports->audit($actor, $obligation, 'monev.publication_evidence', ['verification_id' => $verification->id, 'curriculum_id' => $curriculum->id]);

        if ($obligation->type === MonevObligationType::RECONSTRUCTION) {
            $current = $obligation->cycle;
            $transition = $this->cycles->planReconstructionRollover($current, $curriculum);
            $current->forceFill(['closed_at' => $transition['closed_at']])->save();
            $successor = $program->monevCycles()->make()->forceFill([
                'anchor_curriculum_id' => $transition['anchor_curriculum_id'],
                'anchor_on' => $transition['anchor_on'],
            ]);
            $successor->save();

            foreach ($transition['deadlines'] as $type => $dueOn) {
                $successor->obligations()->make()->forceFill(['type' => $type, 'due_on' => $dueOn])->save();
            }

            $this->reports->audit($actor, $obligation, 'monev.cycle_rolled_over', [
                'closed_cycle_id' => $transition['close_cycle_id'], 'successor_cycle_id' => $successor->id, 'curriculum_id' => $curriculum->id,
            ]);
        }
    }
}
