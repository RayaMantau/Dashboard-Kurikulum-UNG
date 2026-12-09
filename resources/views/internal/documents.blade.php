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
                                <tr>
                                    <th scope="row">{{ $document->title }}</th>
                                    <td>{{ $document->curriculum->studyProgram->faculty->name }}<br>{{ $document->curriculum->studyProgram->name }}</td>
                                    <td>Versi {{ $document->curriculum->version_number }} &middot; {{ $document->curriculum->year }}<br><x-internal.status-badge :status="$document->curriculum->status" /></td>
                                    <td>
                                        {{ $document->document_type === \App\Models\Document::RATIFICATION_DECREE ? 'SK Pengesahan (internal)' : ($document->visibility?->label() ?? 'Internal - perlu klasifikasi') }}
                                    </td>
                                    <td><a href="{{ route('internal.documents.download', [$document->curriculum_id, $document->id]) }}">Unduh PDF</a></td>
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
