<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $sqlite = DB::getDriverName() === 'sqlite';
        if (! Schema::hasIndex('curricula', 'curricula_program_id_unique')) {
            Schema::table('curricula', fn (Blueprint $table) => $table->unique(['study_program_id', 'id'], 'curricula_program_id_unique'));
        }

        if (! Schema::hasTable('monev_cycles')) {
            Schema::create('monev_cycles', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('study_program_id');
                $table->unsignedBigInteger('anchor_curriculum_id');
                $table->date('anchor_on');
                $table->timestamp('closed_at')->nullable();
                $table->unsignedTinyInteger('current_slot')->nullable()->virtualAs('CASE WHEN closed_at IS NULL THEN 1 ELSE NULL END');
                $table->timestamps();
                if (DB::getDriverName() === 'sqlite') {
                    $this->cycleForeignKeys($table);
                }
            });
        }
        if (! Schema::hasIndex('monev_cycles', 'monev_cycles_program_current_unique')) {
            Schema::table('monev_cycles', fn (Blueprint $table) => $table->unique(['study_program_id', 'current_slot'], 'monev_cycles_program_current_unique'));
        }
        if (! Schema::hasIndex('monev_cycles', 'monev_cycles_anchor_unique')) {
            Schema::table('monev_cycles', fn (Blueprint $table) => $table->unique('anchor_curriculum_id', 'monev_cycles_anchor_unique'));
        }
        if (! $sqlite) {
            Schema::table('monev_cycles', fn (Blueprint $table) => $this->cycleForeignKeys($table));
        }

        if (! Schema::hasTable('monev_obligations')) {
            Schema::create('monev_obligations', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('monev_cycle_id');
                $table->enum('type', ['minor', 'reconstruction']);
                $table->date('due_on');
                $table->timestamps();
                if (DB::getDriverName() === 'sqlite') {
                    $table->foreign('monev_cycle_id')->references('id')->on('monev_cycles')->restrictOnDelete();
                }
            });
        }
        if (! Schema::hasIndex('monev_obligations', 'monev_obligations_cycle_type_unique')) {
            Schema::table('monev_obligations', fn (Blueprint $table) => $table->unique(['monev_cycle_id', 'type'], 'monev_obligations_cycle_type_unique'));
        }
        if (! $sqlite && ! Schema::hasForeignKey('monev_obligations', 'monev_obligations_monev_cycle_id_foreign')) {
            Schema::table('monev_obligations', fn (Blueprint $table) => $table->foreign('monev_cycle_id')->references('id')->on('monev_cycles')->restrictOnDelete());
        }

        if (! Schema::hasColumn('curricula', 'monev_obligation_id')) {
            if ($sqlite) {
                DB::statement('ALTER TABLE curricula ADD COLUMN monev_obligation_id INTEGER REFERENCES monev_obligations(id) ON DELETE RESTRICT');
            } else {
                Schema::table('curricula', fn (Blueprint $table) => $table->foreignId('monev_obligation_id')->nullable());
            }
        }
        if (! Schema::hasIndex('curricula', 'curricula_monev_obligation_id_index')) {
            Schema::table('curricula', fn (Blueprint $table) => $table->index('monev_obligation_id', 'curricula_monev_obligation_id_index'));
        }
        if (! $sqlite && ! Schema::hasForeignKey('curricula', 'curricula_monev_obligation_id_foreign')) {
            Schema::table('curricula', fn (Blueprint $table) => $table->foreign('monev_obligation_id')
                ->references('id')->on('monev_obligations')->restrictOnDelete());
        }

        $this->backfill();
    }

    private function cycleForeignKeys(Blueprint $table): void
    {
        $sqlite = DB::getDriverName() === 'sqlite';
        if ($sqlite || ! Schema::hasForeignKey('monev_cycles', 'monev_cycles_study_program_id_foreign')) {
            $table->foreign('study_program_id')->references('id')->on('study_programs')->restrictOnDelete();
        }
        if ($sqlite || ! Schema::hasForeignKey('monev_cycles', 'monev_cycles_anchor_fk')) {
            $table->foreign(['study_program_id', 'anchor_curriculum_id'], 'monev_cycles_anchor_fk')
                ->references(['study_program_id', 'id'])->on('curricula')->restrictOnDelete();
        }
    }

    private function backfill(): void
    {
        // Legacy classification is frozen here so future publication rules cannot change an old upgrade.
        DB::table('study_programs')->select('id')->chunkById(200, function ($programs): void {
            foreach ($programs as $program) {
                DB::transaction(function () use ($program): void {
                    DB::table('study_programs')->where('id', $program->id)->lockForUpdate()->first();
                    if (DB::table('monev_cycles')->where('study_program_id', $program->id)->exists()) {
                        return;
                    }

                    $history = DB::table('curricula')->where('study_program_id', $program->id)
                        ->where(fn ($query) => $query->whereIn('status', ['published', 'archived'])
                            ->orWhereNotIn('status', ['draft', 'submitted', 'approved', 'revision'])
                            ->orWhereNotNull('published_at')->orWhereNotNull('archived_at'))
                        ->orderBy('id')->lockForUpdate()->limit(2)->get();
                    $anchor = $history->count() === 1 ? $history->first() : null;
                    if ($anchor === null || $anchor->status !== 'published' || $anchor->published_at === null
                        || $anchor->archived_at !== null || $anchor->source_curriculum_id !== null || $anchor->update_type !== null
                        || ! DB::table('documents')->where('curriculum_id', $anchor->id)->where('document_type', 'ratification_decree')->exists()) {
                        return;
                    }

                    $value = (string) $anchor->ratified_at;
                    $date = substr($value, 0, 10);
                    if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})(?: 00:00:00)?$/D', $value, $parts)
                        || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
                        || $date < '1000-01-01' || $date > '9995-12-31') {
                        return;
                    }

                    $now = now();
                    $cycle = DB::table('monev_cycles')->insertGetId([
                        'study_program_id' => $program->id,
                        'anchor_curriculum_id' => $anchor->id,
                        'anchor_on' => $date,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $anchorDate = CarbonImmutable::parse($date, 'Asia/Makassar');
                    DB::table('monev_obligations')->insert([
                        ['monev_cycle_id' => $cycle, 'type' => 'minor', 'due_on' => $anchorDate->addYearsNoOverflow(2)->toDateString(), 'created_at' => $now, 'updated_at' => $now],
                        ['monev_cycle_id' => $cycle, 'type' => 'reconstruction', 'due_on' => $anchorDate->addYearsNoOverflow(4)->toDateString(), 'created_at' => $now, 'updated_at' => $now],
                    ]);
                });
            }
        });
    }

    public function down(): void
    {
        $sqlite = DB::getDriverName() === 'sqlite';
        if (! $sqlite && Schema::hasForeignKey('curricula', 'curricula_monev_obligation_id_foreign')) {
            Schema::table('curricula', fn (Blueprint $table) => $table->dropForeign('curricula_monev_obligation_id_foreign'));
        }
        if (Schema::hasIndex('curricula', 'curricula_monev_obligation_id_index')) {
            Schema::table('curricula', fn (Blueprint $table) => $table->dropIndex('curricula_monev_obligation_id_index'));
        }
        if (Schema::hasColumn('curricula', 'monev_obligation_id')) {
            Schema::table('curricula', fn (Blueprint $table) => $table->dropColumn('monev_obligation_id'));
        }
        Schema::dropIfExists('monev_obligations');
        Schema::dropIfExists('monev_cycles');
        if (Schema::hasIndex('curricula', 'curricula_program_id_unique')) {
            if (! $sqlite && ! Schema::hasIndex('curricula', 'curricula_study_program_id_foreign')) {
                Schema::table('curricula', fn (Blueprint $table) => $table->index('study_program_id', 'curricula_study_program_id_foreign'));
            }
            Schema::table('curricula', fn (Blueprint $table) => $table->dropUnique('curricula_program_id_unique'));
        }
    }
};
