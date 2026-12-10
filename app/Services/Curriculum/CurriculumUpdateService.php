<?php

namespace App\Services\Curriculum;

use App\Enums\CurriculumStatus;
use App\Enums\CurriculumUpdateType;
use App\Models\AuditLog;
use App\Models\Curriculum;
use App\Models\Document;
use App\Models\MonevObligation;
use App\Models\StudyProgram;
use App\Models\User;
use App\Services\Document\DocumentService;
use App\Services\Document\RpsService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CurriculumUpdateService
{
    public function __construct(private DocumentService $documents, private MonevCycleService $cycles, private RpsService $rps) {}

    public function preview(User $actor, Curriculum $source): Curriculum
    {
        Gate::forUser($actor)->authorize('startUpdate', $source);
        $versions = $source->studyProgram->curricula()->orderBy('id')->get();
        $this->checkEligibility($source, $versions);

        return $source->loadCount([
            'semesters', 'curriculumCourses',
            'curriculumCourses as rps_count' => fn ($query) => $query->whereHas('rpsDocument'),
            'documents' => fn ($query) => $query->where('document_type', Document::CURRICULUM),
        ]);
    }

    public function create(User $actor, Curriculum $source, CurriculumUpdateType $type, string $reason, ?int $obligationId = null, int|string|null $effectiveYear = null): Curriculum
    {
        return DB::transaction(function () use ($actor, $source, $type, $reason, $obligationId, $effectiveYear): Curriculum {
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

            $effectiveYear ??= $source->hasValidEffectiveYear() ? $source->effective_year : null;
            Validator::make(
                ['effective_year' => $effectiveYear],
                ['effective_year' => Curriculum::EFFECTIVE_YEAR_RULES],
                Curriculum::EFFECTIVE_YEAR_MESSAGES,
            )->validate();

            $draft = $program->curricula()->make($source->only([
                'name', 'year', 'total_sks', 'total_semesters', 'description',
            ]) + ['effective_year' => $effectiveYear]);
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
            $assignments = $source->curriculumCourses()->with('rpsDocument')->orderBy('id')->get();
            $assignmentCopies = [];
            foreach ($assignments as $assignment) {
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
                $copy->setRelation('curriculum', $draft);
                $assignmentCopies[$assignment->id] = $copy;
            }

            foreach ($assignments as $assignment) {
                if ($assignment->rpsDocument !== null) {
                    $this->rps->copyForCurriculumUpdate($actor, $assignment, $assignmentCopies[$assignment->id], $assignment->rpsDocument);
                }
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

    public function linkLegacyObligation(User $actor, MonevObligation $obligation, Curriculum $candidate): void
    {
        DB::transaction(function () use ($actor, $obligation, $candidate): void {
            $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
            $program = StudyProgram::query()->lockForUpdate()->findOrFail($candidate->study_program_id);
            $candidate = $program->curricula()->lockForUpdate()->findOrFail($candidate->id);
            Gate::forUser($actor)->authorize('update', $candidate);
            abort_unless($program->is_active && $program->faculty->is_active, 403);
            $type = CurriculumUpdateType::tryFrom((string) $candidate->getRawOriginal('update_type'));
            abort_unless(in_array($type, [CurriculumUpdateType::MONEV_MINOR, CurriculumUpdateType::RECONSTRUCTION], true)
                && $candidate->monev_obligation_id === null
                && $candidate->approved_at === null
                && ! $candidate->reviews()->where('status', CurriculumStatus::APPROVED)->exists()
                && $program->curricula()->whereKey($candidate->source_curriculum_id)
                    ->where('version_number', '<', $candidate->version_number)
                    ->where('status', CurriculumStatus::PUBLISHED)->exists(),
                409, 'Versi ini memerlukan peninjauan LPMPP sebelum dapat dikaitkan.');

            $this->cycles->validateAssociation($program, $type, $obligation->id);

            // This explicit legacy transition is the sole path for setting the otherwise immutable link.
            $program->curricula()->whereKey($candidate->id)->update([
                'monev_obligation_id' => $obligation->id,
                'updated_by' => $actor->id,
            ]);
            AuditLog::create([
                'user_id' => $actor->id,
                'action' => 'curriculum.monev_obligation_linked',
                'entity_type' => Curriculum::class,
                'entity_id' => $candidate->id,
                'old_values' => ['monev_obligation_id' => null],
                'new_values' => ['monev_obligation_id' => $obligation->id],
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
                'created_at' => now(),
            ]);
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
