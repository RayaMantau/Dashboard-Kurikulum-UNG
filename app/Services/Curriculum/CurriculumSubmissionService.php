<?php

namespace App\Services\Curriculum;

use App\Enums\CurriculumStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Curriculum;
use App\Models\Document;
use App\Models\Notification;
use App\Models\StudyProgram;
use App\Models\User;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class CurriculumSubmissionService
{
    public function submit(User $user, Curriculum $curriculum, bool $confirmsCopiedDocuments = false): Curriculum
    {
        return DB::transaction(function () use ($user, $curriculum, $confirmsCopiedDocuments) {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            StudyProgram::query()->lockForUpdate()->findOrFail($curriculum->study_program_id);
            $curriculum = Curriculum::query()->lockForUpdate()->findOrFail($curriculum->id);
            $this->authorize($user, $curriculum);
            $this->validateStatus($curriculum);
            $this->validateCompleteness($curriculum);
            $copiedDocumentIds = $curriculum->documents()->where('copied_for_update', true)->orderBy('id')->pluck('id')->all();
            if ($copiedDocumentIds !== [] && ! $confirmsCopiedDocuments) {
                throw new DomainException('Konfirmasi bahwa seluruh PDF salinan sesuai dengan versi ini atau ganti dokumen sebelum mengajukan review.');
            }
            $oldValues = $curriculum->getAttributes();

            $curriculum->update([
                'status' => CurriculumStatus::SUBMITTED,
                'submitted_at' => now(),
            ]);

            AuditLog::create([
                'user_id' => $user->id,
                'action' => 'curriculum.submitted',
                'entity_type' => Curriculum::class,
                'entity_id' => $curriculum->id,
                'old_values' => $oldValues,
                'new_values' => $curriculum->fresh()->getAttributes() + ($copiedDocumentIds === [] ? [] : ['confirmed_copied_document_ids' => $copiedDocumentIds]),
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
                'created_at' => now(),
            ]);

            $this->notifyHeadOfStudyProgram($curriculum);

            return $curriculum->fresh();
        });
    }

    private function authorize(User $user, Curriculum $curriculum): void
    {
        if (! $user->is_active) {
            throw new DomainException(
                'Pengguna tidak aktif dan tidak dapat mengirim kurikulum.'
            );
        }

        if ($user->role !== UserRole::STUDY_PROGRAM_ADMIN) {
            throw new DomainException(
                'Hanya Admin Prodi yang dapat mengirim kurikulum.'
            );
        }

        if ($user->study_program_id !== $curriculum->study_program_id) {
            throw new DomainException(
                'Anda tidak memiliki akses ke kurikulum ini.'
            );
        }
    }

    private function validateStatus(Curriculum $curriculum): void
    {
        if (! in_array($curriculum->status, [
            CurriculumStatus::DRAFT,
            CurriculumStatus::REVISION,
        ], true)) {
            throw new DomainException(
                'Kurikulum hanya dapat dikirim dari status draft atau revision.'
            );
        }
    }

    /**
     * Completeness only; callers must authorize the actor before presenting this result.
     *
     * @return array{is_ready: bool, checks: array<string, array{label: string, passed: bool, message: string, errors: list<string>}>, errors: list<string>, percentage: int}
     */
    public function readiness(Curriculum $curriculum): array
    {
        $metadataErrors = [];
        if (blank($curriculum->name)) {
            $metadataErrors[] = 'Nama kurikulum wajib diisi.';
        }
        if (! $curriculum->year) {
            $metadataErrors[] = 'Tahun kurikulum wajib diisi.';
        }
        if (! $curriculum->hasValidEffectiveYear()) {
            $metadataErrors[] = 'Tahun Berlaku wajib diisi dengan bilangan bulat antara '.Curriculum::EFFECTIVE_YEAR_MIN.' dan '.Curriculum::EFFECTIVE_YEAR_MAX.'.';
        }
        if ((float) $curriculum->total_sks <= 0) {
            $metadataErrors[] = 'Total SKS kurikulum harus lebih dari 0.';
        }
        if ((int) $curriculum->total_semesters <= 0) {
            $metadataErrors[] = 'Jumlah semester harus lebih dari 0.';
        }

        if ($curriculum->ratified_at === null) {
            $metadataErrors[] = 'Tanggal pengesahan wajib diisi.';
        }
        if ($curriculum->safeExternalDocumentUrl() === null) {
            $metadataErrors[] = 'Link file kurikulum HTTP/HTTPS wajib diisi.';
        }
        if (! ($curriculum->readiness_sk ?? $curriculum->documents()->where('document_type', Document::RATIFICATION_DECREE)->exists())) {
            $metadataErrors[] = 'SK pengesahan kurikulum wajib diunggah.';
        }

        $numbers = $curriculum->relationLoaded('semesters')
            ? $curriculum->semesters->sortBy('semester_number')->pluck('semester_number')->values()->all()
            : $curriculum->semesters()->orderBy('semester_number')->pluck('semester_number')->all();
        $expected = $curriculum->total_semesters > 0 ? range(1, $curriculum->total_semesters) : [];
        $semesterErrors = [];
        if ($numbers === []) {
            $semesterErrors[] = 'Minimal harus terdapat satu semester.';
        }
        if ($numbers !== $expected) {
            $semesterErrors[] = 'Struktur semester harus lengkap dari Semester 1 sampai '.$curriculum->total_semesters.'.';
        }
        $missing = array_values(array_diff($expected, $numbers));
        $hasCourses = $curriculum->readiness_courses ?? $curriculum->curriculumCourses()->exists();
        $hasDocuments = $curriculum->readiness_document ?? $curriculum->documents()->where('document_type', Document::CURRICULUM)->exists();
        $checks = [
            'metadata' => [
                'label' => 'Metadata kurikulum',
                'passed' => $metadataErrors === [],
                'message' => 'Nama, Tahun Perbaikan, Tahun Berlaku, total SKS, jumlah semester, tanggal pengesahan, link file, dan SK telah dilengkapi.',
                'errors' => $metadataErrors,
            ],
            'semesters' => [
                'label' => 'Struktur semester',
                'passed' => $semesterErrors === [],
                'message' => $missing !== []
                    ? 'Semester '.implode(', ', $missing).' belum tersedia.'
                    : 'Struktur harus tepat dari Semester 1 sampai '.$curriculum->total_semesters.'.',
                'errors' => $semesterErrors,
            ],
            'courses' => [
                'label' => 'Mata kuliah',
                'passed' => $hasCourses,
                'message' => 'Minimal satu mata kuliah telah ditambahkan.',
                'errors' => $hasCourses ? [] : ['Minimal harus terdapat satu mata kuliah.'],
            ],
            'documents' => [
                'label' => 'Dokumen kurikulum',
                'passed' => $hasDocuments,
                'message' => 'Minimal satu dokumen tercatat pada kurikulum.',
                'errors' => $hasDocuments ? [] : ['Dokumen kurikulum resmi wajib diunggah.'],
            ],
        ];
        $errors = array_merge(...array_column($checks, 'errors'));

        return ['is_ready' => $errors === [], 'checks' => $checks, 'errors' => $errors,
            'percentage' => (int) round(count(array_filter($checks, fn (array $check): bool => $check['passed'])) / count($checks) * 100)];
    }

    /** Load read-only assessment inputs in batches; mutation callers use fresh locked models.
     * @param  Builder<Curriculum>  $query
     * @return Builder<Curriculum>
     */
    public function withReadiness(Builder $query): Builder
    {
        return $query->with(['semesters:id,curriculum_id,semester_number'])->withExists([
            'documents as readiness_sk' => fn (Builder $documents) => $documents->where('document_type', Document::RATIFICATION_DECREE),
            'documents as readiness_document' => fn (Builder $documents) => $documents->where('document_type', Document::CURRICULUM),
            'curriculumCourses as readiness_courses',
        ]);
    }

    public function validateCompleteness(Curriculum $curriculum): void
    {
        $readiness = $this->readiness($curriculum);
        if (! $readiness['is_ready']) {
            throw new DomainException(implode(' ', $readiness['errors']));
        }
    }

    private function notifyHeadOfStudyProgram(Curriculum $curriculum): void
    {
        $reviewers = User::query()
            ->where('role', UserRole::HEAD_OF_STUDY_PROGRAM)
            ->where('study_program_id', $curriculum->study_program_id)
            ->where('is_active', true)
            ->get();

        foreach ($reviewers as $reviewer) {
            Notification::create([
                'user_id' => $reviewer->id,
                'type' => 'curriculum_submitted',
                'title' => 'Kurikulum Menunggu Review',
                'message' => "Kurikulum {$curriculum->name} telah dikirim dan menunggu review.",
                'data' => [
                    'curriculum_id' => $curriculum->id,
                ],
            ]);
        }
    }
}
