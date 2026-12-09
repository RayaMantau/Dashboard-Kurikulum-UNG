<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Enums\DocumentVisibility;
use App\Models\Curriculum;
use App\Models\Document;
use App\Models\MonevReportFile;
use App\Models\StudyProgram;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class DocumentVisibilityMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function migration(): Migration
    {
        return require database_path('migrations/2026_12_09_140034_add_visibility_to_documents_table.php');
    }

    private function document(Curriculum $curriculum, string $type = Document::CURRICULUM): Document
    {
        return Document::factory()->for($curriculum)->create([
            'file_path' => 'curricula/'.$curriculum->id.'/documents/'.Str::uuid().'.pdf',
            'document_type' => $type,
        ]);
    }

    public function test_upgrade_preserves_eligible_legacy_access_ids_paths_bytes_and_other_records(): void
    {
        Storage::fake('documents');
        $current = Curriculum::factory()->create(['status' => CurriculumStatus::PUBLISHED]);
        $archive = Curriculum::factory()->for($current->studyProgram)->create(['status' => CurriculumStatus::ARCHIVED, 'published_at' => now()]);
        $ambiguousArchive = Curriculum::factory()->for($current->studyProgram)->create(['status' => CurriculumStatus::ARCHIVED]);
        $inactive = Curriculum::factory()->for(StudyProgram::factory()->create(['is_active' => false]))->create(['status' => CurriculumStatus::PUBLISHED]);
        $file = $this->document($current);
        $historical = $this->document($archive);
        $sk = $this->document($current, Document::RATIFICATION_DECREE);
        $sharedPath = $this->document($current);
        $sharedPath->update(['file_path' => $sk->file_path]);
        $unsafe = $this->document($current);
        $unsafe->update(['file_path' => 'other/'.$unsafe->file_path]);
        $draft = $this->document(Curriculum::factory()->for($current->studyProgram)->create());
        $monev = MonevReportFile::factory()->create();
        $held = [$this->document($ambiguousArchive), $this->document($inactive), $unsafe, $draft, $sharedPath];
        foreach ([$file, $historical, $sk] as $document) {
            Storage::disk('documents')->put($document->file_path, 'synthetic bytes '.$document->id);
        }
        Storage::disk('documents')->put($monev->path, 'unchanged evidence');

        $migration = $this->migration();
        $migration->down();
        $snapshot = fn (): array => collect(['documents', 'curricula', 'monev_report_files', 'monev_report_attempts', 'curriculum_reviews', 'notifications', 'audit_logs'])
            ->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->orderBy('id')->get()->map(fn ($row): array => array_diff_key((array) $row, ['visibility' => true]))->all()])
            ->all();
        $before = $snapshot();
        $migration->up();
        $this->assertSame($before, $snapshot());
        foreach ([$file, $historical] as $document) {
            $this->assertSame(DocumentVisibility::LEGACY_PUBLIC, $document->fresh()->visibility);
            $this->get(route('study-programs.curricula.documents.download', [$current->studyProgram->slug, $document->curriculum_id, $document]))
                ->assertOk()->assertStreamedContent('synthetic bytes '.$document->id);
        }
        $this->assertSame(DocumentVisibility::INTERNAL, $sk->fresh()->visibility);
        foreach ($held as $document) {
            $this->assertNull($document->fresh()->visibility);
        }
        $this->assertSame('unchanged evidence', Storage::disk('documents')->get($monev->path));
        $this->assertSame('synthetic bytes '.$sk->id, Storage::disk('documents')->get($sk->file_path));
        $migration->down();
        $this->assertFalse(Schema::hasColumn('documents', 'visibility'));
        $this->assertSame($before, $snapshot());
        $migration->up();
        $file->forceFill(['visibility' => DocumentVisibility::INTERNAL])->save();
        $migration->up();
        $this->assertSame(DocumentVisibility::INTERNAL, $file->fresh()->visibility);
    }

    public function test_failed_backfill_is_atomic_and_retries_with_an_existing_column(): void
    {
        $current = Curriculum::factory()->create(['status' => CurriculumStatus::PUBLISHED]);
        $file = $this->document($current);
        $sk = $this->document($current, Document::RATIFICATION_DECREE);
        $migration = $this->migration();
        $migration->down();
        DB::unprepared("CREATE TRIGGER fail_visibility BEFORE UPDATE ON documents WHEN NEW.visibility = 'legacy_public' BEGIN SELECT RAISE(ABORT, 'injected failure'); END");
        try {
            $migration->up();
            $this->fail('Expected backfill failure.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('injected failure', $exception->getMessage());
        } finally {
            DB::unprepared('DROP TRIGGER fail_visibility');
        }
        $this->assertTrue(Schema::hasColumn('documents', 'visibility'));
        $this->assertNull($sk->fresh()->visibility);
        $this->assertNull($file->fresh()->visibility);
        $migration->up();
        $this->assertSame(DocumentVisibility::INTERNAL, $sk->fresh()->visibility);
        $this->assertSame(DocumentVisibility::LEGACY_PUBLIC, $file->fresh()->visibility);
        $this->expectException(QueryException::class);
        DB::table('documents')->where('id', $file->id)->update(['visibility' => 'unrecognized']);
    }
}
