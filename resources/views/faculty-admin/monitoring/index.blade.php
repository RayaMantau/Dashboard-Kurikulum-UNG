@extends('layouts.application')

@section('title', 'Monitoring Kurikulum')

@php

    $breadcrumbs = [['label' => 'Dashboard', 'url' => route('dashboard')], ['label' => 'Monitoring Kurikulum']];

    $labels = ['total' => 'Total Program Studi', 'none' => 'Belum Ada Kurikulum', 'incomplete' => 'Belum Lengkap', 'unsubmitted' => 'Belum Mengajukan', 'submitted' => 'Menunggu Review Kaprodi', 'revision' => 'Perlu Revisi', 'approved' => 'Menunggu Publikasi', 'published' => 'Memiliki Kurikulum Aktif'];

@endphp

@section('content')

<header class="dashboard-heading"><h1>Monitoring Kurikulum</h1><p>{{ $faculty->name }} &middot; Pemantauan kelengkapan Program Studi aktif, hanya baca.</p></header>

<section class="dashboard-stats" aria-label="Ringkasan Program Studi">

    @foreach($labels as $key => $label)<x-internal.stat-card :label="$label" :value="$summary[$key]" />@endforeach

</section>

<p class="dashboard-muted">Ringkasan menghitung Program Studi, bukan jumlah versi. Kategori dapat tumpang tindih dan tidak dipengaruhi filter atau halaman tabel.</p>

