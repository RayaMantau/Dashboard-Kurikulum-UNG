<?php

namespace App\Services\Document;

use App\Enums\CurriculumStatus;
use App\Enums\DocumentVisibility;
use App\Enums\UserRole;
use App\Models\Document;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

class DocumentAccess
{
    public static function publicCurricula(Builder $query): Builder
    {
        return $query->where(fn (Builder $versions) => $versions->where('status', CurriculumStatus::PUBLISHED)
            ->orWhere(fn (Builder $archives) => $archives->where('status', CurriculumStatus::ARCHIVED)->whereNotNull('published_at')))
            ->whereHas('studyProgram', fn (Builder $programs) => $programs->where('is_active', true)
                ->whereHas('faculty', fn (Builder $faculties) => $faculties->where('is_active', true)));
    }

    public static function publicPdfs(Builder $query): Builder
    {
        return HistoricalDocumentService::unrestricted(self::ownedPaths($query))->where('documents.document_type', Document::CURRICULUM)
            ->whereIn('visibility', [DocumentVisibility::PUBLIC->value, DocumentVisibility::LEGACY_PUBLIC->value])
            ->whereNotExists(fn (QueryBuilder $other) => $other->selectRaw('1')->from('documents as other_documents')
                ->whereColumn('other_documents.file_path', 'documents.file_path')->whereColumn('other_documents.id', '<>', 'documents.id'))
            ->whereHas('curriculum', self::publicCurricula(...));
    }

    public static function lockedDecrees(Builder $query): Builder
    {
        return self::ownedPaths($query)->where('document_type', Document::RATIFICATION_DECREE)
            ->whereHas('curriculum', self::publicCurricula(...));
    }

    public static function internalDocuments(Builder $query, User $actor): Builder
    {
        return self::ownedPaths($query)->whereIn('document_type', [Document::CURRICULUM, Document::RATIFICATION_DECREE])
            ->whereHas('curriculum', fn (Builder $versions) => self::internalCurricula($versions, $actor));
    }

    public static function internalCurricula(Builder $versions, User $actor): Builder
    {
        if (! $actor->is_active) {
            return $versions->whereRaw('1 = 0');
        }

        return match ($actor->role) {
            UserRole::UNIVERSITY_ADMIN => $versions,
            UserRole::STUDY_PROGRAM_ADMIN => $versions->where('study_program_id', $actor->study_program_id),
            UserRole::HEAD_OF_STUDY_PROGRAM => $versions->where('study_program_id', $actor->study_program_id)
                ->whereIn('status', [CurriculumStatus::SUBMITTED, CurriculumStatus::PUBLISHED, CurriculumStatus::ARCHIVED]),
            UserRole::FACULTY_ADMIN => $versions->whereIn('status', [CurriculumStatus::PUBLISHED, CurriculumStatus::ARCHIVED])
                ->whereHas('studyProgram', fn (Builder $programs) => $programs->where('faculty_id', $actor->faculty_id)
                    ->where('is_active', true)->whereHas('faculty', fn (Builder $faculties) => $faculties->where('is_active', true))),
        };
    }

    public static function hasOwnedPath(Document $document): bool
    {
        return preg_match('~\Acurricula/'.$document->curriculum_id.'/documents/[a-f0-9-]{36}\.pdf\z~D', $document->file_path) === 1;
    }

    public static function hasUnsharedPath(Document $document): bool
    {
        return ! Document::query()->where('file_path', $document->file_path)->whereKeyNot($document->id)->exists();
    }

    private static function ownedPaths(Builder $query): Builder
    {
        // Match the existing private storage path contract before exposing metadata or counts.
        if ($query->getModel()->getConnection()->getDriverName() === 'sqlite') {
            return $query->whereRaw("documents.file_path GLOB ('curricula/' || documents.curriculum_id || '/documents/' || ?)",
                [str_repeat('[a-f0-9-]', 36).'.pdf']);
        }

        return $query->whereRaw("documents.file_path REGEXP CONCAT('^curricula/', documents.curriculum_id, '/documents/', ?)",
            ['[a-f0-9-]{36}[.]pdf$'])
            ->whereRaw('HEX(documents.file_path) = HEX(LOWER(documents.file_path))')
            ->whereRaw("CHAR_LENGTH(documents.file_path) = CHAR_LENGTH(CONCAT('curricula/', documents.curriculum_id, '/documents/')) + 40");
    }
}
