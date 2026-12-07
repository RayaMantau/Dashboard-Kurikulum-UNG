@extends('layouts.application')
@section('title', 'Riwayat Kurikulum')
@php
    $breadcrumbs = [['label' => 'Dashboard', 'url' => route('dashboard')], ['label' => 'Riwayat Kurikulum']];
@endphp
@section('content')
    <header class="dashboard-heading">
        <h1>Riwayat Kurikulum</h1>
        <h2>{{ $curriculum->name }}</h2>
        <p>Program Studi {{ $curriculum->studyProgram->name }} &middot; Versi {{ $curriculum->version_number }}</p>
        <p>Tahun Perbaikan Kurikulum {{ $curriculum->year }} &middot; Tahun Berlaku {{ $curriculum->effective_year ?? 'Belum ditetapkan' }}</p>
        <x-internal.status-badge :status="\App\Enums\CurriculumStatus::tryFrom((string) $curriculum->getRawOriginal('status'))" />
        <p>Dibuat: {{ $curriculum->created_at?->copy()->timezone(config('app.timezone'))->format('d/m/Y H:i') ?? 'Waktu belum tercatat' }}</p>
        <p>Riwayat versi ini bersifat hanya baca. Informasi status di atas tidak menambahkan peristiwa ke riwayat.</p>
        @can('viewForProgram', [\App\Models\MonevCycle::class, $curriculum->studyProgram])
            @if($obligation = $curriculum->monevObligation)
                <p>Kewajiban terkait {{ $obligation->type->label() }} &middot; {{ $obligation->due_on->locale('id')->translatedFormat('j F Y') }}</p>
            @elseif($curriculum->requiresMonevVerification())
                <p>Versi ini belum memiliki kewajiban Monev yang terhubung. Hubungi LPMPP untuk meninjau keterkaitan.</p>
            @endif
            <a href="{{ route('internal.monev-cycles.show', $curriculum->studyProgram) }}">Lihat siklus dan kewajiban Monev</a>
        @endcan
    </header>
    <section class="portal-card dashboard-section">
        <h2>Riwayat Workflow</h2>
        <p>Peristiwa yang tercatat, dari yang paling lama. Nama dan peran pelaku mengikuti data pengguna saat ini.</p>
        <ol class="dashboard-records">
            @forelse($events as $event)
                <li>
                    <h3>{{ $event['title'] }}</h3>
                    <p>{{ $event['occurred_at'] ?? 'Waktu belum tercatat' }}</p>
                    <p>{{ $event['actor_name'] }}@if($event['actor_role']) &middot; {{ $event['actor_role'] }}@endif</p>
                </li>
            @empty
                <li class="dashboard-empty">Belum ada riwayat aktivitas untuk kurikulum ini.</li>
            @endforelse
        </ol>
    </section>
    <section class="portal-card dashboard-section">
        <h2>Riwayat Review</h2>
        <p>Catatan review ditampilkan terpisah; setiap catatan merupakan rekaman review tersendiri.</p>
        <ol class="dashboard-records">
            @forelse($reviews as $review)
                <li>
                    <h3>{{ $review['title'] }}</h3>
                    <p>{{ $review['occurred_at'] ?? 'Waktu review belum tercatat' }}</p>
                    <p>{{ $review['actor_name'] }}@if($review['actor_role']) &middot; {{ $review['actor_role'] }}@endif</p>
                    @if(filled($review['notes']))<p>Catatan: {{ $review['notes'] }}</p>@endif
                </li>
            @empty
                <li class="dashboard-empty">Belum ada riwayat review untuk kurikulum ini.</li>
            @endforelse
        </ol>
    </section>
    <p><a href="{{ route('dashboard') }}">Kembali ke dashboard</a></p>
@endsection
