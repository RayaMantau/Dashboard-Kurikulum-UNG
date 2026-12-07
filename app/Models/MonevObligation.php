<?php

namespace App\Models;

use App\Enums\MonevObligationType;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MonevObligation extends Model
{
    use HasFactory;

    public const TIMEZONE = 'Asia/Makassar';

    protected $casts = ['type' => MonevObligationType::class, 'due_on' => 'immutable_date'];

    protected static function booted(): void
    {
        static::updating(function (self $obligation): void {
            if ($obligation->isDirty(['monev_cycle_id', 'type', 'due_on'])) {
                throw new DomainException('Identitas dan jatuh tempo kewajiban Monev bersifat tetap.');
            }
        });
    }

    protected function dueOn(): Attribute
    {
        return Attribute::make(set: fn (string $date): string => $date);
    }

    public function isDue(?CarbonInterface $at = null): bool
    {
        $today = $at === null ? CarbonImmutable::today(self::TIMEZONE) : $at->avoidMutation()->setTimezone(self::TIMEZONE);

        return $today->toDateString() >= $this->due_on->toDateString();
    }

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(MonevCycle::class, 'monev_cycle_id');
    }

    public function curriculumUpdates(): HasMany
    {
        return $this->hasMany(Curriculum::class);
    }
}
