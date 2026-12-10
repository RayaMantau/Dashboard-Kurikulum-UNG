<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Enums\DocumentVisibility;
use App\Enums\UserRole;
use App\Models\Curriculum;
use App\Models\Document;
use App\Models\MonevReportFile;
use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class DocumentRepositoryTest extends TestCase
{
    use RefreshDatabase;

    private const PDF = "%PDF-1.4\n%%EOF";

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('documents');
    }

    private function document(Curriculum $curriculum, string $title, ?DocumentVisibility $visibility = DocumentVisibility::PUBLIC, string $type = Document::CURRICULUM): Document
    {
        $path = 'curricula/'.$curriculum->id.'/documents/'.Str::uuid().'.pdf';
        Storage::disk('documents')->put($path, self::PDF);

        return Document::factory()->for($curriculum)->create([
            'title' => $title, 'file_path' => $path, 'file_name' => "../original\r\n-file.pdf",
            'document_type' => $type, 'visibility' => $visibility,
        ]);
    }

    private function publicUrl(Curriculum $curriculum, Document $document): string
    {
        return route('study-programs.curricula.documents.download', [$curriculum->studyProgram->slug, $curriculum, $document]);
    }

    public function test_public_projection_filters_before_search_and_never_returns_sensitive_metadata(): void
    {
        $current = Curriculum::factory()->create(['status' => CurriculumStatus::PUBLISHED, 'year' => 2026]);
        $archived = Curriculum::factory()->for($current->studyProgram)->create(['status' => CurriculumStatus::ARCHIVED, 'published_at' => now()->subYear(), 'year' => 2025]);
        $ambiguous = Curriculum::factory()->for($current->studyProgram)->create(['status' => CurriculumStatus::ARCHIVED]);
        $draft = Curriculum::factory()->for($current->studyProgram)->create();
        $hiddenProgram = StudyProgram::factory()->create(['name' => 'Private option']);
        $inactive = StudyProgram::factory()->create(['is_active' => false]);
        $this->document($current, 'PDF Aktif');
        $this->document($archived, 'PDF Arsip', DocumentVisibility::LEGACY_PUBLIC);
        $this->document($ambiguous, 'Ambiguous archive');
        $this->document($draft, 'Draft secret');
        $this->document($current, 'Legacy secret', null);
        $this->document($current, 'Internal secret', DocumentVisibility::INTERNAL);
        $this->document(Curriculum::factory()->for($hiddenProgram)->create(['status' => CurriculumStatus::PUBLISHED]), 'Private program document', DocumentVisibility::INTERNAL);
        $this->document(Curriculum::factory()->for($inactive)->create(['status' => CurriculumStatus::PUBLISHED]), 'Inactive secret');
        $badPath = $this->document($current, 'Unsafe path title');
        $badPath->update(['file_path' => 'curricula/'.$current->id.'/documents/../secret.pdf']);
        $sk = $this->document($current, 'SK Secret Label', DocumentVisibility::PUBLIC, Document::RATIFICATION_DECREE);
        $alias = $this->document($current, 'Alias of confidential file');
        $alias->update(['file_path' => $sk->file_path]);
        $monev = MonevReportFile::factory()->create(['original_name' => 'Monev secret.pdf']);

        $this->get(route('documents.index'))->assertOk()->assertSee('3 dokumen ditemukan.')
            ->assertSeeInOrder(['PDF Aktif', 'PDF Arsip'])
            ->assertSeeText('SK Pengesahan Kurikulum')->assertSeeText('Login untuk Mengakses')->assertSeeText('Terkunci')
            ->assertDontSee('secret')->assertDontSee('Private option')->assertDontSee('original-file.pdf')
            ->assertDontSee('Ambiguous archive')->assertDontSee('Unsafe path title')->assertDontSee('Alias of confidential file')
            ->assertDontSee($sk->file_path)->assertDontSee($this->publicUrl($current, $sk))->assertDontSee($monev->path);
        $this->get($this->publicUrl($current, $alias))->assertNotFound();
        $this->get(route('documents.index', ['q' => 'secret']))->assertOk()->assertSee('0 dokumen ditemukan.');
        $this->get(route('documents.index', ['q' => 'SK Pengesahan', 'type' => Document::RATIFICATION_DECREE]))
            ->assertOk()->assertSee('1 dokumen ditemukan.');
        $this->get(route('documents.index', ['q' => '%']))->assertOk()->assertSee('0 dokumen ditemukan.');
        $this->get(route('documents.index', ['status' => 'archived', 'year' => 2025]))->assertOk()->assertSee('1 dokumen ditemukan.')->assertSee('PDF Arsip');
        $this->get(route('documents.index', ['study_program_id' => $hiddenProgram->id]))->assertUnprocessable();
    }

    public function test_combined_filters_pagination_and_query_count_are_bounded(): void
    {
        $current = Curriculum::factory()->create(['status' => CurriculumStatus::PUBLISHED]);
        $other = Curriculum::factory()->create(['status' => CurriculumStatus::PUBLISHED]);
        $this->document($other, 'Visible elsewhere');
        $this->document($current, 'PDF A01');
        $url = route('documents.index', [
            'faculty_id' => $current->studyProgram->faculty_id, 'study_program_id' => $current->study_program_id,
            'type' => Document::CURRICULUM, 'q' => 'PDF A',
        ]);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->get($url)->assertOk()->assertSee('1 dokumen ditemukan.');
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        foreach (range(2, 16) as $number) {
            $this->document($current, sprintf('PDF A%02d', $number));
            $this->document($current, 'PDF A Hidden', DocumentVisibility::INTERNAL);
        }
        DB::enableQueryLog();
        DB::flushQueryLog();
        $firstPage = $this->get($url)->assertOk()->assertSee('16 dokumen ditemukan.')->assertSeeInOrder(['PDF A16', 'PDF A02'])
            ->assertDontSee('PDF A01')->assertDontSee('PDF A Hidden')->viewData('documents');
        $this->assertSame($queries, count(DB::getQueryLog()));
        $this->assertLessThanOrEqual(5, $queries);
        DB::disableQueryLog();
        $this->assertStringContainsString('q=PDF%20A', $firstPage->nextPageUrl());
        $this->get($firstPage->nextPageUrl())->assertOk()->assertSee('PDF A01')->assertDontSee('PDF A02');
        $this->get(route('documents.index', ['faculty_id' => $current->studyProgram->faculty_id, 'study_program_id' => $other->study_program_id]))
            ->assertUnprocessable()->assertSee('Pilih Program Studi dari Fakultas yang dipilih.');
        $this->get(route('documents.index').'?type=curriculum&type=ratification_decree')->assertUnprocessable();
        $this->get(route('documents.index').'?faculty_id[]=1')->assertUnprocessable();
    }

    public function test_downloads_recheck_visibility_for_direct_get_head_and_range_requests(): void
    {
        $current = Curriculum::factory()->create(['status' => CurriculumStatus::PUBLISHED]);
        $document = $this->document($current, 'Downloadable');
        $internal = $this->document($current, 'Internal ordinary', DocumentVisibility::INTERNAL);
        $unresolved = $this->document($current, 'Unclassified', null);
        $sk = $this->document($current, 'Confidential title', DocumentVisibility::PUBLIC, Document::RATIFICATION_DECREE);
        $url = $this->publicUrl($current, $document);
        $headers = ['Range' => 'bytes=0-2'];

        $this->get($url, $headers)->assertOk()->assertDownload('original-file.pdf')->assertHeader('Accept-Ranges', 'none')
            ->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff')->assertStreamedContent(self::PDF);
        $head = $this->head($url, $headers)->assertOk()->assertDownload('original-file.pdf')->assertStreamedContent('');
        $this->assertStringContainsString('no-store', $head->headers->get('Cache-Control'));
        foreach ([$internal, $unresolved, $sk] as $hidden) {
            $privateUrl = $this->publicUrl($current, $hidden);
            $this->get($privateUrl, $headers)->assertNotFound()->assertDontSee(self::PDF)->assertDontSee($hidden->file_path);
            $this->head($privateUrl, $headers)->assertNotFound()->assertHeaderMissing('Content-Disposition');
        }

        $viewerUrl = fn (Document $pdf): string => route('study-programs.curricula.documents.viewer',
            [$current->studyProgram->slug, $current, $pdf, 'from' => 'home', 'page' => 1]);
        $this->get(route('home'))->assertOk()->assertSee($viewerUrl($document))->assertDontSee($viewerUrl($internal));
        $this->get(route('study-programs.curricula.show', [$current->studyProgram->slug, $current]))->assertOk()
            ->assertSee('Downloadable')->assertDontSee('Internal ordinary')->assertDontSee('Confidential title')->assertDontSee('Unclassified');
        Storage::disk('documents')->delete($document->file_path);
        $this->head($url, $headers)->assertNotFound()->assertHeaderMissing('Content-Disposition');
    }

    public function test_internal_listing_and_download_use_the_same_role_scope(): void
    {
        $current = Curriculum::factory()->create(['status' => CurriculumStatus::PUBLISHED]);
        $draft = Curriculum::factory()->for($current->studyProgram)->create();
        $other = Curriculum::factory()->create(['status' => CurriculumStatus::PUBLISHED]);
        $document = $this->document($current, 'Scoped SK', DocumentVisibility::INTERNAL, Document::RATIFICATION_DECREE);
        $draftPdf = $this->document($draft, 'Scoped draft', DocumentVisibility::INTERNAL);
        $otherPdf = $this->document($other, 'Foreign PDF', DocumentVisibility::INTERNAL);
        $index = route('internal.documents.index');
        $url = route('internal.documents.download', [$current, $document]);
        $foreignUrl = route('internal.documents.download', [$other, $otherPdf]);
        $this->get($index)->assertRedirect(route('login'));
        $this->get($url, ['Range' => 'bytes=0-2'])->assertRedirect(route('login'));

        foreach (UserRole::cases() as $role) {
            $actor = User::factory()->create([
                'role' => $role, 'study_program_id' => $current->study_program_id, 'faculty_id' => $current->studyProgram->faculty_id, 'is_active' => true,
            ]);
            $page = $this->actingAs($actor)->get($index)->assertOk()->assertSee('Scoped SK')->assertDontSee($document->file_path);
            $this->head($url)->assertOk()->assertStreamedContent('');
            if ($role === UserRole::UNIVERSITY_ADMIN) {
                $page->assertSee('3 dokumen ditemukan.')->assertSee('Foreign PDF')->assertSee('Scoped draft');
                $this->get($foreignUrl, ['Range' => 'bytes=0-2'])->assertOk()->assertStreamedContent(self::PDF);
            } else {
                $page->assertDontSee('Foreign PDF');
                $this->head($foreignUrl, ['Range' => 'bytes=0-2'])->assertForbidden()->assertHeaderMissing('Content-Disposition');
                $this->get($index.'?q=Foreign')->assertOk()->assertSee('0 dokumen ditemukan.');
                if ($role === UserRole::STUDY_PROGRAM_ADMIN) {
                    $page->assertSee('2 dokumen ditemukan.')->assertSee('Scoped draft');
                } else {
                    $page->assertSee('1 dokumen ditemukan.')->assertDontSee('Scoped draft');
                    $this->get(route('internal.documents.download', [$draft, $draftPdf]))->assertForbidden();
                }
            }
            $this->get(route('internal.documents.download', [$other, $document]))->assertForbidden();
        }

        $this->actingAs(User::factory()->create(['is_active' => false]))->get($index)->assertForbidden();
        $this->head($url)->assertForbidden();
    }
}
