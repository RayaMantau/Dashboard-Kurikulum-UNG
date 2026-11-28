<?php

namespace App\Http\Controllers\FacultyAdmin;

use App\Http\Controllers\Controller;
use App\Http\Requests\FacultyMonitoringRequest;
use App\Models\StudyProgram;
use App\Services\Curriculum\FacultyCompletenessService;
use Illuminate\View\View;

class CurriculumMonitoringController extends Controller
{
    public function index(FacultyMonitoringRequest $request, FacultyCompletenessService $monitoring): View
    {
        return view('faculty-admin.monitoring.index', $monitoring->listing($request->user(), $request->validated()));
    }

    public function show(FacultyMonitoringRequest $request, StudyProgram $studyProgram, FacultyCompletenessService $monitoring): View
    {
        return view('faculty-admin.monitoring.show', $monitoring->detail($request->user(), $studyProgram));
    }
}
