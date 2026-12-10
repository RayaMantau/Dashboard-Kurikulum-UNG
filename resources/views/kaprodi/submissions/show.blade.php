@extends('layouts.application')
@section('title', 'Review Pengajuan Kurikulum')
@php
    $breadcrumbs = [['label' => 'Dashboard', 'url' => route('dashboard')], ['label' => 'Pengajuan Kurikulum', 'url' => route('kaprodi.submissions.index')], ['label' => $curriculum->name]];
@endphp
@section('content')
    <header class="dashboard-heading">
        <h1>Review Pengajuan Kurikulum</h1>
        <p>Program Studi {{ $curriculum->studyProgram->name }}</p>
        <h2>{{ $curriculum->name }}</h2>
        <p><a class="primary-button action-button secondary-button" href="{{ route('internal.curricula.history', $curriculum) }}">Riwayat Kurikulum</a></p>
        <p><a href="{{ route('internal.monev-cycles.show', $curriculum->studyProgram) }}">Lihat Siklus dan Laporan Monev</a></p>
        <x-internal.status-badge :status="$curriculum->status" />
    </header>
    @if($curriculum->requiresMonevVerification())
        <section class="portal-card dashboard-section">
            <h2>Bukti Monev untuk Pembaruan Ini</h2>
            <p>@include('internal.monev-academic-progress')</p>
        </section>
    @endif
    <x-internal.curriculum-detail :curriculum="$curriculum" download-route="kaprodi.submissions.documents.download" />
    @can('review', $curriculum)
        <section class="portal-card dashboard-section">
            <h2>Keputusan Review</h2>
            @php($validEffectiveYear = $curriculum->hasValidEffectiveYear())
            @unless($validEffectiveYear)
                <p role="alert">Tahun Berlaku belum valid. Minta revisi agar Admin Prodi dapat melengkapi tahun berdasarkan bukti akademik.</p>
            @endunless
            <h3>Konfirmasi Persetujuan</h3>
            <form id="approve-curriculum" method="POST" action="{{ route('kaprodi.submissions.approve', $curriculum) }}" data-pending-form>
                @csrf
                <p>Kurikulum yang disetujui akan menunggu publikasi Admin Universitas.</p>
                <label class="checkbox-label"><input type="checkbox" required> Saya telah meninjau dan menyetujui kurikulum ini.</label>
            </form>
            <h3>Minta Revisi</h3>
            <form id="revise-curriculum" method="POST" action="{{ route('kaprodi.submissions.revision', $curriculum) }}" data-pending-form>
                @csrf
                <div class="form-field">
                    <label for="notes">Catatan Revisi <span>(wajib)</span></label>
                    <textarea id="notes" name="notes" rows="5" required maxlength="10000" aria-invalid="{{ $errors->has('notes') ? 'true' : 'false' }}" @error('notes') aria-describedby="notes-error" @enderror>{{ is_string(old('notes')) ? old('notes') : '' }}</textarea>
                    @error('notes')<p id="notes-error" class="field-error" role="alert">{{ $message }}</p>@enderror
                </div>
            </form>
        </section>
    @endcan
    <div class="review-actions" role="group" aria-label="Tindakan review kurikulum">
        @can('review', $curriculum)
            <button type="submit" form="approve-curriculum" @disabled(!$validEffectiveYear) class="primary-button action-button success-button" data-pending-label="Menyetujui...">Setujui dan Ajukan Publikasi</button>
            <button type="submit" form="revise-curriculum" class="primary-button action-button warning-button" data-pending-label="Mengirim...">Minta Revisi</button>
        @endcan
        <a class="primary-button action-button secondary-button" href="{{ route('kaprodi.submissions.index') }}">Batal</a>
    </div>
@endsection
