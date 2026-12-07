<?php

namespace App\Services\Curriculum;

use App\Enums\CurriculumStatus;
use App\Enums\MonevObligationType;
use App\Enums\UserRole;
use App\Models\Faculty;
use App\Models\MonevObligation;
use App\Models\Notification;
use App\Models\StudyProgram;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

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

            $delivered = DB::table('monev_reminder_deliveries')->whereIn('monev_obligation_id', $obligations->modelKeys())
                ->get()->groupBy('monev_obligation_id');
            $versions = $program->curricula()->pluck('monev_obligation_id', 'id');
            $previousClose = $program->monevCycles()->whereNotNull('closed_at')->max('closed_at');
            $previousNotices = Notification::query()->whereIn('user_id', $recipients->modelKeys())->whereIn('type', self::TYPES)
                ->where(fn (Builder $query) => $query->whereIn('data->study_program_id', [$program->id, (string) $program->id])
                    ->orWhereIn('data->curriculum_id', $versions->keys())->orWhereIn('data->curriculum_id', $versions->keys()->map(strval(...))))
                ->orderBy('id')->get()->groupBy('user_id');
            $sent = 0;
            $withheld = 0;

            foreach ($obligations as $obligation) {
                $minor = $obligation->type === MonevObligationType::MINOR;
                $type = $minor ? 'monev_minor_due' : 'reconstruction_due';
                foreach ($recipients as $recipient) {
                    if ($delivered->get($obligation->id)?->contains(fn ($delivery): bool => (int) $delivery->recipient_id === $recipient->id && $delivery->event_type === $type)) {
                        continue;
                    }

                    $historical = null;
                    $ambiguous = false;
                    foreach ($previousNotices->get($recipient->id, []) as $notice) {
                        if ($notice->type !== $type) {
                            continue;
                        }

                        $claim = $notice->data['monev_obligation_id'] ?? null;
                        if ($claim !== null) {
                            if ($claim === $obligation->id && ($notice->data['study_program_id'] ?? null) === $program->id) {
                                $historical = $notice;
                                break;
                            }

                            continue;
                        }

                        if ($previousClose !== null && $notice->getRawOriginal('created_at') < $previousClose) {
                            continue;
                        }
                        $versionId = filter_var($notice->data['curriculum_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                        $claimedProgram = $notice->data['study_program_id'] ?? null;
                        $scopedVersion = $versionId !== false && $versions->has($versionId);
                        if ($scopedVersion && ($claimedProgram === null || in_array($claimedProgram, [$program->id, (string) $program->id], true))
                            && ($versionId === $cycle->anchor_curriculum_id || (int) $versions->get($versionId) === $obligation->id)
                            && ($notice->data['reminder_type'] ?? null) === $type
                            && ($notice->data['due_date'] ?? null) === $obligation->due_on->toDateString()) {
                            $historical = $notice;
                            break;
                        }

                        $ambiguous = true;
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
