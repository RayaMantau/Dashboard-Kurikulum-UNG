@extends('layouts.application')
@section('title', 'Detail Publikasi Kurikulum')
@php($breadcrumbs = [['label' => 'Dashboard', 'url' => route('dashboard')], ['label' => 'Publikasi Kurikulum', 'url' => route('university-admin.publications.index')], ['label' => $curriculum->name]])
@section('content')
<header class="dashboard-heading"><h1>{{ $curriculum->name }}</h1><p>Program Studi {{ $curriculum->studyProgram->name }}</p><x-internal.status-badge :status="$curriculum->status" /></header>
<x-internal.curriculum-detail :curriculum="$curriculum" download-route="university-admin.publications.documents.download" />
<section class="portal-card dashboard-section">
    <h2>Persetujuan dan Riwayat Review</h2>
    <p>Disetujui Kaprodi: {{ $curriculum->approved_at?->format('d/m/Y H:i') ?? 'Belum tercatat' }}</p>
    <ul class="dashboard-records">
    @forelse($curriculum->reviews as $review)
        <li><strong>{{ $review->reviewer?->name ?? 'Pengguna tidak tersedia' }}</strong> <x-internal.status-badge :status="$review->status" /><p>{{ $review->reviewed_at?->format('d/m/Y H:i') ?? '-' }}</p><p class="revision-note" role="region" aria-label="Catatan review" tabindex="0">{{ $review->notes }}</p></li>
    @empty<li class="dashboard-empty">Belum ada riwayat review.</li>@endforelse
    </ul>
    <a class="primary-button action-button secondary-button" href="{{ route('internal.curricula.history', $curriculum) }}">Riwayat Kurikulum</a>
</section>
@can('publish', $curriculum)
<section class="portal-card dashboard-section">
    <h2>Konfirmasi Publikasi</h2>
    @forelse($previousCurricula as $previous)<p>Kurikulum <strong>{{ $previous->name }}</strong> ({{ $previous->year }}) akan Diarsipkan.</p>@empty<p>Belum ada kurikulum aktif yang akan diarsipkan.</p>@endforelse
    <p>Publikasi menjadikan kurikulum ini aktif. Snapshot, dokumen privat, dan riwayat versi sebelumnya tetap disimpan.</p>
    @if(!$readiness['is_ready'])<div role="alert"><p>Kurikulum belum memenuhi prasyarat publikasi:</p><ul>@foreach($readiness['errors'] as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    @unless($curriculum->hasValidEffectiveYear())
        <p>Publikasi ditahan. Koordinasikan dengan pemilik proses untuk koreksi Tahun Berlaku dan pertahankan bukti persetujuan yang sudah tercatat.</p>
    @endunless
    @if($monevObligation)
        <p><a href="{{ route('internal.monev-reports.show', [$curriculum->studyProgram, $monevObligation]) }}">Lihat bukti laporan Monev</a> &middot; {{ \App\Models\MonevReportAttempt::STATES[$monevObligation->reportState()] }}</p>
    @endif
    @if($monevBlocker)
        <p role="status">{{ $monevBlocker }}</p>
    @endif
    <form method="POST" action="{{ route('university-admin.publications.store', $curriculum) }}" data-pending-form>
        @csrf
        <div class="form-field">
            <label class="checkbox-label"><input type="checkbox" name="confirm" value="1" required> Saya telah memeriksa dan mengonfirmasi publikasi kurikulum ini.</label>
        </div>
        <div class="form-actions">
            <button type="submit" class="primary-button action-button" data-pending-label="Mempublikasikan..." @disabled(!$readiness['is_ready'] || $monevBlocker)>Publikasikan Kurikulum</button>
        </div>
    </form>
</section>
@endcan
<p><a class="primary-button action-button secondary-button" href="{{ route('university-admin.publications.index') }}">Batal</a></p>
@endsection
