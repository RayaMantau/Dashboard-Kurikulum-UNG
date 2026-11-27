@extends('layouts.application')
@section('title', 'Publikasi Kurikulum')
@php($breadcrumbs = [['label' => 'Dashboard', 'url' => route('dashboard')], ['label' => 'Publikasi Kurikulum']])
@section('content')
<header class="dashboard-heading"><h1>Publikasi Kurikulum</h1><p>Kurikulum yang telah disetujui Kaprodi dan menunggu publikasi Admin Universitas.</p></header>
<section class="portal-card">
    <form method="GET" class="management-filters" action="{{ route('university-admin.publications.index') }}">
        <div class="form-field"><label for="search">Program Studi</label><input id="search" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="255"></div>
        <div class="form-field"><label for="faculty_id">Fakultas</label><select id="faculty_id" name="faculty_id"><option value="">Semua Fakultas</option>@foreach($faculties as $faculty)<option value="{{ $faculty->id }}" @selected(($filters['faculty_id'] ?? '') == $faculty->id)>{{ $faculty->name }}</option>@endforeach</select></div>
        <button class="primary-button action-button" type="submit">Terapkan</button>
    </form>
    @if($curricula->isEmpty())<p class="dashboard-empty">Tidak ada kurikulum yang menunggu publikasi.</p>
    @else
    <div class="dashboard-table-wrap" role="region" aria-label="Antrean publikasi kurikulum" tabindex="0">
        <table class="dashboard-table publication-table"><thead><tr><th>Fakultas</th><th>Program Studi</th><th>Kurikulum</th><th>Tahun</th><th>Diajukan</th><th>Disetujui Kaprodi</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
        @foreach($curricula as $curriculum)
            <tr><td>{{ $curriculum->studyProgram->faculty->name }}</td><td>{{ $curriculum->studyProgram->name }}</td><th scope="row">{{ $curriculum->name }}</th><td>{{ $curriculum->year }}</td><td>{{ $curriculum->submitted_at?->format('d/m/Y H:i') ?? '-' }}</td><td>{{ $curriculum->approved_at?->format('d/m/Y H:i') ?? '-' }}</td><td><x-internal.status-badge :status="$curriculum->status" /></td><td><a class="primary-button action-button secondary-button" href="{{ route('university-admin.publications.show', $curriculum) }}">Lihat Detail</a></td></tr>
        @endforeach
        </tbody></table>
    </div>
    @endif
    <x-internal.pagination :paginator="$curricula" />
</section>
@endsection
