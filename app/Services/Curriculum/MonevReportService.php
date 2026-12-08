<?php

namespace App\Services\Curriculum;

use App\Enums\CurriculumStatus;
use App\Enums\CurriculumUpdateType;
use App\Enums\MonevObligationType;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Curriculum;
use App\Models\MonevObligation;
use App\Models\MonevReportAttempt;
use App\Models\MonevReportFile;
use App\Models\MonevVerification;
use App\Models\Notification;
use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use League\Flysystem\FilesystemException;
use Throwable;

class MonevReportService
{
    /**
     * @param  array{expected_attempt: int|string, activity_on: string, outcome?: string, notes?: ?string, primary: UploadedFile, attachments?: list<UploadedFile>}  $data
     */
    public function submit(User $actor, StudyProgram $program, MonevObligation $obligation, array $data): MonevReportAttempt
    {
        $written = [];
        $owned = [];
        $disk = Storage::disk('documents');
        $operation = (string) Str::uuid();

        try {
            return DB::transaction(function () use ($actor, $program, $obligation, $data, $disk, $operation, &$written, &$owned): MonevReportAttempt {
                [$actor, $obligation] = $this->lockContext($actor, $program, $obligation);
                Gate::forUser($actor)->authorize('submit', $obligation);
                $current = $this->lockCurrentReport($obligation);
                abort_unless($obligation->acceptsSubmission() && (int) $data['expected_attempt'] === ($current?->attempt_number ?? 0), 409, 'Status laporan telah berubah. Muat ulang halaman untuk melanjutkan.');

                $outcome = $obligation->type === MonevObligationType::MINOR ? ($data['outcome'] ?? null) : 'reconstruction';
                if (($obligation->type === MonevObligationType::MINOR && ! in_array($outcome, ['no_changes', 'improvement'], true))
                    || $data['activity_on'] < $obligation->cycle->anchor_on->toDateString()
                    || $data['activity_on'] > now(MonevObligation::TIMEZONE)->toDateString()) {
                    throw ValidationException::withMessages(['activity_on' => 'Periksa hasil dan tanggal pelaksanaan kegiatan pada siklus ini.']);
                }
                if ($outcome === 'no_changes' && $this->conflictingMinorUpdate($obligation)) {
                    throw ValidationException::withMessages(['outcome' => 'Sudah ada pembaruan Monev Minor. Konfirmasikan hasil perbaikan akademik atau selesaikan konflik draf bersama LPMPP.']);
                }

                $attempt = $obligation->reportAttempts()->make();
                $attempt->forceFill([
                    'attempt_number' => ($current?->attempt_number ?? 0) + 1,
                    'submitted_by' => $actor->id,
                    'submitted_at' => now(),
                    'activity_on' => $data['activity_on'],
                    'outcome' => $outcome,
                    'notes' => $data['notes'] ?? null,
                ])->save();

                foreach ([$data['primary'], ...($data['attachments'] ?? [])] as $position => $upload) {
                    $folder = 'monev-reports/'.$obligation->id.'/'.$operation;
                    $filename = $position.'.pdf';
                    $path = $folder.'/'.$filename;
                    if (! isset($written[$path])) {
                        $owned[$path] = true;
                        if ($disk->putFileAs($folder, $upload, $filename, 'private') !== $path) {
                            throw ValidationException::withMessages(['primary' => 'Berkas laporan gagal disimpan. Coba lagi.']);
                        }
                        $written[$path] = true;
                    }
                    $attempt->files()->make()->forceFill([
                        'position' => $position,
                        'original_name' => $this->safeName($upload),
                        'path' => $path,
                        'mime_type' => 'application/pdf',
                        'size_bytes' => $upload->getSize(),
                    ])->save();
                }

                $action = $current ? 'resubmitted' : 'submitted';
                $this->audit($actor, $obligation, 'monev.report_'.$action, ['attempt_id' => $attempt->id, 'outcome' => $outcome]);
                $this->notify($obligation, 'monev_report_'.$action, $current ? 'Laporan Monev Diunggah Ulang' : 'Laporan Monev Baru', true);

                return $attempt;
            }, 3);
        } catch (Throwable $failure) {
            foreach (array_keys($owned) as $path) {
                try {
                    // Preserve evidence if the commit succeeded but its acknowledgement was lost.
                    if (! MonevReportFile::query()->where('path', $path)->exists()) {
                        $disk->delete($path);
                    }
                } catch (Throwable $cleanupFailure) {
                    report($cleanupFailure);
                }
            }

            if ($failure instanceof FilesystemException) {
                report($failure);
                throw ValidationException::withMessages(['primary' => 'Berkas laporan gagal disimpan. Coba lagi.']);
            }

            throw $failure;
        }
    }

