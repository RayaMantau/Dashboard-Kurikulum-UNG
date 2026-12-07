<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->create('monev_report_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('monev_obligation_id');
            $table->unsignedInteger('attempt_number');
            $table->foreignId('submitted_by');
            $table->timestamp('submitted_at');
            $table->date('activity_on');
            $table->enum('outcome', ['no_changes', 'improvement', 'reconstruction']);
            $table->text('notes')->nullable();
        }, [
            'monev_attempt_number_unique' => ['monev_obligation_id', 'attempt_number'],
            'monev_attempt_obligation_unique' => ['monev_obligation_id', 'id'],
        ], [
            'monev_attempt_obligation_fk' => [['monev_obligation_id'], 'monev_obligations', ['id'], 'restrict'],
            'monev_attempt_submitter_fk' => [['submitted_by'], 'users', ['id'], 'restrict'],
        ]);

        $this->create('monev_report_files', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('monev_report_attempt_id');
            $table->unsignedTinyInteger('position');
            $table->string('original_name');
            $table->string('path');
            $table->string('mime_type', 32);
            $table->unsignedInteger('size_bytes');
        }, [
            'monev_attempt_file_position_unique' => ['monev_report_attempt_id', 'position'],
            'monev_report_file_path_unique' => ['path'],
        ], [
            'monev_file_attempt_fk' => [['monev_report_attempt_id'], 'monev_report_attempts', ['id'], 'restrict'],
        ]);

        $this->create('monev_verifications', function (Blueprint $table): void {
            $table->unsignedBigInteger('id')->primary();
            $table->foreignId('verified_by');
            $table->enum('decision', ['verified', 'revision']);
            $table->text('note')->nullable();
            $table->timestamp('decided_at');
        }, [], [
            'monev_verification_attempt_fk' => [['id'], 'monev_report_attempts', ['id'], 'restrict'],
            'monev_verification_actor_fk' => [['verified_by'], 'users', ['id'], 'restrict'],
        ]);

        $this->create('monev_completions', function (Blueprint $table): void {
            $table->unsignedBigInteger('id')->primary();
            $table->foreignId('monev_verification_id');
            $table->foreignId('curriculum_id')->nullable();
            $table->timestamp('completed_at');
        }, [
            'monev_completion_verification_unique' => ['monev_verification_id'],
            'monev_completion_curriculum_unique' => ['curriculum_id'],
        ], [
            'monev_completion_attempt_scope_fk' => [['id', 'monev_verification_id'], 'monev_report_attempts', ['monev_obligation_id', 'id'], 'restrict'],
            'monev_completion_verification_fk' => [['monev_verification_id'], 'monev_verifications', ['id'], 'restrict'],
            'monev_completion_curriculum_fk' => [['curriculum_id'], 'curricula', ['id'], 'restrict'],
        ]);
    }

    /**
     * @param  array<string, list<string>>  $indexes
     * @param  array<string, array{list<string>, string, list<string>, string}>  $foreignKeys
     */
    private function create(string $name, Closure $columns, array $indexes, array $foreignKeys): void
    {
        $sqlite = DB::getDriverName() === 'sqlite';

        if (! Schema::hasTable($name)) {
            Schema::create($name, function (Blueprint $table) use ($columns, $foreignKeys, $sqlite): void {
                $columns($table);
                if ($sqlite) {
                    foreach ($foreignKeys as $key => [$local, $parent, $remote, $delete]) {
                        $table->foreign($local, $key)->references($remote)->on($parent)->onDelete($delete);
                    }
                }
            });
        }

        foreach ($indexes as $key => $columns) {
            if (! Schema::hasIndex($name, $key)) {
                Schema::table($name, fn (Blueprint $table) => $table->unique($columns, $key));
            }
        }

        if (! $sqlite) {
            foreach ($foreignKeys as $key => [$local, $parent, $remote, $delete]) {
                if (! Schema::hasForeignKey($name, $key)) {
                    Schema::table($name, fn (Blueprint $table) => $table->foreign($local, $key)->references($remote)->on($parent)->onDelete($delete));
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('monev_completions');
        Schema::dropIfExists('monev_verifications');
        Schema::dropIfExists('monev_report_files');
        Schema::dropIfExists('monev_report_attempts');
    }
};
