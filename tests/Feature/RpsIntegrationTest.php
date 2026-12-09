<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Enums\CurriculumUpdateType;
use App\Enums\DocumentVisibility;
use App\Enums\UserRole;
use App\Models\Course;
use App\Models\Curriculum;
use App\Models\CurriculumCourse;
use App\Models\Document;
use App\Models\RpsDocument;
use App\Models\StudyProgram;
use App\Models\User;
use App\Services\Curriculum\CurriculumUpdateService;
use Database\Factories\RpsDocumentFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class RpsIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('documents');
    }

    public function test_catalog_and_download_use_exact_version_and_hide_private_or_missing_rps(): void
    {
        $current = $this->curriculum(CurriculumStatus::PUBLISHED);
        $archive = $this->curriculum(CurriculumStatus::ARCHIVED, $current->studyProgram);
        $currentRps = $this->rps($current);
        $archivedRps = $this->rps($archive);
        $privateRps = $this->rps($current, DocumentVisibility::INTERNAL, extraAssignment: true, filename: 'confidential.pdf');
        $missing = $this->rps($current, extraAssignment: true);
        Storage::disk('documents')->delete($missing->file_path);

        $public = $this->publicUrl($currentRps);
        $this->get($public)->assertOk()->assertDownload('rps-sintetis.pdf')
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertStreamedContent(RpsDocumentFactory::PDF);
        $this->head($public)->assertOk()->assertHeader('Accept-Ranges', 'none')->assertStreamedContent('');
        $this->get($public, ['Range' => 'bytes=0-3'])->assertOk()->assertHeader('Accept-Ranges', 'none')
            ->assertHeaderMissing('Content-Range')->assertStreamedContent(RpsDocumentFactory::PDF);
        $this->get($this->publicUrl($archivedRps))->assertOk();
        $this->get($this->publicUrl($missing))->assertNotFound();
        foreach (['GET', 'HEAD'] as $method) {
            $this->call($method, $this->publicUrl($privateRps), server: ['HTTP_RANGE' => 'bytes=0-1'])->assertNotFound()->assertDontSee('%PDF');
        }
        $this->get(route('study-programs.curricula.rps.download', [$current->studyProgram, $current, $archivedRps->assignment, $archivedRps]))->assertNotFound();
        $this->get(route('study-programs.curricula.rps.download', [$current->studyProgram, $current, $currentRps->assignment, $archivedRps]))->assertNotFound();
        $this->get(route('search', ['study_program' => $current->studyProgram->slug]))->assertOk()
            ->assertSee($public, false)->assertSee($this->publicUrl($archivedRps), false)->assertSee('RPS belum tersedia.')
            ->assertDontSee('confidential.pdf')->assertDontSee($this->publicUrl($missing), false)->assertDontSee($currentRps->file_path);
        $this->get(route('study-programs.curricula.show', [$current->studyProgram, $current]))->assertOk()
            ->assertSee($public, false)->assertDontSee('confidential.pdf');
        $this->get(route('documents.index', ['type' => 'rps', 'q' => $missing->assignment->course_code]))
            ->assertOk()->assertSee('RPS belum tersedia')->assertDontSee($this->publicUrl($missing), false)
            ->assertDontSee($missing->file_path);

        $currentRps->assignment->update(['is_active' => false]);
        $this->get($public)->assertNotFound();
        $archive->update(['published_at' => null]);
        $this->get($this->publicUrl($archivedRps))->assertNotFound();
        $currentRps->assignment->update(['is_active' => true]);
        $current->studyProgram->faculty->update(['is_active' => false]);
        $this->get($public)->assertNotFound();
        $this->get(route('documents.index', ['type' => 'rps']))->assertOk()->assertSee('0 dokumen ditemukan.');
    }

    public function test_launches_public_only_after_existing_review_and_publication(): void
    {
        $draft = $this->curriculum(CurriculumStatus::DRAFT);
        $rps = $this->rps($draft);
        $private = $this->rps($draft, DocumentVisibility::INTERNAL, extraAssignment: true);
        $this->get($this->publicUrl($rps))->assertNotFound();
        $admin = $this->actor(UserRole::STUDY_PROGRAM_ADMIN, $draft->studyProgram);
        $kaprodi = $this->actor(UserRole::HEAD_OF_STUDY_PROGRAM, $draft->studyProgram);
        $university = $this->actor(UserRole::UNIVERSITY_ADMIN, $draft->studyProgram);

        $this->actingAs($admin)->post(route('admin.curricula.submit.store', $draft))->assertRedirect();
        $this->assertSame(CurriculumStatus::SUBMITTED, $draft->fresh()->status);
        $this->get($this->publicUrl($rps))->assertNotFound();
        $this->actingAs($kaprodi)->get(route('kaprodi.submissions.show', $draft))->assertOk()->assertSee($this->internalUrl($rps), false);
        $this->get($this->internalUrl($rps))->assertOk()->assertStreamedContent(RpsDocumentFactory::PDF);
        $this->post(route('kaprodi.submissions.approve', $draft))->assertRedirect();
        $this->assertSame(CurriculumStatus::APPROVED, $draft->fresh()->status);
        $this->get($this->internalUrl($rps))->assertForbidden();
        $this->get($this->publicUrl($rps))->assertNotFound();
        $this->actingAs($university)->get(route('university-admin.publications.show', $draft))->assertOk()->assertSee($this->internalUrl($rps), false);
        $this->post(route('university-admin.publications.store', $draft), ['confirm' => '1'])->assertRedirect();
        $this->assertSame(CurriculumStatus::PUBLISHED, $draft->fresh()->status);
        $this->get($this->publicUrl($rps))->assertOk();
        $this->head($this->publicUrl($private))->assertNotFound();
        $this->get($this->internalUrl($private))->assertOk();
    }

    public function test_internal_repository_and_download_share_role_scope(): void
    {
        $current = $this->curriculum(CurriculumStatus::PUBLISHED);
        $program = $current->studyProgram;
        $archive = $this->curriculum(CurriculumStatus::ARCHIVED, $program);
        $submitted = $this->curriculum(CurriculumStatus::SUBMITTED, $program);
        $foreign = $this->curriculum(CurriculumStatus::PUBLISHED);
        $items = [$this->rps($current), $this->rps($archive), $this->rps($submitted), $this->rps($foreign)];
        $index = route('internal.documents.index', ['type' => 'rps']);
        $this->get($index)->assertRedirect(route('login'));
        foreach ([
            [UserRole::STUDY_PROGRAM_ADMIN, [0, 1, 2]],
            [UserRole::HEAD_OF_STUDY_PROGRAM, [0, 1, 2]],
            [UserRole::FACULTY_ADMIN, [0, 1]],
            [UserRole::UNIVERSITY_ADMIN, [0, 1, 2, 3]],
        ] as [$role, $allowed]) {
            $this->actingAs($this->actor($role, $program));
            $page = $this->get($index)->assertOk()->assertSee(count($allowed).' dokumen ditemukan.')
                ->assertHeader('Cache-Control', 'no-store, private');
            foreach ($items as $i => $document) {
                $url = $this->internalUrl($document);
                if (in_array($i, $allowed, true)) {
                    $page->assertSee($url, false);
                    $this->head($url)->assertOk()->assertStreamedContent('');
                } else {
                    $page->assertDontSee($url, false);
                    $this->get($url, ['Range' => 'bytes=0-1'])->assertForbidden()->assertDontSee('%PDF');
                }
            }
        }
        $rps = $items[0];
        $rps->update(['file_path' => 'rps/'.$rps->curriculum_course_id.'/../unsafe.pdf']);
        $this->get($this->internalUrl($rps))->assertForbidden()->assertDontSee('unsafe.pdf');
        $this->get(route('internal.rps.download', [$current, $items[1]->assignment, $items[1]]))->assertForbidden();
    }

    public function test_public_repository_mixes_authorized_types_before_pagination_and_search(): void
    {
        $current = $this->curriculum(CurriculumStatus::PUBLISHED);
        $archive = $this->curriculum(CurriculumStatus::ARCHIVED, $current->studyProgram);
        $draft = $this->curriculum(CurriculumStatus::DRAFT, $current->studyProgram);
        $pdf = $current->documents()->where('document_type', Document::CURRICULUM)->sole();
        $pdf->forceFill(['visibility' => DocumentVisibility::PUBLIC])->save();
        for ($i = 0; $i < 15; $i++) {
            $this->rps($current, extraAssignment: true);
        }
        $currentRps = $this->rps($current);
        $archivedRps = $this->rps($archive);
        $private = $this->rps($current, DocumentVisibility::INTERNAL, extraAssignment: true);
        $unpublished = $this->rps($draft);
        $url = route('documents.index');
        $query = ['faculty_id' => $current->studyProgram->faculty_id, 'study_program_id' => $current->study_program_id];

        $first = $this->get(route('documents.index', $query))->assertOk()->assertSee('20 dokumen ditemukan.')->viewData('documents');
        $second = $this->get(route('documents.index', $query + ['page' => 2]))->assertOk()->viewData('documents');
        $keys = $first->getCollection()->concat($second->getCollection())->map(fn (object $item): string => $item->document_type.'/'.$item->id);
        $this->assertCount(20, $keys->unique());
        $this->assertCount(15, $first);
        $this->assertCount(5, $second);
        foreach ([$currentRps, $archivedRps] as $rps) {
            $this->get(route('documents.index', $query + ['type' => 'rps', 'q' => $rps->assignment->course_code]))
                ->assertOk()->assertSee('1 dokumen ditemukan.')->assertSee($this->publicUrl($rps), false);
        }
        $this->get(route('documents.index', ['type' => 'rps', 'q' => $currentRps->assignment->course_name]))->assertOk()->assertSee('1 dokumen ditemukan.');
        $this->get(route('documents.index', ['type' => 'rps', 'status' => 'archived', 'year' => $archive->year]))
            ->assertOk()->assertSee('1 dokumen ditemukan.')->assertSee($this->publicUrl($archivedRps), false);
        foreach ([$private, $unpublished] as $rps) {
            $this->get(route('documents.index', ['type' => 'rps', 'q' => $rps->assignment->course_code]))
                ->assertOk()->assertSee('0 dokumen ditemukan.')->assertDontSee($this->publicUrl($rps), false);
        }
        $this->get($url.'?type=ratification_decree')->assertOk()->assertSee('SK Pengesahan Kurikulum')
            ->assertDontSee($current->documents()->where('document_type', Document::RATIFICATION_DECREE)->sole()->title);
    }

    public function test_cloning_rolls_back_partial_copies_and_retry_keeps_historical_rps_independent(): void
    {
        $source = $this->curriculum(CurriculumStatus::PUBLISHED);
        $first = $this->rps($source);
        $second = $this->rps($source, DocumentVisibility::INTERNAL, extraAssignment: true);
        $unattached = $this->extraAssignment($source);
        $disk = Storage::disk('documents');
        $disk->delete($second->file_path);
        $actor = $this->actor(UserRole::STUDY_PROGRAM_ADMIN, $source->studyProgram);
        $service = app(CurriculumUpdateService::class);

        try {
            $service->create($actor, $source, CurriculumUpdateType::REGULAR, 'Perbarui kurikulum');
            $this->fail('Expected missing RPS to prevent cloning.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('update', $exception->errors());
        }
        $this->assertDatabaseCount('curricula', 1);
        $this->assertDatabaseCount('curriculum_courses', 3);
        $this->assertDatabaseCount('rps_documents', 2);
        $this->assertSame([$first->file_path], $disk->allFiles('rps'));
        $this->assertDatabaseMissing('audit_logs', ['action' => 'rps.cloned']);

        $disk->put($second->file_path, RpsDocumentFactory::PDF);
        $originals = [$first->fresh()->getAttributes(), $second->fresh()->getAttributes()];
        $clone = $service->create($actor, $source, CurriculumUpdateType::REGULAR, 'Perbarui kurikulum');
        $this->assertSame($source->year, $clone->year);
        $this->assertSame(CurriculumStatus::DRAFT, $clone->status);
        foreach ([$first, $second] as $i => $original) {
            $assignment = $clone->curriculumCourses()->where('course_id', $original->assignment->course_id)->sole();
            $copy = $assignment->rpsDocument()->sole();
            $this->assertSame($original->visibility, $copy->visibility);
            $this->assertNotSame($original->file_path, $copy->file_path);
            $this->assertSame($disk->checksum($original->file_path), $disk->checksum($copy->file_path));
            $this->assertSame($originals[$i], $original->fresh()->getAttributes());
            $this->get($this->publicUrl($copy))->assertNotFound();
        }
        $this->assertNull($clone->curriculumCourses()->where('course_id', $unattached->course_id)->sole()->rpsDocument);
        $assignment = $clone->curriculumCourses()->where('course_id', $first->assignment->course_id)->sole();
        $this->actingAs($actor)->put(route('admin.curricula.courses.rps.replace', [$clone, $assignment, $assignment->rpsDocument]), [
            'visibility' => 'internal', 'file' => UploadedFile::fake()->createWithContent('revisi.pdf', RpsDocumentFactory::PDF),
        ])->assertSessionHasNoErrors();
        $this->assertSame($originals[0], $first->fresh()->getAttributes());
        $this->assertSame(RpsDocumentFactory::PDF, $disk->get($first->file_path));
        $this->get($this->publicUrl($first))->assertOk();
    }

    public function test_course_and_repository_database_query_counts_do_not_grow_per_rps(): void
    {
        $curriculum = $this->curriculum(CurriculumStatus::PUBLISHED);
        $program = $curriculum->studyProgram;
        $this->rps($curriculum);
        $this->actingAs($this->actor(UserRole::STUDY_PROGRAM_ADMIN, $program));
        $routes = [
            route('search', ['study_program' => $program->slug]),
            route('documents.index', ['type' => 'rps']),
            route('internal.documents.index', ['type' => 'rps']),
        ];
        $measure = function () use ($routes): array {
            return array_map(function (string $url): int {
                DB::flushQueryLog();
                $this->get($url)->assertOk();

                return count(DB::getQueryLog());
            }, $routes);
        };
        $this->get($routes[2])->assertOk();
        DB::enableQueryLog();
        $one = $measure();
        for ($i = 0; $i < 12; $i++) {
            $this->rps($curriculum, extraAssignment: true);
        }
        $this->assertSame($one, $measure());
        DB::disableQueryLog();
    }

    private function curriculum(CurriculumStatus $status, ?StudyProgram $program = null): Curriculum
    {
        $curriculum = Curriculum::factory()->readyForReview()->create([
            'study_program_id' => $program?->id ?? StudyProgram::factory(),
            'status' => $status, 'published_at' => in_array($status, [CurriculumStatus::PUBLISHED, CurriculumStatus::ARCHIVED], true) ? now() : null,
        ]);
        $pdf = $curriculum->documents()->where('document_type', Document::CURRICULUM)->sole();
        $pdf->update(['file_path' => 'curricula/'.$curriculum->id.'/documents/'.Str::uuid().'.pdf', 'file_size' => strlen(RpsDocumentFactory::PDF)]);
        Storage::disk('documents')->put($pdf->file_path, RpsDocumentFactory::PDF);
        $curriculum->documents()->where('document_type', Document::RATIFICATION_DECREE)
            ->update(['file_path' => 'curricula/'.$curriculum->id.'/documents/'.Str::uuid().'.pdf']);

        return $curriculum;
    }

    private function extraAssignment(Curriculum $curriculum): CurriculumCourse
    {
        return CurriculumCourse::factory()->for($curriculum)->for($curriculum->semesters()->sole())
            ->for(Course::factory()->for($curriculum->studyProgram))->create();
    }

    private function rps(Curriculum $curriculum, DocumentVisibility $visibility = DocumentVisibility::PUBLIC, bool $extraAssignment = false, string $filename = 'rps-sintetis.pdf'): RpsDocument
    {
        $assignment = $extraAssignment ? $this->extraAssignment($curriculum) : $curriculum->curriculumCourses()->oldest('id')->firstOrFail();

        return RpsDocument::factory()->for($assignment, 'assignment')->withPdf()->create(['visibility' => $visibility, 'file_name' => $filename]);
    }

    private function actor(UserRole $role, StudyProgram $program): User
    {
        return User::factory()->create([
            'role' => $role, 'study_program_id' => $program->id, 'faculty_id' => $program->faculty_id, 'is_active' => true,
        ]);
    }

    private function publicUrl(RpsDocument $document): string
    {
        $assignment = $document->assignment;

        return route('study-programs.curricula.rps.download', [$assignment->curriculum->studyProgram->slug, $assignment->curriculum, $assignment, $document]);
    }

    private function internalUrl(RpsDocument $document): string
    {
        return route('internal.rps.download', [$document->assignment->curriculum, $document->assignment, $document]);
    }
}
