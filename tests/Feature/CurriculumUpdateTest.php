<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Enums\CurriculumUpdateType;
use App\Enums\DocumentVisibility;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Curriculum;
use App\Models\CurriculumReview;
use App\Models\Document;
use App\Models\Notification;
use App\Models\StudyProgram;
use App\Models\User;
use App\Services\Curriculum\CurriculumUpdateService;
use App\Services\Curriculum\MonevCycleService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CurriculumUpdateTest extends TestCase
{
    use RefreshDatabase;

    private const PDF = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";

    private const UPDATE = ['update_type' => 'regular', 'update_reason' => 'Perbaikan distribusi mata kuliah.'];

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::STUDY_PROGRAM_ADMIN, 'study_program_id' => StudyProgram::factory(), 'is_active' => true]);
    }

    private function published(User $admin, bool $withAcademicData = false): Curriculum
    {
        $factory = Curriculum::factory();
        if ($withAcademicData) {
            $factory = $factory->readyForReview();
        }

        return $factory->create([
            'study_program_id' => $admin->study_program_id, 'created_by' => $admin->id,
            'status' => CurriculumStatus::PUBLISHED, 'name' => 'Kurikulum Sumber',
            'year' => 2024, 'effective_year' => 2025, 'published_at' => now()->subMonth(),
            'submitted_at' => now()->subMonths(2), 'approved_at' => now()->subMonths(2),
        ]);
    }

    private function putSourceFile(Document $document): Document
    {
        $document->update(['file_path' => 'curricula/'.$document->curriculum_id.'/documents/'.Str::uuid().'.pdf', 'file_size' => strlen(self::PDF)]);
        Storage::disk('documents')->put($document->file_path, self::PDF);

        return $document;
    }

    public function test_clone_of_incomplete_legacy_source_requires_explicit_year_before_copying_files(): void
    {
        Storage::fake('documents');
        $admin = $this->admin();
        $source = $this->published($admin, true);
        $source->update(['effective_year' => null]);
        $this->putSourceFile($source->documents()->where('document_type', Document::CURRICULUM)->sole());
        $original = $source->fresh()->getAttributes();
        $files = Storage::disk('documents')->allFiles();

        $this->actingAs($admin)->get(route('admin.curricula.update-draft.confirm', $source))->assertOk()
            ->assertSee('Data historis kurikulum sumber belum memiliki Tahun Berlaku yang valid');
        $url = route('admin.curricula.update-draft.store', $source);
        foreach ([[], ['effective_year' => null], ['effective_year' => '2026/2027'], ['effective_year' => 0], ['effective_year' => 65536]] as $invalid) {
            $this->postJson($url, self::UPDATE + $invalid)->assertUnprocessable()->assertJsonValidationErrors('effective_year');
            $this->assertDatabaseCount('curricula', 1);
            $this->assertSame($files, Storage::disk('documents')->allFiles());
        }

        $this->post($url, self::UPDATE + ['effective_year' => '2027'])->assertRedirect()->assertSessionHasNoErrors();
        $draft = $admin->studyProgram->curricula()->where('status', CurriculumStatus::DRAFT)->sole();
        $this->assertSame([$source->id, 2024, 2027], [$draft->source_curriculum_id, $draft->year, $draft->effective_year]);
        $this->assertSame($original, $source->fresh()->getAttributes());
        $this->assertCount(2, Storage::disk('documents')->allFiles());
    }

    public function test_update_clones_academic_data_and_completes_existing_workflow(): void
    {
        Storage::fake('documents');
        $admin = $this->admin();
        $source = $this->published($admin, true);
        $program = $admin->studyProgram;
        $history = Curriculum::factory()->create(['study_program_id' => $program->id, 'status' => CurriculumStatus::ARCHIVED, 'year' => 2024, 'version_number' => 4]);
        $kaprodi = User::factory()->create(['role' => UserRole::HEAD_OF_STUDY_PROGRAM, 'study_program_id' => $program->id, 'is_active' => true]);
        $university = User::factory()->create(['role' => UserRole::UNIVERSITY_ADMIN, 'is_active' => true]);
        CurriculumReview::create(['curriculum_id' => $source->id, 'reviewer_id' => $kaprodi->id, 'status' => CurriculumStatus::APPROVED, 'notes' => 'Penilaian sumber']);
        $original = $source->curriculumCourses()->sole();
        $original->course->update(['code' => 'MASTER-BARU', 'name' => 'Nama Master Baru']);
        $sourcePdf = $this->putSourceFile($source->documents()->where('document_type', Document::CURRICULUM)->sole());
        $sourcePdf->forceFill(['visibility' => DocumentVisibility::PUBLIC])->save();
        $sourceSk = $this->putSourceFile($source->documents()->where('document_type', Document::RATIFICATION_DECREE)->sole());
        $originalSource = $source->fresh()->getAttributes();

        $this->actingAs($admin)->get(route('admin.curricula.index'))->assertOk()->assertSee('Perbarui Kurikulum');
        $this->get(route('admin.curricula.update-draft.confirm', $source))->assertOk()
            ->assertSeeInOrder(['Kurikulum Sumber', 'Versi 1', '2025', '2024', 'Dipublikasikan'])
            ->assertSee('1 semester')->assertSee('1 penempatan mata kuliah')->assertSee('1 PDF kurikulum')->assertSee('Batal');
        $this->assertDatabaseCount('curricula', 2);

        $this->post(route('admin.curricula.update-draft.store', $source), self::UPDATE + ['source_curriculum_id' => $history->id, 'version_number' => 99, 'year' => 2030])->assertRedirect();
        $draft = $program->curricula()->where('status', CurriculumStatus::DRAFT)->sole();
        $this->assertSame([5, $source->id, CurriculumUpdateType::REGULAR, self::UPDATE['update_reason']], [$draft->version_number, $draft->source_curriculum_id, $draft->update_type, $draft->update_reason]);
        $metadata = ['name', 'year', 'effective_year', 'total_sks', 'total_semesters', 'description'];
        $this->assertSame($source->only($metadata), $draft->only($metadata));
        foreach (['ratified_at', 'external_document_url', 'submitted_at', 'approved_at', 'published_at', 'archived_at'] as $field) {
            $this->assertNull($draft->{$field});
        }
        $this->assertSame($originalSource, $source->fresh()->getAttributes());
        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseCount('curriculum_reviews', 1);
        $this->assertDatabaseCount('courses', 1);
        $this->assertDatabaseHas('audit_logs', ['entity_id' => $draft->id, 'user_id' => $admin->id, 'action' => 'curriculum.update_draft_created']);
        $clone = $draft->curriculumCourses()->sole();
        $this->assertNotSame($original->id, $clone->id);
        $this->assertNotSame($original->semester_id, $clone->semester_id);
        $this->assertSame($draft->semesters()->sole()->id, $clone->semester_id);
        $snapshots = ['course_id', 'course_name', 'course_code', 'course_type', 'sks', 'prerequisite_notes', 'is_active'];
        $this->assertSame($original->only($snapshots), $clone->only($snapshots));

        $copy = $draft->documents()->sole();
        $this->assertTrue($copy->copied_for_update);
        $this->assertSame(DocumentVisibility::PUBLIC, $copy->visibility);
        $this->assertSame(Document::CURRICULUM, $copy->document_type);
        $this->assertStringStartsWith('curricula/'.$draft->id.'/documents/', $copy->file_path);
        $this->assertSame(self::PDF, Storage::disk('documents')->get($copy->file_path));
        $this->assertSame(self::PDF, Storage::disk('documents')->get($sourcePdf->file_path));
        $this->get(route('admin.curricula.documents.download', [$draft, $copy]))->assertOk();
        $this->get(route('admin.curricula.documents.download', [$draft, $sourceSk]))->assertForbidden();
        $this->get(route('study-programs.curricula.show', [$program, $draft]))->assertNotFound();
        $this->get(route('study-programs.curricula.documents.download', [$program, $draft, $copy]))->assertNotFound();
        $this->get(route('admin.curricula.index'))->assertOk()->assertSee('Kurikulum Aktif')->assertSee('Kurikulum dalam Pembaruan')->assertSee('Lanjutkan Kurikulum')->assertDontSee('Perbarui Kurikulum');
        $this->get(route('admin.curricula.update-draft.confirm', $source))->assertConflict();
        $this->postJson(route('admin.curricula.update-draft.store', $source), self::UPDATE)->assertConflict();
        $this->post(route('admin.curricula.submit.store', $draft))->assertSessionHasErrors('submission');

        $this->put(route('admin.curricula.update', $draft), [
            ...$draft->only($metadata), 'name' => 'Kurikulum Perbaikan 2024',
            'ratified_at' => '2026-02-01', 'external_document_url' => 'https://example.test/update.pdf',
            'sk' => UploadedFile::fake()->createWithContent('sk-baru.pdf', self::PDF),
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.curricula.edit', $draft));
        $this->assertSame($originalSource, $source->fresh()->getAttributes());
        $this->assertSame($original->only($snapshots), $original->fresh()->only($snapshots));
        $this->get(route('admin.curricula.submit.confirm', $draft))->assertSee('confirm_copied_documents');
        $this->post(route('admin.curricula.submit.store', $draft))->assertSessionHasErrors('submission');
        $this->post(route('admin.curricula.submit.store', $draft), ['confirm_copied_documents' => '1'])->assertRedirect(route('admin.curricula.index'));
        $this->get(route('admin.curricula.edit', $draft))->assertForbidden();
        $this->assertSame(CurriculumStatus::PUBLISHED, $source->fresh()->status);
        $this->actingAs($kaprodi)->get(route('kaprodi.submissions.show', $draft))->assertOk()->assertSee(self::UPDATE['update_reason']);
        $this->post(route('kaprodi.submissions.revision', $draft), ['notes' => 'Periksa lampiran.'])->assertRedirect();
        $this->assertSame(CurriculumStatus::REVISION, $draft->fresh()->status);
        $this->actingAs($admin)->post(route('admin.curricula.submit.store', $draft))->assertSessionHasErrors('submission');
        $this->post(route('admin.curricula.submit.store', $draft), ['confirm_copied_documents' => '1'])->assertRedirect(route('admin.curricula.index'));
        $this->actingAs($kaprodi)->post(route('kaprodi.submissions.approve', $draft))->assertRedirect();
        $this->assertSame(CurriculumStatus::APPROVED, $draft->fresh()->status);
        $this->assertSame(CurriculumStatus::PUBLISHED, $source->fresh()->status);
        $this->actingAs($university)->post(route('university-admin.publications.store', $draft), ['confirm' => '1'])->assertRedirect(route('university-admin.publications.index'));
        $this->assertSame(CurriculumStatus::ARCHIVED, $source->fresh()->status);
        $this->assertSame(CurriculumStatus::PUBLISHED, $draft->fresh()->status);
        $this->assertSame([$copy->id], AuditLog::where('action', 'curriculum.submitted')->latest('id')->firstOrFail()->new_values['confirmed_copied_document_ids']);
        $this->assertGreaterThan(0, Notification::query()->count());
        $this->get(route('study-programs.curricula.index', $program))->assertOk()->assertSee('Kurikulum Sumber')->assertSee('Kurikulum Perbaikan 2024')->assertSee('Versi 5')->assertSee('Versi 1')->assertDontSee(self::UPDATE['update_reason']);
        $this->get(route('study-programs.curricula.documents.download', [$program, $source, $sourcePdf]))->assertOk();
        $this->get(route('study-programs.curricula.documents.download', [$program, $draft, $copy]))->assertOk();
        $this->get(route('study-programs.curricula.documents.download', [$program, $source, $sourceSk]))->assertNotFound();
        $this->actingAs($admin)->postJson(route('admin.curricula.update-draft.store', $source), self::UPDATE)->assertConflict();
    }

    public static function unfinishedStatuses(): array
    {
        return array_map(fn (CurriculumStatus $status): array => [$status], CurriculumStatus::unfinished());
    }

    public function test_cloning_legacy_visibility_keeps_unconfirmed_copies_restricted(): void
    {
        Storage::fake('documents');
        $admin = $this->admin();
        $source = $this->published($admin);
        foreach ([DocumentVisibility::LEGACY_PUBLIC, DocumentVisibility::INTERNAL, null] as $index => $visibility) {
            $this->putSourceFile(Document::factory()->for($source)->create(['title' => 'Source '.$index, 'visibility' => $visibility]));
        }

        $draft = app(CurriculumUpdateService::class)->create($admin, $source, CurriculumUpdateType::REGULAR, 'Periksa salinan');
        $this->assertSame(['legacy_public', 'internal', null], $source->documents()->orderBy('id')->toBase()->pluck('visibility')->all());
        $this->assertSame([null, 'internal', null], $draft->documents()->orderBy('id')->toBase()->pluck('visibility')->all());
        foreach ($draft->documents as $document) {
            $this->assertTrue($document->copied_for_update);
            $this->assertStringStartsWith('curricula/'.$draft->id.'/', $document->file_path);
            $this->assertSame(self::PDF, Storage::disk('documents')->get($document->file_path));
        }
    }

    #[DataProvider('unfinishedStatuses')]
    public function test_unfinished_version_blocks_update(CurriculumStatus $status): void
    {
        $admin = $this->admin();
        $source = $this->published($admin);
        Curriculum::factory()->create(['study_program_id' => $admin->study_program_id, 'status' => $status]);

        $this->actingAs($admin)->postJson(route('admin.curricula.update-draft.store', $source), self::UPDATE)->assertConflict();
        $this->assertDatabaseCount('curricula', 2);
    }

    public function test_authorization_and_legacy_conflicts_are_enforced(): void
    {
        $admin = $this->admin();
        $source = $this->published($admin);
        $url = route('admin.curricula.update-draft.store', $source);
        $this->actingAs($this->admin())->postJson($url, self::UPDATE)->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => UserRole::UNIVERSITY_ADMIN, 'is_active' => true]))->postJson($url, self::UPDATE)->assertForbidden();
        $this->actingAs($admin)->postJson(route('admin.curricula.update-draft.store', 9999), self::UPDATE)->assertNotFound();
        $this->postJson($url, ['update_type' => 'legacy', 'update_reason' => '   '])->assertUnprocessable()->assertJsonValidationErrors(['update_type', 'update_reason']);
        $this->postJson($url, ['update_type' => 'regular', 'update_reason' => str_repeat('a', 10001)])->assertUnprocessable()->assertJsonValidationErrors('update_reason');
        DB::table('users')->where('id', $admin->id)->update(['is_active' => false]);
        try {
            app(CurriculumUpdateService::class)->create($admin, $source, CurriculumUpdateType::REGULAR, 'Uji');
            $this->fail('A stale active actor must be rechecked.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('curricula', 1);
        }
        DB::table('users')->where('id', $admin->id)->update(['is_active' => true]);

        $this->actingAs($admin->refresh());
        $second = $this->published($admin);
        $this->get(route('admin.curricula.index'))->assertSee('Data Kurikulum Perlu Ditinjau')->assertDontSee('Perbarui Kurikulum');
        $this->postJson($url, self::UPDATE)->assertConflict();
        $source->update(['status' => CurriculumStatus::ARCHIVED]);
        $this->postJson($url, self::UPDATE)->assertConflict();
        $second->update(['status' => CurriculumStatus::ARCHIVED]);
        $this->get(route('admin.curricula.index'))->assertSee('Riwayat Arsip')->assertDontSee('Perbarui Kurikulum');
        $this->get(route('admin.curricula.create'))->assertForbidden();
        $this->assertDatabaseCount('curricula', 2);
    }

    public function test_missing_file_after_first_copy_cleans_only_new_files_and_allows_retry(): void
    {
        Storage::fake('documents');
        $admin = $this->admin();
        $source = $this->published($admin, true);
        $sourcePdf = $this->putSourceFile($source->documents()->where('document_type', Document::CURRICULUM)->sole());
        $missing = Document::factory()->create(['curriculum_id' => $source->id, 'file_path' => 'curricula/'.$source->id.'/documents/'.Str::uuid().'.pdf']);
        $disk = Storage::disk('documents');
        $disk->put('other/historical.pdf', self::PDF);
        $url = route('admin.curricula.update-draft.store', $source);

        $this->actingAs($admin)->postJson($url, self::UPDATE)->assertUnprocessable()->assertJsonValidationErrors('update');
        $this->assertEqualsCanonicalizing([$sourcePdf->file_path, 'other/historical.pdf'], $disk->allFiles());
        $this->assertDatabaseCount('curricula', 1);
        $this->assertDatabaseCount('audit_logs', 0);
        $this->putSourceFile($missing);
        $this->post($url, self::UPDATE)->assertRedirect();
        $draft = $admin->studyProgram->curricula()->where('status', CurriculumStatus::DRAFT)->sole();
        $this->assertSame(2, $draft->version_number);
        $copy = $draft->documents()->firstOrFail();
        $this->delete(route('admin.curricula.documents.destroy', [$draft, $copy]))->assertRedirect();
        $disk->assertMissing($copy->file_path);
        $disk->assertExists([$sourcePdf->file_path, $missing->file_path, 'other/historical.pdf']);
    }

    public function test_file_copy_failure_removes_partial_destination_and_rolls_back(): void
    {
        $disk = Storage::fake('documents');
        $admin = $this->admin();
        $source = $this->published($admin, true);
        $sourcePdf = $this->putSourceFile($source->documents()->where('document_type', Document::CURRICULUM)->sole());
        $failingDisk = \Mockery::mock($disk)->makePartial();
        $failingDisk->shouldReceive('copy')->once()->andReturnUsing(function (string $from, string $to) use ($disk): bool {
            $disk->put($to, 'partial');

            return false;
        });
        Storage::set('documents', $failingDisk);

        $this->actingAs($admin)->postJson(route('admin.curricula.update-draft.store', $source), self::UPDATE)
            ->assertUnprocessable()->assertJsonValidationErrors('update');
        $this->assertSame([$sourcePdf->file_path], $disk->allFiles());
        $this->assertDatabaseCount('curricula', 1);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_clone_refuses_an_ordinary_record_sharing_the_sk_path(): void
    {
        Storage::fake('documents');
        $admin = $this->admin();
        $source = $this->published($admin);
        $sk = $this->putSourceFile(Document::factory()->for($source)->create(['document_type' => Document::RATIFICATION_DECREE]));
        Document::factory()->for($source)->create(['file_path' => $sk->file_path]);

        $this->actingAs($admin)->post(route('admin.curricula.update-draft.store', $source), self::UPDATE)->assertSessionHasErrors('update');
        $this->assertDatabaseCount('curricula', 1);
        $this->assertSame([$sk->file_path], Storage::disk('documents')->allFiles());
    }

    public function test_database_error_after_copy_rolls_back_files_and_audit(): void
    {
        Storage::fake('documents');
        $admin = $this->admin();
        $source = $this->published($admin, true);
        $sourcePdf = $this->putSourceFile($source->documents()->where('document_type', Document::CURRICULUM)->sole());
        DB::unprepared("CREATE TRIGGER phase14c_test_abort BEFORE INSERT ON audit_logs WHEN NEW.action = 'curriculum.update_draft_created' BEGIN SELECT RAISE(ABORT, 'simulated audit failure'); END");

        try {
            app(CurriculumUpdateService::class)->create($admin, $source, CurriculumUpdateType::REGULAR, 'Uji kegagalan audit');
            $this->fail('The database error must propagate.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('simulated audit failure', $exception->getMessage());
        } finally {
            DB::unprepared('DROP TRIGGER phase14c_test_abort');
        }
        $this->assertSame([$sourcePdf->file_path], Storage::disk('documents')->allFiles());
        $this->assertDatabaseCount('curricula', 1);
        $this->assertDatabaseCount('semesters', 1);
        $this->assertDatabaseCount('curriculum_courses', 1);
        $this->assertDatabaseCount('documents', 2);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_monev_years_can_differ_and_effective_year_is_required_on_save(): void
    {
        $admin = $this->admin();
        $source = $this->published($admin);
        $source->update(['ratified_at' => '2024-07-01']);
        Document::factory()->create(['curriculum_id' => $source->id, 'document_type' => Document::RATIFICATION_DECREE]);
        $cycle = app(MonevCycleService::class)->initialize($source->studyProgram, $source);
        $minor = $cycle->obligations()->where('type', 'minor')->sole();
        $draft = app(CurriculumUpdateService::class)->create($admin, $source, CurriculumUpdateType::MONEV_MINOR, 'Perbaikan ringan.', $minor->id);

        $this->actingAs($admin)->putJson(route('admin.curricula.update', $draft), [
            ...$draft->only(['name', 'year', 'total_sks', 'total_semesters']),
            'effective_year' => null,
        ])->assertUnprocessable()->assertJsonValidationErrors('effective_year');
        $this->assertSame([2024, 2025], [$draft->year, $draft->effective_year]);
    }

    public function test_additive_migration_can_upgrade_rollback_and_retry_with_legacy_data(): void
    {
        $migration = require database_path('migrations/2026_12_07_195901_add_curriculum_update_metadata.php');
        $migration->down();
        $source = $this->published($this->admin(), true);
        $original = $source->fresh()->getAttributes();
        $documents = $source->documents()->orderBy('id')->get()->map->getAttributes()->all();
        $migration->up();
        $this->assertNull($source->fresh()->update_type);
        $this->assertNull($source->fresh()->update_reason);
        $migration->up();
        $this->assertFalse($source->documents()->firstOrFail()->copied_for_update);
        $migration->down();
        $this->assertSame($original, $source->fresh()->getAttributes());
        $this->assertSame($documents, $source->documents()->orderBy('id')->get()->map->getAttributes()->all());
        $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
        $migration->up();
    }
}
