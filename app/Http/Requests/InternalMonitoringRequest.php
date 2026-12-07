<?php

namespace App\Http\Requests;

use App\Enums\UserRole;
use App\Services\Curriculum\MonevProgressService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InternalMonitoringRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'faculty_id' => [$this->user()->role === UserRole::UNIVERSITY_ADMIN ? 'nullable' : 'exclude', 'integer', 'min:1'],
            'monev' => ['nullable', Rule::in(array_keys(MonevProgressService::FILTERS))],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'search.string' => 'Pencarian harus berupa teks.',
            'search.max' => 'Pencarian maksimal 255 karakter.',
            'faculty_id.integer' => 'Filter fakultas tidak valid.',
            'faculty_id.min' => 'Filter fakultas tidak valid.',
            'page.integer' => 'Nomor halaman tidak valid.',
            'page.min' => 'Nomor halaman minimal 1.',
        ];
    }
}
