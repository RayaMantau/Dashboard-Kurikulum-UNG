<?php

namespace App\Services\Curriculum;

use App\Enums\CurriculumStatus;
use App\Models\Document;
use App\Models\Faculty;
use App\Models\StudyProgram;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CurriculumMonitoringService
{
    /**
     * @param  Builder<StudyProgram>  $programs  Caller supplies public or authorized internal scope.
     * @return Builder<StudyProgram>
     */
    public function withCurrentCurriculum(Builder $programs): Builder
    {
        return $programs->with(['faculty:id,name,is_active', 'curricula' => fn (HasMany $query) => $query
            ->select(['id', 'study_program_id', 'name', 'year', 'effective_year', 'version_number', 'ratified_at', 'external_document_url'])
            ->where('status', CurriculumStatus::PUBLISHED)
            ->orderByDesc('published_at')->orderByDesc('id')->limit(1)->withCount(['documents' => fn (Builder $query) => $query->where('document_type', Document::CURRICULUM)])]);
    }

    /** @return Builder<StudyProgram> */
    public function publicPrograms(): Builder
    {
        return $this->withCurrentCurriculum(StudyProgram::query()->where('is_active', true)
            ->whereHas('faculty', fn (Builder $query) => $query->where('is_active', true)))
            ->with('currentMonevCycle.obligations')
            ->orderBy(Faculty::query()->select('name')->whereColumn('faculties.id', 'study_programs.faculty_id'))
            ->orderBy('faculty_id')->orderBy('name')->orderBy('id');
    }
}
