<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MySQL and MariaDB may commit the column addition before the backfill.
        if (! Schema::hasColumn('documents', 'visibility')) {
            Schema::table('documents', function (Blueprint $table): void {
                $table->enum('visibility', ['internal', 'public', 'legacy_public'])->nullable();
            });
        }
        if (! Schema::hasIndex('documents', 'documents_file_path_index')) {
            Schema::table('documents', function (Blueprint $table): void {
                $table->index('file_path');
            });
        }

        DB::transaction(function (): void {
            DB::table('documents')->whereNull('visibility')->where('document_type', 'ratification_decree')
                ->update(['visibility' => 'internal']);

            DB::table('documents')
                ->join('curricula', 'curricula.id', '=', 'documents.curriculum_id')
                ->join('study_programs', 'study_programs.id', '=', 'curricula.study_program_id')
                ->join('faculties', 'faculties.id', '=', 'study_programs.faculty_id')
                ->whereNull('documents.visibility')->where('documents.document_type', 'curriculum')
                ->whereNotExists(fn ($other) => $other->selectRaw('1')->from('documents as other_documents')
                    ->whereColumn('other_documents.file_path', 'documents.file_path')->whereColumn('other_documents.id', '<>', 'documents.id'))
                ->where('study_programs.is_active', true)->where('faculties.is_active', true)
                ->where(fn ($query) => $query->where('curricula.status', 'published')
                    ->orWhere(fn ($archives) => $archives->where('curricula.status', 'archived')->whereNotNull('curricula.published_at')))
                ->select(['documents.id', 'documents.curriculum_id', 'documents.file_path'])
                ->chunkById(500, function ($documents): void {
                    $eligible = $documents->filter(fn ($document): bool => preg_match(
                        '~\Acurricula/'.$document->curriculum_id.'/documents/[a-f0-9-]{36}\.pdf\z~D', $document->file_path
                    ) === 1);

                    DB::table('documents')->whereNull('visibility')->whereIn('id', $eligible->pluck('id'))
                        ->update(['visibility' => 'legacy_public']);
                }, 'documents.id', 'id');
        });
    }

    public function down(): void
    {
        if (Schema::hasIndex('documents', 'documents_file_path_index')) {
            Schema::table('documents', function (Blueprint $table): void {
                $table->dropIndex(['file_path']);
            });
        }
        if (Schema::hasColumn('documents', 'visibility')) {
            Schema::table('documents', function (Blueprint $table): void {
                $table->dropColumn('visibility');
            });
        }
    }
};
