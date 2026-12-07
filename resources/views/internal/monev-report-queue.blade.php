@extends('layouts.application')
@section('title', 'Verifikasi Monev')
@php($breadcrumbs = [['label' => 'Dashboard', 'url' => route('dashboard')], ['label' => 'Verifikasi Monev']])

@section('content')
    <header class="dashboard-heading"><h1>Verifikasi Monev</h1></header>
    <section class="portal-card">
        <form method="GET" class="management-filters" action="{{ route('university-admin.monev-reports.index') }}">
            <div class="form-field">
                <label for="search">Cari Nama atau Kode Prodi</label>
                <input id="search" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="255">
            </div>
            <div class="form-field">
                <label for="faculty_id">Fakultas</label>
                <select id="faculty_id" name="faculty_id"><option value="">Semua Fakultas</option>
                    @foreach($faculties as $faculty)<option value="{{ $faculty->id }}" @selected(($filters['faculty_id'] ?? '') == $faculty->id)>{{ $faculty->name }}</option>@endforeach
                </select>
            </div>
            <div class="form-field">
                <label for="study_program_id">Program Studi</label>
                <select id="study_program_id" name="study_program_id"><option value="">Semua Prodi</option>
                    @foreach($studyPrograms as $program)<option value="{{ $program->id }}" @selected(($filters['study_program_id'] ?? '') == $program->id)>{{ $program->name }}</option>@endforeach
                </select>
            </div>
            <div class="form-field">
                <label for="type">Kewajiban</label>
                <select id="type" name="type"><option value="">Semua Jenis</option>
                    @foreach(\App\Enums\MonevObligationType::cases() as $type)<option value="{{ $type->value }}" @selected(($filters['type'] ?? '') === $type->value)>{{ $type->label() }}</option>@endforeach
                </select>
            </div>
            <div class="form-field">
                <label for="state">Status Laporan</label>
                <select id="state" name="state"><option value="">Semua Laporan Masuk</option>
                    @foreach(\App\Models\MonevReportAttempt::STATES as $value => $label)<option value="{{ $value }}" @selected(($filters['state'] ?? '') === $value)>{{ $label }}</option>@endforeach
                </select>
            </div>
            <button class="primary-button action-button" type="submit">Terapkan</button>
        </form>

        @if($obligations->isEmpty())
            <p class="dashboard-empty">Tidak ada kewajiban yang cocok dengan filter.</p>
        @else
            <div class="dashboard-table-wrap" role="region" aria-label="Antrean verifikasi Monev" tabindex="0">
                <table class="dashboard-table">
                    <thead><tr><th>Program Studi</th><th>Kewajiban</th><th>Siklus</th><th>Status Laporan</th><th>Pengajuan Terbaru (WITA)</th><th>Aksi</th></tr></thead>
                    <tbody>
                        @foreach($obligations as $obligation)
                            @php($program = $obligation->cycle->studyProgram)
                            <tr>
                                <th scope="row">{{ $program->name }}<br>{{ $program->faculty->name }}</th>
                                <td>{{ $obligation->type->label() }}</td>
                                <td>#{{ $obligation->cycle->id }} &middot; {{ $obligation->cycle->anchor_on->format('d/m/Y') }}</td>
                                <td>{{ \App\Models\MonevReportAttempt::STATES[$obligation->reportState()] }}</td>
                                <td>{{ $obligation->currentReport?->submitted_at->timezone(\App\Models\MonevObligation::TIMEZONE)->format('d/m/Y H:i') ?? '—' }}</td>
                                <td><a class="primary-button action-button secondary-button" href="{{ route('internal.monev-reports.show', [$program, $obligation]) }}">Lihat Detail</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        <x-internal.pagination :paginator="$obligations" />
    </section>
@endsection
