@extends('layouts.application')
@section('title', 'Struktur Semester')
@php
    $breadcrumbs = [['label' => 'Dashboard', 'url' => route('dashboard')], ['label' => 'Kurikulum', 'url' => route('admin.curricula.index')], ['label' => 'Semester', 'url' => route('admin.semesters.workspace')], ['label' => $curriculum->name]];
@endphp
@section('content')
    <header class="management-heading">
        <div><p class="eyebrow">STRUKTUR KURIKULUM</p><h1>Struktur Semester</h1><p>{{ $curriculum->name }} ({{ $curriculum->year }}) &middot; Versi {{ $curriculum->version_number }}</p><p>Rencana {{ $curriculum->total_semesters }} semester</p><x-internal.status-badge :status="$curriculum->status" /></div>
        @can('update', $curriculum)<a class="primary-button action-button" href="{{ route('admin.curricula.semesters.create', $curriculum) }}">Tambah Semester</a>@endcan
    </header>
    <section class="portal-card">
        @switch($curriculum->status)
            @case(\App\Enums\CurriculumStatus::SUBMITTED)
                <p>Kurikulum sedang ditinjau Kaprodi. Struktur semester hanya dapat dilihat.</p>
                @break
            @case(\App\Enums\CurriculumStatus::APPROVED)
                <p>Kurikulum menunggu publikasi oleh LPMPP. Struktur semester hanya dapat dilihat.</p>
                @break
            @case(\App\Enums\CurriculumStatus::PUBLISHED)
                <p>Struktur semester versi terbit hanya dapat dilihat. Untuk perubahan akademik, buka <a href="{{ route('admin.curricula.index') }}">ruang kerja Kurikulum</a> dan pilih Perbarui Kurikulum jika tersedia.</p>
                @break
            @case(\App\Enums\CurriculumStatus::ARCHIVED)
                <p>Struktur semester versi arsip hanya dapat dilihat.</p>
                @break
        @endswitch
        @if($semesters->isEmpty())
            <div class="dashboard-empty"><h2>Belum ada semester pada kurikulum ini.</h2></div>
        @else
            <div class="dashboard-table-wrap" role="region" aria-label="Daftar semester" tabindex="0">
                <table class="dashboard-table">
                    <thead><tr><th scope="col">Semester</th><th scope="col">Nama</th><th scope="col">Total SKS</th><th scope="col">Aksi</th></tr></thead>
                    <tbody>
                    @foreach($semesters as $semester)
                        <tr>
                            <td>{{ $semester->semester_number }}</td><th scope="row">{{ $semester->name }}</th><td>{{ number_format((float) $semester->total_sks, 2, ',', '.') }}</td>
                            <td><div class="table-actions">
                                @can('update', $curriculum)
                                    <a class="primary-button action-button table-button secondary-button" href="{{ route('admin.curricula.semesters.edit', [$curriculum, $semester]) }}">Edit Semester</a>
                                    <a class="primary-button action-button table-button" href="{{ route('admin.curricula.courses.index', [$curriculum, 'semester' => $semester->id]) }}">Kelola Mata Kuliah</a>
                                @else
                                    <a class="primary-button action-button table-button secondary-button" href="{{ route('admin.curricula.courses.index', [$curriculum, 'semester' => $semester->id]) }}">Lihat Mata Kuliah</a>
                                @endcan
                            </div><small class="table-support">{{ $semester->curriculum_courses_count }} mata kuliah</small></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endsection
