<?php

use App\Enums\CurriculumStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $sqlite = DB::getDriverName() === 'sqlite';

        if (! Schema::hasColumn('curricula', 'version_number')) {
            $definition = $sqlite
                ? "INTEGER NOT NULL DEFAULT 1 CHECK (typeof(version_number) = 'integer' AND version_number > 0)"
                : 'BIGINT UNSIGNED NOT NULL DEFAULT 1 CHECK (version_number > 0)';
            DB::statement("ALTER TABLE curricula ADD COLUMN version_number {$definition}");
        }
        if (! Schema::hasColumn('curricula', 'source_curriculum_id')) {
            if ($sqlite) {
                DB::statement('ALTER TABLE curricula ADD COLUMN source_curriculum_id INTEGER REFERENCES curricula(id) ON DELETE RESTRICT');
            } else {
                Schema::table('curricula', function (Blueprint $table): void {
                    $table->foreignId('source_curriculum_id')->nullable();
                });
            }
        }
        if (! $sqlite && ! Schema::hasForeignKey('curricula', 'curricula_source_curriculum_id_foreign')) {
            Schema::table('curricula', function (Blueprint $table): void {
                $table->foreign('source_curriculum_id')->references('id')->on('curricula')->restrictOnDelete();
            });
        }
        if (! Schema::hasColumn('curricula', 'legacy_unfinished')) {
            Schema::table('curricula', function (Blueprint $table): void {
                $table->boolean('legacy_unfinished')->default(false);
            });
        }

        if (! Schema::hasIndex('curricula', 'curricula_program_version_unique')) {
            $this->backfill();
            Schema::table('curricula', function (Blueprint $table): void {
                $table->unique(['study_program_id', 'version_number'], 'curricula_program_version_unique');
            });
        }
        if (! Schema::hasColumn('curricula', 'unfinished_slot')) {
            $statuses = implode(', ', array_map(
                static fn (CurriculumStatus $status): string => "'".$status->value."'",
                CurriculumStatus::unfinished(),
            ));
            Schema::table('curricula', function (Blueprint $table) use ($statuses): void {
                $table->unsignedTinyInteger('unfinished_slot')->nullable()
                    ->virtualAs("CASE WHEN legacy_unfinished = 0 AND status IN ({$statuses}) THEN 1 ELSE NULL END");
            });
        }
        if (! Schema::hasIndex('curricula', 'curricula_program_unfinished_unique')) {
            Schema::table('curricula', function (Blueprint $table): void {
                $table->unique(['study_program_id', 'unfinished_slot'], 'curricula_program_unfinished_unique');
            });
        }
    }

    private function backfill(): void
    {
        $unfinished = array_column(CurriculumStatus::unfinished(), 'value');

        DB::transaction(function () use ($unfinished): void {
            DB::table('study_programs')->select('id')->chunkById(200, function ($programs) use ($unfinished): void {
                foreach ($programs as $program) {
                    $version = 0;
                    $slotReserved = false;

                    DB::table('curricula')->where('study_program_id', $program->id)->select('id', 'status')
                        ->chunkById(200, function ($rows) use (&$version, &$slotReserved, $unfinished): void {
                            foreach ($rows as $row) {
                                $pending = in_array($row->status, $unfinished, true);
                                DB::table('curricula')->where('id', $row->id)->update([
                                    'version_number' => ++$version,
                                    'legacy_unfinished' => $pending && $slotReserved,
                                ]);
                                $slotReserved = $slotReserved || $pending;
                            }
                        });
                }
            });
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlite' && ! Schema::hasIndex('curricula', ['study_program_id'])) {
            // InnoDB may have replaced the original foreign-key index with a composite unique index.
            Schema::table('curricula', function (Blueprint $table): void {
                $table->index('study_program_id', 'curricula_study_program_id_foreign');
            });
        }

        Schema::table('curricula', function (Blueprint $table): void {
            $table->dropUnique('curricula_program_unfinished_unique');
            $table->dropUnique('curricula_program_version_unique');
            if (DB::getDriverName() !== 'sqlite') {
                $table->dropForeign(['source_curriculum_id']);
            }
        });
        // Native column drops preserve the existing SQLite table and its dependent rows.
        foreach (['unfinished_slot', 'legacy_unfinished', 'source_curriculum_id', 'version_number'] as $column) {
            DB::statement("ALTER TABLE curricula DROP COLUMN {$column}");
        }
    }
};
