<?php

namespace App\Services\Curriculum;

use App\Enums\CurriculumStatus;
use App\Enums\CurriculumUpdateType;
use App\Models\AuditLog;
use App\Models\Curriculum;
use App\Models\Document;
use App\Models\StudyProgram;
use App\Models\User;
use App\Services\Document\DocumentService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CurriculumUpdateService
{
    public function __construct(private DocumentService $documents, private MonevCycleService $cycles) {}

    public function preview(User $actor, Curriculum $source): Curriculum
    {
        Gate::forUser($actor)->authorize('startUpdate', $source);
        $versions = $source->studyProgram->curricula()->orderBy('id')->get();
        $this->checkEligibility($source, $versions);

        return $source->loadCount([
            'semesters', 'curriculumCourses',
            'documents' => fn ($query) => $query->where('document_type', Document::CURRICULUM),
        ]);
    }

    public function create(User $actor, Curriculum $source, CurriculumUpdateType $type, string $reason, ?int $obligationId = null): Curriculum
    {
        return DB::transaction(function () use ($actor, $source, $type, $reason, $obligationId): Curriculum {
            $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
            $program = StudyProgram::query()->lockForUpdate()->find($actor->study_program_id);
            abort_unless($program !== null && $program->id === $source->study_program_id, 403);

            $versions = $program->curricula()->orderBy('id')->lockForUpdate()->get();
            $source = $versions->firstWhere('id', $source->id);
            abort_if($source === null, 404);
            $actor->setRelation('studyProgram', $program);
            Gate::forUser($actor)->authorize('startUpdate', $source);
            $this->checkEligibility($source, $versions);

            $reason = trim($reason);
            if ($reason === '' || mb_strlen($reason) > 10000) {
                throw ValidationException::withMessages(['update_reason' => 'Isi alasan pembaruan dengan maksimal 10.000 karakter.']);
            }
            $this->cycles->validateAssociation($program, $type, $obligationId);

            $draft = $program->curricula()->make($source->only([
                'name', 'year', 'effective_year', 'total_sks', 'total_semesters', 'description',
            ]));
            $draft->forceFill([
                'version_number' => $versions->max('version_number') + 1,
                'source_curriculum_id' => $source->id,
                'update_type' => $type,
                'update_reason' => $reason,
                'monev_obligation_id' => $obligationId,
                'status' => CurriculumStatus::DRAFT,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ])->save();

            $semesterIds = [];
            foreach ($source->semesters()->orderBy('id')->get() as $semester) {
                $copy = $draft->semesters()->create($semester->only(['semester_number', 'name', 'total_sks']));
                $semesterIds[$semester->id] = $copy->id;
            }
            foreach ($source->curriculumCourses()->orderBy('id')->get() as $assignment) {
                if (! isset($semesterIds[$assignment->semester_id])) {
                    throw ValidationException::withMessages(['update' => 'Penempatan mata kuliah pada kurikulum sumber perlu diperiksa. Hubungi Admin Universitas.']);
                }
                $copy = $draft->curriculumCourses()->make($assignment->only([
                    'course_id', 'sks', 'course_type', 'prerequisite_notes', 'is_active',
                ]));
                $copy->forceFill([
                    'semester_id' => $semesterIds[$assignment->semester_id],
                    'course_code' => $assignment->course_code,
                    'course_name' => $assignment->course_name,
                ]);
                // Creating a normal assignment captures the mutable master identity.
                $copy->saveQuietly();
            }

            foreach ($source->documents()->where('document_type', Document::CURRICULUM)->orderBy('id')->get() as $document) {
                $this->documents->copyForCurriculumUpdate($actor, $source, $draft, $document);
            }

            AuditLog::create([
                'user_id' => $actor->id,
                'action' => 'curriculum.update_draft_created',
                'entity_type' => Curriculum::class,
                'entity_id' => $draft->id,
                'new_values' => $draft->getAttributes(),
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
                'created_at' => now(),
            ]);

            return $draft;
        }, 3);
    }

    /** @param Collection<int, Curriculum> $versions */
    private function checkEligibility(Curriculum $source, Collection $versions): void
    {
        $statuses = $versions->map(fn (Curriculum $version): ?CurriculumStatus => CurriculumStatus::tryFrom((string) $version->getRawOriginal('status')));
        $published = $statuses->filter(fn (?CurriculumStatus $status): bool => $status === CurriculumStatus::PUBLISHED);
        abort_if($statuses->containsStrict(null) || $published->count() > 1, 409, 'Riwayat kurikulum perlu ditinjau. Kembali ke ruang kerja kurikulum.');
        abort_unless($source->getRawOriginal('status') === CurriculumStatus::PUBLISHED->value && $published->count() === 1, 409, 'Kurikulum sumber sudah tidak aktif. Buka kembali ruang kerja kurikulum.');
        abort_if($statuses->contains(fn (?CurriculumStatus $status): bool => in_array($status, CurriculumStatus::unfinished(), true)),
            409, 'Sudah ada versi kurikulum yang belum selesai. Buka ruang kerja untuk melihat versi tersebut.');
    }
}
