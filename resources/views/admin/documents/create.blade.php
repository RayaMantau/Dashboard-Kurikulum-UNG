@extends('layouts.application')

@section('title', isset($replacement) ? 'Ganti Dokumen Kurikulum' : 'Unggah Dokumen Kurikulum')
@php
    $breadcrumbs = [['label' => 'Dashboard', 'url' => route('dashboard')], ['label' => 'Kurikulum', 'url' => route('admin.curricula.index')], ['label' => $curriculum->name], ['label' => 'Dokumen', 'url' => route('admin.curricula.documents.index', $curriculum)], ['label' => 'Unggah']];
@endphp

@section('content')
    <header class="dashboard-heading">
        <h1>{{ isset($replacement) ? 'Ganti Dokumen Kurikulum' : 'Unggah Dokumen Kurikulum' }}</h1>
        <p>{{ $curriculum->name }} ({{ $curriculum->year }})</p>
        <p>Program Studi {{ $curriculum->studyProgram->name }}</p>
    </header>
    <section class="portal-card management-form">
        <form method="POST" enctype="multipart/form-data" action="{{ isset($replacement) ? route('admin.curricula.documents.replacement.store', [$curriculum, $replacement]) : route('admin.curricula.documents.store', $curriculum) }}" data-pending-form>
            @csrf
            <div class="form-field">
                <label for="title">Judul Dokumen <span>(wajib)</span></label>
                <input type="text" id="title" name="title" required maxlength="255" value="{{ is_string(old('title')) ? old('title') : ($replacement->title ?? '') }}" aria-invalid="{{ $errors->has('title') ? 'true' : 'false' }}">
                @error('title')<p class="field-error" role="alert">{{ $message }}</p>@enderror
            </div>
            <div class="form-field">
                <label for="visibility">Akses Dokumen</label>
                <select id="visibility" name="visibility" required aria-describedby="visibility-help">
                    <option value="internal" @selected(old('visibility', 'internal') === 'internal')>Internal</option>
                    <option value="public" @selected(old('visibility') === 'public')>Publik setelah diterbitkan</option>
                </select>
                <p id="visibility-help">Dokumen Publik dapat diunduh setelah LPMPP menerbitkan kurikulum dan syarat akses publik terpenuhi.</p>
                @error('visibility')<p class="field-error" role="alert">{{ $message }}</p>@enderror
            </div>
            <div class="form-field">
                <label for="file">File Dokumen <span>(wajib)</span></label>
                <input type="file" id="file" name="file" required accept=".pdf,application/pdf" aria-describedby="file-help" aria-invalid="{{ $errors->has('file') ? 'true' : 'false' }}" data-document-file>
                <p id="file-help">Format PDF. Maksimum 10 MB per file.</p>
                <p data-document-file-info aria-live="polite"></p>
                @error('file')<p class="field-error" role="alert">{{ $message }}</p>@enderror
            </div>
            <div class="form-actions">
                <button type="submit" class="primary-button action-button" data-pending-label="Mengunggah...">{{ isset($replacement) ? 'Ganti Dokumen' : 'Unggah Dokumen' }}</button>
                <a class="primary-button action-button secondary-button" href="{{ route('admin.curricula.documents.index', $curriculum) }}">Batal</a>
            </div>
        </form>
    </section>
@endsection
