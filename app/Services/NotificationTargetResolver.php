<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Curriculum;
use App\Models\MonevObligation;
use App\Models\Notification;
use App\Models\User;
use App\Services\Curriculum\FacultyReminderService;
use App\Services\Curriculum\MonevReminderService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

class NotificationTargetResolver
{
    /**
     * @param  Collection<int, Notification>  $notifications
     * @return array<int, string>
     */
    public function resolve(User $user, Collection $notifications): array
    {
        $ids = $notifications->map(fn (Notification $notification) => data_get($notification->data, 'curriculum_id'))
            ->filter(fn ($id) => is_scalar($id) && filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false);
        $curricula = Curriculum::query()->with('studyProgram')->whereIn('id', $ids)->get()->keyBy('id');
        $reportIds = $notifications->map(fn (Notification $notification) => data_get($notification->data, 'monev_obligation_id'))
            ->filter(fn ($id): bool => is_int($id) && $id > 0);
        $obligations = MonevObligation::query()->with('cycle.studyProgram.faculty')->whereIn('id', $reportIds)->get()->keyBy('id');
        $targets = [];
        $hasScope = match ($user->role) {
            UserRole::UNIVERSITY_ADMIN => true,
            UserRole::FACULTY_ADMIN => $user->faculty_id !== null && $user->faculty !== null,
            default => $user->study_program_id !== null && $user->studyProgram !== null,
        };
        if (! $hasScope) {
            return [];
        }

        foreach ($notifications as $notification) {
            if (in_array($notification->type, ['monev_report_submitted', 'monev_report_resubmitted', 'monev_report_revision', 'monev_report_verified', 'monev_report_verification_revoked', 'monev_obligation_completed'], true)
                || (in_array($notification->type, MonevReminderService::TYPES, true) && isset($notification->data['monev_obligation_id']))) {
                $reportId = data_get($notification->data, 'monev_obligation_id');
                $obligation = is_int($reportId) ? $obligations->get($reportId) : null;
                if ($notification->user_id === $user->id && $obligation !== null
                    && (! in_array($notification->type, MonevReminderService::TYPES, true)
                        || ($notification->data['study_program_id'] ?? null) === $obligation->cycle->study_program_id)
                    && Gate::forUser($user)->allows('view', $obligation)) {
                    $targets[$notification->id] = route('internal.monev-reports.show', [$obligation->cycle->study_program_id, $obligation]);
                }

                continue;
            }
            $id = data_get($notification->data, 'curriculum_id');
            $curriculum = is_scalar($id) ? $curricula->get($id) : null;
            if (data_get($notification->data, 'source') === FacultyReminderService::SOURCE) {
                if ($notification->user_id !== $user->id || ! $user->is_active || $user->role !== UserRole::STUDY_PROGRAM_ADMIN
                    || ! array_key_exists($notification->type, FacultyReminderService::TYPES)
                    || data_get($notification->data, 'study_program_id') !== $user->study_program_id
                    || data_get($notification->data, 'faculty_id') !== $user->faculty_id
                    || $user->studyProgram?->faculty_id !== $user->faculty_id) {
                    continue;
                }
                if ($id === null && $notification->type === 'curriculum_missing' && Gate::forUser($user)->allows('viewAny', Curriculum::class)) {
                    $targets[$notification->id] = route('admin.curricula.index');
                } elseif ($curriculum && $curriculum->study_program_id === $user->study_program_id && Gate::forUser($user)->allows('view', $curriculum)) {
                    $targets[$notification->id] = route(Gate::forUser($user)->allows('update', $curriculum) ? 'admin.curricula.edit' : 'internal.curricula.history', $curriculum);
                }

                continue;
            }
            if ($notification->user_id !== $user->id || ! $curriculum || ! Gate::forUser($user)->allows('view', $curriculum)) {
                continue;
            }

            if (in_array($notification->type, MonevReminderService::TYPES, true)) {
                $targets[$notification->id] = $user->role === UserRole::FACULTY_ADMIN
                    ? route('faculty-admin.monitoring.index', ['search' => $curriculum->studyProgram->name])
                    : route('internal.curricula.history', $curriculum);

                continue;
            }

            $route = match (true) {
                Gate::forUser($user)->allows('review', $curriculum) => 'kaprodi.submissions.show',
                Gate::forUser($user)->allows('publish', $curriculum) => 'university-admin.publications.show',
                Gate::forUser($user)->allows('update', $curriculum) => 'admin.curricula.edit',
                default => 'internal.curricula.history',
            };
            $targets[$notification->id] = route($route, $curriculum);
        }

        return $targets;
    }
}
