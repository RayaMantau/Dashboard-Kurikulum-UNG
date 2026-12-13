<?php

namespace App\Services\Document;

use App\Enums\DocumentVisibility;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Curriculum;
use App\Models\CurriculumCourse;
use App\Models\Document;
use App\Models\Faculty;
use App\Models\RpsDocument;
use App\Models\StudyProgram;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class HistoricalDocumentService
{
    public function __construct(private DocumentService $documents) {}

    public static function unrestricted(Builder $query): Builder
    {
        $ordinary = $query->getModel() instanceof Document;
        $table = $query->getModel()->getTable();
        $program = DB::table('curricula')->select('curricula.study_program_id');
        if ($ordinary) {
            $program->whereColumn('curricula.id', 'documents.curriculum_id');
        } else {
            $program->join('curriculum_courses', 'curriculum_courses.curriculum_id', '=', 'curricula.id')
                ->whereColumn('curriculum_courses.id', 'rps_documents.curriculum_course_id');
        }

        return $query->whereNotExists(fn (QueryBuilder $withdrawals) => $withdrawals->selectRaw('1')
            ->from('document_withdrawals')
            ->where(fn (QueryBuilder $match) => $match
                ->where(fn (QueryBuilder $lineage) => $lineage->where('document_type', $ordinary ? Document::CURRICULUM : RpsDocument::TYPE)
                    ->where(fn (QueryBuilder $identity) => $identity->whereColumn('document_id', $table.'.id')
                        ->orWhereRaw('copy_root_id = COALESCE('.$table.'.copy_root_id, '.$table.'.id)')))
                ->orWhere(fn (QueryBuilder $sameBytes) => $sameBytes->whereColumn('content_sha256', $table.'.content_sha256')
                    ->where('study_program_id', '=', $program))));
    }

    public static function assertNewPublicContent(int $programId, string $hash): void
    {
        if (DB::table('document_withdrawals')->where('study_program_id', $programId)
            ->where('content_sha256', $hash)->exists()) {
            throw ValidationException::withMessages(['visibility' => 'Berkas ini sama dengan bukti yang telah ditarik. Unggah dokumen yang telah dikoreksi.']);
        }
    }

    public static function assertPublicClassification(Document|RpsDocument $document): void
    {
        if (! self::unrestricted($document->newQuery())->whereKey($document->id)->exists()) {
            throw ValidationException::withMessages(['visibility' => 'Bukti yang telah ditarik tidak dapat dipublikasikan kembali.']);
        }
    }

    public static function legacyCandidates(Builder $query): Builder
    {
        return self::unrestricted($query)->where('documents.document_type', Document::CURRICULUM)
            ->whereNull('documents.visibility')->whereHas('curriculum', fn (Builder $versions) => DocumentAccess::publicCurricula($versions)
            ->whereNotNull('published_at'));
    }

    public function classify(User $actor, Curriculum $curriculum, Document $document, DocumentVisibility $decision, string $reason): void
    {
        abort_unless(in_array($decision, [DocumentVisibility::PUBLIC, DocumentVisibility::INTERNAL], true), 422);
        $this->withLockedWorkspace($actor, $curriculum, $reason, function (User $actor, Curriculum $curriculum, string $reason) use ($document, $decision): void {
            $document = $curriculum->documents()->lockForUpdate()->findOrFail($document->id);
            abort_unless(self::legacyCandidates(Document::query())->whereKey($document->id)->exists(), 409,
                'Dokumen ini tidak memenuhi syarat pemeriksaan klasifikasi historis.');
            $hash = null;
            if ($decision === DocumentVisibility::PUBLIC) {
                abort_unless(DocumentAccess::hasOwnedPath($document) && DocumentAccess::hasUnsharedPath($document)
                    && $document->file_type === 'application/pdf', 409, 'Kepemilikan atau jenis berkas perlu diperiksa.');
                $hash = $this->documents->pdfSha256($document->file_path, requireSignature: true);
                abort_if($hash === null, 409, 'Berkas PDF historis belum tersedia.');
                self::assertNewPublicContent($curriculum->study_program_id, $hash);
            }
            $document->forceFill(['visibility' => $decision, 'content_sha256' => $hash ?? $document->content_sha256])->save();
            $this->audit($actor, $curriculum, $document, 'document.legacy_classified', [
                'visibility' => $decision->value, 'reason' => $reason,
            ], ['visibility' => null]);
        });
    }

    public function withdraw(User $actor, Curriculum $curriculum, Document|RpsDocument $document, string $reason, ?CurriculumCourse $assignment = null): void
    {
        $this->withLockedWorkspace($actor, $curriculum, $reason, function (User $actor, Curriculum $curriculum, string $reason) use ($document, $assignment): void {
            if ($document instanceof Document) {
                $document = $curriculum->documents()->lockForUpdate()->findOrFail($document->id);
                abort_unless(DocumentAccess::publicPdfs(Document::query())->whereKey($document->id)->exists(), 409,
                    'Dokumen sudah ditarik atau tidak memenuhi syarat akses publik.');
                $type = Document::CURRICULUM;
            } else {
                abort_if($assignment === null, 404);
                $assignment = $curriculum->curriculumCourses()->lockForUpdate()->findOrFail($assignment->id);
                $document = $assignment->rpsDocument()->lockForUpdate()->findOrFail($document->id);
                abort_unless(RpsAccess::publicDocuments(RpsDocument::query())->whereKey($document->id)->exists(), 409,
                    'RPS sudah ditarik atau tidak memenuhi syarat akses publik.');
                $type = RpsDocument::TYPE;
            }

            $hash = $document->content_sha256 ?? $this->documents->pdfSha256($document->file_path);
            if ($hash !== null) {
                $this->identifyLegacyCopies($curriculum->study_program_id, $hash);
            }
            $context = [
                'document_type' => $type, 'document_id' => $document->id,
                'study_program_id' => $curriculum->study_program_id, 'curriculum_id' => $curriculum->id,
                'curriculum_course_id' => $assignment?->id, 'withdrawn_by' => $actor->id,
                'copy_root_id' => $document->copy_root_id ?? $document->id,
                'content_sha256' => $hash, 'reason' => $reason, 'withdrawn_at' => now(),
            ];
            $withdrawal = DB::table('document_withdrawals')->insertGetId($context);
            $this->audit($actor, $curriculum, $document, 'document.public_access_withdrawn', $context + ['withdrawal_id' => $withdrawal]);
        });
    }

    private function identifyLegacyCopies(int $programId, string $hash): void
    {
        $inProgram = fn (Builder $versions) => $versions->where('study_program_id', $programId);
        $registries = [
            Document::query()->where('document_type', Document::CURRICULUM)->whereHas('curriculum', $inProgram),
            RpsDocument::query()->whereHas('assignment.curriculum', $inProgram),
        ];
        foreach ($registries as $registry) {
            $registry->whereNull('content_sha256')->chunkById(100, function ($candidates) use ($hash): void {
                foreach ($candidates as $candidate) {
                    $owned = $candidate instanceof Document
                        ? DocumentAccess::hasOwnedPath($candidate) && DocumentAccess::hasUnsharedPath($candidate)
                        : RpsAccess::available($candidate);
                    if ($owned && $this->documents->pdfSha256($candidate->file_path) === $hash) {
                        $candidate->newQuery()->whereKey($candidate->id)->toBase()->update(['content_sha256' => $hash]);
                    }
                }
            });
        }
    }

    private function withLockedWorkspace(User $actor, Curriculum $curriculum, string $reason, Closure $operation): void
    {
        DB::transaction(function () use ($actor, $curriculum, $reason, $operation): void {
            $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
            abort_unless($actor->is_active && $actor->role === UserRole::UNIVERSITY_ADMIN, 403);
            $reason = trim($reason);
            if ($reason === '' || mb_strlen($reason) > 10000) {
                throw ValidationException::withMessages(['reason' => 'Alasan wajib diisi dan maksimal 10.000 karakter.']);
            }
            $program = StudyProgram::query()->lockForUpdate()->findOrFail($curriculum->study_program_id);
            $faculty = Faculty::query()->sharedLock()->findOrFail($program->faculty_id);
            abort_unless($program->is_active && $faculty->is_active, 409, 'Program Studi atau Fakultas tidak aktif.');
            $curriculum = $program->curricula()->lockForUpdate()->findOrFail($curriculum->id);
            $operation($actor, $curriculum, $reason);
        }, 3);
    }

    /**
     * @param  array<string, mixed>  $context
     * @param  array<string, mixed>|null  $previous
     */
    private function audit(User $actor, Curriculum $curriculum, Document|RpsDocument $document, string $action, array $context, ?array $previous = null): void
    {
        AuditLog::create([
            'user_id' => $actor->id, 'action' => $action, 'entity_type' => $document::class, 'entity_id' => $document->id,
            'old_values' => $previous, 'new_values' => $context + ['curriculum_id' => $curriculum->id],
            'ip_address' => request()->ip(), 'user_agent' => request()->userAgent(), 'created_at' => now(),
        ]);
    }
}
