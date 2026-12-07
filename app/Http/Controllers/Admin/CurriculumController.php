<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CurriculumStatus;
use App\Enums\CurriculumUpdateType;
use App\Http\Controllers\Controller;
use App\Http\Requests\CurriculumIndexRequest;
use App\Http\Requests\SaveCurriculumRequest;
use App\Http\Requests\StoreCurriculumUpdateRequest;
use App\Models\Curriculum;
use App\Models\Document;
use App\Services\Curriculum\CurriculumService;
use App\Services\Curriculum\CurriculumUpdateService;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CurriculumController extends Controller
{
    public function confirmUpdate(Request $request, Curriculum $curriculum, CurriculumUpdateService $service): View
    {
        return view('admin.curricula.update-confirm', [
            'source' => $service->preview($request->user(), $curriculum),
            'types' => CurriculumUpdateType::cases(),
        ]);
    }

    public function startUpdate(StoreCurriculumUpdateRequest $request, Curriculum $curriculum, CurriculumUpdateService $service): RedirectResponse
    {
        $draft = $service->create(
            $request->user(),
            $curriculum,
            CurriculumUpdateType::from($request->validated('update_type')),
            $request->validated('update_reason'),
        );

        return redirect()->route('admin.curricula.edit', $draft)->with('success', 'Draft pembaruan kurikulum berhasil dibuat.');
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->studyProgram !== null, 403);

        return view('admin.curricula.create', ['hasSk' => false, 'curriculum' => new Curriculum, 'studyProgram' => $request->user()->studyProgram]);
    }

    public function edit(Request $request, Curriculum $curriculum): View
    {
        abort_unless($request->user()->studyProgram !== null, 403);

        return view('admin.curricula.edit', ['hasSk' => $curriculum->documents()->where('document_type', Document::RATIFICATION_DECREE)->exists(), 'curriculum' => $curriculum, 'studyProgram' => $request->user()->studyProgram]);
    }

    public function show(Curriculum $curriculum): View
    {
        $curriculum->load([
            'studyProgram.faculty',
            'semesters' => fn (HasMany $query) => $query->orderBy('semester_number'),
            'semesters.curriculumCourses' => fn (HasMany $query) => $query->where('curriculum_id', $curriculum->id)->orderBy('course_code')->orderBy('id'),
            'documents' => fn (HasMany $query) => $query->orderByDesc('id'),
        ]);

        return view('admin.curricula.show', compact('curriculum'));
    }

    public function store(SaveCurriculumRequest $request, CurriculumService $service): RedirectResponse
    {
        $curriculum = $service->saveMetadata($request->user(), $request->validated());

        return redirect()->route('admin.curricula.edit', $curriculum)->with('success', 'Kurikulum berhasil ditambahkan.');
    }

    public function update(SaveCurriculumRequest $request, Curriculum $curriculum, CurriculumService $service): RedirectResponse
    {
        $service->saveMetadata($request->user(), $request->validated(), $curriculum);

        return redirect()->route('admin.curricula.edit', $curriculum)->with('success', 'Kurikulum berhasil diperbarui.');
    }

    public function index(CurriculumIndexRequest $request, CurriculumService $service): View
    {
        $filters = $request->validated();

        return view('admin.curricula.index', [
            ...$service->overview($request->user(), $filters),
            'studyProgram' => $request->user()->studyProgram,
            'filters' => $filters,
            'statuses' => CurriculumStatus::cases(),
        ]);
    }
}
