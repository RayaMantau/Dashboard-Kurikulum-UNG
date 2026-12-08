<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class MonevReportAttempt extends Model
{
    use HasFactory;

    public const OUTCOMES = [
        'no_changes' => 'Tidak Memerlukan Perubahan Akademik',
        'improvement' => 'Memerlukan Perbaikan Akademik',
        'reconstruction' => 'Rekonstruksi Kurikulum',
    ];

    public const STATES = [
        'missing' => 'Belum Ada Laporan',
        'pending' => 'Menunggu Verifikasi',
        'revision' => 'Perlu Revisi',
        'verified' => 'Terverifikasi',
        'revoked' => 'Verifikasi Dibatalkan',
    ];

    public $timestamps = false;

    protected $casts = ['activity_on' => 'immutable_date', 'submitted_at' => 'immutable_datetime'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Percobaan laporan bersifat tetap.'));
        static::deleting(fn () => throw new LogicException('Riwayat laporan tidak boleh dihapus.'));
    }

    public function obligation(): BelongsTo
    {
        return $this->belongsTo(MonevObligation::class, 'monev_obligation_id');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function files(): HasMany
    {
        return $this->hasMany(MonevReportFile::class)->orderBy('position');
    }

    public function verification(): HasOne
    {
        return $this->hasOne(MonevVerification::class, 'id');
    }

    public function verificationState(): string
    {
        return $this->verification?->revocation !== null ? 'revoked' : ($this->verification?->decision ?? 'pending');
    }
}
