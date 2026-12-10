@php
    $rps = $assignment->rpsDocument;
    $routeParameters = [$curriculum, $assignment, $rps];
@endphp
<section class="portal-card dashboard-section" aria-labelledby="rps-heading">
    <h2 id="rps-heading">Rencana Pembelajaran Semester (RPS)</h2>
    <p>{{ $assignment->semester->name }} &middot; {{ $assignment->sks }} SKS &middot; Kurikulum versi {{ $curriculum->version_number }}</p>
    @if($rps)
        <p><strong>{{ $rps->file_name }}</strong> &middot; {{ number_format($rps->file_size / 1024, 2, ',', '.') }} KiB &middot; {{ $rps->visibility->label() }}</p>
        @if(\App\Services\Document\RpsAccess::available($rps))
            <p><a href="{{ route('internal.rps.viewer', [...$routeParameters, 'from' => 'curriculum']) }}">Lihat RPS</a>
                &middot; <a href="{{ route('internal.rps.download', $routeParameters) }}">Unduh RPS</a></p>
        @else
            <p role="status">Berkas RPS belum tersedia. Unggah berkas pengganti jika diperlukan.</p>
        @endif
        <form class="management-form" method="POST" action="{{ route('admin.curricula.courses.rps.classify', $routeParameters) }}" data-pending-form>
            @csrf @method('PATCH')
            <div class="form-field">
                <label for="rps-access">Akses RPS saat ini</label>
                <select id="rps-access" name="visibility" required @error('visibility') aria-invalid="true" aria-describedby="rps-visibility-error" @enderror>
                    <option value="internal" @selected($rps->visibility->value === 'internal')>Internal</option>
                    <option value="public" @selected($rps->visibility->value === 'public')>Publik setelah diterbitkan</option>
                </select>
            </div>
            <div class="form-actions"><button type="submit" class="primary-button action-button secondary-button">Simpan Akses RPS</button></div>
        </form>
    @else
        <p>RPS belum tersedia.</p>
    @endif
    @error('visibility')<p id="rps-visibility-error" role="alert">{{ $message }}</p>@enderror
    <form class="management-form" method="POST" enctype="multipart/form-data" action="{{ $rps ? route('admin.curricula.courses.rps.replace', $routeParameters) : route('admin.curricula.courses.rps.store', [$curriculum, $assignment]) }}" data-pending-form>
        @csrf
        @if($rps) @method('PUT') @endif
        <div class="form-field">
            <label for="rps-file">{{ $rps ? 'Berkas pengganti' : 'Berkas RPS' }} (PDF, maksimal 10 MiB)</label>
            <input id="rps-file" type="file" name="file" accept=".pdf,application/pdf" required @error('file') aria-invalid="true" aria-describedby="rps-file-error" @enderror>
            @error('file')<p id="rps-file-error" role="alert">{{ $message }}</p>@enderror
        </div>
        <div class="form-field">
            <label for="rps-upload-access">Akses berkas yang diunggah</label>
            <select id="rps-upload-access" name="visibility" required @error('visibility') aria-invalid="true" aria-describedby="rps-visibility-error" @enderror>
                <option value="internal" @selected(old('visibility', $rps?->visibility->value) !== 'public')>Internal</option>
                <option value="public" @selected(old('visibility', $rps?->visibility->value) === 'public')>Publik setelah diterbitkan</option>
            </select>
        </div>
        <div class="form-actions"><button type="submit" class="primary-button action-button">{{ $rps ? 'Ganti RPS' : 'Unggah RPS' }}</button></div>
    </form>
    @if($rps)
        <form method="POST" action="{{ route('admin.curricula.courses.rps.destroy', $routeParameters) }}" data-pending-form>
            @csrf @method('DELETE')
            <button type="submit" class="primary-button action-button danger-button">Hapus RPS dari Mata Kuliah</button>
        </form>
    @endif
</section>
