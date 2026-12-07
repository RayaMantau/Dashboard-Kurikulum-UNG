<?php

namespace App\Http\Controllers;

use App\Models\MonevCycle;
use App\Models\StudyProgram;
use App\Services\Curriculum\MonevCycleService;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class MonevCycleController extends Controller
{
    public function __invoke(StudyProgram $studyProgram, MonevCycleService $service): View
    {
        Gate::authorize('viewForProgram', [MonevCycle::class, $studyProgram]);
        $cycles = $studyProgram->monevCycles()->with(['anchorCurriculum', 'obligations.currentReport.verification', 'obligations.completion', 'obligations.curriculumUpdates'])
            ->orderByDesc('current_slot')->orderByDesc('id')->get();

        return view('internal.monev-cycles', [
            'studyProgram' => $studyProgram,
            'cycles' => $cycles,
            'unresolved' => $cycles->contains(fn (MonevCycle $cycle): bool => $cycle->closed_at === null) ? null : $service->unresolvedReason($studyProgram),
        ]);
    }
}
