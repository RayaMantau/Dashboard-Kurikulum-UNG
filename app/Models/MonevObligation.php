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
use Illuminate\Database\Eloquent\Relations\HasOne;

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

    public function reportAttempts(): HasMany
    {
        return $this->hasMany(MonevReportAttempt::class);
    }

    public function currentReport(): HasOne
    {
        return $this->hasOne(MonevReportAttempt::class)->ofMany('attempt_number', 'max');
    }

    public function completion(): HasOne
    {
        return $this->hasOne(MonevCompletion::class, 'id');
    }

    public function calendarLabel(): string
    {
        $today = CarbonImmutable::today(self::TIMEZONE)->toDateString();

        return match (true) {
            $today < $this->due_on->toDateString() => 'Belum Jatuh Tempo',
            $today === $this->due_on->toDateString() => 'Jatuh Tempo',
            $this->completion !== null => 'Jatuh Tempo Telah Lewat',
            default => 'Terlambat',
        };
    }

    public function reportState(): string
    {
        return $this->currentReport?->verificationState() ?? 'missing';
    }

    public function isOverdue(): bool
    {
        return CarbonImmutable::today(self::TIMEZONE)->toDateString() > $this->due_on->toDateString();
    }

    public function progressState(): string
    {
        if ($this->completion !== null) {
            return 'completed';
        }

        return match ($this->reportState()) {
            'missing' => $this->isDue() ? 'awaiting_report' : 'upcoming',
            'verified' => 'awaiting_publication',
            default => $this->reportState(),
        };
    }

    public function completionLabel(): string
    {
        return match (true) {
            $this->completion !== null => 'Selesai',
            $this->reportState() === 'verified' && $this->currentReport->outcome !== 'no_changes' => 'Menunggu Publikasi Kurikulum',
            default => 'Belum Selesai',
        };
    }

    public function acceptsSubmission(): bool
    {
        return $this->cycle->closed_at === null && $this->completion === null
            && in_array($this->reportState(), ['missing', 'revision', 'revoked'], true);
    }

    public function acceptsCurriculumUpdate(): bool
    {
        return $this->completion === null && ($this->currentReport?->outcome !== 'no_changes' || $this->reportState() === 'revision');
    }
}
