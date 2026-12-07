<?php

namespace App\Http\Requests;

use App\Enums\CurriculumUpdateType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCurriculumUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('startUpdate', $this->route('curriculum'));
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'update_type' => ['required', Rule::enum(CurriculumUpdateType::class)],
            'update_reason' => ['required', 'string', 'max:10000'],
            'monev_obligation_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'update_type.required' => 'Jenis pembaruan wajib dipilih.',
            'update_type.enum' => 'Jenis pembaruan tidak valid.',
            'update_reason.required' => 'Alasan pembaruan wajib diisi.',
            'update_reason.string' => 'Alasan pembaruan harus berupa teks.',
            'update_reason.max' => 'Alasan pembaruan maksimal 10.000 karakter.',
            'monev_obligation_id.integer' => 'Kewajiban Monev tidak valid.',
            'monev_obligation_id.min' => 'Kewajiban Monev tidak valid.',
        ];
    }
}
