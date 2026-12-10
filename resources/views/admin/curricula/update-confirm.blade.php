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

    @php($sourceYear = $source->hasValidEffectiveYear() ? $source->effective_year : null)
    <section class="portal-card dashboard-section">
        <h2>Kurikulum Sumber</h2>
        <p><strong>{{ $source->name }}</strong> &middot; Versi {{ $source->version_number }}</p>
        <dl>
            <dt>Tahun Berlaku</dt><dd>{{ $sourceYear ?? 'Belum ditetapkan' }}</dd>
            <dt>Tahun Perbaikan Kurikulum</dt><dd>{{ $source->year }}</dd>
            <dt>Status</dt><dd><x-internal.status-badge :status="$source->status" /></dd>
        </dl>
        <p>Draft akan menyalin metadata akademik, {{ $source->semesters_count }} semester, {{ $source->curriculum_courses_count }} penempatan mata kuliah, {{ $source->documents_count }} PDF kurikulum, dan {{ $source->rps_count }} RPS.</p>
        <p>Periksa kedua tahun akademik dan lengkapi tanggal pengesahan, SK baru, serta link file untuk versi ini. Periksa kesesuaian PDF salinan sebelum review atau ganti dengan dokumen terbaru. Tinjau juga RPS salinan pada penempatan mata kuliah.</p>
        <p>Kurikulum aktif tetap tersedia hingga draft selesai ditinjau dan dipublikasikan.</p>
    </section>

    <form class="portal-card" method="POST" action="{{ route('admin.curricula.update-draft.store', $source) }}" data-pending-form>
        @csrf
        @error('update') <p class="field-error" role="alert">{{ $message }}</p> @enderror
        <div class="form-field">
            <label for="effective_year">Tahun Berlaku (wajib)</label>
            <input id="effective_year" name="effective_year" type="number" required step="1"
                min="{{ \App\Models\Curriculum::EFFECTIVE_YEAR_MIN }}" max="{{ \App\Models\Curriculum::EFFECTIVE_YEAR_MAX }}"
                value="{{ is_scalar(old('effective_year', $sourceYear)) ? old('effective_year', $sourceYear) : '' }}"
                aria-invalid="{{ $errors->has('effective_year') ? 'true' : 'false' }}"
                aria-describedby="update-year-help @error('effective_year') update-year-error @enderror">
            <p id="update-year-help">
                @if($sourceYear === null)
                    Data historis kurikulum sumber belum memiliki Tahun Berlaku yang valid. Isi tahun untuk draft baru berdasarkan bukti akademik. Data sumber tetap tersimpan.
                @else
                    Tahun sumber sudah diisikan. Sesuaikan dengan bukti akademik untuk draft baru jika diperlukan.
                @endif
            </p>
            @error('effective_year') <p id="update-year-error" class="field-error" role="alert">{{ $message }}</p> @enderror
        </div>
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
            <label for="monev_obligation_id">Kewajiban Monev</label>
            <select id="monev_obligation_id" name="monev_obligation_id" aria-invalid="{{ $errors->has('monev_obligation_id') ? 'true' : 'false' }}" aria-describedby="monev-obligation-help @error('monev_obligation_id') monev-obligation-error @enderror">
                <option value="">Tanpa kewajiban (Reguler)</option>
                @foreach($cycle?->obligations ?? [] as $obligation)
                    <option value="{{ $obligation->id }}" @disabled(!$obligation->acceptsCurriculumUpdate()) @selected((string) old('monev_obligation_id') === (string) $obligation->id)>{{ $obligation->type->label() }} · {{ $obligation->due_on->locale('id')->translatedFormat('j F Y') }}@if(!$obligation->acceptsCurriculumUpdate()) · {{ $obligation->completionLabel() }} / {{ \App\Models\MonevReportAttempt::STATES[$obligation->reportState()] }}@endif</option>
                @endforeach
            </select>
            <p id="monev-obligation-help">
                @if($cycle)
                    Pilih kewajiban yang sesuai untuk Minor atau Rekonstruksi. Draft dapat ditinjau sebelum laporan diverifikasi.
                @else
                    Kewajiban siklus belum tersedia. Hubungi LPMPP untuk meninjau bukti historis. Pembaruan reguler tetap tersedia.
                @endif
            </p>
            @error('monev_obligation_id') <p id="monev-obligation-error" class="field-error" role="alert">{{ $message }}</p> @enderror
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
