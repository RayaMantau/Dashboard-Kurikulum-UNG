<?php

namespace App\Http\Controllers;

use App\Enums\CurriculumStatus;
use App\Models\Curriculum;
use App\Models\Document;
use App\Models\RpsDocument;
use App\Models\StudyProgram;
use App\Services\Document\DocumentAccess;
use App\Services\Document\DocumentService;
use App\Services\Document\HistoricalDocumentService;
use App\Services\Document\RpsAccess;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentRepositoryController extends Controller
{
    public function index(Request $request): Response
    {
        $publicPdfs = DocumentAccess::publicPdfs(Document::query());
        $lockedDecrees = DocumentAccess::lockedDecrees(Document::query());
        $eligible = Document::query()->where(fn (Builder $query) => $query
            ->whereIn('documents.id', (clone $publicPdfs)->select('documents.id'))
            ->orWhereIn('documents.id', (clone $lockedDecrees)->select('documents.id')));
        $entries = $this->entries($eligible, RpsAccess::publicDocuments(RpsDocument::query()), true);
        $options = StudyProgram::query()->whereIn('id', (clone $entries)->select('curricula.study_program_id'))
            ->with('faculty:id,name')->orderBy('name')->orderBy('id')->get(['id', 'faculty_id', 'name'])->keyBy('id');
        $faculties = $options->pluck('faculty')->unique('id')->sortBy('name');

        $validator = Validator::make($request->query(), [
            'faculty_id' => ['nullable', 'integer', Rule::in($faculties->pluck('id')->all())],
            'study_program_id' => ['nullable', 'integer', Rule::in($options->keys()->all())],
            'type' => ['nullable', Rule::in([Document::CURRICULUM, Document::RATIFICATION_DECREE, RpsDocument::TYPE])],
            'status' => ['nullable', Rule::in([CurriculumStatus::PUBLISHED->value, CurriculumStatus::ARCHIVED->value])],
            'year' => ['nullable', 'integer', 'between:0,65535'],
            'q' => ['nullable', 'string', 'max:100'],
        ], [
            'faculty_id.*' => 'Pilih Fakultas dari daftar.',
            'study_program_id.*' => 'Pilih Program Studi dari daftar.',
            'type.*' => 'Pilih jenis dokumen dari daftar.',
            'status.*' => 'Pilih riwayat kurikulum dari daftar.',
            'year.*' => 'Masukkan tahun perbaikan yang valid.',
            'q.*' => 'Masukkan pencarian hingga 100 karakter.',
        ]);
        $errors = $validator->errors();
        // PHP collapses repeated query keys before validation.
        $queryKeys = array_map(
            fn (string $pair): string => str_replace(['.', ' '], '_', trim(explode('[', urldecode(explode('=', $pair, 2)[0]), 2)[0])),
            explode('&', (string) $request->server('QUERY_STRING'))
        );
        foreach (['faculty_id', 'study_program_id', 'type', 'status', 'year', 'q'] as $key) {
            if (count(array_keys($queryKeys, $key, true)) > 1) {
                $errors->add($key, 'Kirim satu pilihan untuk setiap filter.');
            }
        }
        $filters = collect($request->query())->only(['faculty_id', 'study_program_id', 'type', 'status', 'year', 'q'])
            ->filter(fn ($value, string $key): bool => ! $errors->has($key) && $value !== null && $value !== '')->all();
        $facultyId = isset($filters['faculty_id']) ? (int) $filters['faculty_id'] : null;
        $programId = isset($filters['study_program_id']) ? (int) $filters['study_program_id'] : null;
        if ($facultyId !== null && $programId !== null && $options[$programId]->faculty_id !== $facultyId) {
            $errors->add('study_program_id', 'Pilih Program Studi dari Fakultas yang dipilih.');
        }

        $documents = null;
        if ($errors->isEmpty()) {
            $documents = $this->context($entries)
                ->when($facultyId, fn (QueryBuilder $query) => $query->where('faculties.id', $facultyId))
                ->when($programId, fn (QueryBuilder $query) => $query->where('study_programs.id', $programId))
                ->when(isset($filters['type']), fn (QueryBuilder $query) => $query->where('entries.document_type', $filters['type']))
                ->when(isset($filters['status']), fn (QueryBuilder $query) => $query->where('curricula.status', $filters['status']))
                ->when(isset($filters['year']), fn (QueryBuilder $query) => $query->where('curricula.year', $filters['year']))
                ->when(isset($filters['q']), function (QueryBuilder $query) use ($filters): void {
                    $term = $this->searchPattern($filters['q']);
                    $query->where(fn (QueryBuilder $search) => $this->searchEntries($search, $term)
                        ->orWhereRaw("LOWER(curricula.name) LIKE ? ESCAPE '!'", [$term])
                        ->orWhereRaw("LOWER(study_programs.name) LIKE ? ESCAPE '!'", [$term])
                        ->orWhereRaw("LOWER(faculties.name) LIKE ? ESCAPE '!'", [$term]));
                })
                ->orderByDesc('curricula.year')->orderByDesc('curricula.version_number')
                ->orderByDesc('entries.id')->orderBy('entries.document_type')
                ->paginate(15)->appends($filters);
            $this->checkAvailability($documents);
        }

        return response()->view('public.documents', compact('faculties', 'options', 'facultyId', 'programId', 'filters', 'errors', 'documents'),
            $errors->isEmpty() ? 200 : 422);
    }

    public function internal(Request $request): Response
    {
        $validator = Validator::make($request->query(), [
            'q' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', Rule::in([Document::CURRICULUM, Document::RATIFICATION_DECREE, RpsDocument::TYPE])],
        ], [
            'q.*' => 'Masukkan pencarian hingga 100 karakter.',
            'type.*' => 'Pilih jenis dokumen dari daftar.',
        ]);
        $filterErrors = $validator->errors();
        $documents = null;
        $search = '';
        $type = '';
        if ($filterErrors->isEmpty()) {
            $search = (string) $request->query('q', '');
            $type = (string) $request->query('type', '');
            $entries = $this->entries(DocumentAccess::internalDocuments(Document::query(), $request->user()),
                RpsAccess::internalDocuments(RpsDocument::query(), $request->user()), false);
            $documents = $this->context($entries)
                ->when($type !== '', fn (QueryBuilder $query) => $query->where('entries.document_type', $type))
                ->when($search !== '', fn (QueryBuilder $query) => $query->where(fn (QueryBuilder $match) => $this->searchEntries($match, $this->searchPattern($search))))
                ->orderByDesc('entries.id')->orderBy('entries.document_type')->paginate(15)
                ->appends(array_filter(['q' => $search, 'type' => $type], fn (string $value): bool => $value !== ''));
            $this->checkAvailability($documents);
            $this->markWithdrawnDocuments($documents);
        }

        return response()->view('internal.documents', compact('documents', 'search', 'type', 'filterErrors'), $filterErrors->isEmpty() ? 200 : 422)
            ->header('Cache-Control', 'private, no-store');
    }

    private function entries(Builder $documents, Builder $rps, bool $public): QueryBuilder
    {
        $documents->select(['documents.id', 'documents.curriculum_id', 'documents.document_type']);
        if ($public) {
            $documents->selectRaw('CASE WHEN documents.document_type = ? THEN ? ELSE documents.title END AS title, NULL AS visibility',
                [Document::RATIFICATION_DECREE, 'SK Pengesahan Kurikulum']);
        } else {
            $documents->addSelect('documents.title', 'documents.visibility');
        }
        $documents->selectRaw('NULL AS assignment_id, NULL AS course_code, documents.file_path AS private_path, NULL AS rps_size');
        $rps->join('curriculum_courses', 'curriculum_courses.id', '=', 'rps_documents.curriculum_course_id')
            ->select(['rps_documents.id', 'curriculum_courses.curriculum_id'])
            ->selectRaw('? AS document_type', [RpsDocument::TYPE])
            ->addSelect('curriculum_courses.course_name as title');
        if ($public) {
            $rps->selectRaw('NULL AS visibility');
        } else {
            $rps->addSelect('rps_documents.visibility');
        }
        $rps->addSelect('curriculum_courses.id as assignment_id', 'curriculum_courses.course_code', 'rps_documents.file_path as private_path', 'rps_documents.file_size as rps_size');

        return DB::query()->fromSub($documents->toBase()->unionAll($rps->toBase()), 'entries')
            ->join('curricula', 'curricula.id', '=', 'entries.curriculum_id');
    }

    private function context(QueryBuilder $entries): QueryBuilder
    {
        return $entries->join('study_programs', 'study_programs.id', '=', 'curricula.study_program_id')
            ->join('faculties', 'faculties.id', '=', 'study_programs.faculty_id')
            ->select(['entries.*', 'curricula.version_number', 'curricula.year', 'curricula.status as curriculum_status',
                'study_programs.slug', 'study_programs.name as program_name', 'faculties.name as faculty_name']);
    }

    private function checkAvailability(LengthAwarePaginator $documents): void
    {
        $service = app(DocumentService::class);
        foreach ($documents as $entry) {
            if ($entry->document_type === RpsDocument::TYPE) {
                $document = new RpsDocument(['file_path' => $entry->private_path, 'file_size' => $entry->rps_size]);
                $document->curriculum_course_id = $entry->assignment_id;
                $entry->rps_available = RpsAccess::available($document);
            } elseif ($entry->document_type === Document::CURRICULUM) {
                $entry->pdf_available = $service->canReadPdf($entry->private_path);
            }
            unset($entry->private_path, $entry->rps_size);
        }
    }

    private function markWithdrawnDocuments(LengthAwarePaginator $documents): void
    {
        $byType = $documents->getCollection()->groupBy('document_type');
        foreach ([Document::CURRICULUM => Document::query(), RpsDocument::TYPE => RpsDocument::query()] as $type => $query) {
            $entries = $byType->get($type);
            if ($entries === null) {
                continue;
            }
            $unrestricted = HistoricalDocumentService::unrestricted($query)->whereKey($entries->pluck('id')->all())->pluck('id')->flip();
            foreach ($entries as $entry) {
                $entry->withdrawn = ! $unrestricted->has($entry->id);
            }
        }
    }

    private function searchEntries(QueryBuilder $query, string $term): QueryBuilder
    {
        return $query->whereRaw("LOWER(entries.title) LIKE ? ESCAPE '!'", [$term])
            ->orWhereRaw("LOWER(entries.course_code) LIKE ? ESCAPE '!'", [$term]);
    }

    public function download(Request $request, Curriculum $curriculum, Document $document, DocumentService $service): StreamedResponse
    {
        return $service->downloadForRepository($request->user(), $curriculum, $document);
    }

    private function searchPattern(string $search): string
    {
        return '%'.strtr(mb_strtolower(trim($search)), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
    }
}
