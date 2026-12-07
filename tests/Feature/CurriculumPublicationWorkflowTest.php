<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Curriculum;
use App\Models\CurriculumReview;
use App\Models\Document;
use App\Models\Notification;
use App\Models\StudyProgram;
use App\Models\User;
use App\Services\Curriculum\CurriculumPublicationService;
use App\Services\Curriculum\CurriculumReviewService;
use App\Services\NotificationTargetResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CurriculumPublicationWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function actor(UserRole $role, ?Curriculum $curriculum = null): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true,
            'study_program_id' => $curriculum?->study_program_id,
            'faculty_id' => $curriculum?->studyProgram->faculty_id]);
    }

    public function test_approval_notifies_only_active_university_admins_and_publication_notifies_program_roles(): void
    {
        $curriculum = Curriculum::factory()->readyForReview()->create(['status' => CurriculumStatus::SUBMITTED]);
        $head = $this->actor(UserRole::HEAD_OF_STUDY_PROGRAM, $curriculum);
        $admin = $this->actor(UserRole::STUDY_PROGRAM_ADMIN, $curriculum);
        $publisher = $this->actor(UserRole::UNIVERSITY_ADMIN);
        $second = $this->actor(UserRole::UNIVERSITY_ADMIN);
        $this->actor(UserRole::UNIVERSITY_ADMIN)->update(['is_active' => false]);
        $this->actor(UserRole::STUDY_PROGRAM_ADMIN, $curriculum)->update(['is_active' => false]);
        $this->actor(UserRole::HEAD_OF_STUDY_PROGRAM, Curriculum::factory()->create());
        $this->actingAs($head)->post(route('kaprodi.submissions.approve', $curriculum))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(CurriculumStatus::APPROVED, $curriculum->fresh()->status);
        $this->assertEqualsCanonicalizing([$publisher->id, $second->id], Notification::where('type', 'curriculum_approved')->pluck('user_id')->all());
        $notification = $publisher->notifications()->sole();
        $this->assertSame(route('university-admin.publications.show', $curriculum), app(NotificationTargetResolver::class)->resolve($publisher, collect([$notification]))[$notification->id]);
        $this->actingAs($publisher)->get(route('university-admin.publications.show', $curriculum))->assertOk()->assertSee($head->name);
        $this->post(route('university-admin.publications.store', $curriculum), ['confirm' => '1'])->assertSessionHasNoErrors()->assertRedirect(route('university-admin.publications.index'));
        $this->assertEqualsCanonicalizing([$admin->id, $head->id], Notification::where('type', 'curriculum_published')->pluck('user_id')->all());
        $this->assertDatabaseHas('audit_logs', ['action' => 'curriculum.published', 'entity_id' => $curriculum->id, 'user_id' => $publisher->id]);
        $before = Notification::count();
        $this->post(route('university-admin.publications.store', $curriculum), ['confirm' => '1'])->assertForbidden();
        $this->assertSame($before, Notification::count());
        $this->put(route('admin.curricula.update', $curriculum), ['name' => 'Forged'])->assertForbidden();
    }

    public function test_old_kaprodi_publication_endpoints_are_removed_and_policy_denies_publication(): void
    {
        $curriculum = Curriculum::factory()->readyForReview()->create(['status' => CurriculumStatus::APPROVED]);
        $head = $this->actor(UserRole::HEAD_OF_STUDY_PROGRAM, $curriculum);
        $this->assertFalse($head->can('publish', $curriculum));
        $this->actingAs($head)->get('/kaprodi/pengajuan/'.$curriculum->id.'/publish')->assertNotFound();
        $this->post('/kaprodi/pengajuan/'.$curriculum->id.'/publish')->assertNotFound();
        $this->get(route('dashboard'))->assertOk()->assertSee('Menunggu Publikasi')->assertDontSee('Publikasikan Kurikulum');
        $this->post(route('university-admin.publications.store', $curriculum), ['confirm' => '1'])->assertForbidden();
        $this->assertSame(CurriculumStatus::APPROVED, $curriculum->fresh()->status);
    }

    public function test_legacy_approved_is_readable_but_readiness_and_confirmation_block_publication(): void
    {
        $curriculum = Curriculum::factory()->create(['status' => CurriculumStatus::APPROVED]);
        $publisher = $this->actor(UserRole::UNIVERSITY_ADMIN);
        $before = $curriculum->fresh()->getAttributes();
        $this->actingAs($publisher)->get(route('university-admin.publications.index'))->assertOk()->assertSee($curriculum->name);
        $this->get(route('university-admin.publications.show', $curriculum))->assertOk()->assertSee('SK pengesahan kurikulum wajib diunggah.');
        $this->post(route('university-admin.publications.store', $curriculum))->assertSessionHasErrors('confirm');
        $this->post(route('university-admin.publications.store', $curriculum), ['confirm' => '1'])->assertSessionHasErrors('publication');
        $this->assertSame($before, $curriculum->fresh()->getAttributes());
        $this->assertDatabaseCount('audit_logs', 0);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_approval_rechecks_readiness_without_creating_review_or_notifications(): void
    {
        $curriculum = Curriculum::factory()->create(['status' => CurriculumStatus::SUBMITTED]);
        $this->actingAs($this->actor(UserRole::HEAD_OF_STUDY_PROGRAM, $curriculum))
            ->post(route('kaprodi.submissions.approve', $curriculum))->assertSessionHasErrors('review');
        $this->assertSame(CurriculumStatus::SUBMITTED, $curriculum->fresh()->status);
        $this->assertDatabaseCount('curriculum_reviews', 0);
        $this->assertDatabaseCount('audit_logs', 0);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_latest_revision_note_is_escaped_scoped_and_hidden_after_resubmission(): void
    {
        $curriculum = Curriculum::factory()->readyForReview()->create(['status' => CurriculumStatus::SUBMITTED]);
        $head = $this->actor(UserRole::HEAD_OF_STUDY_PROGRAM, $curriculum);
        $admin = $this->actor(UserRole::STUDY_PROGRAM_ADMIN, $curriculum);
        CurriculumReview::create(['curriculum_id' => $curriculum->id, 'reviewer_id' => $head->id, 'status' => 'revision', 'notes' => 'Catatan lama', 'reviewed_at' => now()->subDay()]);
        $notes = "Perbaiki <script>alert(1)</script>\n".str_repeat('Catatan panjang ', 100);
        app(CurriculumReviewService::class)->requestRevision($head, $curriculum, $notes);
        $foreign = Curriculum::factory()->create(['status' => CurriculumStatus::REVISION]);
        CurriculumReview::create(['curriculum_id' => $foreign->id, 'reviewer_id' => $head->id, 'status' => 'revision', 'notes' => 'RAHASIA PRODI LAIN']);
        $this->actingAs($admin)->get(route('admin.curricula.index'))->assertOk()->assertSee('Catatan Kaprodi')->assertSee($notes)
            ->assertDontSee('<script>alert(1)</script>', false)->assertDontSee('Catatan lama')->assertDontSee('RAHASIA PRODI LAIN');
        $this->get(route('dashboard'))->assertOk()->assertSee($notes);
        $this->post(route('admin.curricula.submit.store', $curriculum))->assertSessionHasNoErrors();
        $this->get(route('admin.curricula.index'))->assertOk()->assertDontSee('Catatan Kaprodi')->assertDontSee($notes);
        $this->get(route('internal.curricula.history', $curriculum))->assertOk()->assertSee('Catatan lama')->assertSee($notes);
    }

    public function test_publication_download_preserves_private_sk_and_nested_ownership(): void
    {
        Storage::fake('documents');
        $curriculum = Curriculum::factory()->readyForReview()->create(['status' => CurriculumStatus::APPROVED]);
        $sk = $curriculum->documents()->where('document_type', Document::RATIFICATION_DECREE)->sole();
        $sk->update(['file_path' => 'curricula/'.$curriculum->id.'/documents/'.Str::uuid().'.pdf']);
        Storage::disk('documents')->put($sk->file_path, '%PDF-1.7 private SK');
        $publisher = $this->actor(UserRole::UNIVERSITY_ADMIN);
        $url = route('university-admin.publications.documents.download', [$curriculum, $sk]);
        $this->actingAs($publisher)->get($url)->assertOk()->assertStreamedContent('%PDF-1.7 private SK')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get(route('university-admin.publications.show', $curriculum))->assertOk()->assertDontSee($sk->file_path)->assertSee('SK Pengesahan (privat)');
        $other = Document::factory()->create();
        $this->get(route('university-admin.publications.documents.download', [$curriculum, $other]))->assertForbidden();
        $this->actingAs($this->actor(UserRole::FACULTY_ADMIN, $curriculum))->get($url)->assertForbidden();
        $curriculum->update(['status' => CurriculumStatus::PUBLISHED]);
        $this->get(route('study-programs.curricula.documents.download', [$curriculum->studyProgram, $curriculum, $sk]))->assertNotFound();
        Storage::disk('documents')->delete($sk->file_path);
        $this->actingAs($publisher)->get($url)->assertNotFound();
        $sk->update(['file_path' => '../.env']);
        $this->get($url)->assertNotFound();
    }

    public function test_publication_uses_fresh_database_program_and_preserves_historical_actor(): void
    {
        $curriculum = Curriculum::factory()->readyForReview()->create(['status' => CurriculumStatus::APPROVED]);
        $program = StudyProgram::factory()->create();
        Curriculum::whereKey($curriculum->id)->update(['study_program_id' => $program->id]);
        $old = Curriculum::factory()->create(['study_program_id' => $program->id, 'status' => CurriculumStatus::PUBLISHED]);
        $historicalActor = $this->actor(UserRole::HEAD_OF_STUDY_PROGRAM, $old);
        $historical = AuditLog::create(['user_id' => $historicalActor->id, 'action' => 'curriculum.published', 'entity_type' => Curriculum::class, 'entity_id' => $old->id, 'created_at' => now()->subYear()]);
        $before = $historical->fresh()->getAttributes();
        app(CurriculumPublicationService::class)->publish($this->actor(UserRole::UNIVERSITY_ADMIN), $curriculum);
        $this->assertSame(CurriculumStatus::ARCHIVED, $old->fresh()->status);
        $this->assertSame($program->id, $curriculum->fresh()->study_program_id);
        $this->assertSame($before, $historical->fresh()->getAttributes());
    }

    public function test_queue_search_and_faculty_filter_preserve_pagination_and_exclude_other_statuses(): void
    {
        $program = StudyProgram::factory()->create(['name' => 'Program Sasaran']);
        Curriculum::factory()->legacyUnfinished()->count(16)->create(['study_program_id' => $program->id, 'status' => CurriculumStatus::APPROVED]);
        Curriculum::factory()->create(['status' => CurriculumStatus::APPROVED, 'name' => 'Fakultas lain']);
        Curriculum::factory()->legacyUnfinished()->create(['study_program_id' => $program->id, 'status' => CurriculumStatus::SUBMITTED, 'name' => 'Belum disetujui']);
        $filters = ['faculty_id' => $program->faculty_id, 'search' => '  Sasaran  '];
        $response = $this->actingAs($this->actor(UserRole::UNIVERSITY_ADMIN))->get(route('university-admin.publications.index', $filters))
            ->assertOk()->assertDontSee('Fakultas lain')->assertDontSee('Belum disetujui');
        $this->assertSame(16, $response->viewData('curricula')->total());
        $this->assertCount(15, $response->viewData('curricula')->items());
        $this->assertStringContainsString('faculty_id='.$program->faculty_id, $response->viewData('curricula')->nextPageUrl());
        $this->assertStringContainsString('search=Sasaran', $response->viewData('curricula')->nextPageUrl());
        $this->get(route('university-admin.publications.index', [...$filters, 'page' => 2]))->assertOk()->assertViewHas('curricula', fn ($rows) => $rows->count() === 1);
    }

    public function test_revision_index_does_not_query_notes_per_curriculum(): void
    {
        $curriculum = Curriculum::factory()->create(['status' => CurriculumStatus::REVISION]);
        $admin = $this->actor(UserRole::STUDY_PROGRAM_ADMIN, $curriculum);
        CurriculumReview::create(['curriculum_id' => $curriculum->id, 'reviewer_id' => $admin->id, 'status' => 'revision', 'notes' => 'Catatan']);
        $counts = [];
        foreach ([0, 8] as $extra) {
            if ($extra > 0) {
                foreach (Curriculum::factory()->legacyUnfinished()->count($extra)->create(['study_program_id' => $curriculum->study_program_id, 'status' => CurriculumStatus::REVISION]) as $other) {
                    CurriculumReview::create(['curriculum_id' => $other->id, 'reviewer_id' => $admin->id, 'status' => 'revision', 'notes' => 'Catatan tambahan']);
                }
            }
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->actingAs($admin->fresh())->get(route('admin.curricula.index'))->assertOk();
            $counts[] = count(DB::getQueryLog());
            DB::disableQueryLog();
        }
        $this->assertSame($counts[0], $counts[1]);
    }
}
