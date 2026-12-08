@extends('layouts.application')
@section('title', $obligation->type->label())
@php
    $cycle = $obligation->cycle;
    $current = $obligation->currentReport;
    $canVerify = auth()->user()->can('verify', \App\Models\MonevObligation::class);
    $canSubmit = auth()->user()->can('submit', $obligation) && $obligation->acceptsSubmission();
    $formatDate = fn ($date) => $date->locale('id')->translatedFormat('j F Y');
    $formatTime = fn ($date) => $date->timezone(\App\Models\MonevObligation::TIMEZONE)->locale('id')->translatedFormat('j F Y, H:i').' WITA';
    $breadcrumbs = [
        ['label' => 'Dashboard', 'url' => route('dashboard')],
        ['label' => $canVerify ? 'Verifikasi Monev' : 'Siklus Monev', 'url' => $canVerify ? route('university-admin.monev-reports.index') : route('internal.monev-cycles.show', $studyProgram)],
        ['label' => $obligation->type->label()],
    ];
@endphp

@section('content')
    <header class="management-heading">
        <div>
            <h1>{{ $obligation->type->label() }}</h1>
            <p>{{ $studyProgram->name }} &middot; {{ $studyProgram->faculty->name }}</p>
        </div>
    </header>

    <section class="portal-card dashboard-section">
        <h2>Status Kewajiban</h2>
        <dl>
            <dt>Siklus #{{ $cycle->id }}</dt>
            <dd>{{ $formatDate($cycle->anchor_on) }} &middot; {{ $cycle->closed_at ? 'Ditutup '.$formatDate($cycle->closed_at) : 'Aktif' }}</dd>
            <dt>Jatuh tempo</dt>
            <dd>{{ $formatDate($obligation->due_on) }} &middot; {{ $obligation->calendarLabel() }}</dd>
            <dt>Verifikasi laporan</dt>
            <dd>{{ \App\Models\MonevReportAttempt::STATES[$obligation->reportState()] }}</dd>
            <dt>Penyelesaian kewajiban</dt>
            <dd>{{ $obligation->completionLabel() }}@if($obligation->completion) &middot; {{ $formatTime($obligation->completion->completed_at) }}@endif</dd>
            <dt>Pembaruan kurikulum terkait</dt>
            @forelse($obligation->curriculumUpdates->where('study_program_id', $studyProgram->id) as $update)
                <dd>
                    <a href="{{ route($canVerify && $update->status === \App\Enums\CurriculumStatus::APPROVED ? 'university-admin.publications.show' : 'internal.curricula.history', $update) }}">{{ $update->name }} &middot; Versi {{ $update->version_number }}</a>
                    <x-internal.status-badge :status="$update->status" />
                </dd>
            @empty
                <dd>Belum ada versi terkait.</dd>
            @endforelse
        </dl>
        @foreach($editableLegacy as $candidate)
            <form method="POST" action="{{ route('internal.monev-reports.link', [$studyProgram, $obligation, $candidate]) }}">
                @csrf
                <p><label><input type="checkbox" name="confirm_link" value="1" required> Saya mengonfirmasi versi {{ $candidate->version_number }} terkait dengan kewajiban ini.</label></p>
                <button type="submit" class="primary-button action-button secondary-button">Kaitkan Versi</button>
            </form>
        @endforeach
    </section>

    @if($legacyReminders->isNotEmpty())
        <section class="portal-card dashboard-section">
            <h2>Rekonsiliasi Pengingat Lama</h2>
            <p>Periksa bukti historis untuk kewajiban dan penerima ini. Jika bukti belum cukup, biarkan pengingat tertahan.</p>
            @foreach($legacyReminders as $notice)
                <details>
                    <summary>Notifikasi #{{ $notice->id }} &middot; {{ $notice->user->name }} ({{ $notice->user_id }}) &middot; {{ $formatTime($notice->created_at) }}</summary>
                    <p class="monev-note">{{ $notice->message }}</p>
                    <p>Versi sumber #{{ is_scalar($notice->data['curriculum_id'] ?? null) ? $notice->data['curriculum_id'] : '—' }} &middot; Tenggat lama {{ is_scalar($notice->data['due_date'] ?? null) ? $notice->data['due_date'] : '—' }}</p>
                    <form method="POST" action="{{ route('internal.monev-reports.reconcile-reminder', [$studyProgram, $obligation, $notice]) }}" data-pending-form>
                        @csrf
                        <div class="form-field">
                            <label for="reminder-decision-{{ $notice->id }}">Hasil Pemeriksaan</label>
                            <select id="reminder-decision-{{ $notice->id }}" name="decision" required>
                                <option value="">Pilih bila bukti cukup</option>
                                <option value="matched">Bukti cocok dengan kewajiban dan penerima ini</option>
                                <option value="unrelated">Pengingat lama tidak terkait kewajiban ini</option>
                            </select>
                        </div>
                        <div class="form-field">
                            <label for="reminder-reason-{{ $notice->id }}">Alasan dan Rujukan Bukti</label>
                            <textarea id="reminder-reason-{{ $notice->id }}" name="reason" required maxlength="10000" rows="3"></textarea>
                        </div>
                        <p><label><input type="checkbox" name="confirm_reconciliation" value="1" required> Saya telah memeriksa bukti dan mengonfirmasi hasilnya.</label></p>
                        <button type="submit" class="primary-button action-button">Simpan Rekonsiliasi</button>
                    </form>
                </details>
            @endforeach
        </section>
    @endif

    @if($canSubmit)
        <section class="portal-card dashboard-section">
            <h2>{{ $current ? 'Unggah Ulang Laporan' : 'Upload Laporan' }}</h2>
            @if($current?->verification?->revocation)
                <div class="revision-note"><strong>Alasan Pembatalan Verifikasi</strong><p class="monev-note">{{ $current->verification->revocation->reason }}</p></div>
            @elseif($current && $current->verification?->note)
                <div class="revision-note"><strong>Catatan LPMPP</strong><p class="monev-note">{{ $current->verification->note }}</p></div>
            @endif
            <p>Unggah satu PDF utama dan maksimal {{ config('monev.max_attachments') }} PDF lampiran. Batas {{ config('monev.max_file_kib') / 1024 }} MiB per berkas dan {{ config('monev.max_submission_kib') / 1024 }} MiB untuk seluruh pengajuan.</p>
            <form method="POST" action="{{ route('internal.monev-reports.store', [$studyProgram, $obligation]) }}" enctype="multipart/form-data" data-pending-form>
                @csrf
                <input type="hidden" name="expected_attempt" value="{{ $current?->attempt_number ?? 0 }}">
                @if($obligation->type === \App\Enums\MonevObligationType::MINOR)
                    <div class="form-field">
                        <label for="outcome">Hasil Kegiatan Minor</label>
                        <select id="outcome" name="outcome" required>
                            <option value="">Pilih hasil kegiatan</option>
                            @foreach(\Illuminate\Support\Arr::only(\App\Models\MonevReportAttempt::OUTCOMES, ['no_changes', 'improvement']) as $value => $label)
                                <option value="{{ $value }}" @selected(old('outcome') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div class="form-field">
                    <label for="activity_on">Tanggal Pelaksanaan (WITA)</label>
                    <input type="date" id="activity_on" name="activity_on" required value="{{ is_string(old('activity_on')) ? old('activity_on') : '' }}"
                           min="{{ $cycle->anchor_on->toDateString() }}" max="{{ now(\App\Models\MonevObligation::TIMEZONE)->toDateString() }}">
                </div>
                <div class="form-field">
                    <label for="primary">Laporan Utama (PDF)</label>
                    <input type="file" id="primary" name="primary" accept="application/pdf,.pdf" required>
                </div>
                <div class="form-field">
                    <label for="attachments">Lampiran (Opsional)</label>
                    <input type="file" id="attachments" name="attachments[]" accept="application/pdf,.pdf" multiple>
                </div>
                <div class="form-field">
                    <label for="notes">Catatan Kegiatan (Opsional)</label>
                    <textarea id="notes" name="notes" rows="3" maxlength="10000">{{ is_string(old('notes')) ? old('notes') : '' }}</textarea>
                </div>
                <button type="submit" class="primary-button action-button" data-pending-label="Mengirim...">Kirim untuk Verifikasi</button>
            </form>
        </section>
    @endif

    <section class="portal-card dashboard-section">
        <h2>Riwayat Laporan</h2>
        @forelse($obligation->reportAttempts as $attempt)
            <article id="laporan-{{ $attempt->id }}" class="dashboard-section">
                <h3>Pengajuan {{ $attempt->attempt_number }}@if($current?->id === $attempt->id) &middot; Terbaru @endif</h3>
                <p>{{ \App\Models\MonevReportAttempt::STATES[$attempt->verificationState()] }} &middot; {{ $attempt->submitter->name }} &middot; {{ $formatTime($attempt->submitted_at) }}</p>
                <p>{{ \App\Models\MonevReportAttempt::OUTCOMES[$attempt->outcome] }} &middot; {{ $formatDate($attempt->activity_on) }}</p>
                @if($attempt->notes)<p class="monev-note">{{ $attempt->notes }}</p>@endif
                <ul>
                    @foreach($attempt->files as $file)
                        <li>{{ $file->position === 0 ? 'Laporan Utama' : 'Lampiran '.$file->position }}
                            &middot; <a href="{{ route('internal.monev-reports.download', [$studyProgram, $obligation, $attempt, $file]) }}">{{ $file->original_name }}</a>
                            ({{ number_format($file->size_bytes / 1024, 1, ',', '.') }} KiB)
                        </li>
                    @endforeach
                </ul>
                @if($attempt->verification)
                    <p>{{ \App\Models\MonevReportAttempt::STATES[$attempt->verification->decision] }} &middot; {{ $attempt->verification->verifier->name }} &middot; {{ $formatTime($attempt->verification->decided_at) }}</p>
                    @if($attempt->verification->note)<p class="monev-note">{{ $attempt->verification->note }}</p>@endif
                    @if($revocation = $attempt->verification->revocation)
                        <p>Verifikasi dibatalkan oleh {{ $revocation->actor->name }} &middot; {{ $formatTime($revocation->revoked_at) }}</p>
                        <p class="monev-note">{{ $revocation->reason }}</p>
                    @elseif($canRevoke && $current->id === $attempt->id)
                        <details>
                            <summary>Batalkan Verifikasi</summary>
                            <p>Verifikasi ini tidak lagi dapat digunakan untuk publikasi. Admin Prodi perlu mengunggah laporan baru. Laporan dan riwayat keputusan sebelumnya tetap tersedia.</p>
                            <form method="POST" action="{{ route('internal.monev-reports.revoke', [$studyProgram, $obligation, $attempt]) }}" data-pending-form>
                                @csrf
                                <div class="form-field">
                                    <label for="revocation-reason">Alasan Pembatalan (Wajib)</label>
                                    <textarea id="revocation-reason" name="reason" rows="3" required maxlength="10000">{{ is_string(old('reason')) ? old('reason') : '' }}</textarea>
                                </div>
                                <button type="submit" class="primary-button action-button secondary-button">Konfirmasi Pembatalan</button>
                            </form>
                        </details>
                    @endif
                @elseif($canVerify && $current?->id === $attempt->id && !$cycle->closed_at && !$obligation->completion)
                    <form method="POST" action="{{ route('internal.monev-reports.decide', [$studyProgram, $obligation, $attempt]) }}" data-pending-form>
                        @csrf
                        <div class="form-field">
                            <label for="note">Catatan Verifikasi (Wajib untuk Revisi)</label>
                            <textarea id="note" name="note" rows="3" maxlength="10000">{{ is_string(old('note')) ? old('note') : '' }}</textarea>
                        </div>
                        <div class="management-actions">
                            <button type="submit" class="primary-button action-button" name="decision" value="verified">Verifikasi Laporan</button>
                            <button type="submit" class="primary-button action-button secondary-button" name="decision" value="revision">Minta Revisi</button>
                        </div>
                    </form>
                @endif
            </article>
        @empty
            <p class="dashboard-empty">Belum ada pengajuan laporan untuk kewajiban ini.</p>
        @endforelse
    </section>
@endsection
