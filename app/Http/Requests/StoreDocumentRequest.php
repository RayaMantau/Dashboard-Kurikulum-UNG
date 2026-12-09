<?php

namespace App\Http\Requests;

use App\Enums\DocumentVisibility;
use App\Services\Document\DocumentService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $service = app(DocumentService::class);
        if ($this->route('document') !== null) {
            $service->authorizeClassification($this->user(), $this->route('curriculum'), $this->route('document'));
        } else {
            $service->authorize($this->user(), $this->route('curriculum'), null, true);
        }

        return true;
    }

    /** @return array<string, array<string>> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'document_type' => ['missing'],
            'visibility' => [$this->route('document') === null ? 'sometimes' : 'required', Rule::enum(DocumentVisibility::class)
                ->only([DocumentVisibility::PUBLIC, DocumentVisibility::INTERNAL])],
            'file' => ['required', 'file', 'mimes:pdf', 'mimetypes:application/pdf', 'extensions:pdf', 'max:10240'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'title.required' => 'Judul dokumen wajib diisi.',
            'visibility.*' => 'Pilih akses Publik atau Internal.',
            'title.string' => 'Judul dokumen harus berupa teks.',
            'title.max' => 'Judul dokumen maksimal 255 karakter.',
            'file.required' => 'File dokumen wajib dipilih.',
            'file.file' => 'File dokumen tidak valid.',
            'file.uploaded' => 'File gagal diunggah.',
            'file.mimes' => 'Dokumen harus berupa PDF yang valid.',
            'file.mimetypes' => 'Isi dokumen harus berupa PDF.',
            'file.extensions' => 'Ekstensi dokumen harus .pdf.',
            'file.max' => 'Ukuran dokumen maksimal 10 MB.',
        ];
    }
}
