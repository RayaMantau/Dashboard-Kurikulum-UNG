<?php

namespace App\Services\Document;

use App\Enums\DocumentVisibility;
use App\Models\RpsDocument;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Throwable;

class RpsAccess
{
    public static function publicDocuments(Builder $query): Builder
    {
        return self::owned($query)->where('rps_documents.visibility', DocumentVisibility::PUBLIC)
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
        if ($document === null
            || preg_match('~\Arps/'.$document->curriculum_course_id.'/[a-f0-9-]{36}\.pdf\z~D', $document->file_path) !== 1) {
            return false;
        }

        try {
            $disk = Storage::disk('documents');

            return $disk->fileExists($document->file_path) && $disk->size($document->file_path) === $document->file_size;
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }
    }
}
