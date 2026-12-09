@extends('layouts.application')

@section('title', 'Dokumen Kurikulum')
@php
    $breadcrumbs = [['label' => 'Dashboard', 'url' => route('dashboard')], ['label' => 'Kurikulum', 'url' => route('admin.curricula.index')], ['label' => $curriculum->name], ['label' => 'Dokumen']];
@endphp

@section('content')
    <header class="management-heading">
        <div>
            <p class="eyebrow">DOKUMEN KURIKULUM</p>
            <h1>Dokumen Kurikulum</h1>
            <p>{{ $curriculum->name }} ({{ $curriculum->year }})</p>
            <p>Program Studi {{ $curriculum->studyProgram->name }}</p>
            <x-internal.status-badge :status="$curriculum->status" />
        </div>
        @can('update', $curriculum)
            <a class="primary-button action-button" href="{{ route('admin.curricula.documents.create', $curriculum) }}">Unggah Dokumen</a>
        @endcan
    </header>
    @error('document')<p class="field-error" role="alert">{{ $message }}</p>@enderror
    @error('visibility')<p class="field-error" role="alert">{{ $message }}</p>@enderror
    <p>Pilihan Publik berlaku setelah LPMPP menerbitkan kurikulum dan syarat akses publik terpenuhi.</p>
    <section class="portal-card">
        @if($documents->isEmpty())
            <p class="dashboard-empty">Belum ada dokumen pada kurikulum ini.</p>
        @else
            <div class="dashboard-table-wrap" role="region" aria-label="Dokumen kurikulum" tabindex="0">
                <table class="dashboard-table">
                    <thead><tr><th scope="col">Judul</th><th scope="col">Nama File</th><th scope="col">Jenis</th><th scope="col">Akses</th><th scope="col">Ukuran</th><th scope="col">Diunggah Oleh</th><th scope="col">Tanggal Upload</th><th scope="col">Aksi</th></tr></thead>
                    <tbody>
                        @foreach($documents as $document)
                            <tr>
                                <th scope="row">{{ $document->title }}@if($document->copied_for_update)<small>Salinan dari versi sumber</small>@endif @if($document->document_type === \App\Models\Document::RATIFICATION_DECREE)<small>SK pengesahan (internal)</small>@endif</th>
                                <td>{{ $document->file_name }}</td>
                                <td>{{ in_array($document->file_type, ['pdf', 'application/pdf'], true) ? 'PDF' : $document->file_type }}</td>
                                <td>
                                    {{ $document->document_type === \App\Models\Document::RATIFICATION_DECREE ? 'Internal' : ($document->visibility?->label() ?? 'Internal — perlu klasifikasi') }}
                                    @if($document->visibility === null && $document->document_type === \App\Models\Document::CURRICULUM)
                                        @can('update', $curriculum)
                                            <small>Pilih dan simpan akses dokumen.</small>
                                        @else
                                            <small>Hubungi LPMPP untuk peninjauan riwayat.</small>
                                        @endcan
                                    @endif
                                </td>
                                <td>{{ $document->file_size === null ? '-' : ($document->file_size >= 1048576 ? number_format($document->file_size / 1048576, 2, ',', '.').' MB' : number_format($document->file_size / 1024, 2, ',', '.').' KB') }}</td>
                                <td>{{ $document->uploader?->name ?? '-' }}</td>
                                <td>{{ $document->created_at?->format('d/m/Y H:i') ?? '-' }}</td>
                                <td>
                                    <a href="{{ route('admin.curricula.documents.download', [$curriculum, $document]) }}">Unduh</a>
                                    @can('update', $curriculum)
                                        @if($document->document_type === \App\Models\Document::CURRICULUM)
                                            <form method="POST" action="{{ route('admin.curricula.documents.visibility.update', [$curriculum, $document]) }}">
                                                @csrf
                                                @method('PATCH')
                                                <label for="visibility-{{ $document->id }}">Akses dokumen {{ $document->id }}</label>
                                                <select id="visibility-{{ $document->id }}" name="visibility" required>
                                                    <option value="" @selected($document->visibility === null || $document->visibility === \App\Enums\DocumentVisibility::LEGACY_PUBLIC)>Pilih akses</option>
                                                    <option value="internal" @selected($document->visibility === \App\Enums\DocumentVisibility::INTERNAL)>Internal</option>
                                                    <option value="public" @selected($document->visibility === \App\Enums\DocumentVisibility::PUBLIC)>Publik setelah diterbitkan</option>
                                                </select>
                                                <button type="submit">Simpan Akses</button>
                                            </form>
                                            <a href="{{ route('admin.curricula.documents.replacement.edit', [$curriculum, $document]) }}">Ganti PDF</a>
                                        @endif
                                        <form method="POST" action="{{ route('admin.curricula.documents.destroy', [$curriculum, $document]) }}" data-pending-form>
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="primary-button action-button danger-button" data-pending-label="Menghapus..." aria-label="Hapus dokumen {{ $document->title }}">Hapus Dokumen</button>
                                        </form>
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        <x-internal.pagination :paginator="$documents" />
    </section>
@endsection
