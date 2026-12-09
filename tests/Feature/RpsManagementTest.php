<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Enums\DocumentVisibility;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Curriculum;
use App\Models\CurriculumCourse;
use App\Models\RpsDocument;
use App\Models\Semester;
use App\Models\User;
use App\Services\Document\RpsService;
use Database\Factories\RpsDocumentFactory;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class RpsManagementTest extends TestCase
{
    use RefreshDatabase;

    private Curriculum $curriculum;

    private CurriculumCourse $assignment;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('documents');
        $this->curriculum = Curriculum::factory()->readyForReview()->create(['total_semesters' => 2]);
        $this->assignment = $this->curriculum->curriculumCourses()->sole();
        $this->admin = User::factory()->create([
            'role' => UserRole::STUDY_PROGRAM_ADMIN, 'study_program_id' => $this->curriculum->study_program_id, 'is_active' => true,
        ]);
    }

    public function test_upload_visibility_replacement_and_retained_removal(): void
    {
        $this->actingAs($this->admin)->post($this->url('store'), ['file' => $this->pdf()])->assertRedirect();
        $first = $this->assignment->rpsDocument()->sole();
        $this->assertSame(DocumentVisibility::INTERNAL, $first->visibility);
        $this->assertSame('rpslama.pdf', $first->file_name);
        $this->assertSame($this->admin->id, $first->uploaded_by);
        $this->assertMatchesRegularExpression('~^rps/'.$this->assignment->id.'/[a-f0-9-]{36}\.pdf$~', $first->file_path);
        $this->assertSame(RpsDocumentFactory::PDF, Storage::disk('documents')->get($first->file_path));
        $this->post($this->url('store'), ['file' => $this->pdf()])->assertSessionHasErrors('file');
        $this->patch($this->url('classify', $first), ['visibility' => 'public'])->assertRedirect();
        $this->assertSame(DocumentVisibility::PUBLIC, $first->fresh()->visibility);
        $this->put($this->url('replace', $first), ['visibility' => 'public', 'file' => $this->pdf('baru.pdf')])->assertRedirect();
        $second = $this->assignment->rpsDocument()->sole();
        $this->assertNotSame($first->file_path, $second->file_path);
        $this->delete($this->url('destroy', $first))->assertNotFound();
        $this->delete($this->url('destroy', $second))->assertRedirect();
        $this->assertDatabaseCount('rps_documents', 0);
        Storage::disk('documents')->assertExists([$first->file_path, $second->file_path]);
        $this->assertSame(['rps.uploaded', 'rps.visibility_changed', 'rps.replaced', 'rps.removed'],
            AuditLog::where('entity_type', RpsDocument::class)->orderBy('id')->pluck('action')->all());
    }

    public function test_exact_byte_limit_and_independent_signature_validation(): void
    {
        $this->actingAs($this->admin);
        $prefix = "%PDF-1.5\n";
        $tail = "\n%%EOF\n";
        $atLimit = $prefix.str_repeat('a', RpsService::MAX_BYTES - strlen($prefix) - strlen($tail)).$tail;
        $this->post($this->url('store'), ['file' => $this->pdf('rps.pdf', $atLimit.'a')])->assertSessionHasErrors('file');
        $this->post($this->url('store'), ['file' => $this->pdf('rps.pdf', $prefix.'incomplete')])->assertSessionHasErrors('file');
        $this->post($this->url('store'), ['file' => $this->pdf('rps.pdf', 'text')])->assertSessionHasErrors('file');
        $this->post($this->url('store'), ['file' => $this->pdf('rps.txt')])->assertSessionHasErrors('file');
        $this->post($this->url('store'), ['file' => 'https://example.test/file.pdf'])->assertSessionHasErrors('file');
        $this->post($this->url('store'), ['file' => $this->pdf(), 'visibility' => 'legacy_public'])->assertSessionHasErrors('visibility');
        $this->assertDatabaseCount('rps_documents', 0);
        $this->post($this->url('store'), ['file' => $this->pdf('rps.pdf', $atLimit)])->assertSessionHasNoErrors();
        $this->assertSame(RpsService::MAX_BYTES, $this->assignment->rpsDocument()->sole()->file_size);
    }

    public static function lockedStates(): array
    {
        return [
            [CurriculumStatus::SUBMITTED], [CurriculumStatus::APPROVED],
            [CurriculumStatus::PUBLISHED], [CurriculumStatus::ARCHIVED],
        ];
    }

    #[DataProvider('lockedStates')]
    public function test_locked_workflow_states_reject_every_mutation(CurriculumStatus $status): void
    {
        $rps = RpsDocument::factory()->for($this->assignment, 'assignment')->withPdf()->create();
        $this->curriculum->update(['status' => $status]);
        $this->actingAs($this->admin)->post($this->url('store'), ['file' => $this->pdf()])->assertForbidden();
        $this->patch($this->url('classify', $rps), ['visibility' => 'public'])->assertForbidden();
        $this->put($this->url('replace', $rps), ['visibility' => 'public', 'file' => $this->pdf()])->assertForbidden();
        $this->delete($this->url('destroy', $rps))->assertForbidden();
        Storage::disk('documents')->assertExists($rps->file_path);
    }

    public function test_nested_scope_roles_and_inactive_accounts_are_rejected(): void
    {
        $foreign = RpsDocument::factory()->withPdf()->create();
        $this->actingAs($this->admin)->patch($this->url('classify', $foreign), ['visibility' => 'public'])->assertNotFound();
        $this->post(route('admin.curricula.courses.rps.store', [$foreign->assignment->curriculum, $foreign->assignment]),
            ['file' => $this->pdf()])->assertForbidden();
        $this->post(route('admin.curricula.courses.rps.store', [$this->curriculum, $foreign->assignment]),
            ['file' => $this->pdf()])->assertForbidden();
        foreach ([UserRole::HEAD_OF_STUDY_PROGRAM, UserRole::FACULTY_ADMIN, UserRole::UNIVERSITY_ADMIN] as $role) {
            $user = User::factory()->create(['role' => $role, 'is_active' => true, 'study_program_id' => $this->curriculum->study_program_id]);
            $this->actingAs($user)->post($this->url('store'), ['file' => $this->pdf()])->assertForbidden();
        }
        $this->admin->update(['is_active' => false]);
        $this->actingAs($this->admin)->post($this->url('store'), ['file' => $this->pdf()])->assertForbidden();
        $this->admin->update(['is_active' => true]);
        $this->curriculum->studyProgram->update(['is_active' => false]);
        $this->actingAs($this->admin)->post($this->url('store'), ['file' => $this->pdf()])->assertForbidden();
        $this->assertDatabaseCount('rps_documents', 1);
    }

    public function test_assignment_moves_keep_rps_and_deletion_retains_audited_file(): void
    {
        $this->curriculum->update(['status' => CurriculumStatus::REVISION]);
        $rps = RpsDocument::factory()->for($this->assignment, 'assignment')->withPdf()->create();
        $semester = Semester::factory()->for($this->curriculum)->create(['semester_number' => 2]);
        $this->actingAs($this->admin)->put(route('admin.curricula.courses.update', [$this->curriculum, $this->assignment]), [
            'semester_id' => $semester->id, 'sks' => 3, 'course_type' => $this->assignment->course_type->value,
        ])->assertSessionHas('success', fn (string $message): bool => str_contains($message, 'Tinjau kembali kesesuaian RPS'));
        $this->assertSame($semester->id, $rps->fresh()->assignment->semester_id);
        $this->delete(route('admin.curricula.courses.destroy', [$this->curriculum, $this->assignment]))->assertRedirect();
        $this->assertModelMissing($rps);
        $this->assertModelMissing($this->assignment);
        Storage::disk('documents')->assertExists($rps->file_path);
    }

    public function test_database_uniqueness_protects_assignment_and_path_and_fk_protects_bytes(): void
    {
        $rps = RpsDocument::factory()->for($this->assignment, 'assignment')->withPdf()->create();
        $other = RpsDocument::factory()->create();
        foreach ([
            fn () => RpsDocument::factory()->for($this->assignment, 'assignment')->create(),
            fn () => $other->update(['file_path' => $rps->file_path]),
            fn () => $this->assignment->delete(),
        ] as $change) {
            try {
                $change();
                $this->fail('Expected database constraint violation.');
            } catch (QueryException) {
                $this->assertModelExists($rps);
            }
        }
        $other->update(['file_path' => 'rps/'.$this->assignment->id.'/'.fake()->uuid().'.pdf']);
        $this->actingAs($this->admin)->delete($this->url('destroy', $rps))->assertRedirect();
        Storage::disk('documents')->assertExists($rps->file_path);
    }

    public function test_malformed_ownership_fails_safe_during_assignment_deletion(): void
    {
        $rps = RpsDocument::factory()->for($this->assignment, 'assignment')->withPdf()->create();
        $path = $rps->file_path;
        $rps->update(['file_path' => 'rps/999/'.basename($path)]);
        $this->actingAs($this->admin)->delete(route('admin.curricula.courses.destroy', [$this->curriculum, $this->assignment]))->assertConflict();
        $this->assertModelExists($rps);
        $this->assertModelExists($this->assignment);
        Storage::disk('documents')->assertExists($path);
    }

    public function test_partial_write_and_database_failure_cleanup_preserve_the_previous_rps(): void
    {
        $rps = RpsDocument::factory()->for($this->assignment, 'assignment')->withPdf()->create();
        $actual = Storage::disk('documents');
        $disk = Mockery::mock($actual);
        $disk->shouldReceive('writeStream')->once()->andReturnUsing(function (string $path) use ($actual): bool {
            $actual->put($path, 'partial');

            return false;
        });
        Storage::set('documents', $disk);
        $this->actingAs($this->admin)->put($this->url('replace', $rps), [
            'file' => $this->pdf(), 'visibility' => 'public',
        ])->assertSessionHasErrors('file');
        $this->assertSame([$rps->file_path], $actual->allFiles('rps'));
        Storage::set('documents', $actual);

        AuditLog::creating(static fn () => throw new RuntimeException('Injected audit write failure.'));
        $this->withoutExceptionHandling();
        try {
            $this->put($this->url('replace', $rps), ['file' => $this->pdf(), 'visibility' => 'public']);
            $this->fail('Expected injected database failure.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Injected audit write failure.', $exception->getMessage());
        }
        $this->assertSame($rps->only(['id', 'file_path', 'file_name', 'visibility']), $rps->fresh()->only(['id', 'file_path', 'file_name', 'visibility']));
        $this->assertSame([$rps->file_path], $actual->allFiles('rps'));
        $this->assertSame(RpsDocumentFactory::PDF, $actual->get($rps->file_path));
    }

    public function test_sqlite_upgrade_failure_rollback_and_replay_leave_existing_rows_intact(): void
    {
        $migration = require database_path('migrations/2026_12_10_045339_create_rps_documents_table.php');
        $migration->down();
        $snapshot = fn (): array => [
            $this->curriculum->fresh()->getAttributes(), $this->assignment->fresh()->getAttributes(),
            $this->curriculum->documents()->orderBy('id')->get()->toArray(),
        ];
        $before = $snapshot();
        $inject = true;
        DB::connection()->beforeExecuting(function (string $sql) use (&$inject): void {
            if ($inject && str_starts_with(strtolower($sql), 'create table "rps_documents"')) {
                $inject = false;
                throw new RuntimeException('Synthetic migration interruption.');
            }
        });
        try {
            DB::transaction(fn () => $migration->up());
            $this->fail('Expected injected migration interruption.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Synthetic migration interruption.', $exception->getMessage());
        }
        $this->assertFalse(Schema::hasTable('rps_documents'));
        $migration->up();
        $this->assertDatabaseCount('rps_documents', 0);
        $this->assertTrue(Schema::hasIndex('rps_documents', ['file_path'], 'unique'));
        $migration->down();
        $this->assertFalse(Schema::hasTable('rps_documents'));
        $migration->up();
        $this->assertSame($before, $snapshot());
        $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
    }

    private function url(string $action, ?RpsDocument $rps = null): string
    {
        return route('admin.curricula.courses.rps.'.$action, [$this->curriculum, $this->assignment, $rps]);
    }

    private function pdf(string $name = '../rps%lama.pdf', string $contents = RpsDocumentFactory::PDF): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $contents);
    }
}
