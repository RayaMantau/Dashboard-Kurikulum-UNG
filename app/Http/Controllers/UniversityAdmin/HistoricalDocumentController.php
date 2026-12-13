<?php

namespace App\Http\Controllers\UniversityAdmin;

use App\Enums\DocumentVisibility;
use App\Http\Controllers\Controller;
use App\Http\Requests\ConfirmHistoricalActionRequest;
use App\Models\Curriculum;
use App\Models\CurriculumCourse;
use App\Models\Document;
use App\Models\RpsDocument;
use App\Services\Document\HistoricalDocumentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\Rule;

class HistoricalDocumentController extends Controller
{
    public function __construct(private HistoricalDocumentService $history) {}

    public function withdraw(ConfirmHistoricalActionRequest $request, Curriculum $curriculum, Document $document): RedirectResponse
    {
        $this->history->withdraw($request->user(), $curriculum, $document, $request->validated('reason'));

        return $this->backToHistory($curriculum, 'Akses publik dokumen telah ditarik.');
    }

    public function withdrawRps(ConfirmHistoricalActionRequest $request, Curriculum $curriculum, CurriculumCourse $curriculumCourse, RpsDocument $rpsDocument): RedirectResponse
    {
        $this->history->withdraw($request->user(), $curriculum, $rpsDocument, $request->validated('reason'), $curriculumCourse);

        return $this->backToHistory($curriculum, 'Akses publik RPS telah ditarik.');
    }

    public function classify(ConfirmHistoricalActionRequest $request, Curriculum $curriculum, Document $document): RedirectResponse
    {
        $input = $request->validate([
            'visibility' => ['required', Rule::in([DocumentVisibility::INTERNAL->value, DocumentVisibility::PUBLIC->value])],
        ], ['visibility.*' => 'Pilih klasifikasi Publik atau Internal.']);
        $this->history->classify($request->user(), $curriculum, $document, DocumentVisibility::from($input['visibility']), $request->validated('reason'));

        return $this->backToHistory($curriculum, 'Keputusan klasifikasi historis telah disimpan.');
    }

    private function backToHistory(Curriculum $curriculum, string $message): RedirectResponse
    {
        return redirect(route('university-admin.publications.show', $curriculum).'#akses-dokumen')->with('success', $message);
    }
}
