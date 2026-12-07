<?php

namespace App\Http\Requests;

use App\Enums\CurriculumStatus;
use App\Services\Curriculum\FacultyCompletenessService;
use App\Services\Curriculum\MonevProgressService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FacultyMonitoringRequest extends FormRequest
{
    public function authorize(): bool
    {
        app(FacultyCompletenessService::class)->faculty($this->user());

        return true;
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', Rule::in([...array_column(CurriculumStatus::cases(), 'value'), 'none', 'unsubmitted'])],
            'completeness' => ['nullable', Rule::in(['none', 'incomplete', 'complete'])],
            'monev' => ['nullable', Rule::in(array_keys(MonevProgressService::FILTERS))],
            'page' => ['nullable', 'integer', 'min:1'],
            'reminders_page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'search.string' => 'Pencarian harus berupa teks.', 'search.max' => 'Pencarian maksimal 255 karakter.',
            'status.in' => 'Status pengajuan tidak valid.', 'completeness.in' => 'Status kelengkapan tidak valid.',
            'page.integer' => 'Nomor halaman tidak valid.', 'page.min' => 'Nomor halaman minimal 1.',
        ];
    }
}
