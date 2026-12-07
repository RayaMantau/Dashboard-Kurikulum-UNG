<?php

namespace App\Http\Requests;

use App\Enums\MonevObligationType;
use App\Models\MonevObligation;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreMonevReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        $obligation = $this->route('obligation');
        abort_unless($obligation->cycle->study_program_id === $this->route('studyProgram')->id, 404);

        return Gate::allows('submit', $obligation);
    }

    public function rules(): array
    {
        $obligation = $this->route('obligation');
        $isMinor = $obligation->type === MonevObligationType::MINOR;
        $pdf = ['bail', 'required', 'file', 'max:'.config('monev.max_file_kib'), 'mimes:pdf', function (string $attribute, UploadedFile $file, Closure $fail): void {
            $path = $file->getPathname();
            $header = file_get_contents($path, false, null, 0, 9);
            $tail = file_get_contents($path, false, null, max(0, filesize($path) - 1024), 1024);
            if ($file->getMimeType() !== 'application/pdf'
                || ! preg_match('/\A%PDF-\d\.\d[\r\n]/', (string) $header)
                || ! str_ends_with(rtrim((string) $tail), '%%EOF')) {
                $fail('Isi berkas harus berupa PDF yang valid.');
            }
        }];

        return [
            'expected_attempt' => ['required', 'integer', 'min:0'],
            'outcome' => $isMinor ? ['required', Rule::in(['no_changes', 'improvement'])] : ['prohibited'],
            'activity_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$obligation->cycle->anchor_on->toDateString(), 'before_or_equal:'.now(MonevObligation::TIMEZONE)->toDateString()],
            'notes' => ['nullable', 'string', 'max:10000'],
            'primary' => $pdf,
            'attachments' => ['sometimes', 'array', 'list', 'max:'.config('monev.max_attachments')],
            'attachments.*' => $pdf,
        ];
    }

    public function messages(): array
    {
        $fileLimit = config('monev.max_file_kib') / 1024;

        return [
            'outcome.required' => 'Pilih hasil kegiatan Monev Minor.',
            'outcome.in' => 'Hasil kegiatan Monev Minor tidak valid.',
            'outcome.prohibited' => 'Hasil kegiatan rekonstruksi ditentukan oleh kewajibannya.',
            'activity_on.required' => 'Tanggal pelaksanaan kegiatan wajib diisi.',
            'activity_on.date_format' => 'Gunakan tanggal kegiatan yang valid.',
            'activity_on.after_or_equal' => 'Tanggal kegiatan minimal tanggal acuan siklus.',
            'activity_on.before_or_equal' => 'Tanggal kegiatan tidak boleh melewati hari ini (WITA).',
            'primary.required' => 'Unggah laporan utama PDF.',
            'primary.uploaded' => 'Laporan utama gagal diunggah. Periksa ukuran berkas dan coba lagi.',
            'attachments.*.uploaded' => 'Lampiran gagal diunggah. Periksa ukuran berkas dan coba lagi.',
            'primary.mimes' => 'Laporan utama harus berupa PDF.',
            'attachments.*.mimes' => 'Lampiran harus berupa PDF.',
            'primary.file' => 'Laporan utama harus berupa berkas PDF.',
            'attachments.*.file' => 'Lampiran harus berupa berkas PDF.',
            'attachments.array' => 'Kirim lampiran sebagai daftar berkas.',
            'attachments.list' => 'Kirim lampiran sebagai daftar berkas.',
            'primary.max' => "Ukuran laporan utama maksimal {$fileLimit} MiB.",
            'attachments.*.max' => "Ukuran setiap lampiran maksimal {$fileLimit} MiB.",
            'attachments.max' => 'Jumlah lampiran maksimal '.config('monev.max_attachments').' berkas.',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $limit = config('monev.max_submission_kib');
            $files = [$this->file('primary'), ...$this->file('attachments', [])];
            if (array_sum(array_map(fn (UploadedFile $file): int => $file->getSize(), $files)) > $limit * 1024) {
                $validator->errors()->add('attachments', 'Total ukuran laporan dan lampiran maksimal '.($limit / 1024).' MiB.');
            }
        }];
    }
}
