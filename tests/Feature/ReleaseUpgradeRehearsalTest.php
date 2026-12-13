<?php

namespace Tests\Feature;

use App\Models\Curriculum;
use App\Models\Document;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ReleaseUpgradeRehearsalTest extends TestCase
{
    use RefreshDatabase;

    public function test_additive_monitoring_and_document_type_upgrade_preserves_legacy_records(): void
    {
        $curriculum = Curriculum::factory()->create(['status' => 'published', 'published_at' => '2020-01-02 03:04:05']);
        $document = Document::factory()->create(['curriculum_id' => $curriculum->id, 'created_at' => '2020-01-01 08:00:00']);
        $metadata = require database_path('migrations/2026_11_11_060201_add_monitoring_fields_to_curricula_table.php');
        $type = require database_path('migrations/2026_11_17_134305_add_document_type_to_documents_table.php');
        $type->down();
        $metadata->down();
        $oldCurriculum = (array) DB::table('curricula')->find($curriculum->id);
        $oldDocument = (array) DB::table('documents')->find($document->id);
        $metadata->up();
        $type->up();
        $this->assertSame([...$oldCurriculum, 'ratified_at' => null, 'external_document_url' => null], (array) DB::table('curricula')->find($curriculum->id));
        $this->assertSame([...$oldDocument, 'document_type' => 'curriculum'], (array) DB::table('documents')->find($document->id));
        $this->assertTrue(Schema::hasColumn('curriculum_courses', 'course_name'));
        $this->assertSame(28, DB::table('migrations')->count());
        $this->assertTrue(Schema::hasIndex('rps_documents', ['curriculum_course_id'], 'unique'));
        $this->assertTrue(Schema::hasIndex('document_withdrawals', ['document_type', 'document_id'], 'unique'));
        $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
    }
}
