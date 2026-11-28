<?php

namespace App\Http\Controllers\FacultyAdmin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\FacultyMonitoringRequest;
use App\Models\StudyProgram;
use App\Models\User;
use App\Services\Curriculum\FacultyCompletenessService;
use App\Services\Curriculum\FacultyReminderService;
use Illuminate\View\View;

class CurriculumMonitoringController extends Controller
{
    public function index(FacultyMonitoringRequest $request, FacultyCompletenessService $monitoring): View
    {
        $data = $monitoring->listing($request->user(), $request->validated());
        $ids = $data['programs']->pluck('id')->all();
        $data['recipientCounts'] = User::query()->where('role', UserRole::STUDY_PROGRAM_ADMIN)->where('is_active', true)
            ->where('faculty_id', $data['faculty']->id)->whereIn('study_program_id', $ids)
            ->selectRaw('study_program_id, COUNT(*) AS aggregate')->groupBy('study_program_id')->pluck('aggregate', 'study_program_id');
        $reminders = app(FacultyReminderService::class);
        $data['latestReminders'] = $reminders->dispatches()->where('new_values->faculty_id', $data['faculty']->id)
            ->whereIn('id', $reminders->dispatches()->whereIn('entity_id', $ids)->selectRaw('MAX(id)')->groupBy('entity_id'))
            ->get()->keyBy('entity_id');

        return view('faculty-admin.monitoring.index', $data);
    }

    public function show(FacultyMonitoringRequest $request, StudyProgram $studyProgram, FacultyCompletenessService $monitoring): View
    {
        $data = $monitoring->detail($request->user(), $studyProgram);
        $reminders = app(FacultyReminderService::class);
        $data['recipientCount'] = $reminders->recipients($studyProgram)->count();
        $data['latestReminders'] = $reminders->latest([$studyProgram->id])->keyBy(fn ($log) => ($log->new_values['curriculum_id'] ?? 'none').':'.$log->new_values['reminder_type']);
        $data['reminderHistory'] = $reminders->dispatches()->where('entity_id', $studyProgram->id)
            ->where('new_values->faculty_id', $data['faculty']->id)->latest('id')->paginate(10, ['*'], 'reminders_page')->withQueryString();

        return view('faculty-admin.monitoring.show', $data);
    }
}
