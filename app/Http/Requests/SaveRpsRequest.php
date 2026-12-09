<?php

namespace App\Http\Requests;

use App\Enums\DocumentVisibility;
use App\Services\Document\RpsService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveRpsRequest extends FormRequest
{
    public function authorize(): bool
    {
        app(RpsService::class)->authorize($this->user(), $this->route('curriculum'), $this->route('curriculumCourse'), $this->route('rpsDocument'));

        return true;
    }

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        return [
            'visibility' => [$this->isMethod('POST') ? 'sometimes' : 'required',
                Rule::enum(DocumentVisibility::class)->only([DocumentVisibility::PUBLIC, DocumentVisibility::INTERNAL])],
            'file' => $this->isMethod('PATCH') ? ['missing'] : [
                'bail', 'required', 'file', 'mimes:pdf', 'mimetypes:application/pdf', 'extensions:pdf', 'max:'.RpsService::MAX_KIB,
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'visibility.*' => 'Pilih akses Publik atau Internal.',
            'file.required' => 'Pilih berkas RPS PDF.',
            'file.uploaded' => 'Berkas gagal diunggah. Periksa ukuran berkas dan coba lagi.',
            'file.max' => 'Ukuran RPS maksimal 10 MiB.',
            'file.missing' => 'Gunakan formulir penggantian untuk mengunggah berkas.',
            'file.*' => 'Pilih berkas RPS PDF yang valid.',
        ];
    }
}
