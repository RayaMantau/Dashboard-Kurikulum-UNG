<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class MonevCompletion extends Model
{
    use HasFactory;

    public $timestamps = false;

    public $incrementing = false;

    protected $casts = ['completed_at' => 'immutable_datetime'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Bukti penyelesaian bersifat tetap.'));
        static::deleting(fn () => throw new LogicException('Bukti penyelesaian tidak boleh dihapus.'));
    }

    public function curriculum(): BelongsTo
    {
        return $this->belongsTo(Curriculum::class);
    }

    public function verification(): BelongsTo
    {
        return $this->belongsTo(MonevVerification::class, 'monev_verification_id');
    }
}
