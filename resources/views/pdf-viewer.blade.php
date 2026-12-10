@extends($internal ? 'layouts.application' : 'layouts.public')

@section('title', $title)

@section('content')
    <div class="{{ $internal ? 'portal-card' : 'public-container' }} pdf-viewer">
        @unless($internal)
            <x-public.breadcrumbs :items="[['label' => 'Beranda', 'url' => route('home')], ...$breadcrumbs]" />
        @endunless

        <h1>{{ $title }}</h1>
        <dl class="pdf-viewer-facts">
            <div><dt>Fakultas</dt><dd>{{ $curriculum->studyProgram->faculty->name }}</dd></div>
            <div><dt>Program Studi</dt><dd>{{ $curriculum->studyProgram->name }}</dd></div>
            <div><dt>Kurikulum</dt><dd>{{ $curriculum->name }}</dd></div>
            <div><dt>Versi</dt><dd>{{ $curriculum->version_number }}</dd></div>
            <div><dt>Status</dt><dd>{{ $curriculum->status->label() }}</dd></div>
            @if($curriculum->effective_year)
                <div><dt>Tahun Berlaku</dt><dd>{{ $curriculum->effective_year }}</dd></div>
            @endif
            @if($curriculum->year)
                <div><dt>Tahun Perbaikan</dt><dd>{{ $curriculum->year }}</dd></div>
            @endif
            @if($assignment)
                <div><dt>Kode Mata Kuliah</dt><dd>{{ $assignment->course_code }}</dd></div>
                <div><dt>Semester</dt><dd>{{ $assignment->semester->semester_number }}</dd></div>
                <div><dt>Bobot</dt><dd>{{ $assignment->sks }} SKS</dd></div>
            @elseif($curriculum->ratified_at)
                <div><dt>Tanggal Pengesahan</dt><dd>{{ $curriculum->ratified_at->format('d/m/Y') }}</dd></div>
            @endif
        </dl>

        @php($button = $internal ? 'primary-button action-button' : 'public-button')
        <div class="pdf-viewer-actions">
            @if($available)
                <a class="{{ $button }}" href="{{ $contentUrl }}" target="_blank" rel="noopener">Buka PDF (tab baru)</a>
                <a class="{{ $button }}" href="{{ $downloadUrl }}">Unduh PDF</a>
            @endif
            <a class="{{ $button }} {{ $internal ? 'secondary-button' : 'secondary' }}" href="{{ $return['url'] }}">Kembali ke {{ $return['label'] }}</a>
        </div>

        @if($available)
            <p>Jika PDF tidak tampil di bawah, gunakan Buka PDF atau Unduh PDF.</p>
            <iframe class="pdf-viewer-frame" src="{{ $contentUrl }}" title="Penampil PDF {{ $title }}"></iframe>
        @else
            <p>PDF belum tersedia.
                @if($internal)
                    @can('update', $curriculum)
                        @if($assignment)
                            Periksa berkas di <a href="{{ route('admin.curricula.courses.edit', [$curriculum, $assignment], absolute: false) }}">Edit Mata Kuliah / RPS</a>.
                        @else
                            Periksa berkas di <a href="{{ route('admin.curricula.documents.index', $curriculum, absolute: false) }}">Kelola Dokumen</a>.
                        @endif
                    @else
                        Hubungi Admin Prodi untuk memeriksa berkas dokumen ini.
                    @endcan
                @endif
            </p>
        @endif
    </div>
@endsection
