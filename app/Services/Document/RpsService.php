<?php

namespace App\Services\Document;

use App\Enums\DocumentVisibility;
use App\Models\AuditLog;
use App\Models\Curriculum;
use App\Models\CurriculumCourse;
use App\Models\Faculty;
use App\Models\RpsDocument;
use App\Models\StudyProgram;
use App\Models\User;
use App\Services\Curriculum\CurriculumCourseService;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class RpsService
{
    public const MAX_KIB = 10240;

    public const MAX_BYTES = self::MAX_KIB * 1024;

    public function __construct(private DocumentService $documents) {}

    public function authorize(User $actor, Curriculum $curriculum, CurriculumCourse $assignment, ?RpsDocument $document = null): void
    {
        app(CurriculumCourseService::class)->authorize($actor, $curriculum, $assignment, true);
        abort_unless(RpsAccess::validForWrite(CurriculumCourse::query())->whereKey($assignment->id)->exists(), 404);
        abort_if($document !== null && $document->curriculum_course_id !== $assignment->id, 404);
    }

    public function upload(User $actor, Curriculum $curriculum, CurriculumCourse $assignment, ?RpsDocument $target, UploadedFile $file, DocumentVisibility $visibility): void
    {
        $this->requireVisibility($visibility);
        $size = $file->getSize();
        $mime = $file->getMimeType();
        $stream = fopen($file->getPathname(), 'rb');
        try {
            if ($size > self::MAX_BYTES || $mime !== 'application/pdf' || ! $this->validPdf($stream, $size)) {
                throw ValidationException::withMessages(['file' => 'Pilih berkas RPS PDF yang valid dengan ukuran maksimal 10 MiB.']);
            }

            $this->mutate($actor, $curriculum, $assignment, $target, function (User $actor, CurriculumCourse $assignment, ?RpsDocument $current) use ($target, $stream, $size, $mime, $file, $visibility): void {
                if ($target === null && $current !== null) {
                    throw ValidationException::withMessages(['file' => 'RPS sudah tersedia. Muat ulang halaman untuk menggantinya.']);
                }

                $hash = hash_file('sha256', $file->getPathname());
                if ($hash === false) {
                    throw ValidationException::withMessages(['file' => 'Berkas PDF tidak dapat dibaca.']);
                }
                if ($visibility === DocumentVisibility::PUBLIC) {
                    HistoricalDocumentService::assertNewPublicContent($assignment->curriculum->study_program_id, $hash);
                }
                $path = $this->store($assignment, $stream, $size, 'file', 'RPS gagal disimpan. Silakan coba kembali.');
                $previous = $current?->getAttributes();
                $current?->delete();
                $document = $assignment->rpsDocument()->make([
                    'visibility' => $visibility,
                    'file_path' => $path,
                    'file_name' => $this->documents->safeFilename($file->getClientOriginalName()),
                    'file_type' => $mime,
                    'file_size' => $size,
                    'uploaded_by' => $actor->id,
                ]);
                $document->forceFill(['content_sha256' => $hash])->save();

                $this->audit($actor, $assignment, $document, $current ? 'rps.replaced' : 'rps.uploaded', $previous,
                    $document->getAttributes() + ['replaced_rps_id' => $current?->id]);
            });
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    public function classify(User $actor, Curriculum $curriculum, CurriculumCourse $assignment, RpsDocument $target, DocumentVisibility $visibility): void
    {
        $this->requireVisibility($visibility);
        $this->mutate($actor, $curriculum, $assignment, $target, function (User $actor, CurriculumCourse $assignment, RpsDocument $document) use ($visibility): void {
            if ($visibility === DocumentVisibility::PUBLIC) {
                HistoricalDocumentService::assertPublicClassification($document);
            }
            if ($document->visibility !== $visibility) {
                $old = $document->visibility->value;
                $document->update(['visibility' => $visibility]);
                $this->audit($actor, $assignment, $document, 'rps.visibility_changed', ['visibility' => $old], ['visibility' => $visibility->value]);
            }
        });
    }

    public function remove(User $actor, Curriculum $curriculum, CurriculumCourse $assignment, RpsDocument $target): void
    {
        $this->mutate($actor, $curriculum, $assignment, $target, function (User $actor, CurriculumCourse $assignment, RpsDocument $document): void {
            $this->removeLocked($actor, $assignment, $document);
        });
    }

    public function removeForAssignmentDeletion(User $actor, Curriculum $curriculum, CurriculumCourse $assignment): void
    {
        $document = $assignment->rpsDocument()->lockForUpdate()->first();
        if ($document !== null) {
            $this->authorize($actor, $curriculum, $assignment, $document);
            $this->removeLocked($actor, $assignment, $document);
        }
    }

    public function copyForCurriculumUpdate(User $actor, CurriculumCourse $source, CurriculumCourse $destination, RpsDocument $document): void
    {
        $key = 'update';
        $message = 'RPS sumber gagal disalin. Periksa berkas pada kurikulum sumber atau hubungi Admin Universitas.';
        $stream = null;
        try {
            $curriculum = $destination->curriculum;
            if ($document->curriculum_course_id !== $source->id || $curriculum->source_curriculum_id !== $source->curriculum_id
                || $source->course_id !== $destination->course_id
                || ! RpsAccess::owned(RpsDocument::query())->whereKey($document->id)->exists()
                || ! RpsAccess::validForWrite(CurriculumCourse::query())->whereKey($destination->id)->exists()) {
                throw new RuntimeException('Invalid source or destination for RPS copy.');
            }
            if (! HistoricalDocumentService::unrestricted(RpsDocument::query())->whereKey($document->id)->exists()) {
                $this->audit($actor, $source, $document, 'rps.withdrawn_copy_omitted', null, ['draft_curriculum_id' => $curriculum->id]);

                return;
            }
            if (! RpsAccess::available($document)) {
                throw new RuntimeException('Source RPS PDF is unavailable.');
            }
            $stream = Storage::disk('documents')->readStream($document->file_path);
            if (! $this->validPdf($stream, $document->file_size)) {
                throw new RuntimeException('Source RPS PDF is invalid.');
            }
            $path = $this->store($destination, $stream, $document->file_size, $key, $message);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);
            throw ValidationException::withMessages([$key => $message]);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        $copy = $destination->rpsDocument()->make($document->only(['visibility', 'file_name', 'file_type', 'file_size']) + [
            'file_path' => $path, 'uploaded_by' => $actor->id,
        ]);
        $copy->forceFill([
            'copied_from_id' => $document->id, 'copy_root_id' => $document->copy_root_id ?? $document->id,
            'content_sha256' => $this->documents->pdfSha256($path),
        ])->save();
        $this->audit($actor, $destination, $copy, 'rps.cloned', null, [
            'source_rps_id' => $document->id, 'source_assignment_id' => $source->id,
            'source_curriculum_id' => $source->curriculum_id, 'file_path' => $path,
        ]);
    }

    private function mutate(User $actor, Curriculum $curriculum, CurriculumCourse $assignment, ?RpsDocument $target, Closure $operation): void
    {
        DB::transaction(function () use ($actor, $curriculum, $assignment, $target, $operation): void {
            $actor = User::query()->sharedLock()->findOrFail($actor->id);
            $program = StudyProgram::query()->lockForUpdate()->findOrFail($curriculum->study_program_id);
            $faculty = Faculty::query()->sharedLock()->findOrFail($program->faculty_id);
            abort_unless($program->is_active && $faculty->is_active, 403);
            $curriculum = $program->curricula()->lockForUpdate()->findOrFail($curriculum->id);
            $assignment = $curriculum->curriculumCourses()->lockForUpdate()->findOrFail($assignment->id);
            $assignment->setRelation('curriculum', $curriculum);
            $actor->setRelation('studyProgram', $actor->study_program_id === $program->id ? $program : null);
            $this->authorize($actor, $curriculum, $assignment, $target);
            $current = $assignment->rpsDocument()->lockForUpdate()->first();
            abort_if($target !== null && $current?->id !== $target->id, 404);
            if ($current !== null) {
                $this->requireOwned($current);
            }
            $operation($actor, $assignment, $current);
        }, 3);
    }

    private function requireVisibility(DocumentVisibility $visibility): void
    {
        abort_if($visibility === DocumentVisibility::LEGACY_PUBLIC, 422);
    }

    private function requireOwned(RpsDocument $document): void
    {
        abort_unless(RpsAccess::owned(RpsDocument::query())->whereKey($document->id)->exists(), 409,
            'Data RPS perlu diperiksa oleh Admin Universitas.');
    }

    private function removeLocked(User $actor, CurriculumCourse $assignment, RpsDocument $document): void
    {
        $this->requireOwned($document);
        $old = $document->getAttributes();
        $document->delete();
        $this->audit($actor, $assignment, $document, 'rps.removed', $old, null);
    }

    /** @param resource|false|null $stream */
    private function validPdf(mixed $stream, int $size): bool
    {
        return is_resource($stream) && rewind($stream)
            && preg_match('/\A%PDF-\d\.\d[\r\n]/', (string) fread($stream, 9)) === 1
            && fseek($stream, max(0, $size - 1024)) === 0
            && str_ends_with(rtrim((string) stream_get_contents($stream, 1024)), '%%EOF')
            && rewind($stream);
    }

    /** @param resource $stream */
    private function store(CurriculumCourse $assignment, mixed $stream, int $size, string $key, string $message): string
    {
        $disk = Storage::disk('documents');
        $path = 'rps/'.$assignment->id.'/'.Str::uuid().'.pdf';

        try {
            if (! rewind($stream) || $disk->exists($path) || RpsDocument::query()->where('file_path', $path)->exists()) {
                throw new RuntimeException('Invalid RPS storage destination.');
            }
            Log::info('RPS write started.', ['assignment_id' => $assignment->id, 'path' => $path]);
            DB::afterRollBack(static function () use ($disk, $path): void {
                try {
                    if (! RpsDocument::query()->where('file_path', $path)->exists()
                        && $disk->fileExists($path) && ! $disk->delete($path)) {
                        throw new RuntimeException('RPS rollback cleanup returned false.');
                    }
                } catch (Throwable $exception) {
                    Log::error('RPS rollback cleanup failed.', ['path' => $path, 'exception' => $exception]);
                }
            });
            if (! $disk->writeStream($path, $stream, ['visibility' => 'private']) || $disk->size($path) !== $size) {
                throw new RuntimeException('RPS write failed or was incomplete.');
            }
        } catch (Throwable $exception) {
            report($exception);
            throw ValidationException::withMessages([$key => $message]);
        }

        return $path;
    }

    /** @param array<string, mixed>|null $old
     *  @param array<string, mixed>|null $new */
    private function audit(User $actor, CurriculumCourse $assignment, RpsDocument $document, string $action, ?array $old, ?array $new): void
    {
        $context = ['curriculum_id' => $assignment->curriculum_id, 'curriculum_course_id' => $assignment->id];
        AuditLog::create([
            'user_id' => $actor->id, 'action' => $action, 'entity_type' => RpsDocument::class, 'entity_id' => $document->id,
            'old_values' => $old === null ? null : $context + $old, 'new_values' => $new === null ? null : $context + $new,
            'ip_address' => request()->ip(), 'user_agent' => request()->userAgent(), 'created_at' => now(),
        ]);
    }
}
