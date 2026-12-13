@extends('layouts.application')

@section('title', 'Repositori Dokumen')
@php
    $breadcrumbs = [['label' => 'Dashboard', 'url' => route('dashboard')], ['label' => 'Repositori Dokumen']];
@endphp

@section('content')
    <header class="dashboard-heading">
        <h1>Repositori Dokumen</h1>
        <p>Laporan dan lampiran Monev tersedia pada detail laporan di ruang kerja Monev.</p>
    </header>
    <section class="portal-card">
        <form method="GET" action="{{ route('internal.documents.index') }}" class="management-form">
            <div class="form-field">
                <label for="document-q">Cari Judul Dokumen</label>
                <input id="document-q" name="q" type="search" value="{{ $search }}" maxlength="100">
                @if($filterErrors->has('q'))<p class="field-error" role="alert">{{ $filterErrors->first('q') }}</p>@endif
            </div>
            <div class="form-field">
                <label for="document-type">Jenis Dokumen</label>
                <select id="document-type" name="type">
                    <option value="">Semua Jenis</option>
                    <option value="curriculum" @selected($type === 'curriculum')>PDF Kurikulum</option>
                    <option value="ratification_decree" @selected($type === 'ratification_decree')>SK Pengesahan</option>
                    <option value="rps" @selected($type === 'rps')>RPS</option>
                </select>
                @if($filterErrors->has('type'))<p role="alert">{{ $filterErrors->first('type') }}</p>@endif
            </div>
            <div class="form-actions">
                <button type="submit" class="primary-button action-button">Cari</button>
                <a class="primary-button action-button secondary-button" href="{{ route('internal.documents.index') }}">Reset Filter</a>
            </div>
        </form>
        @if($documents)
            <p>{{ $documents->total() }} dokumen ditemukan.</p>
            @if($documents->isEmpty())
                <p class="dashboard-empty">Belum ada dokumen yang sesuai.</p>
            @else
                <div class="dashboard-table-wrap" role="region" aria-label="Repositori dokumen internal" tabindex="0">
                    <table class="dashboard-table">
                        <thead><tr><th scope="col">Judul</th><th scope="col">Fakultas dan Program Studi</th><th scope="col">Versi</th><th scope="col">Akses</th><th scope="col">Aksi</th></tr></thead>
                        <tbody>
                            @foreach($documents as $document)
                                @php($viewerContext = array_filter(['q' => $search, 'type' => $type, 'page' => $documents->currentPage()], fn ($value) => $value !== ''))
                                <tr>
                                    <th scope="row">@if($document->course_code){{ $document->course_code }} &mdash; @endif{{ $document->title }}</th>
                                    <td>{{ $document->faculty_name }}<br>{{ $document->program_name }}</td>
                                    <td>Versi {{ $document->version_number }} &middot; {{ $document->year }}<br><x-internal.status-badge :status="\App\Enums\CurriculumStatus::from($document->curriculum_status)" /></td>
                                    <td>
                                        @if($document->withdrawn ?? false)
                                            Internal &mdash; akses publik ditarik
                                        @else
                                            {{ $document->document_type === \App\Models\Document::RATIFICATION_DECREE ? 'SK Pengesahan (internal)' : ((\App\Enums\DocumentVisibility::tryFrom($document->visibility ?? ''))?->label() ?? 'Internal - perlu klasifikasi') }}
                                        @endif
                                    </td>
                                    <td>
                                        @if($document->document_type === \App\Models\RpsDocument::TYPE)
                                            @if($document->rps_available)
                                                <a href="{{ route('internal.rps.viewer', [$document->curriculum_id, $document->assignment_id, $document->id, ...$viewerContext]) }}">Lihat PDF</a><br>
                                                <a href="{{ route('internal.rps.download', [$document->curriculum_id, $document->assignment_id, $document->id]) }}">Unduh RPS</a>
                                            @else
                                                RPS belum tersedia
                                            @endif
                                        @elseif($document->document_type === \App\Models\Document::CURRICULUM && !$document->pdf_available)
                                            PDF belum tersedia
                                        @else
                                            @if($document->document_type === \App\Models\Document::CURRICULUM)
                                                <a href="{{ route('internal.documents.viewer', [$document->curriculum_id, $document->id, ...$viewerContext]) }}">Lihat PDF</a><br>
                                            @endif
                                            <a href="{{ route('internal.documents.download', [$document->curriculum_id, $document->id]) }}">Unduh PDF</a>
                                        @endif
                                        @can('access-role', 'university_admin')
                                            @if(!($document->withdrawn ?? false) && $document->document_type !== \App\Models\Document::RATIFICATION_DECREE && $document->visibility !== 'internal' && in_array($document->curriculum_status, ['published', 'archived'], true))
                                                <br><a href="{{ route('university-admin.publications.show', $document->curriculum_id) }}#akses-dokumen">Periksa Akses Publik</a>
                                            @endif
                                        @endcan
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            <x-internal.pagination :paginator="$documents" />
        @endif
    </section>
@endsection
