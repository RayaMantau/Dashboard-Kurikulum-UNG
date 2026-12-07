@extends('layouts.application')

@section('title', 'Perbarui Kurikulum')
@php
    $breadcrumbs = [['label' => 'Dashboard', 'url' => route('dashboard')], ['label' => 'Kurikulum', 'url' => route('admin.curricula.index')], ['label' => 'Perbarui Kurikulum']];
@endphp

@section('content')
    <header class="management-heading">
        <div>
            <h1>Perbarui Kurikulum</h1>
            <p>Program Studi {{ $source->studyProgram->name }}</p>
        </div>
    </header>

    <section class="portal-card dashboard-section">
        <h2>Kurikulum Sumber</h2>
        <p><strong>{{ $source->name }}</strong> &middot; Versi {{ $source->version_number }}</p>
        <dl>
            <dt>Tahun Berlaku</dt><dd>{{ $source->effective_year ?? 'Belum ditetapkan' }}</dd>
            <dt>Tahun Perbaikan Kurikulum</dt><dd>{{ $source->year }}</dd>
            <dt>Status</dt><dd><x-internal.status-badge :status="$source->status" /></dd>
        </dl>
        <p>Draft akan menyalin metadata akademik, {{ $source->semesters_count }} semester, {{ $source->curriculum_courses_count }} penempatan mata kuliah, dan {{ $source->documents_count }} PDF kurikulum.</p>
        <p>Periksa kedua tahun akademik dan lengkapi tanggal pengesahan, SK baru, serta link file untuk versi ini. Periksa kesesuaian PDF salinan sebelum review atau ganti dengan dokumen terbaru.</p>
        <p>Kurikulum aktif tetap tersedia hingga draft selesai ditinjau dan dipublikasikan.</p>
    </section>

    <form class="portal-card" method="POST" action="{{ route('admin.curricula.update-draft.store', $source) }}" data-pending-form>
        @csrf
        @error('update') <p class="field-error" role="alert">{{ $message }}</p> @enderror
        <div class="form-field">
            <label for="update_type">Jenis Pembaruan (wajib)</label>
            <select id="update_type" name="update_type" required aria-invalid="{{ $errors->has('update_type') ? 'true' : 'false' }}" @error('update_type') aria-describedby="update-type-error" @enderror>
                <option value="">Pilih jenis pembaruan</option>
                @foreach($types as $type)
                    <option value="{{ $type->value }}" @selected(old('update_type') === $type->value)>{{ $type->label() }}</option>
                @endforeach
            </select>
            @error('update_type') <p id="update-type-error" class="field-error" role="alert">{{ $message }}</p> @enderror
        </div>
        <div class="form-field">
            <label for="update_reason">Alasan Pembaruan (wajib)</label>
            <textarea id="update_reason" name="update_reason" rows="5" required maxlength="10000" aria-invalid="{{ $errors->has('update_reason') ? 'true' : 'false' }}" @error('update_reason') aria-describedby="update-reason-error" @enderror>{{ is_string(old('update_reason')) ? old('update_reason') : '' }}</textarea>
            @error('update_reason') <p id="update-reason-error" class="field-error" role="alert">{{ $message }}</p> @enderror
        </div>
        <div class="table-actions">
            <button type="submit" class="primary-button action-button" data-pending-label="Membuat draft...">Buat Draft Pembaruan</button>
            <a class="primary-button action-button secondary-button" href="{{ route('admin.curricula.index') }}">Batal</a>
        </div>
    </form>
@endsection
