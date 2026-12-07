<?php

namespace App\Enums;

enum MonevObligationType: string
{
    case MINOR = 'minor';
    case RECONSTRUCTION = 'reconstruction';

    public function yearsAfterAnchor(): int
    {
        return match ($this) {
            self::MINOR => 2,
            self::RECONSTRUCTION => 4,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::MINOR => 'Monev Minor',
            self::RECONSTRUCTION => 'Rekonstruksi Kurikulum',
        };
    }
}
