<?php

namespace App\Http\Controllers;

use App\Enums\CurriculumStatus;
use App\Models\Faculty;
use App\Models\StudyProgram;
use App\Services\Curriculum\CurriculumMonitoringService;
use App\Services\Document\DocumentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;

class HomeController extends Controller
{
    public function __invoke(Request $request, CurriculumMonitoringService $monitoring, DocumentService $documents): Response
    {
        $faculties = Faculty::query()->where('is_active', true)->orderBy('name')->orderBy('id')->get(['id', 'name'])->keyBy('id');
        $options = StudyProgram::query()->where('is_active', true)->whereIn('faculty_id', $faculties->keys())
            ->orderBy('name')->orderBy('id')->get(['id', 'faculty_id', 'name'])->keyBy('id');
        $validator = Validator::make($request->query(), [
            'faculty_id' => ['nullable', 'integer', 'min:1'],
            'study_program_id' => ['nullable', 'integer', 'min:1'],
        ], [
            'faculty_id.*' => 'Pilih Fakultas aktif dari daftar.',
            'study_program_id.*' => 'Pilih Program Studi aktif dari daftar.',
        ]);

        // PHP collapses repeated query keys before the request reaches validation.
        $queryKeys = array_map(
            fn (string $pair): string => str_replace(['.', ' '], '_', trim(explode('[', urldecode(explode('=', $pair, 2)[0]), 2)[0])),
            explode('&', (string) $request->server('QUERY_STRING'))
        );
        $errors = $validator->errors();
        $filters = [];
        foreach (['faculty_id' => $faculties, 'study_program_id' => $options] as $key => $choices) {
            if (count(array_keys($queryKeys, $key, true)) > 1) {
                $errors->add($key, 'Kirim satu pilihan untuk setiap filter.');
            }
            $value = $request->query($key);
            if (! $errors->has($key) && $value !== null && $value !== '') {
                if ($choices->has((int) $value)) {
                    $filters[$key] = (int) $value;
                } else {
                    $errors->add($key, $key === 'faculty_id' ? 'Pilih Fakultas aktif dari daftar.' : 'Pilih Program Studi aktif dari daftar.');
                }
            }
        }

        $facultyId = $filters['faculty_id'] ?? null;
        $programId = $filters['study_program_id'] ?? null;
        if ($facultyId !== null && $programId !== null && $options[$programId]->faculty_id !== $facultyId) {
            $errors->add('study_program_id', 'Pilih Program Studi dari Fakultas yang dipilih.');
            $programId = null;
        }

        $programs = null;
        $downloadIds = [];
        if ($errors->isEmpty()) {
            $programs = $monitoring->publicPrograms(publishedOnly: true)
                ->when($facultyId, fn (Builder $query): Builder => $query->where('faculty_id', $facultyId))
                ->when($programId, fn (Builder $query): Builder => $query->whereKey($programId))
                ->paginate(15)->appends($filters)->fragment('curriculum-title');
            foreach ($programs as $program) {
                $current = $program->curricula->first();
                if ($current?->status === CurriculumStatus::PUBLISHED) {
                    $downloadIds[$current->id] = $current->documents->first($documents->hasLocalCurriculumPdf(...))?->id;
                }
            }
        }

        return response()->view('public.home', compact(
            'faculties', 'options', 'facultyId', 'programId', 'errors', 'programs', 'downloadIds'
        ), $errors->isEmpty() ? 200 : 422);
    }
}
