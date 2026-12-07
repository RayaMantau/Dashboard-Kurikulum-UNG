<?php

namespace App\Enums;

enum CurriculumStatus: string
{
    case DRAFT = 'draft';
    case SUBMITTED = 'submitted';
    case REVISION = 'revision';
    case APPROVED = 'approved';
    case PUBLISHED = 'published';
    case ARCHIVED = 'archived';

    /** @return list<self> */
    public static function unfinished(): array
    {
        return [self::DRAFT, self::SUBMITTED, self::REVISION, self::APPROVED];
    }

    public function label(): string
    {
        return match ($this) {
            self::DRAFT => 'Draft',
            self::SUBMITTED => 'Menunggu Review Kaprodi',
            self::REVISION => 'Perlu Revisi',
            self::APPROVED => 'Menunggu Publikasi',
            self::PUBLISHED => 'Dipublikasikan',
            self::ARCHIVED => 'Diarsipkan',
        };
    }
}
