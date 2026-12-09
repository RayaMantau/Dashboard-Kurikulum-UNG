<?php

namespace App\Http\Controllers;

use App\Enums\CurriculumStatus;
use App\Models\Curriculum;
use App\Models\Document;
use App\Models\StudyProgram;
use App\Services\Document\DocumentAccess;
use App\Services\Document\DocumentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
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
        $options = StudyProgram::query()->whereIn('id', (clone $eligible)
            ->join('curricula', 'curricula.id', '=', 'documents.curriculum_id')->select('curricula.study_program_id'))
            ->with('faculty:id,name')->orderBy('name')->orderBy('id')->get(['id', 'faculty_id', 'name'])->keyBy('id');
        $faculties = $options->pluck('faculty')->unique('id')->sortBy('name');

        $validator = Validator::make($request->query(), [
            'faculty_id' => ['nullable', 'integer', Rule::in($faculties->pluck('id')->all())],
            'study_program_id' => ['nullable', 'integer', Rule::in($options->keys()->all())],
            'type' => ['nullable', Rule::in([Document::CURRICULUM, Document::RATIFICATION_DECREE])],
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
            $documents = $eligible->join('curricula', 'curricula.id', '=', 'documents.curriculum_id')
                ->join('study_programs', 'study_programs.id', '=', 'curricula.study_program_id')
                ->join('faculties', 'faculties.id', '=', 'study_programs.faculty_id')
                ->when($facultyId, fn (Builder $query) => $query->where('faculties.id', $facultyId))
                ->when($programId, fn (Builder $query) => $query->where('study_programs.id', $programId))
                ->when(isset($filters['type']), fn (Builder $query) => $query->where('documents.document_type', $filters['type']))
                ->when(isset($filters['status']), fn (Builder $query) => $query->where('curricula.status', $filters['status']))
                ->when(isset($filters['year']), fn (Builder $query) => $query->where('curricula.year', $filters['year']))
                ->select(['documents.id', 'documents.curriculum_id', 'documents.document_type',
                    'curricula.version_number', 'curricula.year', 'curricula.status as curriculum_status',
                    'study_programs.slug', 'study_programs.name as program_name', 'faculties.name as faculty_name'])
                ->selectRaw('CASE WHEN documents.document_type = ? THEN ? ELSE documents.title END AS title',
                    [Document::RATIFICATION_DECREE, 'SK Pengesahan Kurikulum'])
                ->when(isset($filters['q']), function (Builder $query) use ($filters): void {
                    $term = $this->searchPattern($filters['q']);
                    $query->where(fn (Builder $search) => $search
                        ->whereRaw("LOWER(CASE WHEN documents.document_type = ? THEN ? ELSE documents.title END) LIKE ? ESCAPE '!'",
                            [Document::RATIFICATION_DECREE, 'sk pengesahan kurikulum', $term])
                        ->orWhereRaw("LOWER(curricula.name) LIKE ? ESCAPE '!'", [$term])
                        ->orWhereRaw("LOWER(study_programs.name) LIKE ? ESCAPE '!'", [$term])
                        ->orWhereRaw("LOWER(faculties.name) LIKE ? ESCAPE '!'", [$term]));
                })
                ->orderByDesc('curricula.year')->orderByDesc('curricula.version_number')->orderByDesc('documents.id')
                ->paginate(15)->appends($filters);
        }

        return response()->view('public.documents', compact('faculties', 'options', 'facultyId', 'programId', 'filters', 'errors', 'documents'),
            $errors->isEmpty() ? 200 : 422);
    }

    public function internal(Request $request): Response
    {
        $validator = Validator::make($request->query(), ['q' => ['nullable', 'string', 'max:100']], [
            'q.*' => 'Masukkan pencarian hingga 100 karakter.',
        ]);
        $filterErrors = $validator->errors();
        $documents = null;
        $search = '';
        if ($filterErrors->isEmpty()) {
            $search = (string) $request->query('q', '');
            $documents = DocumentAccess::internalDocuments(Document::query(), $request->user())
                ->select(['id', 'curriculum_id', 'document_type', 'title', 'visibility'])
                ->with(['curriculum:id,study_program_id,version_number,year,status', 'curriculum.studyProgram:id,faculty_id,name',
                    'curriculum.studyProgram.faculty:id,name'])
                ->when($search !== '', fn (Builder $query) => $query->whereRaw("LOWER(title) LIKE ? ESCAPE '!'", [$this->searchPattern($search)]))
                ->latest('id')->paginate(15)->appends($search === '' ? [] : ['q' => $search]);
        }

        return response()->view('internal.documents', compact('documents', 'search', 'filterErrors'), $filterErrors->isEmpty() ? 200 : 422)
            ->header('Cache-Control', 'private, no-store');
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
