<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class MonevVerificationRevocation extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $casts = ['revoked_at' => 'immutable_datetime'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Pembatalan verifikasi bersifat tetap.'));
        static::deleting(fn () => throw new LogicException('Pembatalan verifikasi tidak boleh dihapus.'));
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by');
    }
}
