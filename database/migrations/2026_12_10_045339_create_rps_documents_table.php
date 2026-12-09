<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('rps_documents')) {
            $this->resumeInterruptedCreate();

            return;
        }

        Schema::create('rps_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('curriculum_course_id')->unique()->constrained()->restrictOnDelete();
            $table->enum('visibility', ['internal', 'public'])->default('internal')->index();
            $table->string('file_path', 150)->unique();
            $table->string('file_name');
            $table->string('file_type', 100);
            $table->unsignedInteger('file_size');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    private function resumeInterruptedCreate(): void
    {
        $columns = ['id', 'curriculum_course_id', 'visibility', 'file_path', 'file_name', 'file_type', 'file_size', 'uploaded_by', 'created_at', 'updated_at'];
        if (Schema::getColumnListing('rps_documents') !== $columns
            || DB::table('rps_documents')->exists()) {
            throw new RuntimeException('An unexpected or populated RPS table needs manual migration recovery.');
        }

        // MySQL and MariaDB commit CREATE TABLE and its constraint statements separately.
        if (! Schema::hasIndex('rps_documents', ['curriculum_course_id'], 'unique')) {
            Schema::table('rps_documents', fn (Blueprint $table) => $table->unique('curriculum_course_id'));
        }
        if (! Schema::hasIndex('rps_documents', ['visibility'])) {
            Schema::table('rps_documents', fn (Blueprint $table) => $table->index('visibility'));
        }
        if (! Schema::hasIndex('rps_documents', ['file_path'], 'unique')) {
            Schema::table('rps_documents', fn (Blueprint $table) => $table->unique('file_path'));
        }
        $foreignKeys = collect(Schema::getForeignKeys('rps_documents'))->keyBy(fn (array $key): string => implode(',', $key['columns']));
        if (! $foreignKeys->has('curriculum_course_id')) {
            Schema::table('rps_documents', fn (Blueprint $table) => $table->foreign('curriculum_course_id')->references('id')->on('curriculum_courses')->restrictOnDelete());
        }
        if (! $foreignKeys->has('uploaded_by')) {
            Schema::table('rps_documents', fn (Blueprint $table) => $table->foreign('uploaded_by')->references('id')->on('users')->nullOnDelete());
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('rps_documents');
    }
};
