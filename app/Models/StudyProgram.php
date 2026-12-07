<?php

namespace App\Models;

use App\Enums\CurriculumStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class StudyProgram extends Model
{
    use HasFactory;

    protected $fillable = [
        'faculty_id',
        'name',
        'code',
        'degree',
        'slug',
        'description',
        'accreditation',
        'website',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function faculty(): BelongsTo
    {
        return $this->belongsTo(Faculty::class);
    }

    public function curricula(): HasMany
    {
        return $this->hasMany(Curriculum::class);
    }

    public function monevCycles(): HasMany
    {
        return $this->hasMany(MonevCycle::class);
    }

    public function currentMonevCycle(): HasOne
    {
        return $this->hasOne(MonevCycle::class)->where('current_slot', 1);
    }

    public function publicationHistory(): HasMany
    {
        return $this->curricula()->where(fn (Builder $query): Builder => $query
            ->whereIn('status', [CurriculumStatus::PUBLISHED, CurriculumStatus::ARCHIVED])
            ->orWhereNotIn('status', CurriculumStatus::unfinished())
            ->orWhereNotNull('published_at')->orWhereNotNull('archived_at'));
    }

    public function courses(): HasMany
    {
        return $this->hasMany(Course::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
