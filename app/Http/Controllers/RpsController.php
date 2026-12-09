<?php

namespace App\Http\Controllers;

use App\Enums\DocumentVisibility;
use App\Http\Requests\SaveRpsRequest;
use App\Models\Curriculum;
use App\Models\CurriculumCourse;
use App\Models\RpsDocument;
use App\Models\StudyProgram;
use App\Services\Document\DocumentService;
use App\Services\Document\RpsAccess;
use App\Services\Document\RpsService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RpsController extends Controller
{
    public function store(SaveRpsRequest $request, Curriculum $curriculum, CurriculumCourse $curriculumCourse, RpsService $service): RedirectResponse
    {
        $service->upload($request->user(), $curriculum, $curriculumCourse, null, $request->file('file'),
            DocumentVisibility::from($request->validated('visibility', DocumentVisibility::INTERNAL->value)));

        return $this->saved($curriculum, $curriculumCourse, 'RPS berhasil diunggah.');
    }

    public function replace(SaveRpsRequest $request, Curriculum $curriculum, CurriculumCourse $curriculumCourse, RpsDocument $rpsDocument, RpsService $service): RedirectResponse
    {
        $service->upload($request->user(), $curriculum, $curriculumCourse, $rpsDocument, $request->file('file'),
            DocumentVisibility::from($request->validated('visibility')));

        return $this->saved($curriculum, $curriculumCourse, 'RPS berhasil diganti.');
    }

    public function classify(SaveRpsRequest $request, Curriculum $curriculum, CurriculumCourse $curriculumCourse, RpsDocument $rpsDocument, RpsService $service): RedirectResponse
    {
        $service->classify($request->user(), $curriculum, $curriculumCourse, $rpsDocument, DocumentVisibility::from($request->validated('visibility')));

        return $this->saved($curriculum, $curriculumCourse, 'Akses RPS berhasil diperbarui.');
    }

    public function destroy(Request $request, Curriculum $curriculum, CurriculumCourse $curriculumCourse, RpsDocument $rpsDocument, RpsService $service): RedirectResponse
    {
        $service->remove($request->user(), $curriculum, $curriculumCourse, $rpsDocument);

        return $this->saved($curriculum, $curriculumCourse, 'RPS berhasil dihapus dari mata kuliah.');
    }

    public function publicDownload(StudyProgram $studyProgram, Curriculum $curriculum, CurriculumCourse $curriculumCourse, RpsDocument $rpsDocument, DocumentService $service): StreamedResponse
    {
        abort_unless($curriculum->study_program_id === $studyProgram->id, 404);
        $document = $this->findDocument(RpsAccess::publicDocuments(RpsDocument::query()), $curriculum, $curriculumCourse, $rpsDocument);
        abort_unless($document && RpsAccess::available($document), 404);

        return $service->streamFile($document->file_path, $document->file_name);
    }

    public function internalDownload(Request $request, Curriculum $curriculum, CurriculumCourse $curriculumCourse, RpsDocument $rpsDocument, DocumentService $service): StreamedResponse
    {
        $document = $this->findDocument(RpsAccess::internalDocuments(RpsDocument::query(), $request->user()), $curriculum, $curriculumCourse, $rpsDocument);
        abort_unless($document, 403);
        abort_unless(RpsAccess::available($document), 404);

        return $service->streamFile($document->file_path, $document->file_name);
    }

    private function findDocument(Builder $query, Curriculum $curriculum, CurriculumCourse $assignment, RpsDocument $document): ?RpsDocument
    {
        return $query->whereKey($document->id)->where('curriculum_course_id', $assignment->id)
            ->whereHas('assignment', fn (Builder $assignments) => $assignments->where('curriculum_id', $curriculum->id))->first();
    }

    private function saved(Curriculum $curriculum, CurriculumCourse $assignment, string $message): RedirectResponse
    {
        return redirect()->route('admin.curricula.courses.edit', [$curriculum, $assignment, 'semester' => $assignment->semester_id])
            ->with('success', $message);
    }
}
