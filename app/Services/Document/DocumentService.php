<?php

namespace App\Services\Document;

use App\Enums\DocumentVisibility;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Curriculum;
use App\Models\Document;
use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class DocumentService
{
    private const AUDIT_FIELDS = ['curriculum_id', 'document_type', 'title', 'file_name', 'file_type', 'file_size', 'uploaded_by', 'visibility'];

    public function authorize(User $actor, Curriculum $curriculum, ?Document $document = null, bool $mutating = false): void
    {
        Gate::forUser($actor)->authorize('access-role', UserRole::STUDY_PROGRAM_ADMIN->value);
        abort_unless($actor->study_program_id !== null && $actor->studyProgram !== null, 403);
        Gate::forUser($actor)->authorize($mutating ? 'update' : 'view', $curriculum);
        abort_if($document !== null && $document->curriculum_id !== $curriculum->id, 403);
    }

    public function listing(User $actor, Curriculum $curriculum): LengthAwarePaginator
    {
        $this->authorize($actor, $curriculum);

        return $curriculum->documents()->with('uploader:id,name')->latest('id')->paginate(15);
    }

    public function upload(User $actor, Curriculum $curriculum, string $title, UploadedFile $file, string $documentType = Document::CURRICULUM, DocumentVisibility $visibility = DocumentVisibility::INTERNAL, ?Document $replacement = null): Document
    {
        abort_unless($documentType === Document::CURRICULUM
            || ($documentType === Document::RATIFICATION_DECREE && $replacement === null), 422);
        abort_if($visibility === DocumentVisibility::LEGACY_PUBLIC || ($documentType !== Document::CURRICULUM && $visibility !== DocumentVisibility::INTERNAL), 422);
        $path = null;
        $cleanup = function () use (&$path): void {
            if ($path === null) {
                return;
            }
            try {
                if (! Storage::disk('documents')->delete($path)) {
                    throw new RuntimeException('Failed upload cleanup returned false.');
                }
            } catch (Throwable $cleanupException) {
                Log::error('Document upload cleanup failed.', ['path' => $path, 'exception' => $cleanupException]);
            }
            $path = null;
        };
        try {
            return DB::transaction(function () use ($actor, $curriculum, $title, $file, $documentType, $visibility, $replacement, &$path, $cleanup): Document {
                $actor = User::query()->sharedLock()->findOrFail($actor->id);
                if ($documentType === Document::CURRICULUM) {
                    StudyProgram::query()->lockForUpdate()->findOrFail($curriculum->study_program_id);
                }
                $curriculum = Curriculum::query()->lockForUpdate()->findOrFail($curriculum->id);
                $this->authorize($actor, $curriculum, null, true);
                if ($replacement !== null) {
                    $replacement = Document::query()->lockForUpdate()->findOrFail($replacement->id);
                    $this->authorizeClassification($actor, $curriculum, $replacement);
                }
                $hash = $documentType === Document::CURRICULUM ? hash_file('sha256', $file->getPathname()) : null;
                if ($hash === false) {
                    throw ValidationException::withMessages(['file' => 'Berkas PDF tidak dapat dibaca.']);
                }
                if ($visibility === DocumentVisibility::PUBLIC && $hash !== null) {
                    HistoricalDocumentService::assertNewPublicContent($curriculum->study_program_id, $hash);
                }
                $path = 'curricula/'.$curriculum->id.'/documents/'.Str::uuid().'.pdf';
                DB::afterRollBack($cleanup);
                try {
                    $stored = Storage::disk('documents')->putFileAs(dirname($path), $file, basename($path), ['visibility' => 'private']);
                    if ($stored === false) {
                        throw new RuntimeException('Document storage returned false.');
                    }
                } catch (Throwable $exception) {
                    report($exception);
                    throw ValidationException::withMessages([$documentType === Document::RATIFICATION_DECREE ? 'sk' : 'file' => 'Dokumen gagal disimpan. Silakan coba kembali.']);
                }

                $document = new Document([
                    'curriculum_id' => $curriculum->id,
                    'document_type' => $documentType,
                    'title' => $title,
                    'file_name' => $this->safeFilename($file->getClientOriginalName()),
                    'file_path' => $path,
                    'file_type' => $file->getMimeType(),
                    'file_size' => $file->getSize(),
                    'uploaded_by' => $actor->id,
                ]);
                $document->forceFill(['visibility' => $visibility, 'content_sha256' => $hash])->save();
                $this->audit($actor, $document, 'document.created', null, Arr::only($document->getAttributes(), self::AUDIT_FIELDS));
                if ($replacement !== null) {
                    $this->deleteLocked($actor, $replacement, replacing: true);
                }

                return $document;
            });
        } catch (Throwable $exception) {
            $cleanup();

            throw $exception;
        }
    }

    public function authorizeClassification(User $actor, Curriculum $curriculum, Document $document): void
    {
        $this->authorize($actor, $curriculum, $document, true);
        abort_unless($document->document_type === Document::CURRICULUM, 403);
    }

    public function classify(User $actor, Curriculum $curriculum, Document $document, DocumentVisibility $visibility): void
    {
        abort_if($visibility === DocumentVisibility::LEGACY_PUBLIC, 422);

        DB::transaction(function () use ($actor, $curriculum, $document, $visibility): void {
            $actor = User::query()->sharedLock()->findOrFail($actor->id);
            StudyProgram::query()->lockForUpdate()->findOrFail($curriculum->study_program_id);
            $curriculum = Curriculum::query()->lockForUpdate()->findOrFail($curriculum->id);
            $document = Document::query()->lockForUpdate()->findOrFail($document->id);
            $this->authorizeClassification($actor, $curriculum, $document);
            if ($visibility === DocumentVisibility::PUBLIC) {
                HistoricalDocumentService::assertPublicClassification($document);
            }
            if ($document->visibility !== $visibility) {
                $previous = $document->visibility?->value;
                $document->forceFill(['visibility' => $visibility])->save();
                $this->audit($actor, $document, 'document.visibility_changed', ['visibility' => $previous], ['visibility' => $visibility->value]);
            }
        }, 3);
    }

    public function copyForCurriculumUpdate(User $actor, Curriculum $source, Curriculum $draft, Document $document): void
    {
        $this->authorize($actor, $source, $document);
        $this->authorize($actor, $draft, null, true);
        abort_unless($draft->source_curriculum_id === $source->id && $document->document_type === Document::CURRICULUM, 403);
        if (! HistoricalDocumentService::unrestricted(Document::query())->whereKey($document->id)->exists()) {
            $this->audit($actor, $document, 'document.withdrawn_copy_omitted', null, ['draft_curriculum_id' => $draft->id]);

            return;
        }

        $disk = Storage::disk('documents');
        $path = 'curricula/'.$draft->id.'/documents/'.Str::uuid().'.pdf';
        try {
            if (! DocumentAccess::hasOwnedPath($document) || ! DocumentAccess::hasUnsharedPath($document)
                || ! $disk->exists($document->file_path) || $disk->exists($path)) {
                throw new RuntimeException('Invalid source or destination for curriculum document copy.');
            }
            Log::info('Curriculum update document copy started.', ['curriculum_id' => $draft->id, 'path' => $path]);
            DB::afterRollBack(function () use ($disk, $path): void {
                try {
                    if (! $disk->delete($path)) {
                        throw new RuntimeException('Document copy cleanup returned false.');
                    }
                } catch (Throwable $exception) {
                    Log::error('Curriculum update document cleanup failed.', ['path' => $path, 'exception' => $exception]);
                }
            });

            if (! $disk->copy($document->file_path, $path)) {
                throw new RuntimeException('Curriculum document copy returned false.');
            }
        } catch (Throwable $exception) {
            report($exception);
            throw ValidationException::withMessages(['update' => 'Dokumen kurikulum sumber gagal disalin. Periksa ketersediaan dokumen atau hubungi Admin Universitas.']);
        }

        $copy = $draft->documents()->make($document->only(['document_type', 'title', 'file_name', 'file_type', 'file_size']));
        $copy->forceFill([
            'file_path' => $path, 'uploaded_by' => $actor->id, 'copied_for_update' => true,
            'copied_from_id' => $document->id, 'copy_root_id' => $document->copy_root_id ?? $document->id,
            'content_sha256' => $this->pdfSha256($path),
            'visibility' => $document->visibility === DocumentVisibility::LEGACY_PUBLIC ? null : $document->visibility,
        ])->save();
    }

    public function download(User $actor, Curriculum $curriculum, Document $document): StreamedResponse
    {
        $this->authorize($actor, $curriculum, $document);

        return $this->streamDocument($document);
    }

    public function downloadForPublication(User $actor, Curriculum $curriculum, Document $document): StreamedResponse
    {
        Gate::forUser($actor)->authorize('access-role', UserRole::UNIVERSITY_ADMIN->value);
        Gate::forUser($actor)->authorize('view', $curriculum);
        abort_unless($document->curriculum_id === $curriculum->id, 403);

        return $this->streamDocument($document);
    }

    public function downloadForReview(User $actor, Curriculum $curriculum, Document $document): StreamedResponse
    {
        Gate::forUser($actor)->authorize('access-role', UserRole::HEAD_OF_STUDY_PROGRAM->value);
        abort_unless($actor->study_program_id !== null && $actor->studyProgram !== null, 403);
        Gate::forUser($actor)->authorize('review', $curriculum);
        abort_unless($document->curriculum_id === $curriculum->id, 403);

        return $this->streamDocument($document);
    }

    public function downloadForPublic(StudyProgram $studyProgram, Curriculum $curriculum, Document $document): StreamedResponse
    {
        $this->authorizePublicPdf($studyProgram, $curriculum, $document);

        return $this->streamDocument($document);
    }

    public function authorizePublicPdf(StudyProgram $studyProgram, Curriculum $curriculum, Document $document): void
    {
        abort_unless($document->curriculum_id === $curriculum->id
            && DocumentAccess::publicPdfs(Document::query())->whereKey($document->id)
                ->whereHas('curriculum', fn ($versions) => $versions->where('study_program_id', $studyProgram->id))->exists(), 404);
    }

    public function downloadForRepository(User $actor, Curriculum $curriculum, Document $document): StreamedResponse
    {
        $this->authorizeRepositoryDocument($actor, $curriculum, $document);

        return $this->streamDocument($document);
    }

    public function authorizeRepositoryDocument(User $actor, Curriculum $curriculum, Document $document): void
    {
        abort_unless($document->curriculum_id === $curriculum->id
            && DocumentAccess::internalDocuments(Document::query(), $actor)->whereKey($document->id)->exists(), 403);
    }

    public function hasLocalCurriculumPdf(Document $document): bool
    {
        if ($document->document_type !== Document::CURRICULUM || ! DocumentAccess::hasOwnedPath($document)) {
            return false;
        }

        return $this->canReadPdf($document->file_path);
    }

    private function streamDocument(Document $document): StreamedResponse
    {
        abort_unless(in_array($document->document_type, [Document::CURRICULUM, Document::RATIFICATION_DECREE], true)
            && DocumentAccess::hasOwnedPath($document), 404);

        return $this->streamFile($document->file_path, $document->file_name);
    }

    public function canReadPdf(string $path, ?int $expectedSize = null): bool
    {
        $stream = $this->openPdf($path, $expectedSize);
        if (! is_resource($stream)) {
            return false;
        }

        fclose($stream);

        return true;
    }

    public function pdfSha256(string $path, bool $requireSignature = false): ?string
    {
        $stream = $this->openPdf($path);
        if (! is_resource($stream)) {
            return null;
        }

        try {
            if ($requireSignature && (preg_match('/\A%PDF-\d\.\d[\r\n]/', (string) fread($stream, 9)) !== 1 || ! rewind($stream))) {
                return null;
            }
            $hash = hash_init('sha256');
            $read = hash_update_stream($hash, $stream);

            return $read === fstat($stream)['size'] ? hash_final($hash) : null;
        } finally {
            fclose($stream);
        }
    }

    public function streamFile(string $path, string $filename, bool $inline = false, ?int $expectedSize = null): StreamedResponse
    {
        $headers = [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'Accept-Ranges' => 'none',
        ];

        $stream = $this->openPdf($path, $expectedSize);
        abort_unless(is_resource($stream), 404);

        if ($inline) {
            $headers += [
                'Content-Length' => (string) fstat($stream)['size'],
                'Content-Security-Policy' => "frame-ancestors 'self'",
                'X-Frame-Options' => 'SAMEORIGIN',
            ];
        }
        $disposition = $inline ? 'inline' : 'attachment';
        if (request()->isMethod('HEAD')) {
            fclose($stream);

            return response()->streamDownload(static function (): void {}, $this->safeFilename($filename), $headers, $disposition);
        }

        return response()->streamDownload(function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, $this->safeFilename($filename), $headers, $disposition);
    }

    /** @return resource|null */
    private function openPdf(string $path, ?int $expectedSize = null): mixed
    {
        try {
            $disk = Storage::disk('documents');
            $root = realpath($disk->path(''));
            $file = realpath($disk->path($path));
            if ($root === false || $file === false || ! is_file($file)
                || str_replace('\\', '/', $file) !== str_replace('\\', '/', $root).'/'.$path) {
                return null;
            }

            $stream = $disk->readStream($path);
            if (is_resource($stream) && ($expectedSize === null || fstat($stream)['size'] === $expectedSize)) {
                return $stream;
            }
            if (is_resource($stream)) {
                fclose($stream);
            }
        } catch (Throwable $exception) {
            report($exception);
        }

        return null;
    }

    public function delete(User $actor, Curriculum $curriculum, Document $document): void
    {
        DB::transaction(function () use ($actor, $curriculum, $document): void {
            $actor = User::query()->sharedLock()->findOrFail($actor->id);
            StudyProgram::query()->lockForUpdate()->findOrFail($curriculum->study_program_id);
            $curriculum = Curriculum::query()->lockForUpdate()->findOrFail($curriculum->id);
            $document = Document::query()->lockForUpdate()->findOrFail($document->id);
            $this->authorize($actor, $curriculum, $document, true);
            $this->deleteLocked($actor, $document);
        });
    }

    private function deleteLocked(User $actor, Document $document, bool $replacing = false): void
    {
        abort_unless(DocumentAccess::hasOwnedPath($document), 404);
        abort_unless(DocumentAccess::hasUnsharedPath($document), 409);
        $old = Arr::only($document->getAttributes(), self::AUDIT_FIELDS);
        $document->delete();
        $this->audit($actor, $document, 'document.deleted', $old, null);

        DB::afterCommit(function () use ($document, $replacing): void {
            try {
                if (! Storage::disk('documents')->delete($document->file_path)) {
                    throw new RuntimeException('Document deletion returned false.');
                }
            } catch (Throwable $exception) {
                Log::error('Document post-commit cleanup failed.', [
                    'document_id' => $document->id, 'path' => $document->file_path, 'exception' => $exception,
                ]);
                if ($replacing) {
                    return;
                }
                throw ValidationException::withMessages([
                    'document' => 'Data dokumen telah dihapus, tetapi pembersihan file belum berhasil. Hubungi administrator.',
                ]);
            }
        });
    }

    public function safeFilename(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[\x00-\x1F\x7F<>:"|?*%]/u', '', $name) ?? '';
        $name = trim(pathinfo($name, PATHINFO_FILENAME), ". \t");
        $name = mb_substr($name, 0, 240);

        return ($name !== '' ? $name : 'dokumen').'.pdf';
    }

    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    private function audit(User $actor, Document $document, string $action, ?array $old, ?array $new): void
    {
        AuditLog::create([
            'user_id' => $actor->id, 'action' => $action, 'entity_type' => Document::class,
            'entity_id' => $document->id, 'old_values' => $old, 'new_values' => $new,
            'ip_address' => request()->ip(), 'user_agent' => request()->userAgent(), 'created_at' => now(),
        ]);
    }
}
