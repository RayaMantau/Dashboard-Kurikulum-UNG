<?php

namespace App\Models;

use DomainException;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MonevCycle extends Model
{
    use HasFactory;

    protected $casts = ['anchor_on' => 'immutable_date', 'closed_at' => 'immutable_datetime'];

    protected static function booted(): void
    {
        static::updating(function (self $cycle): void {
            if ($cycle->isDirty(['study_program_id', 'anchor_curriculum_id', 'anchor_on'])
                || ($cycle->isDirty('closed_at') && $cycle->getRawOriginal('closed_at') !== null)) {
                throw new DomainException('Identitas, tanggal acuan, dan penutupan siklus Monev bersifat tetap.');
            }
        });
    }

    protected function anchorOn(): Attribute
    {
        return Attribute::make(set: fn (string $date): string => $date);
    }

    public function studyProgram(): BelongsTo
    {
        return $this->belongsTo(StudyProgram::class);
    }

    public function anchorCurriculum(): BelongsTo
    {
        return $this->belongsTo(Curriculum::class, 'anchor_curriculum_id');
    }

    public function obligations(): HasMany
    {
        return $this->hasMany(MonevObligation::class)->chaperone('cycle');
    }
}
