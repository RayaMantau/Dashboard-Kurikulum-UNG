@extends('layouts.application')

@section('title', 'Kurikulum')
@php
    $breadcrumbs = [['label' => 'Dashboard', 'url' => route('dashboard')], ['label' => 'Kurikulum']];
@endphp

@section('content')
    <header class="management-heading">
        <div>
            <h1>Kurikulum</h1>
            <p>Program Studi {{ $studyProgram->name }}</p>
        </div>
        @if($years->isEmpty())
            @can('create', \App\Models\Curriculum::class)
                <a class="primary-button action-button" href="{{ route('admin.curricula.create') }}">Buat Kurikulum Awal</a>
            @endcan
        @endif
        @if($active && !$unfinished && $conflicts === [])
            <a class="primary-button action-button" href="{{ route('admin.curricula.update-draft.confirm', $active) }}">Perbarui Kurikulum</a>
        @endif
    </header>
    @if($cycle || $unresolvedCycle)
        <section class="portal-card dashboard-section" aria-labelledby="workspace-monev">
            <h2 id="workspace-monev">Siklus Monev</h2>
            @if($cycle)
                @include('internal.monev-cycle-dates')
            @else
                <p>Perlu Resolusi LPMPP. {{ $unresolvedCycle }} Hubungi LPMPP untuk meninjau bukti historis.</p>
            @endif
            <a href="{{ route('internal.monev-cycles.show', $studyProgram) }}">Lihat siklus dan kewajiban Monev</a>
        </section>
    @endif
    @if($conflicts !== [])
        <section class="portal-card dashboard-section" aria-labelledby="legacy-curriculum">
            <h2 id="legacy-curriculum">Data Kurikulum Perlu Ditinjau</h2>
            <ul>
                @foreach($conflicts as $conflict)
                    <li>{{ $conflict }}</li>
                @endforeach
            </ul>
            <p>Hubungi Admin Universitas untuk meninjau data. Seluruh versi tetap tersedia pada riwayat di bawah ini.</p>
        </section>
    @elseif($archivedOnly)
        <section class="portal-card dashboard-section">
            <h2>Riwayat Arsip</h2>
            <p>Program Studi ini hanya memiliki versi arsip. Hubungi Admin Universitas untuk meninjau kelanjutan kurikulum.</p>
        </section>
    @endif
    @unless(filled($filters['search'] ?? null) || filled($filters['status'] ?? null) || filled($filters['year'] ?? null))
        @if($active)
            @include('admin.curricula.summary', ['curriculum' => $active, 'heading' => 'Kurikulum Aktif'])
        @endif
        @if($unfinished)
            @include('admin.curricula.summary', ['curriculum' => $unfinished, 'heading' => $active ? 'Kurikulum dalam Pembaruan' : 'Kurikulum dalam Pengerjaan'])
        @endif
    @endunless
    <section class="portal-card" aria-labelledby="curriculum-versions">
        <h2 id="curriculum-versions">Riwayat Kurikulum</h2>
        <form method="GET" action="{{ route('admin.curricula.index') }}" class="management-filters">
            <div class="form-field">
                <label for="search">Cari kurikulum</label>
                <input id="search" type="search" name="search" maxlength="255" value="{{ $filters['search'] ?? '' }}" placeholder="Nama atau tahun kurikulum">
            </div>
            <div class="form-field">
                <label for="status">Status</label>
                <select id="status" name="status">
                    <option value="">Semua Status</option>
                    @foreach($statuses as $status)
                        <option value="{{ $status->value }}" @selected(($filters['status'] ?? '') === $status->value)>{{ $status->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-field">
                <label for="year">Tahun</label>
                <select id="year" name="year">
                    <option value="">Semua Tahun</option>
                    @foreach($years as $year)
                        <option value="{{ $year }}" @selected((string) ($filters['year'] ?? '') === (string) $year)>{{ $year }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="primary-button action-button">Terapkan</button>
        </form>
        @if($curricula->isEmpty())
            <div class="dashboard-empty">
                <h2>{{ filled($filters['search'] ?? null) || filled($filters['status'] ?? null) || filled($filters['year'] ?? null) ? 'Tidak ada kurikulum yang sesuai dengan pencarian atau filter.' : 'Belum ada kurikulum pada Program Studi ini.' }}</h2>
            </div>
        @else
            <div class="dashboard-table-wrap" role="region" aria-label="Daftar versi kurikulum" tabindex="0">
                <table class="dashboard-table curriculum-table">
                    <caption class="sr-only">Versi kurikulum Program Studi {{ $studyProgram->name }}</caption>
                    <thead><tr><th scope="col">Tahun Perbaikan Kurikulum</th><th scope="col">Tahun Berlaku</th><th scope="col">Total SKS</th><th scope="col">Semester</th><th scope="col">Tanggal Pengesahan</th><th scope="col">Kewajiban Monev Terkait</th><th scope="col">Dokumen</th><th scope="col">Status</th><th scope="col">Terakhir Diperbarui</th><th scope="col">Aksi</th></tr></thead>
                    <tbody>
                        @foreach($curricula as $curriculum)
                            @php($status = \App\Enums\CurriculumStatus::tryFrom((string) $curriculum->getRawOriginal('status')))
                            <tr>
                                <th scope="row">{{ $curriculum->year }}<small class="table-support">{{ $curriculum->name }} &middot; Versi {{ $curriculum->version_number }}</small>
                                    @if($curriculum->update_type)
                                        <small class="table-support">{{ $curriculum->update_type->label() }} &middot; Sumber versi {{ $curriculum->sourceCurriculum?->version_number }}</small>
                                    @endif
                                </th>
                                <td>{{ $curriculum->hasValidEffectiveYear() ? $curriculum->effective_year : 'Belum ditetapkan' }}</td>
                                <td>{{ number_format((float) $curriculum->total_sks, 2, ',', '.') }}</td>
                                <td>
                                    <a class="primary-button action-button table-button secondary-button" href="{{ route('admin.curricula.semesters.index', $curriculum) }}">@can('update', $curriculum)Kelola Semester
                                    @else
                                        Lihat Semester
                                    @endcan</a>
                                    <small class="table-support">{{ $curriculum->total_semesters }} semester</small>
                                </td>
                                <td>{{ $curriculum->ratified_at?->locale('id')->translatedFormat('j F Y') ?? 'Belum ditetapkan' }}</td>
                                <td>
                                    @if(($obligation = $curriculum->monevObligation) && $obligation->cycle->study_program_id === $studyProgram->id)
                                        <a href="{{ route('internal.monev-reports.show', [$studyProgram, $obligation]) }}">{{ $obligation->type->label() }}</a>
                                    @else
                                        &ndash;
                                    @endif
                                </td>
                                <td>
                                    <a class="primary-button action-button table-button secondary-button" href="{{ route('admin.curricula.documents.index', $curriculum) }}">@can('update', $curriculum)Kelola Dokumen
                                    @else
                                        Lihat Dokumen
                                    @endcan</a>
                                    <small class="table-support">{{ $curriculum->documents_count ? $curriculum->documents_count.' dokumen' : 'Belum ada dokumen' }}</small>
                                </td>
                                <td>
                                    @if($status)
                                        <x-internal.status-badge :status="$status" />
                                        <x-internal.revision-note :curriculum="$curriculum" />
                                    @else
                                        <span class="dashboard-muted">Status perlu ditinjau</span>
                                    @endif
                                </td>
                                <td>
                                    {{ $curriculum->updated_at?->format('d/m/Y H:i') ?? '-' }}
                                    @if($curriculum->published_at)<small class="table-support">Publikasi {{ $curriculum->published_at->format('d/m/Y H:i') }}</small>@endif
                                </td>
                                <td><div class="table-actions">
                                    @can('update', $curriculum)<a class="primary-button action-button table-button secondary-button" href="{{ route('admin.curricula.edit', $curriculum) }}" aria-label="Edit {{ $curriculum->name }}">Edit</a>@else<span class="dashboard-muted">Terkunci</span>@endcan
                                    <a class="primary-button action-button table-button secondary-button" href="{{ route('admin.curricula.show', $curriculum) }}">Detail</a>
                                    <a class="primary-button action-button table-button secondary-button" href="{{ route('internal.curricula.history', $curriculum) }}">Riwayat</a>
                                    @can('submit', $curriculum)<a class="primary-button action-button table-button" href="{{ route('admin.curricula.submit.confirm', $curriculum) }}">Ajukan Review</a>@endcan
                                </div></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        <x-internal.pagination :paginator="$curricula" />
    </section>
@endsection
