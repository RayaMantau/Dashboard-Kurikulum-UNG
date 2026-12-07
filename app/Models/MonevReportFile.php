<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class MonevReportFile extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $hidden = ['path'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Bukti laporan bersifat tetap.'));
        static::deleting(fn () => throw new LogicException('Bukti laporan tidak boleh dihapus.'));
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(MonevReportAttempt::class, 'monev_report_attempt_id');
    }
}
