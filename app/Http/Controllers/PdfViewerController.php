<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\Curriculum;
use App\Models\CurriculumCourse;
use App\Models\Document;
use App\Models\RpsDocument;
use App\Models\StudyProgram;
use App\Services\Document\DocumentAccess;
use App\Services\Document\DocumentService;
use App\Services\Document\RpsAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PdfViewerController extends Controller
{
    public function __construct(private DocumentService $documents) {}

    public function publicCurriculum(Request $request, StudyProgram $studyProgram, Curriculum $curriculum, Document $document): Response|StreamedResponse
    {
        $this->documents->authorizePublicPdf($studyProgram, $curriculum, $document);
        abort_unless(DocumentAccess::hasOwnedPath($document), 404);

        return $this->show($request, $curriculum, $document, [$studyProgram->slug, $curriculum, $document]);
    }

    public function internalCurriculum(Request $request, Curriculum $curriculum, Document $document): Response|StreamedResponse
    {
        $this->documents->authorizeRepositoryDocument($request->user(), $curriculum, $document);
        abort_unless($document->document_type === Document::CURRICULUM, 403);
        abort_unless(DocumentAccess::hasOwnedPath($document) && DocumentAccess::hasUnsharedPath($document), 404);

        return $this->show($request, $curriculum, $document, [$curriculum, $document]);
    }

    public function publicRps(Request $request, StudyProgram $studyProgram, Curriculum $curriculum, CurriculumCourse $curriculumCourse, RpsDocument $rpsDocument): Response|StreamedResponse
    {
        $document = RpsAccess::forPublic($studyProgram, $curriculum, $curriculumCourse, $rpsDocument);

        return $this->show($request, $curriculum, $document, [$studyProgram->slug, $curriculum, $curriculumCourse, $document], $curriculumCourse);
    }

    public function internalRps(Request $request, Curriculum $curriculum, CurriculumCourse $curriculumCourse, RpsDocument $rpsDocument): Response|StreamedResponse
    {
        $document = RpsAccess::forInternal($request->user(), $curriculum, $curriculumCourse, $rpsDocument);

        return $this->show($request, $curriculum, $document, [$curriculum, $curriculumCourse, $document], $curriculumCourse);
    }

    /** @param list<string|Curriculum|CurriculumCourse|Document|RpsDocument> $parameters */
    private function show(Request $request, Curriculum $curriculum, Document|RpsDocument $document, array $parameters, ?CurriculumCourse $assignment = null): Response|StreamedResponse
    {
        $internal = $request->routeIs('internal.*');
        $expectedSize = $document instanceof RpsDocument ? $document->file_size : null;
        if ($request->routeIs('*.content')) {
            $filename = $internal ? $document->file_name : ($assignment ? 'RPS.pdf' : 'Kurikulum.pdf');

            return $this->documents->streamFile($document->file_path, $filename, inline: true, expectedSize: $expectedSize);
        }

        $curriculum->loadMissing('studyProgram.faculty');
        $assignment?->loadMissing('semester');
        $route = Str::beforeLast($request->route()->getName(), '.');
        $available = $this->documents->canReadPdf($document->file_path, $expectedSize);
        $title = $assignment ? 'RPS '.$assignment->course_name : $document->title;
        $return = $this->returnDestination($request, $curriculum, $assignment);
        $breadcrumbs = [$return, ['label' => $title]];
        if ($internal) {
            array_unshift($breadcrumbs, ['label' => 'Dashboard', 'url' => route('dashboard', absolute: false)]);
        }

        return response()->view('pdf-viewer', [
            'internal' => $internal,
            'title' => $title,
            'curriculum' => $curriculum,
            'assignment' => $assignment,
            'available' => $available,
            'contentUrl' => route($route.'.content', $parameters, absolute: false),
            'downloadUrl' => route($route.'.download', $parameters, absolute: false),
            'return' => $return,
            'breadcrumbs' => $breadcrumbs,
        ], $available ? 200 : 404)->withHeaders([
            'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "frame-src 'self'; frame-ancestors 'self'",
            'X-Frame-Options' => 'SAMEORIGIN',
        ]);
    }

    /** @return array{label: string, url: string} */
    private function returnDestination(Request $request, Curriculum $curriculum, ?CurriculumCourse $assignment): array
    {
        $source = $request->query('from');
        if ($request->routeIs('internal.*')) {
            $detail = match ([$source, $request->user()->role]) {
                ['curriculum', UserRole::STUDY_PROGRAM_ADMIN] => 'admin.curricula.show',
                ['review', UserRole::HEAD_OF_STUDY_PROGRAM] => 'kaprodi.submissions.show',
                ['publication', UserRole::UNIVERSITY_ADMIN] => 'university-admin.publications.show',
                default => null,
            };
            if ($detail !== null && ($source !== 'review' || $request->user()->can('review', $curriculum))) {
                return ['label' => 'Detail Kurikulum', 'url' => route($detail, $curriculum, absolute: false)];
            }

            return ['label' => 'Repositori Dokumen', 'url' => route('internal.documents.index', $this->returnFilters($request, ['q', 'type']), absolute: false)];
        }

        if ($source === 'repository') {
            return ['label' => 'Repositori Dokumen', 'url' => route('documents.index', $this->returnFilters($request, ['faculty_id', 'study_program_id', 'type', 'status', 'year', 'q']), absolute: false)];
        }
        if ($assignment && $source === 'search') {
            return ['label' => 'Mata Kuliah', 'url' => route('search', $this->returnFilters($request, ['q', 'faculty', 'study_program', 'year']), absolute: false)];
        }
        if (! $assignment && $source === 'home') {
            return ['label' => 'Kurikulum Aktif Terbaru', 'url' => route('home', $this->returnFilters($request, ['faculty_id', 'study_program_id']), absolute: false).'#curriculum-title'];
        }

        $parameters = [$curriculum->studyProgram->slug, $curriculum];
        if ($assignment) {
            return ['label' => 'Detail Semester', 'url' => route('study-programs.curricula.semesters.show', [...$parameters, $assignment->semester_id], absolute: false)];
        }

        return ['label' => 'Detail Kurikulum', 'url' => route('study-programs.curricula.show', $parameters, absolute: false)];
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, string>
     */
    private function returnFilters(Request $request, array $keys): array
    {
        $filters = array_intersect_key($request->query(), array_flip([...$keys, 'page']));

        return array_filter($filters, fn ($value): bool => is_string($value) && $value !== '' && mb_strlen($value) <= 255);
    }
}
