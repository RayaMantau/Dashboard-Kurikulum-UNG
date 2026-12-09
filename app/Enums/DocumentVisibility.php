<?php

namespace App\Enums;

enum DocumentVisibility: string
{
    case INTERNAL = 'internal';
    case PUBLIC = 'public';
    case LEGACY_PUBLIC = 'legacy_public';

    public function label(): string
    {
        return match ($this) {
            self::INTERNAL => 'Internal',
            self::PUBLIC => 'Publik setelah diterbitkan',
            self::LEGACY_PUBLIC => 'Publik (kompatibilitas riwayat)',
        };
    }
}
