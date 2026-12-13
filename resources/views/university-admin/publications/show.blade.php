@extends('layouts.application')
@section('title', 'Detail Publikasi Kurikulum')
@php($breadcrumbs = [['label' => 'Dashboard', 'url' => route('dashboard')], ['label' => 'Publikasi Kurikulum', 'url' => route('university-admin.publications.index')], ['label' => $curriculum->name]])
@section('content')
<header class="dashboard-heading"><h1>{{ $curriculum->name }}</h1><p>Program Studi {{ $curriculum->studyProgram->name }}</p><x-internal.status-badge :status="$curriculum->status" /></header>
<x-internal.curriculum-detail :curriculum="$curriculum" download-route="university-admin.publications.documents.download" />
@if($publicDocuments->isNotEmpty() || $legacyDocuments->isNotEmpty() || $publicRps->isNotEmpty())
    <section class="portal-card dashboard-section" id="akses-dokumen">
        <h2>Akses Publik Dokumen</h2>
        @foreach($publicDocuments as $document)
            <details>
                <summary>Tarik akses PDF: {{ $document->title }}</summary>
                <x-internal.confirm-historical-action :id="'withdraw-document-'.$document->id" :action="route('university-admin.historical-documents.withdraw', [$curriculum, $document])"
                    button="Tarik Akses Publik" confirmation="Saya mengonfirmasi penarikan permanen akses publik PDF ini." :danger="true" />
            </details>
        @endforeach
        @foreach($publicRps as $rps)
            <details>
                <summary>Tarik akses RPS: {{ $rps->assignment->course_code }} {{ $rps->assignment->course_name }}</summary>
                <x-internal.confirm-historical-action :id="'withdraw-rps-'.$rps->id" :action="route('university-admin.historical-rps.withdraw', [$curriculum, $rps->assignment, $rps])"
                    button="Tarik Akses Publik" confirmation="Saya mengonfirmasi penarikan permanen akses publik RPS ini." :danger="true" />
            </details>
        @endforeach
        @foreach($legacyDocuments as $document)
            <details>
                <summary>Periksa klasifikasi: {{ $document->title }}</summary>
                <x-internal.confirm-historical-action :id="'classify-document-'.$document->id" :action="route('university-admin.historical-documents.classify', [$curriculum, $document])"
                    button="Simpan Klasifikasi" confirmation="Saya telah memeriksa dokumen dan mengonfirmasi klasifikasi ini.">
                    <div class="form-field">
                        <label for="classification-{{ $document->id }}">Klasifikasi</label>
                        <select name="visibility" id="classification-{{ $document->id }}" required>
                            <option value="">Pilih klasifikasi</option>
                            <option value="internal">Internal</option>
                            <option value="public">Publik</option>
                        </select>
                    </div>
                </x-internal.confirm-historical-action>
            </details>
        @endforeach
    </section>
@endif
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
        <p>Publikasi ditahan sampai Tahun Berlaku dilengkapi oleh Admin Prodi dan dinilai kembali oleh Kaprodi.</p>
        <x-internal.confirm-historical-action id="correct-effective-year" :action="route('university-admin.publications.correct-year', $curriculum)"
            button="Kembalikan ke Revisi" confirmation="Saya mengonfirmasi pengembalian versi ini untuk koreksi Tahun Berlaku." />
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
