@if($reminderType)
    @php
        $lastReminder = $latestReminders[($target?->id ?? 'none').':'.$reminderType] ?? null;
        $nextReminder = $lastReminder?->created_at->copy()->addHours(24);
    @endphp
    <div class="dashboard-section">
        <p>{{ \App\Services\Curriculum\FacultyReminderService::TYPES[$reminderType] }}</p>
        @if($lastReminder)<p>Terakhir dikirim: {{ $lastReminder->created_at->format('d/m/Y H:i') }} WITA. Dapat dikirim kembali: {{ $nextReminder->format('d/m/Y H:i') }} WITA.</p>@endif
        @if($recipientCount === 0)<p>Tidak ada Admin Prodi aktif dengan penugasan yang sesuai.</p>
        @elseif($nextReminder?->isFuture())<button class="primary-button action-button" type="button" disabled>Dalam Jeda 24 Jam</button>
        @else<a class="primary-button action-button" href="{{ route('faculty-admin.monitoring.reminders.create', ['studyProgram' => $program, 'curriculum_id' => $target?->id, 'reminder_type' => $reminderType]) }}">Kirim Notifikasi</a>@endif
    </div>
@endif
