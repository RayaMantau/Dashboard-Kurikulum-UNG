@extends('layouts.application')
@section('title', 'Semester')
@php
    $breadcrumbs = [['label' => 'Dashboard', 'url' => route('dashboard')], ['label' => 'Semester']];
@endphp

@section('content')
    <header class="management-heading"><h1>Semester</h1></header>
    <section class="portal-card">
        @if($conflicts !== [])
            <h2>Data Kurikulum Perlu Ditinjau</h2>
            <ul>
                @foreach($conflicts as $conflict)
                    <li>{{ $conflict }}</li>
                @endforeach
            </ul>
            <p>Hubungi LPMPP untuk meninjau data. Versi tetap dapat dibuka melalui <a href="{{ route('admin.curricula.index') }}">riwayat Kurikulum</a>.</p>
        @elseif($archives)
            <h2>Riwayat Arsip</h2>
            <p>Program Studi ini hanya memiliki versi arsip. Hubungi LPMPP untuk meninjau kelanjutan kurikulum.</p>
            <ul>
                @foreach($archives as $archive)
                    <li><a href="{{ route('admin.curricula.semesters.index', $archive) }}">{{ $archive->name }} &middot; Versi {{ $archive->version_number }}</a></li>
                @endforeach
            </ul>
            {{ $archives->links() }}
        @else
            <h2>Belum ada kurikulum pada Program Studi ini.</h2>
            <p>Buat kurikulum awal untuk mulai menyusun semester.</p>
            @can('create', \App\Models\Curriculum::class)
                <a class="primary-button action-button" href="{{ route('admin.curricula.create') }}">Buat Kurikulum Awal</a>
            @endcan
        @endif
    </section>
@endsection
