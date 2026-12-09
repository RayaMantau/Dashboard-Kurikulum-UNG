<?php

namespace App\Models;

use App\Enums\DocumentVisibility;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RpsDocument extends Model
{
    use HasFactory;

    public const TYPE = 'rps';

    protected $attributes = ['visibility' => 'internal'];

    protected $fillable = ['visibility', 'file_path', 'file_name', 'file_type', 'file_size', 'uploaded_by'];

    protected $casts = ['visibility' => DocumentVisibility::class, 'file_size' => 'integer'];

    protected $hidden = ['file_path'];

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(CurriculumCourse::class, 'curriculum_course_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
