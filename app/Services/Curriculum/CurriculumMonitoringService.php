<?php

namespace App\Services\Curriculum;

use App\Enums\CurriculumStatus;
use App\Models\Document;
use App\Models\Faculty;
use App\Models\StudyProgram;
use App\Services\Document\DocumentAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CurriculumMonitoringService
{
    /**
     * @param  Builder<StudyProgram>  $programs  Caller supplies public or authorized internal scope.
     * @return Builder<StudyProgram>
     */
    public function withCurrentCurriculum(Builder $programs, bool $localDownloads = false, bool $publicCounts = false): Builder
    {
        return $programs->with(['faculty:id,name,is_active', 'curricula' => function (HasMany $query) use ($localDownloads, $publicCounts): void {
            $query->select(['id', 'study_program_id', 'name', 'year', 'ratified_at'])
                ->where('status', CurriculumStatus::PUBLISHED)
                ->orderByDesc('published_at')->orderByDesc('id')->limit(1);

            if ($localDownloads) {
                $query->addSelect('status')->with(['documents' => fn (HasMany $documents) => DocumentAccess::publicPdfs($documents->getQuery())
                    ->select(['id', 'curriculum_id', 'document_type', 'file_path'])
                    ->orderByDesc('id')]);
            } else {
                $query->addSelect(['effective_year', 'version_number', 'external_document_url'])
                    ->withCount(['documents' => fn (Builder $documents) => $publicCounts
                        ? DocumentAccess::publicPdfs($documents)
                        : $documents->where('document_type', Document::CURRICULUM)]);
            }
        }]);
    }

    /** @return Builder<StudyProgram> */
    public function publicPrograms(bool $publishedOnly = false): Builder
    {
        return $this->withCurrentCurriculum(StudyProgram::query()->where('is_active', true)
            ->whereHas('faculty', fn (Builder $query) => $query->where('is_active', true))
            ->when($publishedOnly, fn (Builder $query): Builder => $query->whereHas('curricula',
                fn (Builder $curricula): Builder => $curricula->where('status', CurriculumStatus::PUBLISHED))), localDownloads: $publishedOnly, publicCounts: true)
            ->with('currentMonevCycle.obligations')
            ->orderBy(Faculty::query()->select('name')->whereColumn('faculties.id', 'study_programs.faculty_id'))
            ->orderBy('faculty_id')->orderBy('name')->orderBy('id');
    }
}
