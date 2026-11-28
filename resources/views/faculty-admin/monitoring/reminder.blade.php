@extends('layouts.application')
@section('title', 'Kirim Notifikasi')
@php($breadcrumbs = [['label' => 'Dashboard', 'url' => route('dashboard')], ['label' => 'Monitoring Kurikulum', 'url' => route('faculty-admin.monitoring.index')], ['label' => $program->name, 'url' => route('faculty-admin.monitoring.show', $program)], ['label' => 'Kirim Notifikasi']])
@section('content')
<header class="dashboard-heading"><h1>Kirim Notifikasi</h1><p>{{ $faculty->name }} &middot; {{ $program->name }}</p></header>
<section class="portal-card management-form">
    <p>Kurikulum: <strong>{{ $curriculum ? $curriculum->name.' ('.$curriculum->year.')' : 'Belum ada kurikulum' }}</strong></p>
    <p>Jenis Pengingat: {{ \App\Services\Curriculum\FacultyReminderService::TYPES[$type] }}</p>
    <p>Penerima: {{ $recipients->count() }} Admin Prodi aktif.</p>
    @foreach($recipients as $recipient)<p>{{ $recipient->name }}</p>@endforeach
    @if($last)<p>Terakhir dikirim: {{ $last->created_at->format('d/m/Y H:i') }} WITA. Dapat dikirim kembali: {{ $next->format('d/m/Y H:i') }} WITA.</p>@endif
    @if($recipients->isEmpty())<p role="status">Tidak ada Admin Prodi aktif dengan penugasan yang sesuai.</p>@endif
    @if($next?->isFuture())<p role="status">Pengiriman dalam jeda 24 jam.</p>@endif
    <form method="POST" action="{{ route('faculty-admin.monitoring.reminders.store', $program) }}" data-pending-form>
        @csrf
        @if($curriculum)<input type="hidden" name="curriculum_id" value="{{ $curriculum->id }}">@endif
        <input type="hidden" name="reminder_type" value="{{ $type }}">
        <div class="form-field"><label for="title">Judul Notifikasi</label><input id="title" name="title" aria-invalid="{{ $errors->has('title') ? 'true' : 'false' }}" value="{{ old('title', $title) }}" maxlength="150" required></div>
        <div class="form-field"><label for="message">Pesan Notifikasi</label><textarea id="message" name="message" aria-invalid="{{ $errors->has('message') ? 'true' : 'false' }}" rows="6" maxlength="1000" required>{{ old('message', $message) }}</textarea></div>
        <p><label><input type="checkbox" name="confirmation" value="1" required> Saya mengonfirmasi pengiriman kepada Admin Prodi di atas.</label></p>
        <div class="form-actions"><button class="primary-button action-button" type="submit" data-pending-label="Mengirim..." @disabled($recipients->isEmpty() || $next?->isFuture())>Kirim Notifikasi</button>
            <a class="primary-button action-button secondary-button" href="{{ route('faculty-admin.monitoring.show', $program) }}">Batal</a></div>
    </form>
</section>
@endsection
