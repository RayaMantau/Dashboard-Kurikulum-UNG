<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Curriculum;
use App\Models\Faculty;
use App\Models\Notification;
use App\Models\StudyProgram;
use App\Models\User;
use App\Services\Curriculum\FacultyReminderService;
use App\Services\NotificationTargetResolver;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class FacultyReminderTest extends TestCase
{
    use RefreshDatabase;

    private User $sender;

    private User $recipient;

    private StudyProgram $program;

    protected function setUp(): void
    {
        parent::setUp();
        $faculty = Faculty::factory()->create(['is_active' => true]);
        $this->program = StudyProgram::factory()->create(['faculty_id' => $faculty->id, 'is_active' => true]);
        $this->sender = User::factory()->create(['role' => UserRole::FACULTY_ADMIN, 'faculty_id' => $faculty->id, 'is_active' => true]);
        $this->recipient = $this->recipient();
    }

    private function recipient(array $attributes = []): User
    {
        return User::factory()->create(['role' => UserRole::STUDY_PROGRAM_ADMIN, 'faculty_id' => $this->program->faculty_id,
            'study_program_id' => $this->program->id, 'is_active' => true, ...$attributes]);
    }

    private function url(string $action = 'store', ?StudyProgram $program = null, array $query = []): string
    {
        return route('faculty-admin.monitoring.reminders.'.$action, ['studyProgram' => $program ?? $this->program, ...$query]);
    }

    private function payload(array $changes = []): array
    {
        return ['reminder_type' => 'curriculum_missing', 'title' => 'Pengingat Fakultas', 'message' => 'Mohon melengkapi kurikulum.', 'confirmation' => '1', ...$changes];
    }

    private function send(array $changes = []): TestResponse
    {
        return $this->actingAs($this->sender)->post($this->url(), $this->payload($changes));
    }

    public function test_missing_dispatch_has_server_derived_recipients_snapshot_and_one_audit(): void
    {
        $second = $this->recipient();
        $this->recipient(['is_active' => false]);
        foreach ([UserRole::HEAD_OF_STUDY_PROGRAM, UserRole::UNIVERSITY_ADMIN, UserRole::FACULTY_ADMIN] as $role) {
            $this->recipient(['role' => $role]);
        }
        $this->recipient(['faculty_id' => Faculty::factory()->create()->id]);
        $other = User::factory()->create(['role' => UserRole::STUDY_PROGRAM_ADMIN]);
        $this->send(['recipient_ids' => [$other->id], 'faculty_id' => 999, 'sender_id' => $other->id, 'url' => 'https://evil.test'])
            ->assertRedirect(route('faculty-admin.monitoring.show', $this->program))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('notifications', 2);
        $this->assertDatabaseCount('audit_logs', 1);
        $log = AuditLog::sole();
        $this->assertSame(FacultyReminderService::ACTION, $log->action);
        $this->assertSame(2, $log->new_values['recipient_count']);
        $this->assertNull($log->new_values['curriculum_id']);
        $this->assertSame($this->sender->id, $log->new_values['sender_id']);
        $this->assertSame([$this->recipient->id, $second->id], Notification::orderBy('user_id')->pluck('user_id')->all());
        foreach (Notification::all() as $notification) {
            $this->assertSame($log->new_values['dispatch_id'], $notification->data['dispatch_id']);
            $this->assertSame(FacultyReminderService::SOURCE, $notification->data['source']);
            $this->assertNull($notification->read_at);
        }
        $this->assertDatabaseCount('curricula', 0);
    }

    public static function eligibleTargets(): array
    {
        return [['draft', false, 'curriculum_incomplete'], ['draft', true, 'curriculum_not_submitted'],
            ['revision', false, 'curriculum_revision_pending'], ['revision', true, 'curriculum_revision_pending']];
    }

    #[DataProvider('eligibleTargets')]
    public function test_exact_eligible_version_is_targeted_without_workflow_mutation(string $status, bool $ready, string $type): void
    {
        Curriculum::factory()->create(['study_program_id' => $this->program->id, 'status' => CurriculumStatus::PUBLISHED]);
        $factory = Curriculum::factory();
        $target = ($ready ? $factory->readyForReview() : $factory)->create(['study_program_id' => $this->program->id, 'status' => $status]);
        Curriculum::factory()->legacyUnfinished()->create(['study_program_id' => $this->program->id, 'year' => 2040]);
        $before = DB::table('curricula')->orderBy('id')->get()->toJson();
        $this->send(['curriculum_id' => $target->id, 'reminder_type' => $type])->assertSessionHasNoErrors();
        $this->assertSame($target->id, Notification::sole()->data['curriculum_id']);
        $this->assertSame($type, Notification::sole()->type);
        $this->assertSame($before, DB::table('curricula')->orderBy('id')->get()->toJson());
        $this->assertDatabaseCount('curriculum_reviews', 0);
    }

    public static function lockedStatuses(): array
    {
        return [['submitted'], ['approved'], ['published'], ['archived']];
    }

    #[DataProvider('lockedStatuses')]
    public function test_locked_or_archive_only_is_not_a_missing_or_editable_target(string $status): void
    {
        $target = Curriculum::factory()->create(['study_program_id' => $this->program->id, 'status' => $status]);
        $this->send()->assertSessionHasErrors('reminder_type');
        $this->send(['curriculum_id' => $target->id, 'reminder_type' => 'curriculum_incomplete'])->assertSessionHasErrors('reminder_type');
        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_changed_eligibility_after_form_load_is_rechecked(): void
    {
        $target = Curriculum::factory()->readyForReview()->create(['study_program_id' => $this->program->id]);
        $query = ['curriculum_id' => $target->id, 'reminder_type' => 'curriculum_not_submitted'];
        $this->actingAs($this->sender)->get($this->url('create', query: $query))->assertOk()->assertSee($target->name);
        $target->update(['status' => CurriculumStatus::SUBMITTED]);
        $this->send($query)->assertSessionHasErrors('reminder_type');
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_guest_other_roles_and_inactive_sender_are_denied(): void
    {
        $this->get($this->url('create', query: ['reminder_type' => 'curriculum_missing']))->assertRedirect(route('login'));
        $this->post($this->url(), $this->payload())->assertRedirect(route('login'));
        foreach ([UserRole::UNIVERSITY_ADMIN, UserRole::STUDY_PROGRAM_ADMIN, UserRole::HEAD_OF_STUDY_PROGRAM] as $role) {
            $user = $this->recipient(['role' => $role]);
            $this->actingAs($user)->post($this->url(), $this->payload())->assertForbidden();
            $this->get($this->url('create', query: ['reminder_type' => 'curriculum_missing']))->assertForbidden();
        }
        $this->sender->update(['is_active' => false]);
        $this->send()->assertForbidden();
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_cross_faculty_forged_curriculum_and_inactive_assignments_are_denied(): void
    {
        $other = StudyProgram::factory()->create();
        $target = Curriculum::factory()->create(['study_program_id' => $other->id]);
        $this->actingAs($this->sender)->post($this->url(program: $other), $this->payload())->assertForbidden();
        $this->get(route('faculty-admin.monitoring.show', $other))->assertForbidden();
        $this->send(['curriculum_id' => $target->id, 'reminder_type' => 'curriculum_incomplete'])->assertNotFound();
        $this->program->update(['is_active' => false]);
        $this->send()->assertForbidden();
        $this->program->update(['is_active' => true]);
        $this->program->faculty->update(['is_active' => false]);
        $this->send()->assertForbidden();
        $this->sender->update(['faculty_id' => null]);
        $this->send()->assertForbidden();
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_service_reloads_stale_actor_and_program(): void
    {
        User::whereKey($this->sender)->update(['is_active' => false]);
        try {
            app(FacultyReminderService::class)->send($this->sender, $this->program, $this->payload());
            $this->fail('Stale actor accepted');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('notifications', 0);
        }
        User::whereKey($this->sender)->update(['is_active' => true]);
        StudyProgram::whereKey($this->program)->update(['is_active' => false]);
        $this->expectException(HttpException::class);
        app(FacultyReminderService::class)->send($this->sender, $this->program, $this->payload());
    }

    public function test_no_recipient_does_not_consume_cooldown_or_create_successful_audit(): void
    {
        $this->recipient->update(['is_active' => false]);
        $this->send()->assertSessionHasErrors('recipients');
        $this->assertDatabaseCount('audit_logs', 0);
        $this->actingAs($this->sender)->get(route('faculty-admin.monitoring.show', $this->program))->assertOk()
            ->assertSee('Tidak ada Admin Prodi aktif')->assertDontSee('Kirim Notifikasi');
        $this->recipient->update(['is_active' => true]);
        $this->send()->assertSessionHasNoErrors();
    }

    public static function invalidInput(): array
    {
        return [['title', ''], ['title', '   '], ['title', str_repeat('a', 151)], ['title', []],
            ['message', ''], ['message', '   '], ['message', str_repeat('a', 1001)],
            ['reminder_type', 'monev_minor_due'], ['reminder_type', ''], ['confirmation', '0'], ['curriculum_id', 'bad']];
    }

    #[DataProvider('invalidInput')]
    public function test_input_validation(string $field, mixed $value): void
    {
        $this->send([$field => $value])->assertSessionHasErrors($field);
        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_cooldown_shared_between_senders_read_state_and_message_changes_exact_boundary(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 28)->setTime(8, 0));
        $this->send()->assertSessionHasNoErrors();
        Notification::query()->update(['read_at' => now()]);
        $this->sender = User::factory()->create(['role' => UserRole::FACULTY_ADMIN, 'faculty_id' => $this->program->faculty_id, 'is_active' => true]);
        $this->send(['title' => 'Judul berbeda', 'message' => 'Pesan berbeda'])->assertSessionHasErrors('cooldown');
        $this->travelTo(AuditLog::sole()->created_at->copy()->addHours(24)->subSecond());
        $this->send()->assertSessionHasErrors('cooldown');
        $this->travel(1)->seconds();
        $this->send()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('notifications', 2);
        $this->assertDatabaseCount('audit_logs', 2);
    }

    public function test_different_targets_and_changed_applicable_reason_have_separate_cooldowns(): void
    {
        $a = Curriculum::factory()->create(['study_program_id' => $this->program->id]);
        $b = Curriculum::factory()->legacyUnfinished()->create(['study_program_id' => $this->program->id]);
        foreach ([$a, $b] as $target) {
            $this->send(['curriculum_id' => $target->id, 'reminder_type' => 'curriculum_incomplete'])->assertSessionHasNoErrors();
        }
        $a->update(['status' => CurriculumStatus::REVISION]);
        $this->send(['curriculum_id' => $a->id, 'reminder_type' => 'curriculum_revision_pending'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('audit_logs', 3);
    }

    public static function failurePoints(): array
    {
        return [['audit'], ['notification']];
    }

    #[DataProvider('failurePoints')]
    public function test_partial_failure_rolls_back_entire_dispatch_and_allows_retry(string $point): void
    {
        $this->recipient();
        $dispatcher = Model::getEventDispatcher();
        Model::setEventDispatcher(clone $dispatcher);
        $count = 0;
        if ($point === 'audit') {
            AuditLog::creating(function (): void {
                throw new RuntimeException('audit failure');
            });
        } else {
            Notification::creating(function () use (&$count): void {
                if (++$count === 2) {
                    throw new RuntimeException('notification failure');
                }
            });
        }
        try {
            app(FacultyReminderService::class)->send($this->sender, $this->program, $this->payload());
            $this->fail('Failure not triggered');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('failure', $exception->getMessage());
        } finally {
            Model::setEventDispatcher($dispatcher);
        }
        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseCount('audit_logs', 0);
        $this->send()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('notifications', 2);
    }

    public function test_form_templates_trim_escaping_history_cooldown_and_center_ownership(): void
    {
        $this->actingAs($this->sender)->get($this->url('create', query: ['reminder_type' => 'curriculum_missing']))
            ->assertOk()->assertSee('Pembuatan Kurikulum')->assertSee($this->program->name)->assertSee('confirmation');
        $this->send(['title' => '  <script>judul</script>  ', 'message' => '<img src=x onerror=alert(1)>'])->assertSessionHasNoErrors();
        $this->assertSame('<script>judul</script>', Notification::sole()->title);
        $this->get(route('faculty-admin.monitoring.show', $this->program))->assertOk()->assertSee('Dalam Jeda 24 Jam')
            ->assertSee('&lt;script&gt;judul&lt;/script&gt;', false)->assertDontSee('<script>judul', false)->assertSee('1 penerima')->assertSee($this->sender->name);
        $this->get(route('faculty-admin.monitoring.index'))->assertOk()->assertSee('Pengingat terakhir:');
        $this->actingAs($this->recipient)->get(route('notifications.index'))->assertOk()->assertSee('Dari: Admin ')
            ->assertSee('&lt;img src=x onerror=alert(1)&gt;', false)->assertSee(route('admin.curricula.index'));
        $notification = Notification::sole();
        $this->assertNull($notification->read_at);

        Curriculum::factory()->create(['study_program_id' => $this->program->id]);
        $this->get(route('notifications.index'))->assertOk()->assertSee(route('admin.curricula.index'));
        $this->get(route('admin.curricula.create'))->assertForbidden();

        $other = $this->recipient();
        $this->actingAs($other)->post(route('notifications.read', $notification))->assertNotFound();
        $this->actingAs($this->recipient)->post(route('notifications.read', $notification))->assertRedirect();
        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_target_resolution_uses_current_scope_status_and_safe_named_routes(): void
    {
        $target = Curriculum::factory()->create(['study_program_id' => $this->program->id]);
        $this->send(['curriculum_id' => $target->id, 'reminder_type' => 'curriculum_incomplete'])->assertSessionHasNoErrors();
        $notification = Notification::sole();
        $resolve = fn (User $user) => app(NotificationTargetResolver::class)->resolve($user, collect([$notification]));
        $this->assertSame(route('admin.curricula.edit', $target), $resolve($this->recipient)[$notification->id]);
        $target->update(['status' => CurriculumStatus::SUBMITTED]);
        $this->assertSame(route('internal.curricula.history', $target), $resolve($this->recipient)[$notification->id]);
        $this->recipient->update(['study_program_id' => StudyProgram::factory()->create()->id]);
        $this->assertSame([], $resolve($this->recipient->fresh()));
        $this->actingAs($this->recipient)->get(route('notifications.index'))->assertOk()->assertSee($notification->title);
        $this->recipient->update(['study_program_id' => $this->program->id, 'role' => UserRole::HEAD_OF_STUDY_PROGRAM]);
        $this->assertSame([], $resolve($this->recipient->fresh()));
        $this->recipient->update(['role' => UserRole::STUDY_PROGRAM_ADMIN]);
        $target->delete();
        $this->assertSame([], $resolve($this->recipient->fresh()));
    }

    public function test_history_is_dispatch_level_ordered_paginated_and_has_stable_sender_attribution(): void
    {
        $this->recipient();
        for ($i = 0; $i < 11; $i++) {
            $this->send(['title' => 'Pengiriman '.$i])->assertSessionHasNoErrors();
            $this->travel(24)->hours();
        }
        $oldName = $this->sender->name;
        $this->sender->update(['name' => 'Nama Baru']);
        $response = $this->get(route('faculty-admin.monitoring.show', $this->program))->assertOk()
            ->assertSeeInOrder(['Pengiriman 10', 'Pengiriman 9'])->assertSee($oldName)->assertSee('2 penerima');
        $this->assertSame(11, $response->viewData('reminderHistory')->total());
        $this->assertCount(10, $response->viewData('reminderHistory'));
        $this->assertDatabaseCount('notifications', 22);
        $this->get(route('faculty-admin.monitoring.show', ['studyProgram' => $this->program, 'reminders_page' => 2]))
            ->assertOk()->assertViewHas('reminderHistory', fn ($page) => $page->count() === 1);
    }

    public function test_browser_string_id_cannot_bypass_numeric_json_cooldown(): void
    {
        $target = Curriculum::factory()->create(['study_program_id' => $this->program->id]);
        $payload = ['curriculum_id' => (string) $target->id, 'reminder_type' => 'curriculum_incomplete'];
        $this->send($payload)->assertSessionHasNoErrors();
        $this->send($payload)->assertSessionHasErrors('cooldown');
        $this->actingAs($this->sender)->get($this->url('create', query: $payload))->assertOk()->assertSee('Pengiriman dalam jeda 24 jam');
        $this->assertDatabaseCount('notifications', 1);
    }

    public function test_missing_target_and_recipient_assignments_are_rechecked_at_send(): void
    {
        $this->actingAs($this->sender)->get($this->url('create', query: ['reminder_type' => 'curriculum_missing']))->assertOk();
        $target = Curriculum::factory()->create(['study_program_id' => $this->program->id]);
        $this->send()->assertSessionHasErrors('reminder_type');
        $this->recipient->update(['faculty_id' => Faculty::factory()->create()->id]);
        $this->send(['curriculum_id' => $target->id, 'reminder_type' => 'curriculum_incomplete'])->assertSessionHasErrors('recipients');
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_incomplete_template_uses_actual_readiness_and_limits_generated_length(): void
    {
        $this->program->update(['name' => str_repeat('P', 255)]);
        $target = Curriculum::factory()->create(['study_program_id' => $this->program->id, 'name' => str_repeat('K', 255)]);
        $response = $this->actingAs($this->sender)->get($this->url('create', query: ['curriculum_id' => $target->id, 'reminder_type' => 'curriculum_incomplete']))->assertOk();
        $this->assertStringContainsString('Bagian yang masih perlu dilengkapi:', $response->viewData('message'));
        $this->assertStringContainsString('Tanggal pengesahan wajib', $response->viewData('message'));
        $this->assertLessThanOrEqual(1000, mb_strlen($response->viewData('message')));
        $this->assertLessThanOrEqual(150, mb_strlen($response->viewData('title')));
    }

    public function test_index_query_count_does_not_grow_per_program_and_read_only_gets_do_not_send(): void
    {
        $this->actingAs($this->sender);
        $this->get(route('faculty-admin.monitoring.index'))->assertOk();
        DB::enableQueryLog();
        $this->get(route('faculty-admin.monitoring.index'))->assertOk();
        $first = count(DB::getQueryLog());
        DB::disableQueryLog();
        StudyProgram::factory()->count(14)->create(['faculty_id' => $this->program->faculty_id, 'is_active' => true]);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('faculty-admin.monitoring.index'))->assertOk();
        $this->assertSame($first, count(DB::getQueryLog()));
        DB::disableQueryLog();
        $this->get($this->url('create', query: ['reminder_type' => 'curriculum_missing']))->assertOk();
        $this->get($this->url())->assertStatus(405);
        $this->assertDatabaseCount('notifications', 0);
    }
}
