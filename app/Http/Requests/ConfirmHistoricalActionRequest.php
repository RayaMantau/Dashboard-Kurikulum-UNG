<?php

namespace App\Http\Requests;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;

class ConfirmHistoricalActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('access-role', UserRole::UNIVERSITY_ADMIN->value) ?? false;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:10000'],
            'confirm' => ['required', 'accepted'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'reason.*' => 'Alasan wajib diisi dengan teks maksimal 10.000 karakter.',
            'confirm.*' => 'Centang konfirmasi untuk melanjutkan.',
        ];
    }
}
