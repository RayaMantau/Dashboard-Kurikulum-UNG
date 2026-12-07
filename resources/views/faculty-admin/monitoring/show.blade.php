@extends('layouts.application')
@section('title', 'Detail Monitoring Kurikulum')
@php($breadcrumbs = [['label' => 'Dashboard', 'url' => route('dashboard')], ['label' => 'Monitoring Kurikulum', 'url' => route('faculty-admin.monitoring.index')], ['label' => $program->name]])
@section('content')
<header class="dashboard-heading"><h1>{{ $program->name }}</h1><p>{{ $faculty->name }} &middot; {{ $program->code }} &middot; {{ $program->degree }}</p><p>Detail kelengkapan kurikulum, hanya baca.</p></header>
<section class="portal-card dashboard-section"><h2>Progres Monev</h2>
    @include('internal.monev-progress', ['detailedMonev' => true])
</section>
<section class="portal-card dashboard-section"><h2>Kurikulum Aktif</h2>
    @if($current)<h3>{{ $current->name }} ({{ $current->year }})</h3><p>Tahun Berlaku {{ $current->effective_year ?? '-' }} &middot; Versi {{ $current->version_number }}</p>
        <p>Dipublikasikan: {{ $current->published_at?->format('d/m/Y H:i') ?? 'Belum tercatat' }}</p>
        <a class="primary-button action-button secondary-button" href="{{ route('study-programs.curricula.show', [$program->slug, $current->id]) }}">Lihat Kurikulum Publik</a>
    @else<p class="dashboard-empty">Belum ada kurikulum aktif yang dipublikasikan.</p>@endif
</section>
<h2 id="reminders">Versi Kurikulum dan Kelengkapan</h2>
<p class="dashboard-muted">Seluruh versi termasuk arsip, diurutkan berdasarkan tahun lalu ID terbaru. Persentase = kelompok persyaratan yang lulus / 4 &times; 100, dibulatkan ke bilangan bulat. Indikator ini bukan persetujuan akademik; kesiapan pengajuan memerlukan semua kelompok lulus. Keberadaan dokumen diperiksa dari record, bukan file fisik.</p>
@forelse($versions as $version)
    @php($assessment = $assessments[$version->id])
    <section class="portal-card dashboard-section" aria-labelledby="version-{{ $version->id }}">
        <h3 id="version-{{ $version->id }}">{{ $version->name }} ({{ $version->year }})</h3><x-internal.status-badge :status="$version->status" />
        <p><strong>{{ $assessment['percentage'] }}% &mdash; {{ $assessment['is_ready'] ? 'Lengkap' : 'Belum Lengkap' }}</strong></p>
        @if($assessment['is_ready'] && in_array($version->status, [\App\Enums\CurriculumStatus::DRAFT, \App\Enums\CurriculumStatus::REVISION], true))<p>{{ $version->status === \App\Enums\CurriculumStatus::REVISION ? 'Belum Mengajukan Ulang setelah revisi.' : 'Belum Mengajukan untuk review pertama.' }}</p>@endif
        <dl class="completeness-metadata">
            <dt>Tahun Berlaku</dt><dd>{{ $version->effective_year ?? '-' }}</dd>
            <dt>Total SKS / Semester</dt><dd>{{ $version->total_sks }} / {{ $version->total_semesters }}</dd>
            <dt>Tanggal Pengesahan</dt><dd>{{ $version->ratified_at?->format('d/m/Y') ?? 'Belum ditetapkan' }}</dd>
            <dt>Link File Kurikulum</dt><dd>@if($url = $version->safeExternalDocumentUrl())<a href="{{ $url }}" target="_blank" rel="noopener noreferrer">Buka File Kurikulum</a>@else Belum tersedia @endif</dd>
            <dt>Pengajuan Terakhir</dt><dd>{{ $version->submitted_at?->format('d/m/Y H:i') ?? 'Belum tercatat' }}</dd>
            <dt>Persetujuan Kaprodi</dt><dd>{{ $version->approved_at?->format('d/m/Y H:i') ?? 'Belum tercatat' }}</dd>
            <dt>Publikasi / Arsip</dt><dd>{{ $version->published_at?->format('d/m/Y H:i') ?? '-' }} / {{ $version->archived_at?->format('d/m/Y H:i') ?? '-' }}</dd>
        </dl>
        @if($version->description)<p>{{ $version->description }}</p>@endif
        @include('faculty-admin.monitoring.reminder-action', ['reminderType' => \App\Services\Curriculum\FacultyReminderService::reason($version, $assessment), 'target' => $version])
        <x-internal.revision-note :curriculum="$version" />
        <h4>Checklist Persyaratan</h4>
        <ul class="dashboard-records">
            @foreach($assessment['checks'] as $check)<li><strong><span aria-hidden="true">@if($check['passed'])&#10003;@else ! @endif</span> {{ $check['label'] }} &mdash; {{ $check['passed'] ? 'Terpenuhi' : 'Belum terpenuhi' }}</strong>
                @if($check['passed'])<p>{{ $check['message'] }}</p>@else @foreach($check['errors'] as $error)<p>{{ $error }}</p>@endforeach @endif
            </li>@endforeach
        </ul>
        <p class="dashboard-muted">SK tetap privat. Pemeriksaan keberadaan dokumen tidak memberikan akses unduh dokumen internal.</p>
        <a class="primary-button action-button secondary-button" href="{{ route('internal.curricula.history', $version) }}">Riwayat Kurikulum</a>
    </section>
@empty
    <section class="portal-card"><p class="dashboard-empty">Belum Ada Kurikulum.</p><p>Kelengkapan: 0%. Program Studi belum membuat versi kurikulum.</p></section>
@endforelse
@if($versions->total() === 0)
    @include('faculty-admin.monitoring.reminder-action', ['reminderType' => 'curriculum_missing', 'target' => null])
@endif
<x-internal.pagination :paginator="$versions" />
<section class="portal-card dashboard-section" aria-labelledby="reminder-history">
    <h2 id="reminder-history">Riwayat Pengingat Fakultas</h2>
    <p>Setiap catatan mewakili satu pengiriman, bukan jumlah notifikasi atau bukti sudah dibaca.</p>
    @forelse($reminderHistory as $dispatch)
        @php($snapshot = $dispatch->new_values)
        <article class="dashboard-section">
            <h3>{{ $snapshot['title'] }}</h3>
            <p>{{ $dispatch->created_at->format('d/m/Y H:i') }} WITA &middot; {{ $snapshot['sender_name'] }} ({{ $snapshot['sender_unit'] }})</p>
            <p>{{ $snapshot['study_program_name'] }} &middot; {{ $snapshot['curriculum_label'] }}</p>
            <p>{{ \App\Services\Curriculum\FacultyReminderService::TYPES[$snapshot['reminder_type']] ?? 'Pengingat' }} &middot; {{ $snapshot['recipient_count'] }} penerima</p>
            <p class="notification-message">{{ $snapshot['message'] }}</p>
        </article>
    @empty<p class="dashboard-empty">Belum ada pengiriman pengingat.</p>@endforelse
    <x-internal.pagination :paginator="$reminderHistory" />
</section>
<p><a class="primary-button action-button secondary-button" href="{{ route('faculty-admin.monitoring.index') }}">Kembali ke Monitoring Kurikulum</a></p>
@endsection

