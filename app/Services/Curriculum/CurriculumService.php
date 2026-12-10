<?php

namespace App\Services\Curriculum;

use App\Enums\CurriculumStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Curriculum;
use App\Models\Document;
use App\Models\StudyProgram;
use App\Models\User;
use App\Services\Document\DocumentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CurriculumService
{
    private const METADATA_FIELDS = ['name', 'year', 'effective_year', 'total_sks', 'total_semesters', 'description', 'ratified_at', 'external_document_url'];

    private const AUDIT_FIELDS = ['study_program_id', 'version_number', 'name', 'year', 'effective_year', 'total_sks', 'total_semesters', 'description', 'status', 'created_by', 'updated_by', 'ratified_at', 'external_document_url'];

    /** @param array<string, mixed> $data */
    public function saveMetadata(User $actor, array $data, ?Curriculum $curriculum = null): Curriculum
    {
        return DB::transaction(function () use ($actor, $data, $curriculum): Curriculum {
            $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
            abort_unless($actor->study_program_id !== null, 403);
            $program = StudyProgram::query()->lockForUpdate()->find($actor->study_program_id);
            abort_unless($program !== null, 403);
            $actor->setRelation('studyProgram', $program);
            $record = $curriculum ? Curriculum::query()->lockForUpdate()->findOrFail($curriculum->id) : new Curriculum;
            Gate::forUser($actor)->authorize($curriculum ? 'update' : 'create', $curriculum ? $record : Curriculum::class);
            if ($curriculum === null && $program->curricula()->lockForUpdate()->first(['id']) !== null) {
                abort(403, 'Program studi telah memiliki data kurikulum. Silakan lanjutkan pengelolaan kurikulum yang tersedia.');
            }
            if ($record->exists && isset($data['total_semesters']) && (int) $data['total_semesters'] < (int) $record->semesters()->max('semester_number')) {
                throw ValidationException::withMessages(['total_semesters' => 'Jumlah semester tidak boleh lebih kecil dari nomor semester tertinggi yang sudah ada.']);
            }
            $hasSk = $record->exists && $record->documents()->where('document_type', Document::RATIFICATION_DECREE)->exists();
            Validator::make($data, [
                'effective_year' => Curriculum::EFFECTIVE_YEAR_RULES,
                'ratified_at' => ['required', 'date_format:Y-m-d', 'after_or_equal:1000-01-01', 'before_or_equal:9995-12-31'],
                'external_document_url' => ['required', 'url:http,https', 'max:2048'],
                'sk' => [$hasSk ? 'prohibited' : 'required', 'file', 'mimes:pdf', 'mimetypes:application/pdf', 'extensions:pdf', 'max:10240'],
            ], [
                ...Curriculum::EFFECTIVE_YEAR_MESSAGES,
                'ratified_at.required' => 'Tanggal pengesahan wajib diisi.',
                'external_document_url.required' => 'Link file kurikulum wajib diisi.',
                'sk.required' => 'SK pengesahan kurikulum wajib diunggah.',
            ])->validate();
            $oldValues = $record->exists ? Arr::only($record->getAttributes(), self::AUDIT_FIELDS) : null;
            $record->fill(Arr::only($data, self::METADATA_FIELDS));
            if (! $record->exists) {
                $record->study_program_id = $actor->study_program_id;
                $record->version_number = 1;
                $record->status = CurriculumStatus::DRAFT;
                $record->created_by = $actor->id;
                $record->submitted_at = $record->approved_at = $record->published_at = $record->archived_at = null;
            }
            $record->updated_by = $actor->id;
            $record->save();
            $record->refresh();
            if (isset($data['sk'])) {
                app(DocumentService::class)->upload($actor, $record, 'SK Pengesahan Kurikulum', $data['sk'], Document::RATIFICATION_DECREE);
            }

            AuditLog::create([
                'user_id' => $actor->id,
                'action' => $curriculum ? 'curriculum.updated' : 'curriculum.created',
                'entity_type' => Curriculum::class,
                'entity_id' => $record->id,
                'old_values' => $oldValues,
                'new_values' => Arr::only($record->getAttributes(), self::AUDIT_FIELDS),
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
                'created_at' => now(),
            ]);

            return $record;
        }, 3);
    }

    /** @return array{active: ?Curriculum, unfinished: ?Curriculum, conflicts: list<string>, archivedOnly: bool} */
    public function workspaceContext(User $user): array
    {
        Gate::forUser($user)->authorize('access-role', UserRole::STUDY_PROGRAM_ADMIN->value);
        Gate::forUser($user)->authorize('viewAny', Curriculum::class);
        abort_unless($user->study_program_id !== null && $user->studyProgram !== null, 403);

        $query = Curriculum::query()->where('study_program_id', $user->study_program_id);
        $published = (clone $query)->where('status', CurriculumStatus::PUBLISHED)->orderBy('id')->limit(2)->get();
        $pending = (clone $query)->whereIn('status', CurriculumStatus::unfinished())->orderBy('id')->limit(2)->get();
        $conflicts = [];
        if ($published->count() > 1) {
            $conflicts[] = 'Terdapat lebih dari satu kurikulum berstatus Dipublikasikan.';
        }
        if ($pending->count() > 1) {
            $conflicts[] = 'Terdapat lebih dari satu versi yang belum selesai.';
        }
        if ((clone $query)->whereNotIn('status', CurriculumStatus::cases())->exists()) {
            $conflicts[] = 'Terdapat versi dengan status lama yang perlu diperiksa.';
        }

        return [
            'active' => $published->count() === 1 ? $published->first() : null,
            'unfinished' => $pending->count() === 1 ? $pending->first() : null,
            'conflicts' => $conflicts,
            'archivedOnly' => $published->isEmpty() && $pending->isEmpty() && $conflicts === []
                && (clone $query)->where('status', CurriculumStatus::ARCHIVED)->exists(),
        ];
    }

    /**
     * @param  array{search?: ?string, status?: ?string, year?: int|string|null, page?: int|string|null}  $filters
     * @return array{curricula: LengthAwarePaginator, years: Collection, active: ?Curriculum, unfinished: ?Curriculum, conflicts: list<string>, archivedOnly: bool}
     */
    public function overview(User $user, array $filters): array
    {
        $context = $this->workspaceContext($user);
        $query = Curriculum::query()->where('study_program_id', $user->study_program_id);
        $years = (clone $query)->select('year')->distinct()->orderByDesc('year')->pluck('year');

        if (filled($filters['search'] ?? null)) {
            $search = '%'.trim($filters['search']).'%';
            $query->where(fn (Builder $query): Builder => $query->whereLike('name', $search)->orWhereLike('year', $search));
        }
        if (filled($filters['status'] ?? null)) {
            $query->where('status', $filters['status']);
        }
        if (filled($filters['year'] ?? null)) {
            $query->where('year', $filters['year']);
        }

        return [
            'curricula' => $query->with(['latestRevision', 'sourceCurriculum', 'monevObligation.cycle'])->withCount('documents')->orderByDesc('year')->orderByDesc('id')->paginate(15)->appends($filters),
            'years' => $years,
            ...$context,
        ];
    }
}
