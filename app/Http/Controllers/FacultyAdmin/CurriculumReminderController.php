<?php

namespace App\Http\Controllers\FacultyAdmin;

use App\Http\Controllers\Controller;
use App\Http\Requests\FacultyReminderRequest;
use App\Models\StudyProgram;
use App\Services\Curriculum\FacultyReminderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class CurriculumReminderController extends Controller
{
    public function create(FacultyReminderRequest $request, StudyProgram $studyProgram, FacultyReminderService $reminders): View
    {
        $data = $request->validated();

        return view('faculty-admin.monitoring.reminder', $reminders->preview($request->user(), $studyProgram, $data['curriculum_id'] ?? null, $data['reminder_type']));
    }

    public function store(FacultyReminderRequest $request, StudyProgram $studyProgram, FacultyReminderService $reminders): RedirectResponse
    {
        $reminders->send($request->user(), $studyProgram, $request->validated());

        return to_route('faculty-admin.monitoring.show', $studyProgram)->with('status', 'Notifikasi berhasil dikirim kepada Admin Prodi '.$studyProgram->name.'.');
    }
}
