<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Enums\CurriculumUpdateType;
use App\Enums\MonevObligationType;
use App\Enums\UserRole;
use App\Models\Curriculum;
use App\Models\MonevCompletion;
use App\Models\MonevCycle;
use App\Models\MonevObligation;
use App\Models\MonevReportAttempt;
use App\Models\MonevVerification;
use App\Models\Notification;
use App\Models\StudyProgram;
use App\Models\User;
use App\Services\Curriculum\MonevCycleService;
use App\Services\Curriculum\MonevReminderService;
use App\Services\NotificationTargetResolver;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MonevReminderTest extends TestCase
{
    use RefreshDatabase;

    private function published(?string $ratified = '2000-01-01'): Curriculum
    {
        $curriculum = Curriculum::factory()->withRatification()->create([
            'status' => CurriculumStatus::PUBLISHED, 'published_at' => now()->subYears(5), 'ratified_at' => $ratified,
        ]);
        app(MonevCycleService::class)->initialize($curriculum->studyProgram, $curriculum);

        return $curriculum;
    }

    private function recipient(StudyProgram $program, UserRole $role, bool $active = true): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => $active, 'faculty_id' => $program->faculty_id,
            'study_program_id' => $role === UserRole::FACULTY_ADMIN ? null : $program->id]);
    }

    public function test_reconciliation_preserves_notices_and_resumes_only_normal_scheduled_delivery(): void
    {
        $curriculum = $this->published('2020-01-01');
        $program = $curriculum->studyProgram;
        $minor = $program->currentMonevCycle()->sole()->obligations()->where('type', 'minor')->sole();
        $editor = $this->recipient($program, UserRole::STUDY_PROGRAM_ADMIN);
        $head = $this->recipient($program, UserRole::HEAD_OF_STUDY_PROGRAM);
        $outside = $this->recipient(StudyProgram::factory()->create(), UserRole::STUDY_PROGRAM_ADMIN);
        $operator = User::factory()->create(['role' => UserRole::UNIVERSITY_ADMIN, 'is_active' => true]);
        $notices = collect([$editor, $head, $outside])->map(fn (User $recipient) => Notification::create([
            'user_id' => $recipient->id,
            'type' => 'monev_minor_due',
            'title' => 'Pengingat Lama',
            'message' => 'Bukti historis rekonsiliasi',
            'data' => ['study_program_id' => $program->id],
            'read_at' => now()->subDay(),
        ]));
        $original = $notices->map(fn (Notification $notice) => $notice->fresh()->getRawOriginal())->all();
        $this->artisan('curriculum:send-monev-reminders')->assertSuccessful();
        $this->assertDatabaseMissing('monev_reminder_deliveries', ['monev_obligation_id' => $minor->id]);
        $detail = route('internal.monev-reports.show', [$program, $minor]);
        $match = route('internal.monev-reports.reconcile-reminder', [$program, $minor, $notices[0]]);
        $unrelated = route('internal.monev-reports.reconcile-reminder', [$program, $minor, $notices[1]]);
        $payload = ['decision' => 'matched', 'reason' => 'Register LPMPP mengonfirmasi kasus ini.', 'confirm_reconciliation' => '1'];
        $this->actingAs($editor)->get($detail)->assertDontSee('Rekonsiliasi Pengingat Lama');
        $this->post($match, $payload)->assertForbidden();
        $this->actingAs($operator)->get($detail)->assertOk()->assertSee('Rekonsiliasi Pengingat Lama')->assertSee($match)->assertSee($unrelated);
        $this->post($match, array_diff_key($payload, ['confirm_reconciliation' => true]))->assertSessionHasErrors('confirm_reconciliation');
        $this->post(route('internal.monev-reports.reconcile-reminder', [$program, $minor, $notices[2]]), $payload)->assertConflict();
        $this->post($match, $payload)->assertRedirect($detail);
        $this->post($match, [...$payload, 'decision' => 'unrelated'])->assertConflict();
        $this->post($unrelated, [...$payload, 'decision' => 'unrelated'])->assertRedirect($detail);
        $this->assertDatabaseCount('monev_reminder_reconciliations', 2);
        $this->assertSame(2, DB::table('audit_logs')->where('action', 'monev.reminder_reconciled')->count());
        $this->assertDatabaseMissing('monev_reminder_deliveries', ['monev_obligation_id' => $minor->id]);

        $this->artisan('curriculum:send-monev-reminders')->assertSuccessful();
        $this->artisan('curriculum:send-monev-reminders')->assertSuccessful();
        $this->assertDatabaseHas('monev_reminder_deliveries', ['monev_obligation_id' => $minor->id, 'notification_id' => $notices[0]->id]);
        $this->assertDatabaseMissing('monev_reminder_deliveries', ['notification_id' => $notices[1]->id]);
        $this->assertSame(1, Notification::query()->where('user_id', $head->id)->where('data->monev_obligation_id', $minor->id)->count());
        $this->assertSame($original, $notices->map(fn (Notification $notice) => $notice->fresh()->getRawOriginal())->all());
    }

    public static function dates(): array
    {
        return [
            ['2024-02-29', '2026-02-27', 0], ['2024-02-29', '2026-02-28', 1],
            ['2024-02-29', '2027-02-28', 1], ['2024-02-29', '2028-02-28', 1],
            ['2024-02-29', '2028-02-29', 2], ['2024-02-29', '2029-01-01', 2],
            [null, '2029-01-01', 0],
        ];
    }

    #[DataProvider('dates')]
    public function test_milestones_catch_up_once_using_date_boundaries(?string $ratified, string $today, int $count): void
    {
        $this->travelTo(CarbonImmutable::parse($today, config('app.timezone')));
        $curriculum = $this->published($ratified);
        $recipient = $this->recipient($curriculum->studyProgram, UserRole::STUDY_PROGRAM_ADMIN);
        $this->artisan('curriculum:send-monev-reminders')->assertSuccessful();
        $this->assertDatabaseCount('notifications', $count);
        $this->artisan('curriculum:send-monev-reminders')->assertSuccessful();
        $this->assertDatabaseCount('notifications', $count);
        foreach (Notification::all() as $notification) {
            $this->assertSame($recipient->id, $notification->user_id);
            $this->assertSame($curriculum->study_program_id, $notification->data['study_program_id']);
            $this->assertDatabaseHas('monev_reminder_deliveries', ['notification_id' => $notification->id, 'monev_obligation_id' => $notification->data['monev_obligation_id']]);
            $this->assertSame($notification->type, $notification->data['reminder_type']);
            $this->assertSame($notification->type === 'monev_minor_due' ? '2026-02-28' : '2028-02-29', $notification->data['due_date']);
        }
    }

    public function test_only_active_recipients_in_own_scope_receive_notifications_with_safe_targets(): void
    {
        $this->travelTo(CarbonImmutable::parse('2030-01-01'));
        $curriculum = $this->published('2020-01-01');
        $program = $curriculum->studyProgram;
        $allowed = collect([UserRole::STUDY_PROGRAM_ADMIN, UserRole::HEAD_OF_STUDY_PROGRAM, UserRole::FACULTY_ADMIN])
            ->map(fn ($role) => $this->recipient($program, $role));
        foreach (UserRole::cases() as $role) {
            $this->recipient(StudyProgram::factory()->create(), $role);
            $this->recipient($program, $role, false);
        }
        $this->recipient($program, UserRole::UNIVERSITY_ADMIN);
        $this->artisan('curriculum:send-monev-reminders')->assertSuccessful();
        $this->assertDatabaseCount('notifications', 6);
        $this->assertSame($allowed->pluck('id')->sort()->values()->all(), Notification::query()->distinct()->orderBy('user_id')->pluck('user_id')->all());
        foreach ($allowed as $user) {
            $notifications = Notification::where('user_id', $user->id)->get();
            $targets = app(NotificationTargetResolver::class)->resolve($user, $notifications);
            $this->assertCount(2, $targets);
            $this->actingAs($user)->get(route('notifications.index'))->assertOk()->assertSee('Monev Minor Kurikulum')->assertSee('Rekonstruksi Kurikulum');
            foreach ($targets as $target) {
                $this->get($target)->assertOk();
            }
            $other = $this->recipient(StudyProgram::factory()->create(), $user->role);
            $this->assertSame([], app(NotificationTargetResolver::class)->resolve($other, $notifications));
        }
    }

    public static function statuses(): array
    {
        return array_map(fn ($status) => [$status], CurriculumStatus::cases());
    }

    #[DataProvider('statuses')]
    public function test_curriculum_status_and_ratification_alone_never_schedule_reminders(CurriculumStatus $status): void
    {
        $curriculum = Curriculum::factory()->create(['status' => $status, 'ratified_at' => '2000-01-01']);
        $this->recipient($curriculum->studyProgram, UserRole::STUDY_PROGRAM_ADMIN);
        $this->artisan('curriculum:send-monev-reminders')->assertSuccessful();
        $this->assertDatabaseCount('notifications', 0);
        $this->assertSame($status, $curriculum->fresh()->status);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_inactive_parents_are_excluded_and_regular_or_minor_versions_preserve_delivery_identity(): void
    {
        foreach (['faculty', 'program'] as $inactive) {
            $curriculum = $this->published();
            $this->recipient($curriculum->studyProgram, UserRole::HEAD_OF_STUDY_PROGRAM);
            ($inactive === 'faculty' ? $curriculum->studyProgram->faculty : $curriculum->studyProgram)->update(['is_active' => false]);
        }
        $published = $this->published();
        $program = $published->studyProgram;
        $this->recipient($program, UserRole::HEAD_OF_STUDY_PROGRAM);
        $sender = app(MonevReminderService::class);
        $this->assertSame(2, $sender->send());
        $ids = Notification::all()->pluck('data.monev_obligation_id')->all();

        foreach ([CurriculumUpdateType::REGULAR, CurriculumUpdateType::MONEV_MINOR] as $type) {
            $published->forceFill(['status' => CurriculumStatus::ARCHIVED, 'archived_at' => now()])->save();
            $published = Curriculum::factory()->create(['study_program_id' => $program->id,
                'status' => CurriculumStatus::PUBLISHED, 'ratified_at' => now()->toDateString(),
                'published_at' => now(), 'update_type' => $type, 'source_curriculum_id' => $published->id]);
            $this->assertSame(0, $sender->send());
            $this->assertSame($ids, Notification::all()->pluck('data.monev_obligation_id')->all());
        }

        $newRecipient = $this->recipient($program, UserRole::FACULTY_ADMIN);
        $this->assertSame(2, $sender->send());
        $this->assertSame($ids, $newRecipient->notifications()->orderBy('id')->get()->pluck('data.monev_obligation_id')->all());
    }

    public function test_wita_midnight_uses_the_persisted_date(): void
    {
        $source = $this->published('2024-02-29');
        $this->recipient($source->studyProgram, UserRole::STUDY_PROGRAM_ADMIN);
        $this->travelTo(CarbonImmutable::parse('2026-02-27 15:59:59', 'UTC'));
        $this->assertSame(0, app(MonevReminderService::class)->send());
        $this->travelTo(CarbonImmutable::parse('2026-02-27 16:00:00', 'UTC'));
        $this->assertSame(1, app(MonevReminderService::class)->send());
        $this->assertDatabaseHas('notifications', ['type' => 'monev_minor_due']);
    }

    public function test_reports_pending_revision_verified_and_completed_suppress_due_upload_reminders(): void
    {
        foreach (['pending', 'revision', 'verified', 'completed'] as $state) {
            $program = $this->published()->studyProgram;
            $this->recipient($program, UserRole::STUDY_PROGRAM_ADMIN);
            foreach ($program->currentMonevCycle->obligations as $obligation) {
                $report = MonevReportAttempt::factory()->create([
                    'monev_obligation_id' => $obligation->id, 'outcome' => $obligation->type === MonevObligationType::MINOR ? 'improvement' : 'reconstruction',
                ]);
                if ($state !== 'pending') {
                    MonevVerification::factory()->create(['id' => $report->id, 'decision' => $state === 'revision' ? 'revision' : 'verified']);
                }
                if ($state === 'completed') {
                    MonevCompletion::factory()->create(['monev_verification_id' => $report->id]);
                }
            }
        }

        $this->assertSame(0, app(MonevReminderService::class)->send());
        $this->assertDatabaseCount('monev_reminder_deliveries', 0);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_closed_cycle_cannot_dispatch_and_already_due_successor_has_independent_identity(): void
    {
        $anchor = $this->published();
        $program = $anchor->studyProgram;
        $previous = $program->currentMonevCycle;
        $this->recipient($program, UserRole::STUDY_PROGRAM_ADMIN);
        $sender = app(MonevReminderService::class);
        $this->assertSame(2, $sender->send());
        $initialIds = $previous->obligations->modelKeys();

        $previous->forceFill(['closed_at' => now()])->save();
        $this->assertSame(0, $sender->send());
        $anchor->forceFill(['status' => CurriculumStatus::ARCHIVED, 'archived_at' => now()])->save();
        $nextAnchor = Curriculum::factory()->withRatification()->create([
            'study_program_id' => $program->id, 'status' => CurriculumStatus::PUBLISHED, 'ratified_at' => '2010-01-01',
            'published_at' => now(), 'update_type' => CurriculumUpdateType::RECONSTRUCTION,
        ]);
        $successor = MonevCycle::factory()->create(['anchor_curriculum_id' => $nextAnchor->id, 'anchor_on' => '2010-01-01']);
        foreach (MonevObligationType::cases() as $type) {
            MonevObligation::factory()->for($successor, 'cycle')->create(['type' => $type]);
        }

        $this->assertSame(2, $sender->send());
        $this->assertSame(0, $sender->send());
        $this->assertEqualsCanonicalizing([...$initialIds, ...$successor->obligations->modelKeys()], Notification::all()->pluck('data.monev_obligation_id')->all());
    }

    public function test_exact_legacy_evidence_maps_and_ambiguous_notice_is_held_without_rewriting_either(): void
    {
        $anchor = $this->published();
        $program = $anchor->studyProgram;
        $user = $this->recipient($program, UserRole::HEAD_OF_STUDY_PROGRAM);
        $matching = $user->notifications()->create([
            'title' => 'Monev Minor Kurikulum', 'message' => 'Pengingat Minor',
            'type' => 'monev_minor_due', 'read_at' => now()->subDay(),
            'data' => ['curriculum_id' => $anchor->id, 'study_program_id' => $program->id,
                'reminder_type' => 'monev_minor_due', 'due_date' => '2002-01-01'],
        ]);
        $ambiguous = $user->notifications()->create([
            'title' => 'Rekonstruksi Kurikulum', 'message' => 'Pengingat Rekonstruksi',
            'type' => 'reconstruction_due', 'read_at' => null,
            'data' => ['curriculum_id' => $anchor->id, 'study_program_id' => $program->id,
                'reminder_type' => 'reconstruction_due', 'due_date' => '2005-01-01'],
        ]);
        $matching->refresh();
        $ambiguous->refresh();
        $this->artisan('curriculum:send-monev-reminders')
            ->expectsOutput('1 pengingat ditahan karena pemetaan notifikasi lama perlu ditinjau.')->assertSuccessful();
        $this->assertSame(0, app(MonevReminderService::class)->send());
        $this->assertDatabaseCount('notifications', 2);
        $this->assertDatabaseCount('monev_reminder_deliveries', 1);
        $this->assertDatabaseHas('monev_reminder_deliveries', ['notification_id' => $matching->id, 'recipient_id' => $user->id]);
        $this->assertSame($matching->getRawOriginal(), $matching->fresh()->getRawOriginal());
        $this->assertSame($ambiguous->getRawOriginal(), $ambiguous->fresh()->getRawOriginal());
    }

    public function test_additive_sqlite_delivery_migration_rolls_back_and_recovers_existing_obligation_notices(): void
    {
        $anchor = $this->published();
        $this->recipient($anchor->studyProgram, UserRole::HEAD_OF_STUDY_PROGRAM);
        $sender = app(MonevReminderService::class);
        $migration = require database_path('migrations/2026_12_08_061429_create_monev_reminder_deliveries_table.php');
        $migration->down();
        $this->assertFalse(Schema::hasTable('monev_reminder_deliveries'));
        $this->assertDatabaseCount('monev_cycles', 1);
        $this->assertDatabaseCount('monev_obligations', 2);
        $migration->up();
        $this->assertSame(2, $sender->send());
        $notification = Notification::query()->oldest('id')->firstOrFail();
        $notification->forceFill(['read_at' => now()])->save();
        $before = Notification::query()->orderBy('id')->get()->map->getRawOriginal()->all();

        $migration->down();
        $this->assertSame($before, Notification::query()->orderBy('id')->get()->map->getRawOriginal()->all());
        $migration->up();
        $migration->up();
        $this->assertSame(0, $sender->send());
        $this->assertDatabaseCount('monev_reminder_deliveries', 2);
        $this->assertSame($before, Notification::query()->orderBy('id')->get()->map->getRawOriginal()->all());

        $delivery = (array) DB::table('monev_reminder_deliveries')->first();
        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('monev_reminder_deliveries')->insert($delivery);
    }

    public function test_command_is_scheduled_daily_in_application_timezone(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains($event->command ?? '', 'curriculum:send-monev-reminders'));
        $this->assertNotNull($event);
        $this->assertSame('0 8 * * *', $event->expression);
        $this->assertSame(config('app.timezone'), $event->timezone);
        $this->assertTrue($event->withoutOverlapping);
    }

    public function test_notification_failure_rolls_back_program_and_retry_delivers_each_milestone_once(): void
    {
        $curriculum = $this->published();
        $this->recipient($curriculum->studyProgram, UserRole::STUDY_PROGRAM_ADMIN);
        $dispatcher = Notification::getEventDispatcher();
        Notification::setEventDispatcher(clone $dispatcher);
        Notification::creating(function (Notification $notification): void {
            if ($notification->type === 'reconstruction_due') {
                throw new \RuntimeException('Notification unavailable');
            }
        });
        try {
            app(MonevReminderService::class)->send();
            $this->fail('Notification must fail.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Notification unavailable', $exception->getMessage());
        } finally {
            Notification::setEventDispatcher($dispatcher);
        }
        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseCount('monev_reminder_deliveries', 0);
        $this->artisan('curriculum:send-monev-reminders')->assertSuccessful();
        $this->assertDatabaseCount('notifications', 2);
    }

    public function test_reminder_stays_visible_without_target_after_scope_change_or_missing_curriculum(): void
    {
        $curriculum = $this->published();
        $user = $this->recipient($curriculum->studyProgram, UserRole::HEAD_OF_STUDY_PROGRAM);
        $this->artisan('curriculum:send-monev-reminders')->assertSuccessful();
        $original = Notification::query()->where('type', 'monev_minor_due')->firstOrFail();
        $original->update(['data' => ['curriculum_id' => $curriculum->id]]);
        $this->actingAs($user)->get(route('notifications.index'))->assertOk()
            ->assertSee(route('internal.curricula.history', $curriculum), false);
        $user->update(['study_program_id' => StudyProgram::factory()->create()->id]);
        $this->actingAs($user)->get(route('notifications.index'))->assertOk()->assertSee('Monev Minor Kurikulum')
            ->assertViewHas('targets', []);
        Notification::query()->update(['data' => json_encode(['curriculum_id' => 999999, 'url' => 'https://evil.test'])]);
        $this->get(route('notifications.index'))->assertOk()->assertSee('Rekonstruksi Kurikulum')
            ->assertViewHas('targets', [])->assertDontSee('https://evil.test');
    }
}
