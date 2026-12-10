@extends('layouts.public')
@section('title', 'Beranda')
@section('content')
    <section class="public-hero" aria-labelledby="hero-title">
        <div class="public-container hero-grid">
            <div class="hero-copy">
                <p class="public-eyebrow"><span aria-hidden="true"></span> PORTAL INFORMASI AKADEMIK</p>
                <h1 id="hero-title">SIMKUR UNG <span>Sistem Informasi Monitoring Kurikulum UNG</span></h1>
                <p class="hero-description">Temukan informasi kurikulum, struktur semester, dan mata kuliah dari Program Studi di Universitas Negeri Gorontalo.</p>
            </div>
            <div class="hero-art" aria-hidden="true">
                <div class="art-heading"><span>SIMKUR UNG</span><span>AKADEMIK</span></div>
                <svg viewBox="0 0 400 270" fill="none">
                    <path d="M52 218L200 262L348 218L200 174Z" fill="var(--color-primary-border)"/>
                    <path d="M72 178L199 218L328 178L200 139Z" fill="var(--color-primary-soft)" stroke="var(--color-primary-border)" stroke-width="2"/>
                    <path d="M80 173V78C124 78 164 92 200 115V213C165 192 124 178 80 173Z" fill="white" stroke="var(--color-primary-border)" stroke-width="2"/>
                    <path d="M320 173V78C276 78 236 92 200 115V213C235 192 276 178 320 173Z" fill="var(--color-primary-border)" stroke="var(--color-primary-border)" stroke-width="2"/>
                    <path d="M102 106C128 108 151 117 177 131M102 125C128 127 151 136 177 150M102 144C121 146 140 152 156 160M224 132C246 119 269 111 295 107M224 151C246 138 269 130 295 126M224 171C240 161 254 155 270 151" stroke="var(--color-primary)" stroke-width="3" stroke-linecap="round"/>
                    <path d="M200 28L244 45L200 62L156 45Z" fill="var(--color-primary)"/>
                    <path d="M173 53V72Q200 90 227 72V53" stroke="var(--color-primary-border)" stroke-width="3"/>
                    <path d="M244 45V78" stroke="var(--color-primary-border)" stroke-width="3"/>
                </svg>
            </div>
        </div>
    </section>

    <section class="curriculum-section" aria-labelledby="curriculum-title">
        <div class="public-container">
            <div class="section-heading"><h2 id="curriculum-title">Kurikulum Aktif Terbaru</h2></div>
            <noscript><p class="section-note">Untuk mengganti Fakultas, pilih Semua Program Studi lalu terapkan filter untuk memuat pilihan Program Studi yang sesuai.</p></noscript>
            <form class="public-filter curriculum-filter" method="GET" action="{{ route('home') }}#curriculum-title">
                <div>
                    <label for="curriculum-faculty">Fakultas</label>
                    <select id="curriculum-faculty" name="faculty_id" @if($errors->has('faculty_id')) aria-invalid="true" aria-describedby="curriculum-faculty-error" @endif>
                        <option value="">Semua Fakultas</option>
                        @foreach($faculties as $faculty)
                            <option value="{{ $faculty->id }}" @selected($facultyId === $faculty->id)>{{ $faculty->name }}</option>
                        @endforeach
                    </select>
                    @if($errors->has('faculty_id'))
                        <p id="curriculum-faculty-error" class="curriculum-filter-error">{{ $errors->first('faculty_id') }}</p>
                    @endif
                </div>
                <div>
                    <label for="curriculum-program">Program Studi</label>
                    <select id="curriculum-program" name="study_program_id" @if($errors->has('study_program_id')) aria-invalid="true" aria-describedby="curriculum-program-error" @endif>
                        <option value="">Semua Program Studi</option>
                        @foreach($options as $option)
                            @if($facultyId === null || $option->faculty_id === $facultyId)
                                <option value="{{ $option->id }}" @selected($programId === $option->id)>{{ $option->name }}</option>
                            @endif
                        @endforeach
                    </select>
                    @if($errors->has('study_program_id'))
                        <p id="curriculum-program-error" class="curriculum-filter-error">{{ $errors->first('study_program_id') }}</p>
                    @endif
                    <template id="curriculum-program-options">
                        @foreach($options as $option)
                            <option value="{{ $option->id }}" data-faculty="{{ $option->faculty_id }}">{{ $option->name }}</option>
                        @endforeach
                    </template>
                </div>
                <button class="public-button" type="submit">Terapkan Filter</button>
                <a class="public-card-link" href="{{ route('home') }}#curriculum-title">Reset Filter</a>
            </form>
            @if($programs)
                <p>{{ $programs->total() }} kurikulum aktif ditemukan.</p>
                @if($programs->isEmpty())
                    <p class="public-empty">Tidak ada kurikulum aktif pada halaman ini.</p>
                @else
                    <x-monitoring-table :programs="$programs" :homepage="true" :download-ids="$downloadIds"
                        :viewer-context="array_filter(['from' => 'home', 'faculty_id' => $facultyId, 'study_program_id' => $programId, 'page' => $programs->currentPage()])" />
                @endif
                <x-public.pagination :paginator="$programs" label="kurikulum aktif" />
            @endif
        </div>
    </section>
@endsection
