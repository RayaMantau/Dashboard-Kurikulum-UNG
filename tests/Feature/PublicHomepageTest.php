<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Curriculum;
use App\Models\CurriculumReview;
use App\Models\Document;
use App\Models\Faculty;
use App\Models\Notification;
use App\Models\StudyProgram;
use App\Models\User;
use App\Services\Curriculum\MonevCycleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PublicHomepageTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_homepage_has_public_shell_and_empty_database_is_safe(): void
    {
        $this->get(route('home'))->assertOk()->assertViewIs('public.home')
            ->assertSee('SIMKUR UNG')->assertSee('Universitas Negeri Gorontalo')
            ->assertSee('Tidak ada kurikulum aktif pada halaman ini.')
            ->assertSee('href="'.route('login').'"', false)
            ->assertSee('href="'.asset('public.css').'"', false)
            ->assertDontSee('internal-sidebar')->assertDontSee('internal.css')->assertDontSee('Laravel');
        $this->assertDatabaseCount('audit_logs', 0);
        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseCount('curriculum_reviews', 0);
    }

    /** @return array<string, array{UserRole}> */
    public static function roles(): array
    {
        return collect(UserRole::cases())->mapWithKeys(fn (UserRole $role): array => [$role->value => [$role]])->all();
    }

    #[DataProvider('roles')]
    public function test_internal_users_can_browse_public_home_with_shared_dashboard_entry(UserRole $role): void
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true, 'name' => 'PrivateAccountName']);
        $this->actingAs($user)->get(route('home'))->assertOk()->assertSee('Dashboard Internal')
            ->assertSee('href="'.route('dashboard').'"', false)->assertDontSee('href="'.route('login').'"', false)
            ->assertDontSee('PrivateAccountName')->assertDontSee('/kaprodi')->assertDontSee('/admin/kurikulum')
            ->assertDontSee('internal-sidebar');
    }

    public function test_inactive_authenticated_user_can_still_read_public_page_without_gaining_internal_access(): void
    {
        $user = User::factory()->create(['role' => UserRole::UNIVERSITY_ADMIN, 'is_active' => false]);
        $this->actingAs($user)->get(route('home'))->assertOk();
        $this->get(route('dashboard'))->assertForbidden();
    }

    public function test_table_excludes_nonpublic_statuses_and_inactive_parents(): void
    {
        $faculty = Faculty::factory()->create(['name' => 'Fakultas Terbuka', 'is_active' => true]);
        $inactiveFaculty = Faculty::factory()->create(['name' => 'HiddenFacultyName', 'is_active' => false]);
        $program = StudyProgram::factory()->create(['faculty_id' => $faculty->id, 'is_active' => true, 'name' => 'Program Terbuka']);
        $inactiveProgram = StudyProgram::factory()->create(['faculty_id' => $faculty->id, 'is_active' => false, 'name' => 'HiddenProgramName']);
        $hiddenParent = StudyProgram::factory()->create(['faculty_id' => $inactiveFaculty->id, 'is_active' => true, 'name' => 'HiddenParentProgram']);
        foreach (CurriculumStatus::cases() as $status) {
            Curriculum::factory()->legacyUnfinished()->create(['study_program_id' => $program->id, 'status' => $status, 'name' => 'Version-'.$status->value]);
        }
        foreach ([$inactiveProgram, $hiddenParent] as $hidden) {
            Curriculum::factory()->create(['study_program_id' => $hidden->id, 'status' => CurriculumStatus::PUBLISHED, 'name' => 'HiddenPublished-'.$hidden->id]);
        }
        $response = $this->get(route('home', ['status' => 'draft']))->assertOk()
            ->assertSee('Version-published')->assertSee('Fakultas Terbuka')->assertSee('Program Terbuka')
            ->assertDontSee('HiddenFacultyName')->assertDontSee('HiddenProgramName')->assertDontSee('HiddenParentProgram')->assertDontSee('HiddenPublished-');
        foreach (CurriculumStatus::cases() as $status) {
            if ($status !== CurriculumStatus::PUBLISHED) {
                $response->assertDontSee('Version-'.$status->value);
            }
        }
        $this->assertCount(1, $response->viewData('faculties'));
        $this->assertCount(1, $response->viewData('programs')->getCollection()->flatMap->curricula);
        $this->actingAs(User::factory()->create(['role' => UserRole::UNIVERSITY_ADMIN, 'is_active' => true]))->get(route('home'))
            ->assertDontSee('Version-draft')->assertDontSee('Version-approved');
    }

    public function test_parent_deactivation_immediately_removes_publication_from_public_home(): void
    {
        $program = StudyProgram::factory()->create();
        Curriculum::factory()->create(['study_program_id' => $program->id, 'status' => CurriculumStatus::PUBLISHED, 'name' => 'VisibleThenHidden']);
        $this->get(route('home'))->assertSee('VisibleThenHidden');
        $program->update(['is_active' => false]);
        $this->get(route('home'))->assertDontSee('VisibleThenHidden');
        $program->update(['is_active' => true]);
        $program->faculty->update(['is_active' => false]);
        $this->get(route('home'))->assertDontSee('VisibleThenHidden');
    }

    public function test_previews_are_limited_and_deterministically_ordered_without_limiting_counts(): void
    {
        $this->travelTo(now()->startOfSecond());
        $ids = [];
        foreach (range(1, 8) as $number) {
            $faculty = Faculty::factory()->create(['name' => 'Fakultas '.sprintf('%02d', $number)]);
            $program = StudyProgram::factory()->create(['faculty_id' => $faculty->id]);
            $ids[] = Curriculum::factory()->create(['study_program_id' => $program->id, 'status' => CurriculumStatus::PUBLISHED, 'published_at' => now(), 'name' => 'Versi '.$number])->id;
        }
        $response = $this->get(route('home'))->assertOk();
        $this->assertCount(8, $response->viewData('faculties'));
        $this->assertSame($ids, $response->viewData('programs')->getCollection()->flatMap->curricula->pluck('id')->all());
        Curriculum::whereKey($ids[0])->update(['published_at' => now()->addMinute()]);
        $this->assertSame($ids[0], $this->get(route('home'))->viewData('programs')->first()->curricula->first()->id);
    }

    public function test_private_content_is_never_rendered_and_get_does_not_mutate_domain_data(): void
    {
        $curriculum = Curriculum::factory()->create(['status' => CurriculumStatus::PUBLISHED, 'description' => 'SECRET-METADATA']);
        $actor = User::factory()->create(['name' => 'SECRET-ACTOR']);
        AuditLog::create(['entity_type' => Curriculum::class, 'entity_id' => $curriculum->id, 'action' => 'curriculum.published', 'user_id' => $actor->id, 'new_values' => ['secret' => 'SECRET-AUDIT'], 'user_agent' => 'SECRET-AGENT', 'created_at' => now()]);
        CurriculumReview::create(['curriculum_id' => $curriculum->id, 'reviewer_id' => $actor->id, 'status' => 'revision', 'notes' => 'SECRET-REVIEW', 'reviewed_at' => now()]);
        Document::factory()->create(['curriculum_id' => $curriculum->id, 'file_path' => 'private/SECRET-DOCUMENT.pdf', 'uploaded_by' => $actor->id]);
        Notification::create(['user_id' => $actor->id, 'type' => 'curriculum_published', 'title' => 'SECRET-NOTIFICATION', 'message' => 'SECRET-MESSAGE']);
        $tables = ['curricula', 'audit_logs', 'notifications', 'curriculum_reviews', 'documents'];
        $before = [];
        foreach ($tables as $table) {
            $before[$table] = DB::table($table)->orderBy('id')->get()->toJson();
        }
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->get(route('home'))->assertOk()->assertDontSee('SECRET-')->assertDontSee('/storage/')->assertDontSee('/internal/')->assertDontSee('/admin/kurikulum')->assertDontSee('/kaprodi');
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        foreach ($queries as $query) {
            $this->assertDoesNotMatchRegularExpression('/^\s*(insert|update|delete|replace)\b/i', $query['query']);
            $this->assertDoesNotMatchRegularExpression('/\b(audit_logs|notifications|curriculum_reviews)\b/i', $query['query']);
        }
        foreach ($tables as $table) {
            $this->assertSame($before[$table], DB::table($table)->orderBy('id')->get()->toJson());
        }
    }

    public function test_navigation_and_table_match_the_intermediate_public_portal(): void
    {
        $program = StudyProgram::factory()->create();
        Curriculum::factory()->for($program)->create(['status' => CurriculumStatus::PUBLISHED, 'name' => 'Kurikulum Metadata', 'year' => 2018,
            'effective_year' => 2025, 'ratified_at' => null]);
        $response = $this->get(route('home'))->assertOk()->assertSee('Kurikulum Aktif Terbaru')
            ->assertDontSee('Kurikulum dalam angka')->assertDontSee('Fakultas di UNG')
            ->assertSee('Belum ditetapkan')->assertSee('PDF belum tersedia')->assertDontSee('2025')
            ->assertDontSee('href="#"', false);
        $dom = new \DOMDocument;
        @$dom->loadHTML($response->getContent());
        $xpath = new \DOMXPath($dom);
        $headings = iterator_to_array($xpath->query('//table/thead/tr/th'));
        $this->assertSame([
            'Fakultas', 'Program Studi', 'Tahun Perbaikan Kurikulum', 'Tanggal Pengesahan', 'Link File Kurikulum', 'Monev Kurikulum',
        ], array_map(fn (\DOMNode $node): string => trim($node->textContent), $headings));
        $this->assertSame('2018', trim($xpath->query('//tbody/tr/td[2]')->item(0)->textContent));
        $this->assertSame(3, $xpath->query('//nav[@id="public-navigation"]//li')->length);
        $this->assertSame(3, $xpath->query('//nav[@id="public-navigation"]//a')->length);
        $this->assertSame(1, $xpath->query('//nav[@id="public-navigation"]//a[@aria-current="page" and normalize-space(.)="Beranda"]')->length);
        $this->assertSame(1, $xpath->query('//nav[@id="public-navigation"]//a[normalize-space(.)="Mata Kuliah" and @href="'.route('search').'"]')->length);
        $this->assertSame(1, $xpath->query('//nav[@id="public-navigation"]//a[normalize-space(.)="Repositori Dokumen" and @href="'.route('documents.index').'"]')->length);
    }

    public function test_filters_apply_before_pagination_and_options_follow_the_active_faculty(): void
    {
        $faculty = Faculty::factory()->create(['name' => 'Fakultas A']);
        $other = StudyProgram::factory()->create(['name' => 'Prodi B']);
        $empty = StudyProgram::factory()->for($faculty)->create(['name' => 'Prodi Belum Terbit']);
        Curriculum::factory()->for($other)->create(['status' => CurriculumStatus::PUBLISHED]);
        Curriculum::factory()->for($empty)->create(['status' => CurriculumStatus::ARCHIVED]);
        $programs = StudyProgram::factory()->count(16)->for($faculty)->create(['name' => 'Prodi A']);
        foreach ($programs as $program) {
            Curriculum::factory()->for($program)->create(['status' => CurriculumStatus::PUBLISHED]);
        }
        $filter = ['faculty_id' => $faculty->id];
        $first = $this->get(route('home', $filter))->assertOk()->assertSee('16 kurikulum aktif ditemukan.')
            ->assertSee('href="'.route('home').'#curriculum-title">Reset Filter', false);
        $page = $first->viewData('programs');
        $this->assertSame($programs->take(15)->modelKeys(), $page->pluck('id')->all());
        $this->assertStringContainsString('faculty_id='.$faculty->id, $page->nextPageUrl());
        $this->assertStringContainsString('#curriculum-title', $page->nextPageUrl());
        $this->assertSame([$programs->last()->id], $this->get($page->nextPageUrl())->assertOk()->viewData('programs')->pluck('id')->all());
        $dom = new \DOMDocument;
        @$dom->loadHTML($first->getContent());
        $xpath = new \DOMXPath($dom);
        $this->assertSame(0, $xpath->query('//select[@id="curriculum-program"]/option[@value="'.$other->id.'"]')->length);
        $this->assertSame(1, $xpath->query('//select[@id="curriculum-program"]/option[@value="'.$empty->id.'"]')->length);
        $this->assertSame(17, $this->get(route('home'))->assertOk()->viewData('programs')->total());
        foreach ([[], $filter] as $selection) {
            $combined = $this->get(route('home', $selection + ['study_program_id' => $programs->first()->id]))->assertOk();
            $this->assertSame([$programs->first()->id], $combined->viewData('programs')->pluck('id')->all());
            $this->assertSame($programs->first()->id, $combined->viewData('programId'));
        }
        $this->get(route('home', $filter + ['study_program_id' => $empty->id]))
            ->assertOk()->assertSee('0 kurikulum aktif ditemukan.')->assertSee('Tidak ada kurikulum aktif pada halaman ini.');
    }

    public function test_invalid_filters_never_fall_back_to_an_unfiltered_result(): void
    {
        $visible = Curriculum::factory()->create(['status' => CurriculumStatus::PUBLISHED, 'name' => 'Visible Curriculum']);
        $inactiveFaculty = Faculty::factory()->create(['is_active' => false]);
        $hiddenParent = StudyProgram::factory()->for($inactiveFaculty)->create();
        $inactiveProgram = StudyProgram::factory()->create(['is_active' => false]);
        $otherFaculty = Faculty::factory()->create();
        foreach ([
            'faculty_id=987654', 'faculty_id=-1', 'faculty_id[]=1', 'faculty_id=abc', 'study_program_id=987654',
            'study_program_id[]=1', 'faculty_id='.$inactiveFaculty->id, 'study_program_id='.$inactiveProgram->id,
            'study_program_id='.$hiddenParent->id, 'faculty_id='.$otherFaculty->id.'&study_program_id='.$visible->study_program_id,
            'faculty_id='.$otherFaculty->id.'&faculty_id='.$visible->studyProgram->faculty_id,
            'study_program_id[]=1&study_program_id='.$visible->study_program_id,
        ] as $query) {
            $this->get(route('home').'?'.$query)->assertUnprocessable()->assertDontSee('Visible Curriculum')
                ->assertSee('aria-invalid="true"', false)->assertViewHas('programs', null);
        }
    }

    public function test_preview_text_is_escaped_and_queries_do_not_grow_with_records(): void
    {
        $program = StudyProgram::factory()->create(['name' => '<script>PROGRAM</script>']);
        $program->faculty->update(['name' => '<script>FACULTY</script>']);
        $first = Curriculum::factory()->withRatification()->create(['study_program_id' => $program->id, 'name' => '<script>CURRICULUM</script>', 'published_at' => now(), 'status' => CurriculumStatus::PUBLISHED]);
        app(MonevCycleService::class)->initialize($program, $first);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->get(route('home'))->assertOk()->assertSee($first->name)->assertDontSee('<script>CURRICULUM</script>', false)
            ->assertDontSee('<script>FACULTY</script>', false)->assertDontSee('<script>PROGRAM</script>', false);
        $count = count(DB::getQueryLog());
        $this->assertSame(9, $count);
        DB::disableQueryLog();
        Curriculum::factory()->count(10)->create(['status' => CurriculumStatus::PUBLISHED]);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->get(route('home'))->assertOk();
        $this->assertSame($count, count(DB::getQueryLog()));
        DB::disableQueryLog();
    }
}
