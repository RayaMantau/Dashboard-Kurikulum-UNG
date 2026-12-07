<?php

namespace App\Http\Controllers;

use App\Models\MonevCycle;
use App\Models\StudyProgram;
use App\Services\Curriculum\MonevCycleService;
use App\Services\Curriculum\MonevProgressService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class MonevCycleController extends Controller
{
    public function __invoke(StudyProgram $studyProgram, MonevCycleService $service): View
    {
        Gate::authorize('viewForProgram', [MonevCycle::class, $studyProgram]);
        $cycles = $studyProgram->monevCycles()->with(MonevProgressService::CYCLE_RELATIONS)
            ->orderByDesc('current_slot')->orderByDesc('id')->get();

        $cycles->each(fn (MonevCycle $cycle) => $cycle->setRelation('studyProgram', $studyProgram));
        $unresolved = $cycles->contains(fn (MonevCycle $cycle): bool => $cycle->closed_at === null) ? null : $service->unresolvedReason($studyProgram);
        $anchors = $unresolved && $cycles->isEmpty() && Gate::allows('resolveForProgram', [MonevCycle::class, $studyProgram])
            ? $service->resolutionCandidates($studyProgram)
            : collect();

        return view('internal.monev-cycles', compact('studyProgram', 'cycles', 'unresolved', 'anchors'));
    }

    public function resolve(Request $request, StudyProgram $studyProgram, MonevCycleService $service): RedirectResponse
    {
        Gate::authorize('resolveForProgram', [MonevCycle::class, $studyProgram]);
        $data = $request->validate([
            'anchor_curriculum_id' => ['required', 'integer', 'min:1'],
            'ratified_on' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'max:10000'],
            'confirmed' => ['required', 'accepted'],
        ], [
            'anchor_curriculum_id.required' => 'Pilih kurikulum pembuka.',
            'ratified_on.required' => 'Isi tanggal pengesahan pada SK.',
            'reason.required' => 'Isi alasan resolusi.',
            'confirmed.accepted' => 'Konfirmasi bahwa bukti menetapkan kurikulum pembuka.',
            'confirmed.required' => 'Konfirmasi bahwa bukti menetapkan kurikulum pembuka.',
        ]);
        $service->resolve($request->user(), $studyProgram, (int) $data['anchor_curriculum_id'], $data['ratified_on'], $data['reason'], true);

        return to_route('internal.monev-cycles.show', $studyProgram)->with('success', 'Siklus Monev berhasil ditetapkan.');
    }
}
