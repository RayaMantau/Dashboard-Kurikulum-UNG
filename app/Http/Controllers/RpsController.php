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
        $document = RpsAccess::forPublic($studyProgram, $curriculum, $curriculumCourse, $rpsDocument);

        return $service->streamFile($document->file_path, $document->file_name, expectedSize: $document->file_size);
    }

    public function internalDownload(Request $request, Curriculum $curriculum, CurriculumCourse $curriculumCourse, RpsDocument $rpsDocument, DocumentService $service): StreamedResponse
    {
        $document = RpsAccess::forInternal($request->user(), $curriculum, $curriculumCourse, $rpsDocument);

        return $service->streamFile($document->file_path, $document->file_name, expectedSize: $document->file_size);
    }

    private function saved(Curriculum $curriculum, CurriculumCourse $assignment, string $message): RedirectResponse
    {
        return redirect()->route('admin.curricula.courses.edit', [$curriculum, $assignment, 'semester' => $assignment->semester_id])
            ->with('success', $message);
    }
}
