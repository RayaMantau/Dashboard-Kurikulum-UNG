<?php

namespace App\Models;

use App\Enums\CurriculumStatus;
use App\Enums\CurriculumUpdateType;
use DomainException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Validator;

class Curriculum extends Model
{
    use HasFactory;

    public const EFFECTIVE_YEAR_MIN = 1;

    public const EFFECTIVE_YEAR_MAX = 65535;

    public const EFFECTIVE_YEAR_RULES = ['required', 'integer', 'between:'.self::EFFECTIVE_YEAR_MIN.','.self::EFFECTIVE_YEAR_MAX, 'regex:/\A[0-9]+\z/'];

    public const EFFECTIVE_YEAR_MESSAGES = [
        'effective_year.required' => 'Tahun Berlaku wajib diisi.',
        'effective_year.integer' => 'Tahun Berlaku harus berupa bilangan bulat.',
        'effective_year.between' => 'Tahun Berlaku harus antara :min dan :max.',
        'effective_year.regex' => 'Tahun Berlaku harus ditulis dalam angka.',
    ];

    protected $hidden = ['legacy_unfinished', 'unfinished_slot'];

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
        'version_number' => 'integer',
        'source_curriculum_id' => 'integer',
        'update_type' => CurriculumUpdateType::class,
        'monev_obligation_id' => 'integer',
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

    protected static function booted(): void
    {
        static::creating(function (self $curriculum): void {
            if (filter_var($curriculum->getAttributes()['version_number'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
                throw new DomainException('Nomor versi kurikulum harus berupa bilangan bulat positif.');
            }
            if ($curriculum->source_curriculum_id !== null && ! $curriculum->sourceCurriculum()
                ->where('study_program_id', $curriculum->study_program_id)
                ->where('version_number', '<', $curriculum->version_number)
                ->whereKeyNot($curriculum->getKey() ?? 0)->exists()) {
                throw new DomainException('Sumber harus merupakan versi terdahulu dari Program Studi yang sama.');
            }
        });

        static::updating(function (self $curriculum): void {
            if ($curriculum->isDirty(['study_program_id', 'version_number', 'source_curriculum_id', 'update_type', 'update_reason', 'monev_obligation_id'])) {
                throw new DomainException('Identitas dan sumber versi kurikulum tidak dapat diubah.');
            }
        });
    }

    public function hasValidEffectiveYear(): bool
    {
        return Validator::make(
            ['effective_year' => $this->getAttributes()['effective_year'] ?? null],
            ['effective_year' => self::EFFECTIVE_YEAR_RULES],
        )->passes();
    }

    public function sourceCurriculum(): BelongsTo
    {
        return $this->belongsTo(self::class, 'source_curriculum_id');
    }

    public function requiresMonevVerification(): bool
    {
        return $this->monev_obligation_id !== null || ! in_array($this->getRawOriginal('update_type'), [null, CurriculumUpdateType::REGULAR->value], true);
    }

    public function openingMonevCycle(): HasOne
    {
        return $this->hasOne(MonevCycle::class, 'anchor_curriculum_id');
    }

    public function monevObligation(): BelongsTo
    {
        return $this->belongsTo(MonevObligation::class);
    }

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
