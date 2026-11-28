<?php

namespace App\Services\Curriculum;

use App\Enums\CurriculumStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Curriculum;
use App\Models\Faculty;
use App\Models\Notification;
use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FacultyReminderService
{
    public const SOURCE = 'manual_faculty_reminder';

    public const ACTION = 'curriculum.manual_reminder_sent';

    public const TYPES = [
        'curriculum_missing' => 'Pembuatan Kurikulum',
        'curriculum_incomplete' => 'Kelengkapan Kurikulum',
        'curriculum_not_submitted' => 'Pengajuan Kurikulum',
        'curriculum_revision_pending' => 'Tindak Lanjut Revisi Kurikulum',
    ];

    public function __construct(private CurriculumSubmissionService $submission, private FacultyCompletenessService $monitoring) {}

    /** @param array<string, mixed> $assessment */
    public static function reason(Curriculum $curriculum, array $assessment): ?string
    {
        return match ($curriculum->status) {
            CurriculumStatus::REVISION => 'curriculum_revision_pending',
            CurriculumStatus::DRAFT => $assessment['is_ready'] ? 'curriculum_not_submitted' : 'curriculum_incomplete',
            default => null,
        };
    }

    public function authorize(User $actor, StudyProgram $program): Faculty
    {
        $faculty = $this->monitoring->faculty($actor);
        Gate::forUser($actor)->authorize('view', $program);
        abort_unless($program->is_active && $program->faculty_id === $faculty->id, 403);

        return $faculty;
    }

    /** @return Builder<User> */
    public function recipients(StudyProgram $program): Builder
    {
        return User::query()->where('role', UserRole::STUDY_PROGRAM_ADMIN)->where('is_active', true)
            ->where('study_program_id', $program->id)->where('faculty_id', $program->faculty_id);
    }

    /** @return Builder<AuditLog> */
    public function dispatches(): Builder
    {
        return AuditLog::query()->where('action', self::ACTION)->where('entity_type', StudyProgram::class);
    }

    /** @param array<int, int> $ids
     * @return Collection<int, AuditLog>
     */
    public function latest(array $ids): Collection
    {
        return $this->dispatches()->whereIn('id', $this->dispatches()->whereIn('entity_id', $ids)
            ->selectRaw('MAX(id)')->groupBy('entity_id', 'new_values->curriculum_id', 'new_values->reminder_type'))->get();
    }

    /** @return array<string, mixed> */
    public function preview(User $actor, StudyProgram $program, ?int $curriculumId, string $type): array
    {
        $faculty = $this->authorize($actor, $program);
        $curriculum = $curriculumId ? $program->curricula()->findOrFail($curriculumId) : null;
        $assessment = $curriculum ? $this->submission->readiness($curriculum) : [];
        $this->requireEligible($program, $curriculum, $type, $assessment);
        $recipients = $this->recipients($program)->get(['id', 'name']);
        $last = $this->dispatches()->where('entity_id', $program->id)
            ->where('new_values->curriculum_id', $curriculumId)->where('new_values->reminder_type', $type)->latest('id')->first();
        $next = $last?->created_at->copy()->addHours(24);
        $title = self::TYPES[$type];
        $label = $curriculum ? $curriculum->name.' ('.$curriculum->year.')' : '';
        $message = match ($type) {
            'curriculum_missing' => "Mohon Admin Program Studi {$program->name} segera menambahkan data kurikulum pada SIMKUR UNG.",
            'curriculum_incomplete' => "Mohon segera melengkapi kurikulum {$label} Program Studi {$program->name}. Bagian yang masih perlu dilengkapi: ".implode(' ', $assessment['errors']),
            'curriculum_not_submitted' => "Kurikulum {$label} Program Studi {$program->name} telah memenuhi persyaratan pengajuan. Mohon segera mengajukan kurikulum kepada Kaprodi untuk dilakukan review.",
            default => "Mohon segera menindaklanjuti catatan revisi Kaprodi pada kurikulum {$label} Program Studi {$program->name} dan mengajukan kembali kurikulum setelah perbaikan selesai.",
        };
        $message = Str::limit($message, 1000, '');

        return compact('faculty', 'program', 'curriculum', 'type', 'recipients', 'last', 'next', 'title', 'message');
    }

    /** @param array<string, mixed> $assessment */
    private function requireEligible(StudyProgram $program, ?Curriculum $curriculum, string $type, array $assessment): void
    {
        $reason = $curriculum ? self::reason($curriculum, $assessment)
            : ($program->curricula()->exists() ? null : 'curriculum_missing');
        if ($reason === null || $reason !== $type) {
            throw ValidationException::withMessages(['reminder_type' => 'Target atau jenis pengingat tidak lagi sesuai. Periksa kembali monitoring kurikulum.']);
        }
    }

    /** @param array{curriculum_id?: ?int, reminder_type: string, title: string, message: string} $data */
    public function send(User $actor, StudyProgram $program, array $data): void
    {
        DB::transaction(function () use ($actor, $program, $data): void {
            $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
            Gate::forUser($actor)->authorize('access-role', UserRole::FACULTY_ADMIN->value);
            $faculty = Faculty::query()->lockForUpdate()->find($actor->faculty_id);
            abort_unless($faculty?->is_active, 403);
            $program = StudyProgram::query()->lockForUpdate()->findOrFail($program->id);
            Gate::forUser($actor)->authorize('view', $program);
            abort_unless($program->is_active && $program->faculty_id === $faculty->id, 403);
            $recipients = $this->recipients($program)->orderBy('id')->lockForUpdate()->get();
            if ($recipients->isEmpty()) {
                throw ValidationException::withMessages(['recipients' => 'Tidak ada Admin Prodi aktif dengan penugasan yang sesuai.']);
            }
            $curriculumId = isset($data['curriculum_id']) ? (int) $data['curriculum_id'] : null;
            $curriculum = $curriculumId ? $program->curricula()->lockForUpdate()->findOrFail($curriculumId) : null;
            $this->requireEligible($program, $curriculum, $data['reminder_type'], $curriculum ? $this->submission->readiness($curriculum) : []);
            $last = $this->dispatches()->where('entity_id', $program->id)
                ->where('new_values->curriculum_id', $curriculumId)->where('new_values->reminder_type', $data['reminder_type'])->latest('id')->first();
            if ($last && now()->lt($last->created_at->copy()->addHours(24))) {
                throw ValidationException::withMessages(['cooldown' => 'Pengingat yang sama dapat dikirim kembali pada '.$last->created_at->copy()->addHours(24)->format('d/m/Y H:i').' WITA.']);
            }
            $sentAt = now();
            $snapshot = [
                'source' => self::SOURCE, 'dispatch_id' => (string) Str::uuid(), 'sender_id' => $actor->id,
                'sender_name' => $actor->name, 'sender_unit' => 'Admin '.$faculty->name,
                'faculty_id' => $faculty->id, 'study_program_id' => $program->id, 'study_program_name' => $program->name,
                'curriculum_id' => $curriculum?->id, 'curriculum_label' => $curriculum ? $curriculum->name.' ('.$curriculum->year.')' : 'Belum ada kurikulum',
                'reminder_type' => $data['reminder_type'], 'sent_at' => $sentAt->toIso8601String(),
                'title' => $data['title'], 'message' => $data['message'], 'recipient_count' => $recipients->count(),
            ];
            foreach ($recipients as $recipient) {
                Notification::create(['user_id' => $recipient->id, 'type' => $data['reminder_type'],
                    'title' => $data['title'], 'message' => $data['message'], 'data' => $snapshot]);
            }
            AuditLog::create(['user_id' => $actor->id, 'action' => self::ACTION, 'entity_type' => StudyProgram::class,
                'entity_id' => $program->id, 'new_values' => $snapshot, 'created_at' => $sentAt,
                'ip_address' => request()->ip(), 'user_agent' => request()->userAgent()]);
        }, 3);
    }
}
