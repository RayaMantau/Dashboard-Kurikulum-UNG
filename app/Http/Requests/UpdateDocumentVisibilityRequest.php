<?php

namespace App\Http\Requests;

use App\Enums\DocumentVisibility;
use App\Services\Document\DocumentService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDocumentVisibilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        app(DocumentService::class)->authorizeClassification($this->user(), $this->route('curriculum'), $this->route('document'));

        return true;
    }

    public function rules(): array
    {
        return ['visibility' => ['required', Rule::enum(DocumentVisibility::class)->only([DocumentVisibility::PUBLIC, DocumentVisibility::INTERNAL])]];
    }

    public function messages(): array
    {
        return ['visibility.*' => 'Pilih akses Publik atau Internal.'];
    }
}
