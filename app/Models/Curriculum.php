<?php

namespace App\Models;

use App\Enums\CurriculumStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Curriculum extends Model
{
    use HasFactory;

    protected $fillable = [
        'study_program_id',
        'name',
        'year',
        'effective_year',
        'ratified_at',
        'external_document_url',
        'total_sks',
        'total_semesters',
        'description',
        'status',
        'submitted_at',
        'approved_at',
        'published_at',
        'archived_at',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'year' => 'integer',
        'effective_year' => 'integer',
        'ratified_at' => 'immutable_date',
        'total_sks' => 'decimal:2',
        'total_semesters' => 'integer',
        'status' => CurriculumStatus::class,
        'submitted_at' => 'datetime',
        'approved_at' => 'datetime',
        'published_at' => 'datetime',
        'archived_at' => 'datetime',
    ];

    public function studyProgram(): BelongsTo
    {
        return $this->belongsTo(StudyProgram::class);
    }

    public function safeExternalDocumentUrl(): ?string
    {
        $url = $this->external_document_url;

        return is_string($url) && strlen($url) <= 2048 && filter_var($url, FILTER_VALIDATE_URL)
            && in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)
            ? $url : null;
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function semesters(): HasMany
    {
        return $this->hasMany(Semester::class);
    }

    public function curriculumCourses(): HasMany
    {
        return $this->hasMany(CurriculumCourse::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    public function latestRevision(): HasOne
    {
        return $this->hasOne(CurriculumReview::class)->ofMany(['id' => 'max'], fn ($query) => $query->where('status', CurriculumStatus::REVISION->value));
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(CurriculumReview::class);
    }
}
