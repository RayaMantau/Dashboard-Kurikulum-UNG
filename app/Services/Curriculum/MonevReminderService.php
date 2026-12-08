<?php

namespace App\Services\Curriculum;

use App\Enums\CurriculumStatus;
use App\Enums\MonevObligationType;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Faculty;
use App\Models\MonevCycle;
use App\Models\MonevObligation;
use App\Models\Notification;
use App\Models\StudyProgram;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class MonevReminderService
{
    public const TYPES = ['monev_minor_due', 'reconstruction_due'];

    /** @param (Closure(int): void)|null $reportAmbiguous */
    public function send(?Closure $reportAmbiguous = null): int
    {
        $today = CarbonImmutable::today(MonevObligation::TIMEZONE)->toDateString();
        $sent = 0;
        StudyProgram::query()->where('is_active', true)
            ->whereHas('faculty', fn (Builder $query) => $query->where('is_active', true))
            ->whereHas('currentMonevCycle.obligations', fn (Builder $query) => $this->dueWithoutReport($query, $today))
            ->select('id', 'faculty_id')->chunkById(100, function ($programs) use (&$sent, $today, $reportAmbiguous): void {
                foreach ($programs as $program) {
                    [$delivered, $ambiguous] = $this->sendForProgram($program, $today);
                    $sent += $delivered;
                    if ($ambiguous > 0 && $reportAmbiguous !== null) {
                        $reportAmbiguous($ambiguous);
                    }
                }
            });

        return $sent;
    }

    private function dueWithoutReport(Builder $query, string $today): Builder
    {
        return $query->where('due_on', '<=', $today)->whereDoesntHave('reportAttempts')->whereDoesntHave('completion');
    }

    /** @return Builder<User> */
    private function recipients(StudyProgram $program): Builder
    {
        return User::query()->where('is_active', true)->where(function (Builder $query) use ($program): void {
            $query->where(fn (Builder $query) => $query->whereIn('role', [UserRole::STUDY_PROGRAM_ADMIN, UserRole::HEAD_OF_STUDY_PROGRAM])
                ->where('study_program_id', $program->id)
                ->where(fn (Builder $scope) => $scope->whereNull('faculty_id')->orWhere('faculty_id', $program->faculty_id)))
                ->orWhere(fn (Builder $query) => $query->where('role', UserRole::FACULTY_ADMIN)->where('faculty_id', $program->faculty_id));
        });
    }

    /** @return EloquentCollection<int, Notification> */
    public function reconciliationCandidates(MonevObligation $obligation): EloquentCollection
    {
        $cycle = $obligation->cycle;
        $program = $cycle->studyProgram;
        if (! $this->canReconcile($program, $obligation)) {
            return new EloquentCollection;
        }

        $context = $this->legacyContext($program, $this->recipients($program)->pluck('id'), collect([$obligation->id]));
        $type = $this->eventType($obligation);

        $candidates = $context['notices']->flatten(1)->filter(function (Notification $notice) use ($context, $cycle, $obligation, $type): bool {
            return $this->legacyState($notice, $cycle, $obligation, $context) === 'ambiguous'
                && $this->hasConsistentScope($notice, $cycle->study_program_id, $context['versions'])
                && ! $context['deliveries']->get($obligation->id)?->contains(
                    fn ($delivery): bool => (int) $delivery->recipient_id === $notice->user_id && $delivery->event_type === $type
                )
                && ! $context['notices']->get($notice->user_id)->contains(
                    fn (Notification $other): bool => $this->legacyState($other, $cycle, $obligation, $context) === 'matched'
                );
        })->values();

        return new EloquentCollection($candidates->all());
    }

    public function reconcile(User $actor, StudyProgram $candidate, MonevObligation $obligation, Notification $source, string $decision, string $reason): void
    {
        DB::transaction(function () use ($actor, $candidate, $obligation, $source, $decision, $reason): void {
            $users = User::query()->whereKey([$actor->id, $source->user_id])->orderBy('id')->sharedLock()->get()->keyBy('id');
            Gate::forUser($users->get($actor->id) ?? abort(403))->authorize('verify', MonevObligation::class);
            $faculty = Faculty::query()->sharedLock()->findOrFail($candidate->faculty_id);
            $program = StudyProgram::query()->lockForUpdate()->findOrFail($candidate->id);
            $cycle = $program->monevCycles()->lockForUpdate()->findOrFail($obligation->monev_cycle_id);
            $obligation = $cycle->obligations()->lockForUpdate()->findOrFail($obligation->id);
            $program->setRelation('faculty', $faculty);
            $cycle->setRelation('studyProgram', $program);
            $obligation->setRelation('cycle', $cycle);

            abort_unless($program->faculty_id === $faculty->id && $this->canReconcile($program, $obligation),
                409, 'Kewajiban ini tidak lagi memenuhi syarat rekonsiliasi.');
            $notice = Notification::query()->lockForUpdate()->findOrFail($source->id);
            abort_unless($notice->user_id === $source->user_id && $this->reconciliationCandidates($obligation)->contains('id', $notice->id),
                409, 'Notifikasi ini tidak lagi dapat direkonsiliasi untuk kewajiban dan penerima tersebut.');
            $reason = trim($reason);
            if (! in_array($decision, ['matched', 'unrelated'], true) || $reason === '' || mb_strlen($reason) > 10000) {
                throw ValidationException::withMessages(['reason' => 'Pilih keputusan dan isi alasan rekonsiliasi, maksimal 10.000 karakter.']);
            }

            DB::table('monev_reminder_reconciliations')->insert([
                'monev_obligation_id' => $obligation->id,
                'notification_id' => $notice->id,
                'resolved_by' => $actor->id,
                'decision' => $decision,
                'reason' => $reason,
                'resolved_at' => now(),
            ]);
            AuditLog::create([
                'user_id' => $actor->id,
                'action' => 'monev.reminder_reconciled',
                'entity_type' => MonevObligation::class,
                'entity_id' => $obligation->id,
                'new_values' => ['notification_id' => $notice->id, 'recipient_id' => $notice->user_id, 'decision' => $decision, 'reason' => $reason],
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
                'created_at' => now(),
            ]);
        }, 5);
    }

    private function canReconcile(StudyProgram $program, MonevObligation $obligation): bool
    {
        return $program->is_active && $program->faculty->is_active && $obligation->cycle->closed_at === null
            && $obligation->cycle->current_slot === 1 && $obligation->completion === null
            && ! $obligation->reportAttempts()->exists()
            && $program->curricula()->where('status', CurriculumStatus::PUBLISHED)->exists();
    }

    private function eventType(MonevObligation $obligation): string
    {
        return $obligation->type === MonevObligationType::MINOR ? 'monev_minor_due' : 'reconstruction_due';
    }

    private function legacyContext(StudyProgram $program, Collection $recipientIds, Collection $obligationIds): array
    {
        $versions = $program->curricula()->pluck('monev_obligation_id', 'id');
        $notices = Notification::query()->whereIn('user_id', $recipientIds)->whereIn('type', self::TYPES)
            ->where(fn (Builder $query) => $query->whereIn('data->study_program_id', [$program->id, (string) $program->id])
                ->orWhereIn('data->curriculum_id', $versions->keys())->orWhereIn('data->curriculum_id', $versions->keys()->map(strval(...))))
            ->orderBy('id')->get();

        return [
            'versions' => $versions,
            'previousClose' => $program->monevCycles()->whereNotNull('closed_at')->max('closed_at'),
            'notices' => $notices->groupBy('user_id'),
            'deliveries' => DB::table('monev_reminder_deliveries')->whereIn('monev_obligation_id', $obligationIds)->get()->groupBy('monev_obligation_id'),
            'usedNotices' => DB::table('monev_reminder_deliveries')->whereIn('notification_id', $notices->modelKeys())->pluck('notification_id')->flip(),
            'decisions' => DB::table('monev_reminder_reconciliations')->whereIn('monev_obligation_id', $obligationIds)
                ->get()->groupBy('monev_obligation_id')->map(fn (Collection $rows): Collection => $rows->pluck('decision', 'notification_id')),
        ];
    }

    private function hasConsistentScope(Notification $notice, int $programId, Collection $versions): bool
    {
        $claim = $notice->data['study_program_id'] ?? null;
        $version = $notice->data['curriculum_id'] ?? null;
        $versionId = filter_var($version, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return ($claim !== null || $version !== null)
            && ($claim === null || in_array($claim, [$programId, (string) $programId], true))
            && ($version === null || ($versionId !== false && $versions->has($versionId)));
    }

    private function legacyState(Notification $notice, MonevCycle $cycle, MonevObligation $obligation, array $context): string
    {
        $type = $this->eventType($obligation);
        if ($notice->type !== $type || $context['usedNotices']->has($notice->id)) {
            return 'unrelated';
        }
        $claim = $notice->data['monev_obligation_id'] ?? null;
        if ($claim !== null) {
            return $claim === $obligation->id && ($notice->data['study_program_id'] ?? null) === $cycle->study_program_id
                ? 'matched' : 'unrelated';
        }
        if ($context['previousClose'] !== null && $notice->getRawOriginal('created_at') < $context['previousClose']) {
            return 'unrelated';
        }
        $versionId = filter_var($notice->data['curriculum_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($versionId !== false && $context['versions']->has($versionId)
            && $this->hasConsistentScope($notice, $cycle->study_program_id, $context['versions'])
            && ($versionId === $cycle->anchor_curriculum_id || (int) $context['versions']->get($versionId) === $obligation->id)
            && ($notice->data['reminder_type'] ?? null) === $type
            && ($notice->data['due_date'] ?? null) === $obligation->due_on->toDateString()) {
            return 'matched';
        }

        return $context['decisions']->get($obligation->id)?->get($notice->id) ?? 'ambiguous';
    }

    /** @return array{int, int} */
    private function sendForProgram(StudyProgram $candidate, string $today): array
    {
        $candidateRecipients = $this->recipients($candidate)->orderBy('id')->pluck('id');
        if ($candidateRecipients->isEmpty()) {
            return [0, 0];
        }

        return DB::transaction(function () use ($candidate, $candidateRecipients, $today): array {
            // Report and publication writers take their actor lock before the program mutex.
            User::query()->whereKey($candidateRecipients->all())->orderBy('id')->sharedLock()->get(['id']);
            $faculty = Faculty::query()->sharedLock()->find($candidate->faculty_id);
            $program = StudyProgram::query()->lockForUpdate()->find($candidate->id);
            if (! $program?->is_active || ! $faculty?->is_active || $program->faculty_id !== $faculty->id
                || ! $program->curricula()->where('status', CurriculumStatus::PUBLISHED)->exists()) {
                return [0, 0];
            }
            $cycle = $program->currentMonevCycle()->first();
            if ($cycle === null) {
                return [0, 0];
            }

            $obligations = $this->dueWithoutReport($cycle->obligations()->getQuery(), $today)->orderBy('id')->get();
            if ($obligations->isEmpty()) {
                return [0, 0];
            }

            $recipients = $this->recipients($program)->whereKey($candidateRecipients->all())->orderBy('id')->get(['id']);

            $context = $this->legacyContext($program, $recipients->pluck('id'), $obligations->pluck('id'));
            $sent = 0;
            $withheld = 0;

            foreach ($obligations as $obligation) {
                $minor = $obligation->type === MonevObligationType::MINOR;
                $type = $this->eventType($obligation);
                foreach ($recipients as $recipient) {
                    if ($context['deliveries']->get($obligation->id)?->contains(fn ($delivery): bool => (int) $delivery->recipient_id === $recipient->id && $delivery->event_type === $type)) {
                        continue;
                    }

                    $historical = null;
                    $ambiguous = false;
                    foreach ($context['notices']->get($recipient->id, []) as $notice) {
                        $state = $this->legacyState($notice, $cycle, $obligation, $context);
                        if ($state === 'matched') {
                            $historical = $notice;
                            break;
                        }
                        $ambiguous = $ambiguous || $state === 'ambiguous';
                    }
                    if ($historical === null && $ambiguous) {
                        $withheld++;

                        continue;
                    }

                    $notification = $historical ?? Notification::create([
                        'user_id' => $recipient->id,
                        'type' => $type,
                        'title' => $minor ? 'Monev Minor Kurikulum' : 'Rekonstruksi Kurikulum',
                        'message' => "Laporan {$obligation->type->label()} Program Studi {$program->name} telah jatuh tempo.",
                        'data' => ['monev_obligation_id' => $obligation->id, 'study_program_id' => $program->id,
                            'reminder_type' => $type, 'due_date' => $obligation->due_on->toDateString()],
                    ]);
                    DB::table('monev_reminder_deliveries')->insert([
                        'monev_obligation_id' => $obligation->id,
                        'event_type' => $type,
                        'recipient_id' => $recipient->id,
                        'notification_id' => $notification->id,
                        'created_at' => now(),
                    ]);

                    $sent += (int) ($historical === null);
                }
            }

            return [$sent, $withheld];
        }, 5);
    }
}
