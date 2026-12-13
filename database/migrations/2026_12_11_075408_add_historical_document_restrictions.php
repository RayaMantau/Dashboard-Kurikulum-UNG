<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['documents', 'rps_documents'] as $name) {
            foreach (['content_sha256', 'copied_from_id', 'copy_root_id'] as $column) {
                if (! Schema::hasColumn($name, $column)) {
                    Schema::table($name, function (Blueprint $table) use ($column): void {
                        if ($column === 'content_sha256') {
                            $table->char($column, 64)->nullable();
                        } else {
                            $table->unsignedBigInteger($column)->nullable();
                        }
                    });
                }
            }
        }

        $sqlite = DB::getDriverName() === 'sqlite';
        $references = [
            'study_program_id' => 'study_programs', 'curriculum_id' => 'curricula',
            'curriculum_course_id' => 'curriculum_courses', 'withdrawn_by' => 'users',
        ];
        if (! Schema::hasTable('document_withdrawals')) {
            Schema::create('document_withdrawals', function (Blueprint $table) use ($sqlite, $references): void {
                $table->id();
                $table->enum('document_type', ['curriculum', 'rps']);
                $table->unsignedBigInteger('document_id');
                foreach ($references as $column => $parent) {
                    $table->foreignId($column)->nullable($column === 'curriculum_course_id');
                    if ($sqlite) {
                        $table->foreign($column)->references('id')->on($parent)->restrictOnDelete();
                    }
                }
                $table->unsignedBigInteger('copy_root_id');
                $table->char('content_sha256', 64)->nullable();
                $table->text('reason');
                $table->timestamp('withdrawn_at');
            });
        }
        if (! Schema::hasIndex('document_withdrawals', 'withdrawals_document_unique')) {
            Schema::table('document_withdrawals', fn (Blueprint $table) => $table->unique(['document_type', 'document_id'], 'withdrawals_document_unique'));
        }
        foreach (['withdrawals_copy_root_index' => ['document_type', 'copy_root_id'], 'withdrawals_content_index' => ['study_program_id', 'content_sha256']] as $index => $columns) {
            if (! Schema::hasIndex('document_withdrawals', $index)) {
                Schema::table('document_withdrawals', fn (Blueprint $table) => $table->index($columns, $index));
            }
        }
        if (! $sqlite) {
            foreach ($references as $column => $parent) {
                if (! Schema::hasForeignKey('document_withdrawals', [$column])) {
                    Schema::table('document_withdrawals', fn (Blueprint $table) => $table->foreign($column)->references('id')->on($parent)->restrictOnDelete());
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('document_withdrawals');
        foreach (['documents', 'rps_documents'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn(['content_sha256', 'copied_from_id', 'copy_root_id']));
        }
    }
};
