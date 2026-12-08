<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class MonevVerification extends Model
{
    use HasFactory;

    public $timestamps = false;

    public $incrementing = false;

    protected $casts = ['decided_at' => 'immutable_datetime'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Keputusan verifikasi bersifat tetap.'));
        static::deleting(fn () => throw new LogicException('Keputusan verifikasi tidak boleh dihapus.'));
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function revocation(): HasOne
    {
        return $this->hasOne(MonevVerificationRevocation::class, 'id');
    }
}
