<?php

namespace App\Services\Curriculum;

use App\Enums\CurriculumStatus;
use App\Enums\CurriculumUpdateType;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Curriculum;
use App\Models\Faculty;
use App\Models\MonevCompletion;
use App\Models\Notification;
use App\Models\StudyProgram;
use App\Models\User;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CurriculumPublicationService
{
    public function __construct(private MonevCycleService $cycles, private MonevPublicationEvidence $evidence) {}

    public function returnForEffectiveYear(User $actor, Curriculum $curriculum, string $reason): void
    {
        DB::transaction(function () use ($actor, $curriculum, $reason): void {
            $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
            abort_unless($actor->is_active && $actor->role === UserRole::UNIVERSITY_ADMIN, 403);
            $reason = trim($reason);
            if ($reason === '' || mb_strlen($reason) > 10000) {
                throw ValidationException::withMessages(['reason' => 'Alasan wajib diisi dan maksimal 10.000 karakter.']);
            }
            $program = StudyProgram::query()->lockForUpdate()->findOrFail($curriculum->study_program_id);
            $faculty = Faculty::query()->sharedLock()->findOrFail($program->faculty_id);
            $curriculum = $program->curricula()->lockForUpdate()->findOrFail($curriculum->id);
            abort_unless($curriculum->status === CurriculumStatus::APPROVED && ! $curriculum->hasValidEffectiveYear(), 409,
                'Tindakan ini hanya tersedia untuk kurikulum Approved tanpa Tahun Berlaku yang sah.');
            abort_if(! $program->is_active || ! $faculty->is_active || $curriculum->legacy_unfinished
                || $curriculum->published_at !== null || $curriculum->archived_at !== null
                || $curriculum->openingMonevCycle()->exists()
                || MonevCompletion::query()->where('curriculum_id', $curriculum->id)->exists()
                || $program->curricula()->whereKeyNot($curriculum->id)->whereIn('status', CurriculumStatus::unfinished())->exists(), 409,
                'Ruang kerja, konflik versi, atau riwayat publikasi dan Monev perlu diperiksa LPMPP.');

            $rawType = $curriculum->getRawOriginal('update_type');
            $type = CurriculumUpdateType::tryFrom((string) $rawType);
            abort_if(($rawType !== null && $type === null) || ($type === null && $curriculum->monev_obligation_id !== null), 409,
                'Jenis pembaruan atau tautan Monev perlu diperiksa LPMPP.');
            if ($type !== null || $curriculum->source_curriculum_id !== null) {
                abort_unless($program->curricula()->whereKey($curriculum->source_curriculum_id)
                    ->where('version_number', '<', $curriculum->version_number)->where('status', CurriculumStatus::PUBLISHED)->exists(),
                    409, 'Kurikulum sumber perlu diperiksa LPMPP.');
            }
            if ($type !== null) {
                $this->cycles->validateAssociation($program, $type, $curriculum->monev_obligation_id);
            }

            $oldValues = $curriculum->only(['status', 'approved_at', 'effective_year']);
            $curriculum->update(['status' => CurriculumStatus::REVISION, 'approved_at' => null]);
            AuditLog::create([
                'user_id' => $actor->id, 'action' => 'curriculum.legacy_year_revision_requested',
                'entity_type' => Curriculum::class, 'entity_id' => $curriculum->id,
                'old_values' => $oldValues,
                'new_values' => ['status' => CurriculumStatus::REVISION->value, 'approved_at' => null, 'reason' => $reason],
                'ip_address' => request()->ip(), 'user_agent' => request()->userAgent(), 'created_at' => now(),
            ]);

            $recipients = User::query()->where('role', UserRole::STUDY_PROGRAM_ADMIN)
                ->where('study_program_id', $program->id)->where('faculty_id', $faculty->id)->where('is_active', true)->pluck('id');
            foreach ($recipients as $recipient) {
                Notification::create([
                    'user_id' => $recipient, 'type' => 'curriculum_legacy_year_revision',
                    'title' => 'Koreksi Tahun Berlaku Diperlukan',
                    'message' => "Periksa Tahun Berlaku pada kurikulum {$curriculum->name}, lalu ajukan ulang untuk review Kaprodi.",
                    'data' => ['curriculum_id' => $curriculum->id],
                ]);
            }
        }, 3);
    }

    public function publish(User $user, Curriculum $curriculum): Curriculum
    {
        // Resolve the parent before opening the InnoDB transaction so its first consistent read follows the parent lock.
        $programId = Curriculum::query()->whereKey($curriculum->id)->value('study_program_id');

        return DB::transaction(function () use ($user, $curriculum, $programId) {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            if (! $user->is_active || $user->role !== UserRole::UNIVERSITY_ADMIN) {
                throw new DomainException('Hanya Admin Universitas aktif yang dapat mempublikasikan kurikulum.');
            }

            // A stable parent lock also serializes first publications when no published row exists.
            $program = StudyProgram::query()->lockForUpdate()->find($programId);
            if ($program === null) {
                throw new DomainException('Penugasan Program Studi tidak tersedia.');
            }

            $relatedCurricula = Curriculum::query()
                ->where('study_program_id', $program->id)
                ->where(fn (Builder $query): Builder => $query->whereKey($curriculum->id)->orWhere('status', CurriculumStatus::PUBLISHED))
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            $curriculum = $relatedCurricula->firstWhere('id', $curriculum->id);
            if ($curriculum === null) {
                throw new DomainException('Anda tidak memiliki akses untuk mempublikasikan kurikulum ini.');
            }
            $this->validateStatus($curriculum);
            $evidence = $curriculum->requiresMonevVerification() ? $this->evidence->validate($curriculum, true) : null;

            app(CurriculumSubmissionService::class)->validateCompleteness($curriculum);

            $previousPublishedCurricula = $relatedCurricula->where('id', '!=', $curriculum->id);

            foreach ($previousPublishedCurricula as $previousCurriculum) {
                $oldValues = $previousCurriculum->getAttributes();

                $previousCurriculum->update([
                    'status' => CurriculumStatus::ARCHIVED,
                    'archived_at' => now(),
                ]);

                $this->createAuditLog(
                    $user,
                    $previousCurriculum,
                    'curriculum.archived',
                    $oldValues
                );
            }

            $oldValues = $curriculum->getAttributes();

            $curriculum->update([
                'status' => CurriculumStatus::PUBLISHED,
                'published_at' => now(),
                'archived_at' => null,
            ]);

            if ($previousPublishedCurricula->isEmpty() && $curriculum->getRawOriginal('update_type') === null) {
                $this->cycles->initialize($program, $curriculum);
            }
            if ($evidence !== null) {
                $this->evidence->complete($user, $program, $curriculum, ...$evidence);
            }

            if (! $curriculum->legacy_unfinished) {
                // Retain the database reservation when older unfinished records still exist.
                $nextLegacy = $program->curricula()->where('legacy_unfinished', true)
                    ->whereIn('status', CurriculumStatus::unfinished())->orderBy('id')->lockForUpdate()->first();
                Curriculum::withoutTimestamps(fn () => $nextLegacy?->forceFill(['legacy_unfinished' => false])->save());
            }

            $this->createAuditLog(
                $user,
                $curriculum,
                'curriculum.published',
                $oldValues
            );

            $this->notifyStudyProgramAdmins($curriculum);

            return $curriculum->fresh();
        });
    }

    private function validateStatus(Curriculum $curriculum): void
    {
        if ($curriculum->status !== CurriculumStatus::APPROVED) {
            throw new DomainException(
                'Hanya kurikulum berstatus approved yang dapat dipublikasikan.'
            );
        }
    }

    private function createAuditLog(
        User $user,
        Curriculum $curriculum,
        string $action,
        array $oldValues
    ): void {
        AuditLog::create([
            'user_id' => $user->id,
            'action' => $action,
            'entity_type' => Curriculum::class,
            'entity_id' => $curriculum->id,
            'old_values' => $oldValues,
            'new_values' => $curriculum->fresh()->getAttributes(),
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'created_at' => now(),
        ]);
    }

    private function notifyStudyProgramAdmins(Curriculum $curriculum): void
    {
        $admins = User::query()
            ->whereIn('role', [UserRole::STUDY_PROGRAM_ADMIN, UserRole::HEAD_OF_STUDY_PROGRAM])
            ->where('study_program_id', $curriculum->study_program_id)
            ->where('is_active', true)
            ->get();

        foreach ($admins as $admin) {
            Notification::create([
                'user_id' => $admin->id,
                'type' => 'curriculum_published',
                'title' => 'Kurikulum Dipublikasikan',
                'message' => "Kurikulum {$curriculum->name} telah dipublikasikan.",
                'data' => [
                    'curriculum_id' => $curriculum->id,
                ],
            ]);
        }
    }
}
