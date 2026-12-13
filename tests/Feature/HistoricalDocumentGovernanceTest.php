<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Enums\CurriculumUpdateType;
use App\Enums\DocumentVisibility;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Curriculum;
use App\Models\Document;
use App\Models\RpsDocument;
use App\Models\User;
use App\Services\Curriculum\CurriculumPublicationService;
use App\Services\Curriculum\CurriculumReviewService;
use App\Services\Curriculum\CurriculumSubmissionService;
use App\Services\Curriculum\CurriculumUpdateService;
use App\Services\Document\DocumentService;
use App\Services\Document\HistoricalDocumentService;
use Database\Factories\RpsDocumentFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class HistoricalDocumentGovernanceTest extends TestCase
{
    use RefreshDatabase;

    private const PDF = "%PDF-1.4\n% synthetic curriculum\n%%EOF\n";

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('documents');
    }

    public function test_withdrawal_denies_all_new_public_requests_and_preserves_internal_evidence(): void
    {
        $curriculum = Curriculum::factory()->readyForReview()->create(['status' => CurriculumStatus::PUBLISHED, 'published_at' => now()]);
        $document = $this->pdf($curriculum, DocumentVisibility::PUBLIC);
        $assignment = $curriculum->curriculumCourses()->sole();
        $rps = RpsDocument::factory()->for($assignment, 'assignment')->withPdf()->create(['visibility' => DocumentVisibility::PUBLIC]);
        $admin = User::factory()->create(['role' => UserRole::UNIVERSITY_ADMIN, 'is_active' => true]);
        $withdraw = route('university-admin.historical-documents.withdraw', [$curriculum, $document]);
        $withdrawRps = route('university-admin.historical-rps.withdraw', [$curriculum, $assignment, $rps]);
        $pdfArgs = [$curriculum->studyProgram->slug, $curriculum, $document];
        $rpsArgs = [$curriculum->studyProgram->slug, $curriculum, $assignment, $rps];
        $this->get(route('documents.index', ['q' => $document->title]))->assertOk()->assertSeeText('1 dokumen ditemukan.');
        $this->get(route('study-programs.curricula.rps.viewer', $rpsArgs))->assertOk();
        $this->post($withdraw, ['reason' => 'Informasi sensitif.', 'confirm' => '1'])->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create(['role' => UserRole::FACULTY_ADMIN]))->postJson($withdraw, ['reason' => 'Alasan.', 'confirm' => '1'])->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => UserRole::UNIVERSITY_ADMIN, 'is_active' => false]))->postJson($withdraw, ['reason' => 'Alasan.', 'confirm' => '1'])->assertForbidden();
        $this->actingAs($admin)->get(route('university-admin.publications.show', $curriculum))->assertOk()->assertSee($withdraw)->assertSee($withdrawRps);
        $this->postJson($withdraw, ['reason' => '   '])->assertUnprocessable()->assertJsonValidationErrors(['reason', 'confirm']);
        $this->get($withdraw)->assertMethodNotAllowed();
        $other = Curriculum::factory()->create(['status' => CurriculumStatus::PUBLISHED]);
        $this->postJson(route('university-admin.historical-documents.withdraw', [$other, $document]), ['reason' => 'Alasan.', 'confirm' => '1'])->assertNotFound();
        $decree = $curriculum->documents()->where('document_type', Document::RATIFICATION_DECREE)->sole();
        $this->postJson(route('university-admin.historical-documents.withdraw', [$curriculum, $decree]), ['reason' => 'Alasan.', 'confirm' => '1'])->assertConflict();
        $input = ['reason' => 'Informasi rahasia sintetis.', 'confirm' => '1'];
        $this->post($withdraw, $input)->assertRedirect();
        $this->post($withdrawRps, $input)->assertRedirect();
        $this->postJson($withdraw, $input)->assertConflict();
        $this->postJson($withdrawRps, $input)->assertConflict();
        $this->assertDatabaseCount('document_withdrawals', 2);
        $this->assertDatabaseHas('document_withdrawals', ['document_type' => 'rps', 'document_id' => $rps->id,
            'curriculum_id' => $curriculum->id, 'curriculum_course_id' => $assignment->id, 'withdrawn_by' => $admin->id, 'reason' => $input['reason']]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'document.public_access_withdrawn', 'entity_type' => Document::class, 'entity_id' => $document->id]);
        $this->assertSame(CurriculumStatus::PUBLISHED, $curriculum->fresh()->status);
        $this->assertSame(DocumentVisibility::PUBLIC, $document->fresh()->visibility);
        $this->get(route('internal.documents.download', [$curriculum, $document]))->assertOk()->assertStreamedContent(self::PDF);
        $this->get(route('internal.rps.download', [$curriculum, $assignment, $rps]))->assertOk()->assertStreamedContent(RpsDocumentFactory::PDF);

        foreach (['documents' => $pdfArgs, 'rps' => $rpsArgs] as $type => $args) {
            foreach (['viewer', 'content', 'download'] as $operation) {
                $url = route("study-programs.curricula.{$type}.{$operation}", $args);
                $this->get($url, ['Range' => 'bytes=0-4'])->assertNotFound()->assertHeaderMissing('Content-Disposition');
                $this->head($url)->assertNotFound()->assertHeaderMissing('Content-Disposition');
            }
        }
        $this->get(route('documents.index', ['q' => $document->title]))->assertOk()->assertSeeText('0 dokumen ditemukan.')->assertDontSeeText($input['reason']);
        $this->get(route('home'))->assertOk()->assertDontSee(route('study-programs.curricula.documents.viewer', $pdfArgs));
        $this->get(route('study-programs.curricula.show', [$curriculum->studyProgram->slug, $curriculum]))->assertOk()->assertDontSeeText($document->title);
    }

    public function test_withdrawal_after_cloning_preserves_provenance_and_prevents_republishing_the_same_bytes(): void
    {
        $source = Curriculum::factory()->readyForReview()->create(['status' => CurriculumStatus::PUBLISHED, 'published_at' => now()]);
        $source->documents()->where('document_type', Document::CURRICULUM)->delete();
        $document = $this->pdf($source, DocumentVisibility::PUBLIC);
        $rps = RpsDocument::factory()->for($source->curriculumCourses()->sole(), 'assignment')->withPdf()->create(['visibility' => DocumentVisibility::PUBLIC]);
        $prodi = User::factory()->create(['role' => UserRole::STUDY_PROGRAM_ADMIN, 'is_active' => true, 'study_program_id' => $source->study_program_id]);
        $admin = User::factory()->create(['role' => UserRole::UNIVERSITY_ADMIN, 'is_active' => true]);
        $draft = app(CurriculumUpdateService::class)->create($prodi, $source, CurriculumUpdateType::REGULAR, 'Pembaruan akademik.');
        $copy = $draft->documents()->sole();
        $rpsCopy = $draft->curriculumCourses()->sole()->rpsDocument()->sole();
        $this->assertEquals($document->id, $copy->copied_from_id);
        $this->assertEquals($rps->id, $rpsCopy->copied_from_id);
        $this->assertNotSame($document->file_path, $copy->file_path);
        $this->assertNotSame($rps->file_path, $rpsCopy->file_path);
        $this->actingAs($admin);
        $input = ['reason' => 'Informasi sensitif.', 'confirm' => '1'];
        $this->post(route('university-admin.historical-documents.withdraw', [$source, $document]), $input)->assertRedirect();
        $this->post(route('university-admin.historical-rps.withdraw', [$source, $rps->assignment, $rps]), $input)->assertRedirect();
        $this->actingAs($prodi)->patch(route('admin.curricula.documents.visibility.update', [$draft, $copy]), ['visibility' => 'public'])->assertSessionHasErrors('visibility');
        $this->patch(route('admin.curricula.courses.rps.classify', [$draft, $rpsCopy->assignment, $rpsCopy]), ['visibility' => 'public'])->assertSessionHasErrors('visibility');

        $service = app(DocumentService::class);
        try {
            $service->upload($prodi, $draft, 'Salinan dengan nama baru', UploadedFile::fake()->createWithContent('salinan.pdf', self::PDF), visibility: DocumentVisibility::PUBLIC);
            $this->fail('Identical withdrawn PDF was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('visibility', $exception->errors());
        }
        $replacement = $service->upload($prodi, $draft, 'Dokumen terkoreksi', UploadedFile::fake()->createWithContent('koreksi.pdf', "%PDF-1.4\n% corrected\n%%EOF\n"), visibility: DocumentVisibility::PUBLIC);
        $viewer = fn (Curriculum $version, Document $pdf): string => route('study-programs.curricula.documents.viewer', [$source->studyProgram->slug, $version, $pdf]);
        $this->get($viewer($draft, $replacement))->assertNotFound();
        Storage::disk('documents')->assertExists([$document->file_path, $copy->file_path, $rps->file_path, $rpsCopy->file_path]);

        $draft->update(['ratified_at' => '2026-01-01', 'external_document_url' => 'https://example.test/koreksi.pdf']);
        Document::factory()->for($draft)->create(['document_type' => Document::RATIFICATION_DECREE]);
        $kaprodi = User::factory()->create(['role' => UserRole::HEAD_OF_STUDY_PROGRAM, 'is_active' => true, 'study_program_id' => $draft->study_program_id]);
        app(CurriculumSubmissionService::class)->submit($prodi, $draft, confirmsCopiedDocuments: true);
        app(CurriculumReviewService::class)->approve($kaprodi, $draft);
        $published = app(CurriculumPublicationService::class)->publish($admin, $draft);
        $this->assertSame(CurriculumStatus::ARCHIVED, $source->fresh()->status);
        $this->get($viewer($published, $replacement))->assertOk();
        $this->get($viewer($published, $copy))->assertNotFound();
        $this->get($viewer($source, $document))->assertNotFound();
    }

    public function test_legacy_classification_requires_historical_evidence_and_public_bytes(): void
    {
        $history = Curriculum::factory()->create(['status' => CurriculumStatus::ARCHIVED, 'published_at' => now()->subYear()]);
        $document = $this->pdf($history, null);
        $missing = $this->pdf($history, null);
        Storage::disk('documents')->delete($missing->file_path);
        $noEvidence = Curriculum::factory()->create(['status' => CurriculumStatus::ARCHIVED]);
        $excluded = $this->pdf($noEvidence, null);
        $explicit = $this->pdf($history, DocumentVisibility::INTERNAL);
        $classify = fn (Curriculum $curriculum, Document $pdf): string => route('university-admin.historical-documents.classify', [$curriculum, $pdf]);
        $url = route('study-programs.curricula.documents.viewer', [$history->studyProgram->slug, $history, $document]);
        $this->get($url)->assertNotFound();
        $this->actingAs(User::factory()->create(['role' => UserRole::UNIVERSITY_ADMIN, 'is_active' => true]));
        $choice = ['visibility' => 'public', 'reason' => 'Bukti arsip diperiksa.', 'confirm' => '1'];
        $this->postJson($classify($history, $missing), $choice)->assertConflict();
        $this->postJson($classify($noEvidence, $excluded), $choice)->assertConflict();
        $this->postJson($classify($history, $explicit), $choice)->assertConflict();
        $this->post($classify($history, $document), $choice)->assertRedirect();
        $this->get($url)->assertOk();
        $this->postJson($classify($history, $document), $choice)->assertConflict();
        $this->post($classify($history, $missing), ['visibility' => 'internal'] + $choice)->assertRedirect();
        $this->assertSame(DocumentVisibility::INTERNAL, $missing->fresh()->visibility);
        $this->assertDatabaseHas('audit_logs', ['action' => 'document.legacy_classified', 'entity_id' => $document->id]);
        $this->assertDatabaseHas('documents', ['id' => $missing->id, 'file_path' => $missing->file_path]);
        $this->get(route('internal.documents.index'))->assertOk()->assertSeeText('PDF belum tersedia');
    }

    public function test_governance_rolls_back_when_its_audit_cannot_be_committed(): void
    {
        $curriculum = Curriculum::factory()->create(['status' => CurriculumStatus::PUBLISHED, 'published_at' => now()]);
        $document = $this->pdf($curriculum, DocumentVisibility::PUBLIC);
        $unclassified = $this->pdf($curriculum, null);
        $admin = User::factory()->create(['role' => UserRole::UNIVERSITY_ADMIN, 'is_active' => true]);
        $history = app(HistoricalDocumentService::class);

        AuditLog::creating(static function (AuditLog $audit): void {
            if (in_array($audit->action, ['document.public_access_withdrawn', 'document.legacy_classified'], true)) {
                throw new RuntimeException('Synthetic audit storage failure');
            }
        });

        foreach ([
            fn () => $history->withdraw($admin, $curriculum, $document, 'Alasan pengujian.'),
            fn () => $history->classify($admin, $curriculum, $unclassified, DocumentVisibility::PUBLIC, 'Alasan pengujian.'),
        ] as $operation) {
            try {
                $operation();
                $this->fail('An audit failure must abort the action.');
            } catch (RuntimeException $exception) {
                $this->assertSame('Synthetic audit storage failure', $exception->getMessage());
            }
        }

        $this->assertDatabaseCount('document_withdrawals', 0);
        $this->assertSame(DocumentVisibility::PUBLIC, $document->fresh()->visibility);
        $this->assertNull($document->fresh()->content_sha256);
        $this->assertNull($unclassified->fresh()->visibility);
        $this->assertSame(self::PDF, Storage::disk('documents')->get($document->file_path));
    }

    public function test_synthetic_exact_byte_recovery_preserves_the_historical_document_record(): void
    {
        $curriculum = Curriculum::factory()->create(['status' => CurriculumStatus::ARCHIVED, 'published_at' => now()->subYear()]);
        $document = $this->pdf($curriculum, DocumentVisibility::PUBLIC);
        $original = $document->fresh()->getAttributes();
        $disk = Storage::disk('documents');
        $backup = $disk->get($document->file_path);
        $verifiedHash = hash('sha256', $backup);
        $disk->delete($document->file_path);
        $params = [$curriculum->studyProgram->slug, $curriculum, $document];
        $viewer = route('study-programs.curricula.documents.viewer', $params);
        $this->get($viewer)->assertNotFound()->assertSeeText('PDF belum tersedia');
        $this->get(route('documents.index', ['q' => $document->title]))->assertOk()
            ->assertSeeText($document->title)->assertSeeText('PDF belum tersedia')->assertDontSee($viewer);
        $this->assertSame($original, $document->fresh()->getAttributes());

        $disk->assertMissing($document->file_path);
        $disk->put($document->file_path, $backup);
        $this->assertSame($verifiedHash, hash('sha256', $disk->get($document->file_path)));
        $this->get(route('study-programs.curricula.documents.download', $params))->assertOk()->assertStreamedContent($backup);
        $this->assertSame($original, $document->fresh()->getAttributes());
    }

    private function pdf(Curriculum $curriculum, ?DocumentVisibility $visibility): Document
    {
        $path = 'curricula/'.$curriculum->id.'/documents/'.Str::uuid().'.pdf';
        Storage::disk('documents')->put($path, self::PDF);

        return Document::factory()->for($curriculum)->create([
            'title' => 'Kebijakan sintetis '.Str::random(8), 'file_path' => $path,
            'file_type' => 'application/pdf', 'file_size' => strlen(self::PDF), 'visibility' => $visibility,
        ]);
    }
}
