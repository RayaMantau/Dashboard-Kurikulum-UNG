<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Enums\DocumentVisibility;
use App\Enums\UserRole;
use App\Models\Course;
use App\Models\Curriculum;
use App\Models\CurriculumCourse;
use App\Models\Document;
use App\Models\RpsDocument;
use App\Models\Semester;
use App\Models\StudyProgram;
use App\Models\User;
use Database\Factories\RpsDocumentFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PdfViewerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('documents');
    }

    public function test_public_viewers_and_inline_content_use_the_exact_version_and_are_read_only(): void
    {
        foreach ([CurriculumStatus::PUBLISHED, CurriculumStatus::ARCHIVED] as $status) {
            [$curriculum, $pdf, $rps] = $this->version($status);
            $rps->assignment->course->update(['name' => 'Changed master course']);
            $tables = ['curricula', 'documents', 'curriculum_courses', 'rps_documents', 'audit_logs', 'curriculum_reviews'];
            $snapshot = fn (): array => array_map(fn ($table) => DB::table($table)->orderBy('id')->get()->toJson(), $tables);
            $before = $snapshot();
            foreach ([$pdf, $rps] as $file) {
                $viewer = $this->url($file, 'viewer');
                $content = $this->url($file, 'content');
                $download = $this->url($file, 'download');
                $page = $this->get($viewer)->assertOk()
                    ->assertHeader('Cache-Control', 'no-store, private')
                    ->assertHeader('Content-Security-Policy', "frame-src 'self'; frame-ancestors 'self'")
                    ->assertSee($status->label())->assertSee($curriculum->name)
                    ->assertSee($curriculum->studyProgram->faculty->name)
                    ->assertSee('Tahun Berlaku')->assertSee('2024')->assertSee('Tahun Perbaikan')->assertSee('2026')
                    ->assertSee('Buka PDF (tab baru)')->assertSee('Unduh PDF')
                    ->assertSee('src="'.parse_url($content, PHP_URL_PATH).'"', false)
                    ->assertSee('href="'.parse_url($download, PHP_URL_PATH).'"', false)
                    ->assertDontSee($file->file_path)->assertDontSee('private-name.pdf');
                if ($file instanceof RpsDocument) {
                    $page->assertSee('RPS Nama Snapshot')->assertSee('SNAP101')->assertSee('SKS')->assertSee('Semester')->assertDontSee('Changed master course');
                } else {
                    $page->assertSee('Tanggal Pengesahan')->assertSee('15/09/2026');
                }
                $filename = $file instanceof RpsDocument ? 'RPS.pdf' : 'Kurikulum.pdf';
                $this->get($content)->assertOk()->assertHeader('Content-Type', 'application/pdf')
                    ->assertHeader('Content-Disposition', 'inline; filename='.$filename)
                    ->assertHeader('Content-Length', (string) strlen(RpsDocumentFactory::PDF))
                    ->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Content-Type-Options', 'nosniff')
                    ->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('Content-Security-Policy', "frame-ancestors 'self'")
                    ->assertStreamedContent(RpsDocumentFactory::PDF);
                $this->head($content, ['Range' => 'bytes=0-1'])->assertOk()
                    ->assertHeader('Content-Length', (string) strlen(RpsDocumentFactory::PDF))->assertStreamedContent('');
                foreach (['bytes=0-5', 'bytes=1-', 'bytes=-5', 'bytes=99999-', 'garbage', 'bytes=0-1,4-5'] as $range) {
                    $this->get($content, ['Range' => $range])->assertOk()->assertHeader('Accept-Ranges', 'none')
                        ->assertHeaderMissing('Content-Range')->assertStreamedContent(RpsDocumentFactory::PDF);
                }
                $this->get($download)->assertOk()->assertDownload('private-name.pdf')->assertStreamedContent(RpsDocumentFactory::PDF);
            }
            $this->assertSame($before, $snapshot());
        }
    }

    public function test_private_viewers_and_bytes_recheck_user_role_workflow_and_nested_scope(): void
    {
        [$current, $currentPdf, $currentRps] = $this->version();
        [$submitted, $reviewPdf, $reviewRps] = $this->version(CurriculumStatus::SUBMITTED, $current->studyProgram);
        [, $draftPdf, $draftRps] = $this->version(CurriculumStatus::DRAFT, $current->studyProgram);
        [, $otherPdf, $otherRps] = $this->version();
        $this->get($this->url($reviewRps, 'viewer', true))->assertRedirect(route('login'));
        $this->head($this->url($reviewPdf, 'content', true), ['Range' => 'bytes=0-1'])->assertRedirect(route('login'));
        foreach ([$reviewPdf, $reviewRps] as $file) {
            $this->get($this->url($file, 'viewer'))->assertNotFound();
            $this->get($this->url($file, 'content'), ['Range' => 'bytes=0-1'])->assertNotFound()->assertDontSee('%PDF');
        }
        $reviewRps->update(['visibility' => DocumentVisibility::INTERNAL]);

        foreach ([
            [UserRole::STUDY_PROGRAM_ADMIN, [0, 1, 2]],
            [UserRole::HEAD_OF_STUDY_PROGRAM, [0, 1]],
            [UserRole::FACULTY_ADMIN, [0]],
            [UserRole::UNIVERSITY_ADMIN, [0, 1, 2, 3]],
        ] as [$role, $allowed]) {
            $this->actingAs($this->actor($role, $current->studyProgram));
            foreach ([[$currentPdf, $currentRps], [$reviewPdf, $reviewRps], [$draftPdf, $draftRps], [$otherPdf, $otherRps]] as $index => $files) {
                foreach ($files as $file) {
                    $viewer = $this->url($file, 'viewer', true);
                    $content = $this->url($file, 'content', true);
                    if (in_array($index, $allowed, true)) {
                        $this->get($viewer)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
                        $this->get($content, ['Range' => 'bytes=0-1'])->assertOk()
                            ->assertHeader('Content-Disposition', 'inline; filename=private-name.pdf')->assertStreamedContent(RpsDocumentFactory::PDF);
                        $this->head($content)->assertOk()->assertStreamedContent('');
                    } else {
                        $this->get($viewer)->assertForbidden();
                        $this->get($content, ['Range' => 'bytes=0-1'])->assertForbidden()->assertDontSee('%PDF');
                        $this->head($content)->assertForbidden()->assertHeaderMissing('Content-Range');
                    }
                }
            }
        }

        $this->actingAs($this->actor(UserRole::HEAD_OF_STUDY_PROGRAM, $current->studyProgram));
        $reviewViewer = $this->url($reviewRps, 'viewer', true).'?from=review';
        $this->get(route('kaprodi.submissions.show', $submitted))->assertOk()->assertSee($reviewViewer, false);
        $this->get($reviewViewer)->assertOk()->assertSee('Kembali ke Detail Kurikulum');
        $this->get(route('internal.rps.content', [$current, $reviewRps->assignment, $reviewRps]))->assertForbidden();
        $this->get(route('internal.documents.viewer', [$current, $reviewPdf]))->assertForbidden();

        $this->actingAs($this->actor(UserRole::STUDY_PROGRAM_ADMIN, $current->studyProgram));
        Storage::disk('documents')->delete([$draftPdf->file_path, $draftRps->file_path]);
        $this->get($this->url($draftPdf, 'viewer', true))->assertNotFound()->assertSee('Kelola Dokumen');
        $this->get($this->url($draftRps, 'viewer', true))->assertNotFound()->assertSee('Edit Mata Kuliah / RPS');

        $this->actingAs($this->actor(UserRole::UNIVERSITY_ADMIN, $current->studyProgram, false));
        $this->head($this->url($reviewRps, 'content', true))->assertForbidden();
    }

    public function test_catalog_and_repository_links_hide_private_rps_and_locked_sk_and_handle_missing_files(): void
    {
        [$curriculum, $pdf, $rps] = $this->version();
        [$other, $otherPdf, $otherRps] = $this->version();
        $sk = $curriculum->documents()->where('document_type', Document::RATIFICATION_DECREE)->sole();
        $search = route('search', ['q' => 'SNAP101', 'study_program' => $curriculum->studyProgram->slug]);
        $viewer = $this->url($rps, 'viewer').'?from=search&page=1&q=SNAP101&study_program='.$curriculum->studyProgram->slug;
        $this->get($search)->assertOk()->assertSee('href="'.e($viewer).'">Nama Snapshot</a>', false)
            ->assertSee($this->url($rps, 'download'));
        $this->get($viewer.'&return=https://external.test')->assertOk()->assertSee('Kembali ke Mata Kuliah')->assertDontSee('external.test');
        $this->get(route('documents.index'))->assertOk()->assertSee($this->url($pdf, 'viewer').'?from=repository')
            ->assertSee($this->url($rps, 'viewer').'?from=repository')
            ->assertSee('Login untuk Mengakses')->assertDontSee($this->url($sk, 'viewer'), false);
        $this->get(route('study-programs.curricula.rps.content', [$curriculum->studyProgram, $curriculum, $otherRps->assignment, $rps]))->assertNotFound();
        $this->get(route('study-programs.curricula.documents.viewer', [$other->studyProgram, $curriculum, $pdf]))->assertNotFound();
        $this->get(route('study-programs.curricula.documents.content', [$curriculum->studyProgram, $curriculum, $otherPdf]))->assertNotFound();
        $this->get($this->url($sk, 'content'))->assertNotFound();

        $rps->update(['visibility' => DocumentVisibility::INTERNAL]);
        $this->get($search)->assertOk()->assertSee('Nama Snapshot')->assertSee('RPS belum tersedia.')
            ->assertDontSee($this->url($rps, 'viewer'), false)->assertDontSee('private-name.pdf');
        $this->head($this->url($rps, 'content'), ['Range' => 'bytes=0-1'])->assertNotFound();
        $this->actingAs($this->actor(UserRole::STUDY_PROGRAM_ADMIN, $curriculum->studyProgram));
        $this->get(route('internal.documents.index'))->assertOk()->assertSee($this->url($rps, 'viewer', true))
            ->assertSee($this->url($pdf, 'viewer', true))->assertDontSee('href="'.$this->url($sk, 'viewer', true).'"', false);
        $this->get($this->url($sk, 'viewer', true))->assertForbidden();

        foreach ([$pdf, $rps] as $file) {
            $this->get($this->url($file, 'viewer', true))->assertOk();
            Storage::disk('documents')->delete($file->file_path);
            $this->get($this->url($file, 'content', true))->assertNotFound()->assertDontSee($file->file_path);
            $this->get($this->url($file, 'viewer', true))->assertNotFound()->assertSee('PDF belum tersedia.')
                ->assertDontSee('<iframe', false)->assertDontSee($file->file_path);
            $file->update(['file_path' => '../unsafe.pdf']);
            $this->get($this->url($file, 'content', true))->assertForbidden()->assertDontSee('unsafe.pdf');
        }
    }

    /** @return array{Curriculum, Document, RpsDocument} */
    private function version(CurriculumStatus $status = CurriculumStatus::PUBLISHED, ?StudyProgram $program = null): array
    {
        $curriculum = Curriculum::factory()->withRatification()->legacyUnfinished()->create([
            'study_program_id' => $program?->id ?? StudyProgram::factory(),
            'status' => $status, 'name' => 'Kurikulum QA', 'year' => 2026, 'effective_year' => 2024,
            'ratified_at' => '2026-09-15', 'total_semesters' => 1,
            'published_at' => in_array($status, [CurriculumStatus::PUBLISHED, CurriculumStatus::ARCHIVED], true) ? now() : null,
        ]);
        $pdf = Document::factory()->for($curriculum)->create(['visibility' => DocumentVisibility::LEGACY_PUBLIC,
            'file_path' => 'curricula/'.$curriculum->id.'/documents/'.Str::uuid().'.pdf',
            'file_name' => "../private\r\n-name.pdf",
        ]);
        Storage::disk('documents')->put($pdf->file_path, RpsDocumentFactory::PDF);
        $curriculum->documents()->where('document_type', Document::RATIFICATION_DECREE)
            ->update(['file_path' => 'curricula/'.$curriculum->id.'/documents/'.Str::uuid().'.pdf']);
        $course = Course::query()->whereBelongsTo($curriculum->studyProgram)->where('code', 'SNAP101')->first()
            ?? Course::factory()->for($curriculum->studyProgram)->create(['code' => 'SNAP101', 'name' => 'Nama Snapshot']);
        $semester = Semester::factory()->for($curriculum)->create(['semester_number' => 1]);
        $assignment = CurriculumCourse::factory()->for($curriculum)->for($semester)->for($course)->create();
        $rps = RpsDocument::factory()->for($assignment, 'assignment')->withPdf()->create([
            'visibility' => DocumentVisibility::PUBLIC, 'file_name' => "../private\r\n-name.pdf",
        ]);

        return [$curriculum, $pdf, $rps];
    }

    private function actor(UserRole $role, StudyProgram $program, bool $active = true): User
    {
        return User::factory()->create([
            'role' => $role, 'study_program_id' => $program->id, 'faculty_id' => $program->faculty_id, 'is_active' => $active,
        ]);
    }

    private function url(Document|RpsDocument $file, string $action, bool $internal = false): string
    {
        $curriculum = $file instanceof RpsDocument ? $file->assignment->curriculum : $file->curriculum;
        $prefix = $internal ? 'internal.' : 'study-programs.curricula.';
        $parameters = $internal ? [$curriculum] : [$curriculum->studyProgram->slug, $curriculum];
        if ($file instanceof RpsDocument) {
            return route($prefix.'rps.'.$action, [...$parameters, $file->assignment, $file]);
        }

        return route($prefix.'documents.'.$action, [...$parameters, $file]);
    }
}
