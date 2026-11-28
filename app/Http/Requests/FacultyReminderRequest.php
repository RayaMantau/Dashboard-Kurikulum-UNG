<?php

namespace App\Http\Requests;

use App\Services\Curriculum\FacultyReminderService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FacultyReminderRequest extends FormRequest
{
    public function authorize(): bool
    {
        app(FacultyReminderService::class)->authorize($this->user(), $this->route('studyProgram'));

        return true;
    }

    public function rules(): array
    {
        return [
            'curriculum_id' => ['nullable', 'integer', 'min:1'],
            'reminder_type' => ['required', Rule::in(array_keys(FacultyReminderService::TYPES))],
            ...($this->isMethod('post') ? [
                'title' => ['required', 'string', 'max:150'],
                'message' => ['required', 'string', 'max:1000'],
                'confirmation' => ['accepted'],
            ] : []),
        ];
    }

    public function messages(): array
    {
        return ['curriculum_id.integer' => 'Target kurikulum tidak valid.', 'curriculum_id.min' => 'Target kurikulum tidak valid.',
            'reminder_type.required' => 'Jenis pengingat wajib dipilih.', 'reminder_type.in' => 'Jenis pengingat tidak valid.',
            'title.required' => 'Judul notifikasi wajib diisi.', 'title.string' => 'Judul harus berupa teks.', 'title.max' => 'Judul maksimal 150 karakter.',
            'message.required' => 'Pesan notifikasi wajib diisi.', 'message.string' => 'Pesan harus berupa teks.', 'message.max' => 'Pesan maksimal 1.000 karakter.',
            'confirmation.accepted' => 'Konfirmasi pengiriman notifikasi wajib disetujui.'];
    }
}
