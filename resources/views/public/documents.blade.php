@extends('layouts.public')
@section('title', 'Repositori Dokumen')
@section('content')
    <div class="public-container public-directory">
        <x-public.breadcrumbs :items="[['label' => 'Beranda', 'url' => route('home')], ['label' => 'Repositori Dokumen']]" />
        <header class="public-page-heading">
            <h1>Repositori Dokumen</h1>
        </header>
        <form class="public-filter" method="GET" action="{{ route('documents.index') }}">
            <div>
                <label for="document-q">Kata Kunci</label>
                <input id="document-q" name="q" type="search" maxlength="100" value="{{ $filters['q'] ?? '' }}">
            </div>
            <div>
                <label for="document-faculty">Fakultas</label>
                <select id="document-faculty" name="faculty_id">
                    <option value="">Semua Fakultas</option>
                    @foreach($faculties as $faculty)
                        <option value="{{ $faculty->id }}" @selected($facultyId === $faculty->id)>{{ $faculty->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="document-program">Program Studi</label>
                <select id="document-program" name="study_program_id">
                    <option value="">Semua Program Studi</option>
                    @foreach($options as $option)
                        <option value="{{ $option->id }}" @selected($programId === $option->id)>{{ $option->name }} &mdash; {{ $option->faculty->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="document-type">Jenis Dokumen</label>
                <select id="document-type" name="type">
                    <option value="">Semua Jenis</option>
                    <option value="curriculum" @selected(($filters['type'] ?? null) === 'curriculum')>PDF Kurikulum</option>
                    <option value="ratification_decree" @selected(($filters['type'] ?? null) === 'ratification_decree')>SK Pengesahan</option>
                    <option value="rps" @selected(($filters['type'] ?? '') === 'rps')>RPS</option>
                </select>
            </div>
            <div>
                <label for="document-status">Riwayat Kurikulum</label>
                <select id="document-status" name="status">
                    <option value="">Semua Riwayat</option>
                    <option value="published" @selected(($filters['status'] ?? null) === 'published')>Aktif</option>
                    <option value="archived" @selected(($filters['status'] ?? null) === 'archived')>Arsip</option>
                </select>
            </div>
            <div>
                <label for="document-year">Tahun Perbaikan</label>
                <input id="document-year" name="year" type="number" min="0" max="65535" value="{{ $filters['year'] ?? '' }}">
            </div>
            <button class="public-button" type="submit">Terapkan Filter</button>
            <a class="public-card-link" href="{{ route('documents.index') }}">Reset Filter</a>
        </form>
        @if($errors->isNotEmpty())
            <ul class="public-empty" role="alert">
                @foreach($errors->all() as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        @elseif($documents)
            <p>{{ $documents->total() }} dokumen ditemukan.</p>
            @if($documents->isEmpty())
                <p class="public-empty">Belum ada dokumen yang sesuai.</p>
            @else
                <div class="faculty-grid">
                    @foreach($documents as $document)
                        <article class="curriculum-card">
                            <span class="public-badge {{ $document->curriculum_status === 'archived' ? 'public-badge-archive' : '' }}">{{ $document->curriculum_status === 'archived' ? 'Arsip' : 'Kurikulum Aktif' }}</span>
                            <h2>@if($document->course_code){{ $document->course_code }} &mdash; @endif{{ $document->title }}</h2>
                            <p>{{ $document->program_name }} &mdash; {{ $document->faculty_name }}</p>
                            <p>Versi {{ $document->version_number }} &middot; Tahun Perbaikan {{ $document->year }}</p>
                            @if($document->document_type === \App\Models\Document::RATIFICATION_DECREE)
                                <p>Terkunci</p>
                                @auth
                                    <a class="public-card-link" href="{{ route('internal.documents.index') }}">Buka Repositori Internal</a>
                                @else
                                    <a class="public-card-link" href="{{ route('login') }}">Login untuk Mengakses</a>
                                @endauth
                            @elseif($document->document_type === \App\Models\RpsDocument::TYPE)
                                @if($document->rps_available)
                                    <a class="public-card-link" href="{{ route('study-programs.curricula.rps.viewer', [$document->slug, $document->curriculum_id, $document->assignment_id, $document->id, 'from' => 'repository', 'page' => $documents->currentPage(), ...$filters]) }}">Lihat PDF</a>
                                    <a class="public-card-link" href="{{ route('study-programs.curricula.rps.download', [$document->slug, $document->curriculum_id, $document->assignment_id, $document->id]) }}">Unduh RPS</a>
                                @else
                                    RPS belum tersedia
                                @endif
                            @elseif($document->pdf_available)
                                <a class="public-card-link" href="{{ route('study-programs.curricula.documents.viewer', [$document->slug, $document->curriculum_id, $document->id, 'from' => 'repository', 'page' => $documents->currentPage(), ...$filters]) }}">Lihat PDF</a>
                                <a class="public-card-link" href="{{ route('study-programs.curricula.documents.download', [$document->slug, $document->curriculum_id, $document->id]) }}">Unduh PDF Kurikulum</a>
                            @else
                                PDF belum tersedia
                            @endif
                        </article>
                    @endforeach
                </div>
            @endif
            <x-public.pagination :paginator="$documents" label="dokumen" />
        @endif
    </div>
@endsection
