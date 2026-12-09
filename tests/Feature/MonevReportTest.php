<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Enums\CurriculumUpdateType;
use App\Enums\DocumentVisibility;
use App\Enums\UserRole;
use App\Models\Course;
use App\Models\Curriculum;
use App\Models\CurriculumCourse;
use App\Models\MonevCycle;
use App\Models\MonevObligation;
use App\Models\MonevReportAttempt;
use App\Models\Notification;
use App\Models\RpsDocument;
use App\Models\Semester;
use App\Models\StudyProgram;
use App\Models\User;
use App\Services\Curriculum\CurriculumPublicationService;
use App\Services\Curriculum\CurriculumReviewService;
use App\Services\Curriculum\MonevCycleService;
use App\Services\Curriculum\MonevReportService;
use App\Services\NotificationTargetResolver;
use Database\Factories\RpsDocumentFactory;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use League\Flysystem\UnableToWriteFile;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class MonevReportTest extends TestCase
{
    use RefreshDatabase;

    private StudyProgram $program;

    private Curriculum $source;

    private MonevCycle $cycle;

    private MonevObligation $minor;

    private MonevObligation $reconstruction;

    private User $editor;

    private User $head;

    private User $verifier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-02-20 10:00:00', MonevObligation::TIMEZONE));
        Storage::fake('documents');
        $this->source = Curriculum::factory()->withRatification()->create([
            'status' => CurriculumStatus::PUBLISHED, 'published_at' => '2024-03-01 10:00:00',
            'ratified_at' => '2024-02-29', 'year' => 2024, 'effective_year' => 2025,
        ]);
        $this->program = $this->source->studyProgram;
        $this->cycle = app(MonevCycleService::class)->initialize($this->program, $this->source);
        $this->minor = $this->cycle->obligations()->where('type', 'minor')->sole();
        $this->reconstruction = $this->cycle->obligations()->where('type', 'reconstruction')->sole();
        $this->editor = $this->actor(UserRole::STUDY_PROGRAM_ADMIN);
        $this->head = $this->actor(UserRole::HEAD_OF_STUDY_PROGRAM);
        $this->verifier = $this->actor(UserRole::UNIVERSITY_ADMIN);
    }

    public function test_early_minor_report_without_reminder_completes_without_academic_changes(): void
    {
        $this->assertDatabaseCount('notifications', 0);
        $this->actingAs($this->editor)->get(route('internal.monev-cycles.show', $this->program))
            ->assertOk()->assertSee('Belum Jatuh Tempo')->assertSee('Upload Laporan');
        $attempt = $this->submit($this->minor);
        $this->assertDatabaseCount('monev_report_files', 1);
        $this->assertSame($this->editor->id, $attempt->submitted_by);
        $this->assertSame('2026-02-19', $attempt->activity_on->toDateString());
        $notice = Notification::query()->where('user_id', $this->verifier->id)->sole();
        $this->assertSame(['monev_obligation_id' => $this->minor->id], $notice->data);
        $this->assertSame([$notice->id => $this->detail($this->minor)], app(NotificationTargetResolver::class)->resolve($this->verifier, collect([$notice])));

        $this->decide($this->minor, $attempt, 'verified')->assertRedirect($this->detail($this->minor));
        $this->assertSame($attempt->id, $this->minor->fresh()->completion->monev_verification_id);
        $this->assertNull($this->minor->fresh()->completion->curriculum_id);
        $this->assertSame(CurriculumStatus::PUBLISHED, $this->source->fresh()->status);
        $this->assertSame([2024, 2025], [$this->source->fresh()->year, $this->source->fresh()->effective_year]);
        $this->assertSame('2028-02-29', $this->reconstruction->fresh()->due_on->toDateString());
        $this->assertDatabaseCount('curricula', 1);
        $this->assertDatabaseCount('monev_cycles', 1);
        $this->assertDatabaseHas('audit_logs', ['action' => 'monev.obligation_completed', 'entity_id' => $this->minor->id]);
        $this->assertDatabaseHas('notifications', ['type' => 'monev_report_verified', 'user_id' => $this->head->id]);
        $this->postReport($this->minor, ['expected_attempt' => 1])->assertConflict();
        $this->decide($this->minor, $attempt, 'revision', 'Keputusan lama tetap.')->assertConflict();
    }

    public function test_overdue_report_revision_preserves_attempts_files_and_current_queue_status(): void
    {
        $this->travelTo(now()->addDays(12));
        $this->assertSame('Terlambat', $this->minor->calendarLabel());
        $first = $this->submit($this->minor, [
            'outcome' => 'improvement',
            'primary' => $this->pdf('../Laporan & utama.pdf'),
            'attachments' => [$this->pdf('Bukti A.pdf'), $this->pdf('Bukti B.pdf')],
        ]);
        $this->assertEquals(['Laporan & utama.pdf', 'Bukti A.pdf', 'Bukti B.pdf'], $first->files->pluck('original_name')->all());
        $this->assertSame(3, $first->files->pluck('path')->unique()->count());
        foreach ($first->files as $file) {
            Storage::disk('documents')->assertExists($file->path);
            Storage::disk('public')->assertMissing($file->path);
        }

        $this->postReport($this->minor, ['expected_attempt' => 1])->assertConflict();
        $this->decide($this->minor, $first, 'revision', '   ')->assertSessionHasErrors('note');
        $this->decide($this->minor, $first, 'revision', 'Lengkapi bukti rapat')->assertRedirect();
        $this->actingAs($this->editor)->get($this->detail($this->minor))
            ->assertOk()->assertSee('Unggah Ulang Laporan')->assertSee('Lengkapi bukti rapat');
        $this->postReport($this->minor)->assertConflict();
        $second = $this->submit($this->minor, ['expected_attempt' => 1, 'outcome' => 'improvement']);
        $this->assertSame(2, $second->attempt_number);
        $this->assertNotContains($second->files->first()->path, $first->files->pluck('path')->all());
        $this->assertSame('revision', $first->fresh()->verificationState());
        $this->assertSame('pending', $second->verificationState());
        $this->decide($this->minor, $first, 'verified')->assertConflict();

        $queue = route('university-admin.monev-reports.index');
        $this->get($queue.'?state=pending&type=minor&faculty_id='.$this->program->faculty_id.'&study_program_id='.$this->program->id.'&search='.urlencode($this->program->code))
            ->assertOk()->assertSee($this->detail($this->minor));
        $this->get($queue.'?state=revision')->assertOk()->assertDontSee($this->detail($this->minor));
        $this->get($queue.'?state=missing&type=reconstruction')->assertOk()->assertSee($this->detail($this->reconstruction));
        $this->decide($this->minor, $second, 'verified')->assertRedirect();
        $this->assertSame('Menunggu Publikasi Kurikulum', $this->minor->fresh()->completionLabel());
        $oldAttachment = $first->files[1];
        $download = route('internal.monev-reports.download', [$this->program, $this->minor, $first, $oldAttachment]);
        $this->actingAs($this->head)->get($download)->assertOk()->assertDownload('Bukti A.pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get(route('internal.monev-reports.download', [$this->program, $this->minor, $second, $oldAttachment]))->assertNotFound();
        $this->get(route('internal.monev-reports.download', [$this->program, $this->reconstruction, $first, $oldAttachment]))->assertNotFound();
        $this->actingAs($this->actor(UserRole::FACULTY_ADMIN))->get($download)->assertOk();
        foreach ([UserRole::FACULTY_ADMIN, UserRole::HEAD_OF_STUDY_PROGRAM, UserRole::STUDY_PROGRAM_ADMIN] as $role) {
            $this->actingAs($this->actor($role, StudyProgram::factory()->create()))->get($download)->assertForbidden();
        }
        auth()->forgetGuards();
        $this->get($download)->assertRedirect(route('login'));
        $this->get('/storage/'.$oldAttachment->path)->assertForbidden();
        $this->postReport($this->minor, ['expected_attempt' => 2])->assertConflict();
    }

    public function test_request_validation_rejects_invalid_pdf_limits_and_activity_metadata(): void
    {
        $requests = [
            [['primary' => null], 'primary'],
            [['primary' => UploadedFile::fake()->createWithContent('palsu.pdf', 'berkas teks')], 'primary'],
            [['primary' => UploadedFile::fake()->createWithContent('terpotong.pdf', "%PDF-1.4\nberkas terpotong")], 'primary'],
            [['primary' => $this->pdf()->size(10241)], 'primary'],
            [['attachments' => array_map(fn () => $this->pdf(), range(1, 6))], 'attachments'],
            [['activity_on' => '2026-02-21'], 'activity_on'],
            [['activity_on' => '2024-02-28'], 'activity_on'],
            [['activity_on' => '2026-02-30'], 'activity_on'],
            [['outcome' => 'reconstruction'], 'outcome'],
        ];

        foreach ($requests as [$payload, $error]) {
            $this->postReport($this->minor, $payload)->assertSessionHasErrors($error);
        }
        $pdf = $this->pdf();
        $partial = new UploadedFile($pdf->getPathname(), 'lampiran-partial.pdf', 'application/pdf', UPLOAD_ERR_PARTIAL, true);
        $this->postReport($this->minor, ['attachments' => [$partial]])->assertSessionHasErrors('attachments.0');
        $this->postReport($this->reconstruction, ['outcome' => 'improvement'])->assertSessionHasErrors('outcome');
        config(['monev.max_submission_kib' => 3]);
        $this->postReport($this->minor, ['primary' => $this->pdf()->size(2), 'attachments' => [$this->pdf()->size(2)]])->assertSessionHasErrors('attachments');
        $this->assertDatabaseCount('monev_report_attempts', 0);
        $this->assertSame([], Storage::disk('documents')->allFiles());
    }

    public function test_scope_role_activity_and_closed_cycle_are_checked(): void
    {
        $other = StudyProgram::factory()->create();
        foreach ([$this->actor(UserRole::STUDY_PROGRAM_ADMIN, $other), $this->head, $this->verifier, $this->actor(UserRole::FACULTY_ADMIN)] as $actor) {
            $this->postReport($this->minor, [], $actor)->assertForbidden();
        }
        $this->postReport($this->minor, [], $this->actor(UserRole::STUDY_PROGRAM_ADMIN, active: false))->assertForbidden();
        $this->actingAs($this->editor)->post(route('internal.monev-reports.store', [$other, $this->minor]))->assertNotFound();
        $attempt = $this->submit($this->minor);
        foreach ([$this->editor, $this->head, $this->actor(UserRole::FACULTY_ADMIN), $this->actor(UserRole::UNIVERSITY_ADMIN, active: false)] as $actor) {
            $this->decide($this->minor, $attempt, 'verified', actor: $actor)->assertForbidden();
        }
        $this->cycle->forceFill(['closed_at' => now()])->save();
        $this->postReport($this->reconstruction, ['outcome' => null])->assertConflict();
        $this->decide($this->minor, $attempt, 'verified')->assertConflict();
        $this->assertDatabaseCount('monev_verifications', 0);
    }

    public function test_minor_improvement_needs_current_verification_fresh_ratification_and_kaprodi_approval(): void
    {
        $candidate = $this->candidate($this->minor, CurriculumUpdateType::MONEV_MINOR);
        $this->approve($candidate);
        $this->assertPublicationBlocked($candidate, 'menunggu laporan terverifikasi');
        $first = $this->submit($this->minor, ['outcome' => 'improvement']);
        $this->assertPublicationBlocked($candidate, 'menunggu laporan terverifikasi');
        $this->decide($this->minor, $first, 'revision', 'Tambahkan lampiran')->assertRedirect();
        $this->assertPublicationBlocked($candidate, 'menunggu laporan terverifikasi');
        $second = $this->submit($this->minor, ['outcome' => 'improvement', 'expected_attempt' => 1]);
        $this->assertPublicationBlocked($candidate, 'menunggu laporan terverifikasi');
        $this->decide($this->minor, $second, 'verified')->assertRedirect();
        $this->assertNull($this->minor->fresh()->completion);
        $this->assertSame(CurriculumStatus::PUBLISHED, $this->source->fresh()->status);

        DB::table('curriculum_reviews')->where('curriculum_id', $candidate->id)->update(['status' => 'revision']);
        $this->assertPublicationBlocked($candidate, 'persetujuan Kaprodi');
        DB::table('curriculum_reviews')->where('curriculum_id', $candidate->id)->update(['status' => 'approved']);
        $decree = $candidate->documents()->where('document_type', 'ratification_decree')->sole();
        $originalPath = $decree->file_path;
        $decree->update(['file_path' => $this->source->documents()->sole()->file_path]);
        $this->assertPublicationBlocked($candidate, 'pengesahan khusus');
        $decree->update(['file_path' => $originalPath]);

        $this->actingAs($this->verifier)->post(route('university-admin.publications.store', $candidate), ['confirm' => '1'])
            ->assertRedirect(route('university-admin.publications.index'));
        $this->assertSame($candidate->id, $this->minor->fresh()->completion->curriculum_id);
        $this->assertSame($second->id, $this->minor->fresh()->completion->monev_verification_id);
        $this->assertSame(CurriculumStatus::ARCHIVED, $this->source->fresh()->status);
        $this->assertSame([2024, 2025], [$candidate->fresh()->year, $candidate->fresh()->effective_year]);
        $this->assertSame($this->cycle->id, app(MonevCycleService::class)->current($this->program)->id);
        $this->assertSame('2024-02-29', $this->cycle->fresh()->anchor_on->toDateString());
        $this->assertSame('2028-02-29', $this->reconstruction->fresh()->due_on->toDateString());
        auth()->logout();
        $this->get(route('home', ['study_program_id' => $this->program->id]))->assertOk()
            ->assertSee('29 Februari 2028')->assertDontSee('Menunggu Publikasi Kurikulum')->assertDontSee('Tambahkan lampiran');
        $this->assertDatabaseHas('audit_logs', ['action' => 'monev.publication_evidence']);
        $reuse = $this->candidate($this->minor, CurriculumUpdateType::MONEV_MINOR, $candidate);
        $this->approve($reuse);
        $this->assertPublicationBlocked($reuse, 'buktinya sudah digunakan');
    }

    public function test_revoked_verification_requires_new_evidence_for_the_same_approved_curriculum(): void
    {
        $candidate = $this->candidate($this->minor, CurriculumUpdateType::MONEV_MINOR);
        $this->approve($candidate);
        $first = $this->submit($this->minor, ['outcome' => 'improvement', 'attachments' => [$this->pdf()]]);
        $url = route('internal.monev-reports.revoke', [$this->program, $this->minor, $first]);
        $this->actingAs($this->verifier)->post($url, ['reason' => 'Bukti tertukar.'])->assertConflict();
        $this->decide($this->minor, $first, 'verified', 'Keputusan awal')->assertRedirect();
        $accepted = $first->verification()->sole()->getRawOriginal();
        $files = $first->files->pluck('path')->all();
        $this->get($this->detail($this->minor))->assertSee('Batalkan Verifikasi');
        $this->post($url, ['reason' => '   '])->assertSessionHasErrors('reason');
        foreach ([$this->editor, $this->head, $this->actor(UserRole::FACULTY_ADMIN), $this->actor(UserRole::UNIVERSITY_ADMIN, active: false)] as $unauthorized) {
            $this->actingAs($unauthorized)->post($url, ['reason' => 'Bukti tertukar.'])->assertForbidden();
        }
        $this->actingAs($this->verifier)->post(route('internal.monev-reports.revoke', [$this->program, $this->reconstruction, $first]),
            ['reason' => 'Bukti tertukar.'])->assertNotFound();
        $this->post($url, ['reason' => 'Bukti tertukar.'])->assertRedirect($this->detail($this->minor));
        $this->post($url, ['reason' => 'Keputusan berbeda.'])->assertConflict();
        $this->assertSame($accepted, $first->verification()->sole()->getRawOriginal());
        $this->assertDatabaseHas('monev_verification_revocations', ['id' => $first->id, 'revoked_by' => $this->verifier->id, 'reason' => 'Bukti tertukar.']);
        $this->assertDatabaseCount('monev_verification_revocations', 1);
        $this->assertDatabaseHas('audit_logs', ['action' => 'monev.report_verification_revoked', 'entity_id' => $this->minor->id]);
        $this->assertPublicationBlocked($candidate, 'Verifikasi laporan dibatalkan');
        $this->assertSame(CurriculumStatus::APPROVED, $candidate->fresh()->status);
        $notice = Notification::query()->where('user_id', $this->editor->id)->where('type', 'monev_report_verification_revoked')->sole();
        $this->assertSame(['monev_obligation_id' => $this->minor->id], $notice->data);
        $this->assertSame([$notice->id => $this->detail($this->minor)], app(NotificationTargetResolver::class)->resolve($this->editor, collect([$notice])));
        $this->travelTo(now()->addDays(14));
        $this->artisan('curriculum:send-monev-reminders')->assertSuccessful();
        $this->assertDatabaseMissing('notifications', ['type' => 'monev_minor_due']);

        $queue = route('university-admin.monev-reports.index');
        $this->get($queue.'?state=verified')->assertDontSee($this->detail($this->minor));
        $this->get($queue.'?state=revoked')->assertSee($this->detail($this->minor));
        $this->actingAs($this->editor)->get($this->detail($this->minor))
            ->assertOk()->assertSee('Unggah Ulang Laporan')->assertSee('Keputusan awal')->assertSee('Bukti tertukar.')->assertDontSee('Batalkan Verifikasi');
        $second = $this->submit($this->minor, ['expected_attempt' => 1, 'outcome' => 'improvement']);
        $this->assertSame(2, $second->attempt_number);
        $this->assertNotContains($second->files->sole()->path, $files);
        $this->assertPublicationBlocked($candidate, 'menunggu laporan terverifikasi');
        $this->decide($this->minor, $second, 'verified')->assertRedirect();
        $this->post(route('university-admin.publications.store', $candidate), ['confirm' => '1'])
            ->assertRedirect(route('university-admin.publications.index'));
        $this->assertSame($second->id, $this->minor->fresh()->completion->monev_verification_id);
        $this->post(route('internal.monev-reports.revoke', [$this->program, $this->minor, $second]), ['reason' => 'Sudah digunakan.'])->assertConflict();
        $this->get(route('internal.monev-reports.download', [$this->program, $this->minor, $first, $first->files[1]]))->assertOk();
        Storage::disk('documents')->assertExists($files);
    }

    public function test_revocation_is_rejected_after_immediate_minor_completion(): void
    {
        $attempt = $this->submit($this->minor);
        $this->decide($this->minor, $attempt, 'verified')->assertRedirect();
        $this->get($this->detail($this->minor))->assertDontSee('Batalkan Verifikasi');
        $this->post(route('internal.monev-reports.revoke', [$this->program, $this->minor, $attempt]), ['reason' => 'Bukti sudah digunakan.'])->assertConflict();
        $this->assertDatabaseCount('monev_verification_revocations', 0);
    }

    public function test_revocation_notification_failure_rolls_back_evidence_and_allows_retry(): void
    {
        $attempt = $this->submit($this->minor, ['outcome' => 'improvement']);
        $this->decide($this->minor, $attempt, 'verified')->assertRedirect();
        DB::unprepared("CREATE TRIGGER fail_monev_revocation_notice BEFORE INSERT ON notifications WHEN NEW.type = 'monev_report_verification_revoked' BEGIN SELECT RAISE(ABORT, 'revocation notice failure'); END");
        try {
            app(MonevReportService::class)->revoke($this->verifier, $this->program, $this->minor, $attempt, 'Bukti perlu diganti.');
            $this->fail('Expected notification failure.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('revocation notice failure', $exception->getMessage());
        } finally {
            DB::unprepared('DROP TRIGGER fail_monev_revocation_notice');
        }

        $this->assertSame('verified', $attempt->fresh()->verificationState());
        $this->assertDatabaseCount('monev_verification_revocations', 0);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'monev.report_verification_revoked']);
        $this->assertDatabaseMissing('notifications', ['type' => 'monev_report_verification_revoked']);
        $this->post(route('internal.monev-reports.revoke', [$this->program, $this->minor, $attempt]), ['reason' => 'Bukti perlu diganti.'])->assertRedirect();
        $this->assertSame('revoked', $attempt->fresh()->verificationState());
    }

    public function test_report_accepts_six_pdfs_at_the_file_and_aggregate_limits(): void
    {
        $content = "%PDF-1.4\n".str_repeat(' ', 10 * 1024 * 1024 - 16)."\n%%EOF\n";
        $files = array_map(fn (int $index) => UploadedFile::fake()->createWithContent("bukti-{$index}.pdf", $content), range(0, 5));
        $attempt = $this->submit($this->minor, ['primary' => array_shift($files), 'attachments' => $files]);
        $this->assertSame(6, $attempt->files->count());
        $this->assertSame(60 * 1024 * 1024, $attempt->files->sum('size_bytes'));
    }

    public function test_conflicting_minor_requires_explicit_correction_and_legacy_draft_can_be_linked(): void
    {
        $draft = $this->candidate(null, CurriculumUpdateType::MONEV_MINOR, status: CurriculumStatus::DRAFT);
        $this->postReport($this->minor)->assertSessionHasErrors('outcome');
        $wrong = route('internal.monev-reports.link', [$this->program, $this->reconstruction, $draft]);
        $this->actingAs($this->editor)->post($wrong, ['confirm_link' => '1'])->assertSessionHasErrors('monev_obligation_id');
        $link = route('internal.monev-reports.link', [$this->program, $this->minor, $draft]);
        $this->post($link)->assertSessionHasErrors('confirm_link');
        $this->post($link, ['confirm_link' => '1'])->assertRedirect($this->detail($this->minor));
        $this->assertSame($this->minor->id, $draft->fresh()->monev_obligation_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'curriculum.monev_obligation_linked', 'entity_id' => $draft->id]);
        $this->postReport($this->minor)->assertSessionHasErrors('outcome');
        $this->submit($this->minor, ['outcome' => 'improvement']);
    }

    public function test_gate_rejects_verified_evidence_from_wrong_type_program_and_closed_cycle(): void
    {
        $otherSource = Curriculum::factory()->withRatification()->create([
            'status' => CurriculumStatus::PUBLISHED, 'published_at' => now(), 'ratified_at' => '2024-02-29',
        ]);
        $otherCycle = app(MonevCycleService::class)->initialize($otherSource->studyProgram, $otherSource);
        $otherMinor = $otherCycle->obligations()->where('type', 'minor')->sole();
        $otherReport = MonevReportAttempt::factory()->create(['monev_obligation_id' => $otherMinor->id, 'outcome' => 'improvement']);
        $otherReport->verification()->make()->forceFill(['decision' => 'verified', 'decided_at' => now(), 'verified_by' => $this->verifier->id])->save();

        $reconstruction = $this->submit($this->reconstruction, ['outcome' => null]);
        $this->decide($this->reconstruction, $reconstruction, 'verified')->assertRedirect();
        $candidate = $this->candidate($this->reconstruction, CurriculumUpdateType::MONEV_MINOR);
        $this->approve($candidate);
        $this->assertPublicationBlocked($candidate, 'kewajiban yang sesuai');
        DB::table('curricula')->where('id', $candidate->id)->update(['monev_obligation_id' => $otherMinor->id]);
        $this->assertPublicationBlocked($candidate, 'kewajiban yang sesuai');

        DB::table('curricula')->where('id', $candidate->id)->update(['monev_obligation_id' => $this->minor->id]);
        $current = $this->submit($this->minor, ['outcome' => 'improvement']);
        $this->decide($this->minor, $current, 'verified')->assertRedirect();
        Storage::disk('documents')->delete($current->files()->sole()->path);
        $this->assertPublicationBlocked($candidate, 'berkas laporannya tidak tersedia');

        $this->cycle->forceFill(['closed_at' => now()])->save();
        $this->assertPublicationBlocked($candidate, 'siklus Monev aktif');
        $this->assertDatabaseCount('monev_completions', 0);
        $this->assertSame(CurriculumStatus::PUBLISHED, $this->source->fresh()->status);
    }

    public function test_no_change_report_conflict_requires_revision_before_academic_link(): void
    {
        $report = $this->submit($this->minor);
        $draft = $this->candidate(null, CurriculumUpdateType::MONEV_MINOR, status: CurriculumStatus::DRAFT);
        $link = route('internal.monev-reports.link', [$this->program, $this->minor, $draft]);
        $this->actingAs($this->editor)->post($link, ['confirm_link' => '1'])->assertSessionHasErrors('monev_obligation_id');
        $this->decide($this->minor, $report, 'verified')->assertSessionHasErrors('decision');
        $this->decide($this->minor, $report, 'revision', 'Klarifikasi perubahan akademik')->assertRedirect();
        $this->actingAs($this->editor)->post($link, ['confirm_link' => '1'])->assertRedirect();
        $revised = $this->submit($this->minor, ['outcome' => 'improvement', 'expected_attempt' => 1]);
        $this->decide($this->minor, $revised, 'verified')->assertRedirect();
        $this->assertSame('revision', $report->fresh()->verificationState());
        $this->assertNull($this->minor->fresh()->completion);
        $this->assertSame(CurriculumStatus::DRAFT, $draft->fresh()->status);
    }

    public function test_reconstruction_rollover_requires_completed_minor_and_rolls_back_on_successor_failure(): void
    {
        $this->travelTo(Carbon::parse('2028-03-10', MonevObligation::TIMEZONE));
        $assignment = CurriculumCourse::factory()->for($this->source)
            ->for(Semester::factory()->for($this->source))
            ->for(Course::factory()->for($this->program))->create();
        $historicalRps = RpsDocument::factory()->for($assignment, 'assignment')->withPdf()
            ->create(['visibility' => DocumentVisibility::PUBLIC]);
        $originalRps = $historicalRps->fresh()->getAttributes();
        $candidate = $this->candidate($this->reconstruction, CurriculumUpdateType::RECONSTRUCTION);
        $candidate->update(['ratified_at' => '2028-02-29']);
        $this->approve($candidate);
        $report = $this->submit($this->reconstruction, ['outcome' => null, 'activity_on' => '2028-02-29']);
        $this->decide($this->reconstruction, $report, 'verified')->assertRedirect();
        $this->assertNull($this->reconstruction->fresh()->completion);
        $this->assertPublicationBlocked($candidate, 'Selesaikan kewajiban Monev Minor');
        $minorReport = $this->submit($this->minor);
        $this->decide($this->minor, $minorReport, 'verified')->assertRedirect();

        DB::unprepared("CREATE TRIGGER fail_monev_successor BEFORE INSERT ON monev_cycles BEGIN SELECT RAISE(ABORT, 'successor failure'); END");
        try {
            app(CurriculumPublicationService::class)->publish($this->verifier, $candidate);
            $this->fail('Expected successor failure.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('successor failure', $exception->getMessage());
        } finally {
            DB::unprepared('DROP TRIGGER fail_monev_successor');
        }
        $this->assertSame(CurriculumStatus::PUBLISHED, $this->source->fresh()->status);
        $this->assertSame(CurriculumStatus::APPROVED, $candidate->fresh()->status);
        $this->assertSame($originalRps, $historicalRps->fresh()->getAttributes());
        $this->assertNull($this->cycle->fresh()->closed_at);
        $this->assertNull($this->reconstruction->fresh()->completion);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'monev.cycle_rolled_over']);

        app(CurriculumPublicationService::class)->publish($this->verifier, $candidate);
        $successor = app(MonevCycleService::class)->current($this->program);
        $this->assertSame($report->id, $this->reconstruction->fresh()->completion->monev_verification_id);
        $this->assertNotNull($this->cycle->fresh()->closed_at);
        $this->assertSame('2028-02-29', $successor->anchor_on->toDateString());
        $this->assertSame(['minor' => '2030-02-28', 'reconstruction' => '2032-02-29'], $successor->obligations->mapWithKeys(fn (MonevObligation $o): array => [$o->type->value => $o->due_on->toDateString()])->all());
        $this->actingAs($this->head)->get($this->detail($this->reconstruction))->assertOk()->assertSee('Terverifikasi');
        $this->assertPublicationBlocked($candidate, 'berstatus approved');
        $this->assertDatabaseCount('monev_cycles', 2);
        $this->assertSame(CurriculumStatus::ARCHIVED, $this->source->fresh()->status);
        $this->assertSame($originalRps, $historicalRps->fresh()->getAttributes());
        $this->get(route('study-programs.curricula.rps.download', [$this->program, $this->source, $assignment, $historicalRps]))
            ->assertOk()->assertStreamedContent(RpsDocumentFactory::PDF);
    }

    public function test_failed_file_write_and_database_write_preserve_historical_files(): void
    {
        $first = $this->submit($this->minor);
        $this->decide($this->minor, $first, 'revision', 'Perbarui bukti')->assertRedirect();
        $oldPaths = $first->files->pluck('path')->all();
        $disk = Storage::disk('documents');

        $broken = Mockery::mock($disk)->makePartial();
        $broken->shouldReceive('putFileAs')->twice()->andReturnUsing(function (string $folder, UploadedFile $file, string $name, string $visibility) use ($disk): string {
            $path = $disk->putFileAs($folder, $file, $name, $visibility);
            if ($name === '1.pdf') {
                throw UnableToWriteFile::atLocation($path);
            }

            return $path;
        });
        Storage::set('documents', $broken);
        $this->postReport($this->minor, ['expected_attempt' => 1, 'attachments' => [$this->pdf()]])->assertSessionHasErrors('primary');
        Storage::set('documents', $disk);
        $this->assertSame($oldPaths, $disk->allFiles());
        $this->assertDatabaseCount('monev_report_attempts', 1);

        DB::unprepared("CREATE TRIGGER fail_monev_audit BEFORE INSERT ON audit_logs WHEN NEW.action = 'monev.report_resubmitted' BEGIN SELECT RAISE(ABORT, 'audit failure'); END");
        try {
            $this->withoutExceptionHandling()->postReport($this->minor, ['expected_attempt' => 1]);
            $this->fail('Expected audit failure.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('audit failure', $exception->getMessage());
        } finally {
            DB::unprepared('DROP TRIGGER fail_monev_audit');
        }
        $this->assertSame($oldPaths, $disk->allFiles());
        $this->assertDatabaseCount('monev_report_attempts', 1);
        $this->assertDatabaseMissing('notifications', ['type' => 'monev_report_resubmitted']);
    }

    public function test_verification_rollback_leaves_report_pending_without_audit_or_notification(): void
    {
        $report = $this->submit($this->minor);
        DB::unprepared("CREATE TRIGGER fail_monev_completion BEFORE INSERT ON monev_completions BEGIN SELECT RAISE(ABORT, 'completion failure'); END");
        try {
            $this->withoutExceptionHandling()->decide($this->minor, $report, 'verified');
            $this->fail('Expected completion failure.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('completion failure', $exception->getMessage());
        } finally {
            DB::unprepared('DROP TRIGGER fail_monev_completion');
        }
        $this->assertSame('pending', $report->fresh()->verificationState());
        $this->assertDatabaseMissing('audit_logs', ['action' => 'monev.report_verified']);
        $this->assertDatabaseMissing('notifications', ['type' => 'monev_report_verified']);
        $this->assertDatabaseCount('monev_completions', 0);
    }

    public function test_additive_sqlite_migration_rolls_back_and_retries_after_injected_failure(): void
    {
        $migration = require database_path('migrations/2026_12_07_210801_create_monev_reports.php');
        $before = DB::table('monev_obligations')->orderBy('id')->get()->all();
        $migration->down();
        $fail = true;
        DB::connection()->beforeExecuting(function (string $query) use (&$fail): void {
            if ($fail && str_contains($query, 'create table "monev_report_files"')) {
                throw new RuntimeException('Injected DDL failure');
            }
        });
        try {
            $migration->up();
            $this->fail('Expected migration failure.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Injected DDL failure', $exception->getMessage());
        } finally {
            $fail = false;
        }
        $this->assertTrue(Schema::hasTable('monev_report_attempts'));
        $this->assertFalse(Schema::hasTable('monev_report_files'));
        $migration->up();
        $migration->up();
        $this->assertEquals($before, DB::table('monev_obligations')->orderBy('id')->get()->all());
        $this->assertDatabaseCount('monev_report_attempts', 0);
        $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
    }

    private function candidate(?MonevObligation $obligation, CurriculumUpdateType $type, ?Curriculum $source = null, CurriculumStatus $status = CurriculumStatus::SUBMITTED): Curriculum
    {
        return Curriculum::factory()->readyForReview()->create([
            'study_program_id' => $this->program->id, 'status' => $status,
            'source_curriculum_id' => ($source ?? $this->source)->id, 'monev_obligation_id' => $obligation?->id,
            'update_type' => $type, 'year' => 2024, 'effective_year' => 2025,
            'submitted_at' => $status === CurriculumStatus::SUBMITTED ? now() : null,
        ]);
    }

    private function approve(Curriculum $candidate): void
    {
        app(CurriculumReviewService::class)->approve($this->head, $candidate);
    }

    private function assertPublicationBlocked(Curriculum $candidate, string $message): void
    {
        try {
            app(CurriculumPublicationService::class)->publish($this->verifier, $candidate);
            $this->fail('Expected publication to be blocked.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString($message, $exception->getMessage());
        }
    }

    private function actor(UserRole $role, ?StudyProgram $program = null, bool $active = true): User
    {
        $program ??= $this->program;

        return User::factory()->create([
            'role' => $role, 'is_active' => $active,
            'faculty_id' => $role === UserRole::UNIVERSITY_ADMIN ? null : $program->faculty_id,
            'study_program_id' => in_array($role, [UserRole::STUDY_PROGRAM_ADMIN, UserRole::HEAD_OF_STUDY_PROGRAM], true) ? $program->id : null,
        ]);
    }

    private function pdf(string $name = 'laporan.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF");
    }

    private function detail(MonevObligation $obligation): string
    {
        return route('internal.monev-reports.show', [$this->program, $obligation]);
    }

    private function postReport(MonevObligation $obligation, array $overrides = [], ?User $actor = null): TestResponse
    {
        return $this->actingAs($actor ?? $this->editor)->from($this->detail($obligation))
            ->post(route('internal.monev-reports.store', [$this->program, $obligation]), array_replace([
                'expected_attempt' => 0, 'outcome' => 'no_changes', 'activity_on' => '2026-02-19', 'primary' => $this->pdf(),
            ], $overrides));
    }

    private function submit(MonevObligation $obligation, array $overrides = []): MonevReportAttempt
    {
        $this->postReport($obligation, $overrides)->assertRedirect($this->detail($obligation))->assertSessionHasNoErrors();

        return $obligation->fresh()->currentReport;
    }

    private function decide(MonevObligation $obligation, MonevReportAttempt $attempt, string $decision, ?string $note = null, ?User $actor = null): TestResponse
    {
        return $this->actingAs($actor ?? $this->verifier)->from($this->detail($obligation))
            ->post(route('internal.monev-reports.decide', [$this->program, $obligation, $attempt]), compact('decision', 'note'));
    }
}
