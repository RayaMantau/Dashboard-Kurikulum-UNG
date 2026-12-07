@extends('layouts.application')

@section('title', $curriculum->name)
@php
    $breadcrumbs = [['label' => 'Dashboard', 'url' => route('dashboard')], ['label' => 'Kurikulum', 'url' => route('admin.curricula.index')], ['label' => $curriculum->name]];
    $status = \App\Enums\CurriculumStatus::tryFrom((string) $curriculum->getRawOriginal('status'));
@endphp

@section('content')
    <header class="dashboard-heading">
        <h1>{{ $curriculum->name }}</h1>
        <p>Program Studi {{ $curriculum->studyProgram->name }} &middot; Versi {{ $curriculum->version_number }}</p>
        <x-internal.status-badge :status="$status" />
        @if($curriculum->published_at)
            <p>Dipublikasikan {{ $curriculum->published_at->format('d/m/Y H:i') }}</p>
        @endif
        <p><a href="{{ route('internal.curricula.history', $curriculum) }}">Riwayat Pengajuan dan Review</a></p>
    </header>
    <x-internal.curriculum-detail :curriculum="$curriculum" download-route="admin.curricula.documents.download" />
@endsection
