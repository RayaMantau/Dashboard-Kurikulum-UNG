<?php

namespace App\Enums;

enum CurriculumUpdateType: string
{
    case REGULAR = 'regular';
    case MONEV_MINOR = 'monev_minor';
    case RECONSTRUCTION = 'reconstruction';

    public function label(): string
    {
        return match ($this) {
            self::REGULAR => 'Pembaruan Kurikulum Reguler',
            self::MONEV_MINOR => 'Perbaikan Monev Minor',
            self::RECONSTRUCTION => 'Rekonstruksi Kurikulum',
        };
    }

    public function requiresEffectiveYear(): bool
    {
        return $this !== self::REGULAR;
    }
}
