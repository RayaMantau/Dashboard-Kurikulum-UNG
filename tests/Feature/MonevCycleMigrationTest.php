<?php

namespace Tests\Feature;

use App\Models\Curriculum;
use App\Models\Notification;
use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MonevCycleMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_phase_14c_upgrade_preserves_metadata_and_classifies_legacy_history(): void
    {
        $migration = require database_path('migrations/2026_12_07_203855_create_monev_cycles_and_obligations.php');
        $migration->down();

        $published = Curriculum::factory()->withRatification()->create([
            'status' => 'published', 'ratified_at' => '2024-02-29', 'published_at' => '2024-03-01 09:00:00', 'version_number' => 7,
        ]);
        $revision = Curriculum::factory()->create(['study_program_id' => $published->study_program_id, 'status' => 'revision']);
        Curriculum::factory()->legacyUnfinished()->create(['study_program_id' => $published->study_program_id, 'status' => 'draft']);
        $notice = Notification::create(['user_id' => User::factory()->create()->id, 'type' => 'monev_minor_due', 'title' => 'Pengingat', 'message' => 'Pesan historis', 'data' => ['curriculum_id' => $published->id]]);
        $ambiguous = Curriculum::factory()->withRatification()->create(['status' => 'published', 'published_at' => now()]);
        Curriculum::factory()->withRatification()->create(['status' => 'archived', 'study_program_id' => $ambiguous->study_program_id]);
        Curriculum::factory()->withRatification()->create(['status' => 'archived']);
        Curriculum::factory()->withRatification()->create(['status' => 'published', 'published_at' => now(), 'ratified_at' => null]);
        Curriculum::factory()->withRatification()->create(['status' => 'published', 'published_at' => now(), 'update_type' => 'reconstruction']);
        Curriculum::factory()->create(['status' => 'published', 'published_at' => now(), 'ratified_at' => '2025-05-01']);
        Curriculum::factory()->create(['status' => 'draft']);
        StudyProgram::factory()->create();
        $before = DB::table('curricula')->orderBy('id')->get()->map(fn ($row): array => (array) $row)->all();
        $documents = DB::table('documents')->orderBy('id')->get()->all();
        $noticeBefore = $notice->fresh()->getAttributes();

        $migration->up();
        $migration->up();
        $this->assertSame($before, DB::table('curricula')->orderBy('id')->get()->map(function ($row): array {
            $this->assertNull($row->monev_obligation_id);
            unset($row->monev_obligation_id);

            return (array) $row;
        })->all());
        $this->assertEquals($documents, DB::table('documents')->orderBy('id')->get()->all());
        $this->assertSame($noticeBefore, $notice->fresh()->getAttributes());
        $this->assertSame('revision', $revision->fresh()->status->value);
        $cycle = DB::table('monev_cycles')->sole();
        $this->assertSame($published->id, $cycle->anchor_curriculum_id);
        $this->assertSame('2024-02-29', $cycle->anchor_on);
        $this->assertSame(['2026-02-28', '2028-02-29'], DB::table('monev_obligations')->orderBy('due_on')->pluck('due_on')->all());

        $migration->down();
        $this->assertSame($before, DB::table('curricula')->orderBy('id')->get()->map(fn ($row): array => (array) $row)->all());
        $migration->up();
        $this->assertDatabaseCount('monev_cycles', 1);
        $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
    }

    public function test_backfill_retry_recovers_when_obligation_insert_fails_after_schema_creation(): void
    {
        $migration = require database_path('migrations/2026_12_07_203855_create_monev_cycles_and_obligations.php');
        Curriculum::factory()->withRatification()->create(['status' => 'published', 'published_at' => now()]);
        DB::unprepared("CREATE TRIGGER fail_phase14d_backfill BEFORE INSERT ON monev_obligations WHEN NEW.type = 'reconstruction' BEGIN SELECT RAISE(ABORT, 'Phase 14D backfill failure'); END");
        try {
            $migration->up();
            $this->fail('Expected backfill failure.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('Phase 14D backfill failure', $exception->getMessage());
        } finally {
            DB::unprepared('DROP TRIGGER fail_phase14d_backfill');
        }
        $this->assertDatabaseCount('monev_cycles', 0);
        $this->assertDatabaseCount('monev_obligations', 0);
        $migration->up();
        $this->assertDatabaseCount('monev_cycles', 1);
        $this->assertDatabaseCount('monev_obligations', 2);
    }
}