<section class="portal-card">

    <form method="GET" class="management-filters" action="{{ route('faculty-admin.monitoring.index') }}">

        <div class="form-field"><label for="search">Cari Program Studi</label><input id="search" name="search" type="search" maxlength="255" value="{{ $filters['search'] ?? '' }}" placeholder="Nama atau kode"></div>

        <div class="form-field"><label for="status">Status Pengajuan</label><select id="status" name="status"><option value="">Semua Status</option>

            <option value="none" @selected(($filters['status'] ?? '') === 'none')>Belum Ada Kurikulum</option>

            <option value="unsubmitted" @selected(($filters['status'] ?? '') === 'unsubmitted')>Belum Mengajukan</option>

            @foreach(\App\Enums\CurriculumStatus::cases() as $status)<option value="{{ $status->value }}" @selected(($filters['status'] ?? '') === $status->value)>{{ $status->label() }}</option>@endforeach

        </select></div>

        <div class="form-field"><label for="completeness">Kelengkapan</label><select id="completeness" name="completeness"><option value="">Semua Kelengkapan</option>

            @foreach(['none' => 'Belum Ada Kurikulum', 'incomplete' => 'Belum Lengkap', 'complete' => 'Lengkap'] as $value => $label)<option value="{{ $value }}" @selected(($filters['completeness'] ?? '') === $value)>{{ $label }}</option>@endforeach

        </select></div>

        @include('internal.monev-filter')
        <button class="primary-button action-button" type="submit">Terapkan</button>

    </form>

    <p class="dashboard-muted">Filter menilai seluruh versi pengembangan dan kurikulum aktif. Versi pengembangan utama: tahun terbaru, lalu ID terbaru. Buka detail untuk semua versi, termasuk arsip.</p>

    @if($programs->isEmpty())<p class="dashboard-empty">Tidak ada Program Studi yang sesuai dengan pencarian atau filter.</p>

    @else

    <div class="dashboard-table-wrap" tabindex="0" role="region" aria-label="Kelengkapan kurikulum fakultas">

        <table class="dashboard-table completeness-table"><thead><tr><th scope="col">No.</th><th scope="col">Program Studi</th><th scope="col">Kurikulum Aktif</th><th scope="col">Progres Monev</th><th scope="col">Kurikulum Pengembangan</th><th scope="col">Kelengkapan Versi Utama</th><th scope="col">Status Pengajuan</th><th scope="col">Aksi</th></tr></thead><tbody>

        @foreach($programs as $program)

            @php($row = $rows[$program->id])

            <tr>

                <td>{{ $programs->firstItem() + $loop->index }}</td><th scope="row">{{ $program->name }}<p>{{ $program->code }}</p></th>

                <td>@if($current = $row['current'])<strong>{{ $current->year }}</strong><p>{{ $current->name }}</p><p>{{ $current->ratified_at?->locale('id')->translatedFormat('j F Y') ?? 'Belum ditetapkan' }}</p><p>Tahun Berlaku {{ $current->effective_year ?? '-' }} &middot; Versi {{ $current->version_number }}</p>

                    <p><a class="primary-button action-button secondary-button" href="{{ route('study-programs.curricula.show', [$program->slug, $current->id]) }}#documents-title">Lihat Dokumen</a></p>

                    @if($url = $current->safeExternalDocumentUrl())<a class="primary-button action-button secondary-button" href="{{ $url }}" target="_blank" rel="noopener noreferrer">Buka File Kurikulum</a>@endif

                @else Belum ada kurikulum yang dipublikasikan. @endif</td>

                <td>@include('internal.monev-progress', ['monevProgram' => $program])</td>
                <td>@if($row['pending_count'])<strong>{{ $row['representative']->year }}</strong><p>{{ $row['representative']->name }}</p><p>{{ $row['pending_count'] }} versi pengembangan</p><p>{{ $row['pending_incomplete'] }} belum lengkap &middot; {{ $row['unsubmitted_count'] }} belum mengajukan</p>

                    @else Tidak ada kurikulum pengembangan. @endif</td>

                <td><strong>{{ $row['assessment']['percentage'] }}%</strong><p>{{ $row['representative'] ? ($row['assessment']['is_ready'] ? 'Lengkap' : 'Belum Lengkap') : 'Belum Ada Kurikulum' }}</p>

                    @foreach(array_slice($row['assessment']['errors'], 0, 2) as $error)<p>{{ $error }}</p>@endforeach

                    @if($row['pending_incomplete'])<p>Ada versi pengembangan belum lengkap. Periksa semua versi pada detail.</p>@endif

                </td>

                <td>@if($version = $row['representative'])<x-internal.status-badge :status="$version->status" />

                    @if(in_array($version->status, [\App\Enums\CurriculumStatus::DRAFT, \App\Enums\CurriculumStatus::REVISION], true) && $row['assessment']['is_ready'])<p>{{ $version->status === \App\Enums\CurriculumStatus::REVISION ? 'Belum Mengajukan Ulang' : 'Belum Mengajukan' }}</p>@endif

                    @if($row['pending_count'] > 1)<p>Status versi lain:</p>@foreach(array_diff($row['statuses'], [$version->status->value, 'published', 'unsubmitted']) as $status)<p>{{ \App\Enums\CurriculumStatus::from($status)->label() }}</p>@endforeach @endif

                    @else Belum Ada Kurikulum @endif</td>

                <td><a class="primary-button action-button secondary-button" href="{{ route('faculty-admin.monitoring.show', $program) }}">Lihat Detail</a>
                    @if($row['reminder_count'] > 0)
                        @if(($recipientCounts[$program->id] ?? 0) > 0)
                            <p><a class="primary-button action-button" href="{{ route('faculty-admin.monitoring.show', $program) }}#reminders">Kirim Notifikasi</a></p>
                            <p>{{ $row['reminder_count'] }} target tersedia. Pilih versi dan periksa jeda pengiriman pada detail.</p>
                        @else<p>Tidak ada Admin Prodi aktif dengan penugasan yang sesuai.</p>@endif
                    @endif
                    @isset($latestReminders[$program->id])<p>Pengingat terakhir: {{ $latestReminders[$program->id]->created_at->format('d/m/Y H:i') }} WITA</p>@endisset
                </td>

            </tr>

        @endforeach

        </tbody></table>

    </div>

    @endif

    <x-internal.pagination :paginator="$programs" />

</section>

@endsection

