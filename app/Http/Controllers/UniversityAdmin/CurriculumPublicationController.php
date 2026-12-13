<?php

namespace App\Http\Controllers\UniversityAdmin;

use App\Enums\CurriculumStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\ConfirmHistoricalActionRequest;
use App\Http\Requests\InternalMonitoringRequest;
use App\Models\Curriculum;
use App\Models\Document;
use App\Models\Faculty;
use App\Models\RpsDocument;
use App\Services\Curriculum\CurriculumPublicationService;
use App\Services\Curriculum\CurriculumSubmissionService;
use App\Services\Curriculum\MonevPublicationEvidence;
use App\Services\Document\DocumentAccess;
use App\Services\Document\DocumentService;
use App\Services\Document\HistoricalDocumentService;
use App\Services\Document\RpsAccess;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CurriculumPublicationController extends Controller
{
    public function index(InternalMonitoringRequest $request): View
    {
        $filters = $request->validated();
        $query = Curriculum::query()->where('status', CurriculumStatus::APPROVED)->with('studyProgram.faculty');
        if (filled($filters['faculty_id'] ?? null)) {
            $query->whereHas('studyProgram', fn (Builder $query) => $query->where('faculty_id', $filters['faculty_id']));
        }
        if (filled($filters['search'] ?? null)) {
            $query->whereHas('studyProgram', fn (Builder $query) => $query->whereLike('name', '%'.trim($filters['search']).'%'));
        }

        return view('university-admin.publications.index', [
            'curricula' => $query->orderBy('approved_at')->orderBy('id')->paginate(15)->appends($filters),
            'faculties' => Faculty::query()->orderBy('name')->get(['id', 'name']), 'filters' => $filters,
        ]);
    }

    public function show(Curriculum $curriculum, CurriculumSubmissionService $submission, MonevPublicationEvidence $evidence): View
    {
        $curriculum->load([
            'studyProgram.faculty',
            'semesters' => fn (HasMany $query) => $query->orderBy('semester_number'),
            'semesters.curriculumCourses.rpsDocument' => fn ($relation) => RpsAccess::owned($relation->getQuery()),
            'semesters.curriculumCourses' => fn (HasMany $query) => $query->where('curriculum_id', $curriculum->id)->orderBy('course_code')->orderBy('id'),
            'documents' => fn (HasMany $query) => $query->orderByDesc('id'),
            'reviews' => fn (HasMany $query) => $query->orderByDesc('reviewed_at')->orderByDesc('id'),
            'reviews.reviewer:id,name',
        ]);

        $monevBlocker = null;
        $monevObligation = null;
        if ($curriculum->requiresMonevVerification()) {
            $monevObligation = $curriculum->monevObligation;
            if ($monevObligation?->cycle->study_program_id !== $curriculum->study_program_id) {
                $monevObligation = null;
            }
            try {
                $evidence->validate($curriculum);
            } catch (DomainException $exception) {
                $monevBlocker = $exception->getMessage();
            }
        }

        return view('university-admin.publications.show', [
            'curriculum' => $curriculum,
            'readiness' => $submission->readiness($curriculum),
            'monevBlocker' => $monevBlocker,
            'monevObligation' => $monevObligation,
            'publicDocuments' => DocumentAccess::publicPdfs($curriculum->documents()->getQuery())->get(['id', 'title']),
            'legacyDocuments' => HistoricalDocumentService::legacyCandidates($curriculum->documents()->getQuery())->get(['id', 'title']),
            'publicRps' => RpsAccess::publicDocuments(RpsDocument::query())
                ->whereHas('assignment', fn (Builder $query) => $query->where('curriculum_id', $curriculum->id))
                ->with('assignment:id,course_code,course_name')->get(['id', 'curriculum_course_id']),
            'previousCurricula' => Curriculum::query()->where('study_program_id', $curriculum->study_program_id)
                ->where('status', CurriculumStatus::PUBLISHED)->orderBy('id')->get(),
        ]);
    }

    public function returnForEffectiveYear(ConfirmHistoricalActionRequest $request, Curriculum $curriculum, CurriculumPublicationService $service): RedirectResponse
    {
        $service->returnForEffectiveYear($request->user(), $curriculum, $request->validated('reason'));

        return to_route('university-admin.publications.show', $curriculum)->with('success', 'Kurikulum dikembalikan ke Revisi untuk koreksi Tahun Berlaku.');
    }

    public function store(Request $request, Curriculum $curriculum, CurriculumPublicationService $service): RedirectResponse
    {
        $request->validate(['confirm' => ['required', 'accepted']], ['confirm.required' => 'Konfirmasi publikasi wajib diberikan.', 'confirm.accepted' => 'Konfirmasi publikasi wajib diberikan.']);
        try {
            $service->publish($request->user(), $curriculum);
        } catch (DomainException $exception) {
            return redirect()->route('university-admin.publications.show', $curriculum)->withErrors(['publication' => $exception->getMessage()]);
        }

        return redirect()->route('university-admin.publications.index')->with('success', 'Kurikulum berhasil dipublikasikan.');
    }

    public function download(Request $request, Curriculum $curriculum, Document $document, DocumentService $service): StreamedResponse
    {
        return $service->downloadForPublication($request->user(), $curriculum, $document);
    }
}
