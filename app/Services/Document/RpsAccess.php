<?php

namespace App\Services\Document;

use App\Enums\DocumentVisibility;
use App\Models\Curriculum;
use App\Models\CurriculumCourse;
use App\Models\RpsDocument;
use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class RpsAccess
{
    public static function forPublic(StudyProgram $studyProgram, Curriculum $curriculum, CurriculumCourse $assignment, RpsDocument $document): RpsDocument
    {
        abort_unless($curriculum->study_program_id === $studyProgram->id, 404);
        $authorized = self::findDocument(self::publicDocuments(RpsDocument::query()), $curriculum, $assignment, $document);
        abort_unless($authorized, 404);
        abort_unless(self::hasOwnedPath($authorized), 404);

        return $authorized;
    }

    public static function forInternal(User $actor, Curriculum $curriculum, CurriculumCourse $assignment, RpsDocument $document): RpsDocument
    {
        $authorized = self::findDocument(self::internalDocuments(RpsDocument::query(), $actor), $curriculum, $assignment, $document);
        abort_unless($authorized, 403);
        abort_unless(self::hasOwnedPath($authorized), 404);

        return $authorized;
    }

    private static function findDocument(Builder $query, Curriculum $curriculum, CurriculumCourse $assignment, RpsDocument $document): ?RpsDocument
    {
        return $query->whereKey($document->id)->where('curriculum_course_id', $assignment->id)
            ->whereHas('assignment', fn (Builder $assignments) => $assignments->where('curriculum_id', $curriculum->id))->first();
    }

    public static function publicDocuments(Builder $query): Builder
    {
        return HistoricalDocumentService::unrestricted(self::owned($query))->where('rps_documents.visibility', DocumentVisibility::PUBLIC)
            ->whereHas('assignment', fn (Builder $assignments) => $assignments->where('is_active', true)
                ->whereHas('curriculum', DocumentAccess::publicCurricula(...)));
    }

    public static function internalDocuments(Builder $query, User $actor): Builder
    {
        return self::owned($query)->whereHas('assignment.curriculum', fn (Builder $curricula) => DocumentAccess::internalCurricula($curricula, $actor));
    }

    public static function validAssignments(Builder $query): Builder
    {
        return $query->whereHas('semester', fn (Builder $semesters) => $semesters->whereColumn('semesters.curriculum_id', 'curriculum_courses.curriculum_id'));
    }

    public static function validForWrite(Builder $query): Builder
    {
        return self::validAssignments($query)->whereHas('curriculum', fn (Builder $curricula) => $curricula
            ->whereExists(fn ($courses) => $courses->selectRaw('1')->from('courses')
                ->whereColumn('courses.id', 'curriculum_courses.course_id')
                ->whereColumn('courses.study_program_id', 'curricula.study_program_id')));
    }

    public static function owned(Builder $query): Builder
    {
        $query->whereIn('rps_documents.visibility', [DocumentVisibility::INTERNAL->value, DocumentVisibility::PUBLIC->value])
            ->where('rps_documents.file_type', 'application/pdf')
            ->whereBetween('rps_documents.file_size', [1, RpsService::MAX_BYTES])
            ->whereHas('assignment', self::validAssignments(...));

        if ($query->getModel()->getConnection()->getDriverName() === 'sqlite') {
            return $query->whereRaw("rps_documents.file_path GLOB ('rps/' || rps_documents.curriculum_course_id || '/' || ?)",
                [str_repeat('[a-f0-9-]', 36).'.pdf']);
        }

        return $query->whereRaw("rps_documents.file_path REGEXP CONCAT('^rps/', rps_documents.curriculum_course_id, '/', ?)",
            ['[a-f0-9-]{36}[.]pdf$'])
            ->whereRaw('HEX(rps_documents.file_path) = HEX(LOWER(rps_documents.file_path))')
            ->whereRaw("CHAR_LENGTH(rps_documents.file_path) = CHAR_LENGTH(CONCAT('rps/', rps_documents.curriculum_course_id, '/')) + 40");
    }

    public static function available(?RpsDocument $document): bool
    {
        if ($document === null || ! self::hasOwnedPath($document)) {
            return false;
        }

        return app(DocumentService::class)->canReadPdf($document->file_path, $document->file_size);
    }

    private static function hasOwnedPath(RpsDocument $document): bool
    {
        return preg_match('~\Arps/'.$document->curriculum_course_id.'/[a-f0-9-]{36}\.pdf\z~D', $document->file_path) === 1;
    }
}