    public function canRevoke(MonevObligation $obligation, ?MonevReportAttempt $attempt): bool
    {
        return $attempt !== null && $attempt->id === $obligation->currentReport?->id
            && $attempt->monev_obligation_id === $obligation->id
            && $obligation->cycle->closed_at === null && $obligation->cycle->current_slot === 1 && $obligation->completion === null
            && $attempt->outcome !== 'no_changes' && $attempt->verificationState() === 'verified'
            && ! AuditLog::query()->where('action', 'monev.publication_evidence')
                ->where('entity_type', MonevObligation::class)->where('entity_id', $obligation->id)
                ->where('new_values->verification_id', $attempt->verification->id)->exists();
    }

    public function revoke(User $actor, StudyProgram $program, MonevObligation $obligation, MonevReportAttempt $attempt, string $reason): void
    {
        DB::transaction(function () use ($actor, $program, $obligation, $attempt, $reason): void {
            [$actor, $obligation] = $this->lockContext($actor, $program, $obligation);
            Gate::forUser($actor)->authorize('verify', MonevObligation::class);
            abort_unless($attempt->monev_obligation_id === $obligation->id, 404);
            $current = $this->lockCurrentReport($obligation);
            abort_unless($current?->id === $attempt->id && $this->canRevoke($obligation, $current),
                409, 'Verifikasi ini tidak lagi dapat dibatalkan. Muat ulang halaman untuk memeriksa status laporan.');

            $reason = trim($reason);
            if ($reason === '' || mb_strlen($reason) > 10000) {
                throw ValidationException::withMessages(['reason' => 'Alasan pembatalan wajib diisi, maksimal 10.000 karakter.']);
            }
            $current->verification->revocation()->make()->forceFill([
                'revoked_by' => $actor->id,
                'reason' => $reason,
                'revoked_at' => now(),
            ])->save();
            $this->audit($actor, $obligation, 'monev.report_verification_revoked', [
                'attempt_id' => $current->id,
                'verification_id' => $current->verification->id,
                'reason' => $reason,
            ]);
            $this->notify($obligation, 'monev_report_verification_revoked', 'Verifikasi Laporan Monev Dibatalkan');
        }, 3);
    }

    public function verify(User $actor, StudyProgram $program, MonevObligation $obligation, MonevReportAttempt $attempt, string $decision, ?string $note): void
    {
        DB::transaction(function () use ($actor, $program, $obligation, $attempt, $decision, $note): void {
            [$actor, $obligation] = $this->lockContext($actor, $program, $obligation);
            Gate::forUser($actor)->authorize('verify', MonevObligation::class);
            $current = $this->lockCurrentReport($obligation);
            abort_if($obligation->cycle->closed_at !== null || $obligation->completion !== null
                || $current?->id !== $attempt->id || $current->verification !== null,
                409, 'Laporan ini bukan lagi pengajuan yang menunggu verifikasi.');

            $note = trim($note ?? '');
            if (! in_array($decision, ['verified', 'revision'], true) || mb_strlen($note) > 10000 || ($decision === 'revision' && $note === '')) {
                throw ValidationException::withMessages(['note' => 'Isi catatan revisi dengan alasan yang jelas, maksimal 10.000 karakter.']);
            }
            if ($decision === 'verified' && ! $this->validEvidence($obligation, $current)) {
                throw ValidationException::withMessages(['decision' => 'Bukti PDF atau hasil kegiatan pada pengajuan ini tidak lengkap. Minta revisi laporan.']);
            }
            if ($decision === 'verified' && $current->outcome === 'no_changes' && $this->conflictingMinorUpdate($obligation)) {
                throw ValidationException::withMessages(['decision' => 'Pembaruan akademik Minor masih tercatat. Minta revisi untuk mengklarifikasi hasil kegiatan bersama Prodi.']);
            }

            $verification = $current->verification()->make()->forceFill([
                'verified_by' => $actor->id,
                'decision' => $decision,
                'note' => $note === '' ? null : $note,
                'decided_at' => now(),
            ]);
            $verification->save();

            $this->audit($actor, $obligation, 'monev.report_'.$decision, ['attempt_id' => $current->id, 'verification_id' => $verification->id]);
            $this->notify($obligation, 'monev_report_'.$decision, $decision === 'verified' ? 'Laporan Monev Terverifikasi' : 'Revisi Laporan Monev Diminta');
            if ($decision === 'verified' && $current->outcome === 'no_changes') {
                $this->complete($actor, $obligation, $verification, null);
            }
        }, 3);
    }

    /** @return array{User, MonevObligation} */
    private function lockContext(User $actor, StudyProgram $program, MonevObligation $obligation): array
    {
        $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
        $program = StudyProgram::query()->lockForUpdate()->findOrFail($program->id);
        $cycle = $program->monevCycles()->lockForUpdate()->findOrFail($obligation->monev_cycle_id);
        $obligation = $cycle->obligations()->lockForUpdate()->findOrFail($obligation->id);
        $cycle->setRelation('studyProgram', $program);
        $obligation->setRelation('cycle', $cycle);

        return [$actor, $obligation];
    }

