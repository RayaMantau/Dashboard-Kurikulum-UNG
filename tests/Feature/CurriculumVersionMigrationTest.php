<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CurriculumCourse;
use App\Models\Document;
use App\Models\Semester;
use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CurriculumVersionMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_upgrade_backfills_registration_numbers_and_rollback_preserves_legacy_rows(): void
    {
        $migration = require database_path('migrations/2026_12_07_102229_add_curriculum_version_identity.php');
        $migration->down();

        $actor = User::factory()->create();
        $primary = StudyProgram::factory()->create();
        $conflict = StudyProgram::factory()->create();
        $archiveOnly = StudyProgram::factory()->create();
        $initialOnly = StudyProgram::factory()->create();
        StudyProgram::factory()->create();
        $legacy = [
            [$primary, 17, 'published'], [$primary, 40, 'revision'], [$primary, 11, 'archived'],
            [$conflict, 90, 'submitted'], [$conflict, 51, 'draft'], [$archiveOnly, 44, 'archived'],
            [$initialOnly, 64, 'draft'],
        ];
        foreach ($legacy as [$program, $id, $status]) {
            DB::table('curricula')->insert([
                'id' => $id, 'study_program_id' => $program->id, 'status' => $status, 'name' => 'Versi '.$id,
                'year' => 2024, 'effective_year' => 2025, 'ratified_at' => '2024-03-01',
                'published_at' => $status === 'published' ? '2024-03-09 15:20:00' : null,
                'created_at' => '2024-02-01 00:00:00', 'created_by' => $actor->id,
            ]);
        }

        $semester = Semester::factory()->create(['curriculum_id' => 17]);
        $course = Course::factory()->create(['study_program_id' => $primary->id]);
        CurriculumCourse::factory()->create(['curriculum_id' => 17, 'semester_id' => $semester->id, 'course_id' => $course->id]);
        Document::factory()->create(['curriculum_id' => 17, 'file_path' => 'curricula/17/documents/legacy.pdf']);
        $tables = ['curricula', 'semesters', 'curriculum_courses', 'documents', 'curriculum_reviews', 'notifications', 'audit_logs'];
        $before = $this->snapshot($tables);
        $migration->up();

        $this->assertSame([11 => 1, 17 => 2, 40 => 3, 44 => 1, 51 => 1, 64 => 1, 90 => 2], DB::table('curricula')->orderBy('id')->pluck('version_number', 'id')->all());
        $this->assertSame([90], DB::table('curricula')->where('legacy_unfinished', true)->pluck('id')->all());
        $this->assertSame([40, 51, 64], DB::table('curricula')->where('unfinished_slot', 1)->orderBy('id')->pluck('id')->all());
        $this->assertSame(0, DB::table('curricula')->whereNotNull('source_curriculum_id')->count());
        $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
        $this->assertSame($before, $this->snapshot($tables));
        $migration->up();
        $this->assertSame(3, DB::table('curricula')->where('id', 40)->value('version_number'));
        $migration->down();
        $this->assertFalse(Schema::hasColumn('curricula', 'version_number'));
        $this->assertSame($before, $this->snapshot($tables));
        $migration->up();
        $this->assertSame($before, $this->snapshot($tables));
    }

    public function test_interrupted_backfill_preserves_old_data_and_can_resume(): void
    {
        $migration = require database_path('migrations/2026_12_07_102229_add_curriculum_version_identity.php');
        $migration->down();
        $actor = User::factory()->create();
        $program = StudyProgram::factory()->create();
        DB::table('curricula')->insert([
            ['id' => 6, 'study_program_id' => $program->id, 'year' => 2024, 'name' => 'Aktif', 'status' => 'published', 'created_by' => $actor->id],
            ['id' => 7, 'study_program_id' => $program->id, 'year' => 2024, 'name' => 'Revisi', 'status' => 'revision', 'created_by' => $actor->id],
            ['id' => 8, 'study_program_id' => $program->id, 'year' => 2025, 'name' => 'Arsip', 'status' => 'archived', 'created_by' => $actor->id],
        ]);
        $before = $this->snapshot(['curricula']);
        DB::unprepared("CREATE TRIGGER phase14b_test_failure BEFORE UPDATE ON curricula WHEN OLD.id = 8 BEGIN SELECT RAISE(ABORT, 'simulated backfill failure'); END");
        try {
            $migration->up();
            $this->fail('The failed backfill must propagate its error.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('simulated backfill failure', $exception->getMessage());
        } finally {
            DB::unprepared('DROP TRIGGER phase14b_test_failure');
        }
        $this->assertSame($before, $this->snapshot(['curricula']));
        $this->assertFalse(Schema::hasIndex('curricula', 'curricula_program_version_unique'));
        $this->assertSame([1, 1, 1], DB::table('curricula')->orderBy('id')->pluck('version_number')->all());
        $migration->up();
        $this->assertSame([1, 2, 3], DB::table('curricula')->orderBy('id')->pluck('version_number')->all());
        $this->assertTrue(Schema::hasIndex('curricula', 'curricula_program_unfinished_unique'));
        $this->assertSame($before, $this->snapshot(['curricula']));
    }

    /** @param list<string> $tables */
    private function snapshot(array $tables): array
    {
        $snapshot = [];
        foreach ($tables as $table) {
            $snapshot[$table] = DB::table($table)->orderBy('id')->get()->map(fn ($row): array => array_diff_key(
                (array) $row,
                array_flip(['version_number', 'source_curriculum_id', 'legacy_unfinished', 'unfinished_slot']),
            ))->all();
        }

        return $snapshot;
    }
}