    private function lockCurrentReport(MonevObligation $obligation): ?MonevReportAttempt
    {
        $current = $obligation->reportAttempts()->orderByDesc('attempt_number')->lockForUpdate()->first();
        $current?->setRelation('verification', $current->verification()->lockForUpdate()->first());
        $obligation->setRelation('currentReport', $current);
        $obligation->setRelation('completion', $obligation->completion()->lockForUpdate()->first());

        return $current;
    }

    private function conflictingMinorUpdate(MonevObligation $obligation): bool
    {
        return $obligation->cycle->studyProgram->curricula()
            ->where(fn ($query) => $query->where('monev_obligation_id', $obligation->id)->orWhere(fn ($query) => $query
                ->whereNull('monev_obligation_id')->where('update_type', CurriculumUpdateType::MONEV_MINOR)
                ->whereIn('status', CurriculumStatus::unfinished())))
            ->exists();
    }

    public function validEvidence(MonevObligation $obligation, MonevReportAttempt $attempt): bool
    {
        $outcomes = $obligation->type === MonevObligationType::MINOR ? ['no_changes', 'improvement'] : ['reconstruction'];

        return in_array($attempt->outcome, $outcomes, true)
            && $attempt->files->contains('position', 0)
            && $attempt->files->every(fn (MonevReportFile $file): bool => $this->available($obligation, $file));
    }

    public function available(MonevObligation $obligation, MonevReportFile $file): bool
    {
        $disk = Storage::disk('documents');

        return preg_match('~\Amonev-reports/'.$obligation->id.'/[a-f0-9-]{36}/'.$file->position.'\.pdf\z~D', $file->path) === 1
            && $file->mime_type === 'application/pdf' && $file->size_bytes > 0
            && $disk->exists($file->path) && $disk->size($file->path) === $file->size_bytes;
    }

    private function safeName(UploadedFile $upload): string
    {
        $name = basename(str_replace('\\', '/', $upload->getClientOriginalName()));
        $name = trim(preg_replace('/[\p{C}]+/u', '', mb_scrub($name)) ?? '');

        return mb_substr($name, 0, 255) ?: 'laporan.pdf';
    }

    /** Caller holds the Study Program lock and has validated the exact evidence. */
    public function complete(User $actor, MonevObligation $obligation, MonevVerification $verification, ?Curriculum $curriculum): void
    {
        abort_unless($verification->decision === 'verified' && ! $verification->revocation()->exists(),
            409, 'Penyelesaian kewajiban memerlukan verifikasi yang masih berlaku.');

        $obligation->completion()->make()->forceFill([
            'monev_verification_id' => $verification->id,
            'curriculum_id' => $curriculum?->id,
            'completed_at' => $curriculum?->published_at ?? $verification->decided_at,
        ])->save();
        $this->audit($actor, $obligation, 'monev.obligation_completed', ['verification_id' => $verification->id, 'curriculum_id' => $curriculum?->id]);
        $this->notify($obligation, 'monev_obligation_completed', 'Kewajiban Monev Selesai');
    }

    /** @param array<string, int|string|null> $evidence */
    public function audit(User $actor, MonevObligation $obligation, string $action, array $evidence): void
    {
        AuditLog::create([
            'user_id' => $actor->id,
            'action' => $action,
            'entity_type' => MonevObligation::class,
            'entity_id' => $obligation->id,
            'new_values' => $evidence,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'created_at' => now(),
        ]);
    }

    private function notify(MonevObligation $obligation, string $type, string $title, bool $forVerification = false): void
    {
        $program = $obligation->cycle->studyProgram;
        $recipients = User::query()->where('is_active', true);
        if ($forVerification) {
            $recipients->where('role', UserRole::UNIVERSITY_ADMIN);
        } else {
            $recipients->where('study_program_id', $program->id)
                ->whereIn('role', [UserRole::STUDY_PROGRAM_ADMIN, UserRole::HEAD_OF_STUDY_PROGRAM]);
            if ($type === 'monev_report_verification_revoked') {
                $recipients->where(fn ($query) => $query->whereNull('faculty_id')->orWhere('faculty_id', $program->faculty_id));
            }
        }
        foreach ($recipients->pluck('id') as $id) {
            Notification::create([
                'user_id' => $id,
                'type' => $type,
                'title' => $title,
                'message' => $obligation->type->label().' · '.$program->name
                    .($type === 'monev_report_verification_revoked' ? '. Admin Prodi perlu mengunggah ulang laporan.' : ''),
                'data' => ['monev_obligation_id' => $obligation->id],
            ]);
        }
    }
}
