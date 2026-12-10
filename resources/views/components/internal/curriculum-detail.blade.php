@props(['curriculum', 'downloadRoute'])
@php
    $viewerSource = match ($downloadRoute) {
        'kaprodi.submissions.documents.download' => 'review',
        'university-admin.publications.documents.download' => 'publication',
        default => 'curriculum',
    };
@endphp
    <section class="portal-card dashboard-section">
        <h2>Informasi Kurikulum</h2>
        <div class="dashboard-table-wrap" role="region" aria-label="Informasi Kurikulum" tabindex="0">
            <table class="dashboard-table review-information">
                <caption class="sr-only">Informasi Kurikulum {{ $curriculum->name }}</caption>
                <thead><tr><th scope="col">Label</th><th scope="col">Nilai</th></tr></thead>
                <tbody>
                    <tr><th scope="row">Fakultas</th><td>{{ $curriculum->studyProgram->faculty->name }}</td></tr>
                    <tr><th scope="row">Tanggal Pengesahan</th><td>{{ $curriculum->ratified_at?->format('d/m/Y') ?? '-' }}</td></tr>
                    <tr><th scope="row">Link File Kurikulum</th><td>@if($url = $curriculum->safeExternalDocumentUrl())<a class="primary-button action-button secondary-button" href="{{ $url }}" target="_blank" rel="noopener noreferrer">Buka File</a>@else Belum tersedia @endif</td></tr>
                    <tr><th scope="row">Versi</th><td>{{ $curriculum->version_number }}</td></tr>
                    @if($curriculum->update_type)
                        <tr><th scope="row">Jenis Pembaruan</th><td>{{ $curriculum->update_type->label() }}</td></tr>
                        <tr><th scope="row">Versi Sumber</th><td>{{ $curriculum->sourceCurriculum?->version_number }} &middot; {{ $curriculum->sourceCurriculum?->name }}</td></tr>
                        <tr><th scope="row">Alasan Pembaruan</th><td>{{ $curriculum->update_reason }}</td></tr>
                    @endif
                    <tr><th scope="row">Tahun</th><td>{{ $curriculum->year }}</td></tr>
                    <tr><th scope="row">Tahun Berlaku</th><td>{{ $curriculum->hasValidEffectiveYear() ? $curriculum->effective_year : 'Belum ditetapkan' }}</td></tr>
                    <tr><th scope="row">Total SKS</th><td>{{ number_format((float) $curriculum->total_sks, 2, ',', '.') }}</td></tr>
                    <tr><th scope="row">Jumlah Semester</th><td>{{ $curriculum->total_semesters }}</td></tr>
                    <tr><th scope="row">Diajukan</th><td>{{ $curriculum->submitted_at?->format('d/m/Y H:i') ?? 'Waktu pengajuan belum tercatat' }}</td></tr>
                    @if($curriculum->description)<tr><th scope="row">Deskripsi</th><td>{{ $curriculum->description }}</td></tr>@endif
                </tbody>
            </table>
        </div>
    </section>
    @forelse($curriculum->semesters as $semester)
        <section class="portal-card dashboard-section">
            <h2>{{ $semester->name }}</h2>
            <p>Semester {{ $semester->semester_number }} &middot; Total SKS: {{ number_format((float) $semester->total_sks, 2, ',', '.') }}</p>
            @if($semester->curriculumCourses->isEmpty())
                <p class="dashboard-empty">Belum ada mata kuliah pada semester ini.</p>
            @else
                <div class="dashboard-table-wrap" role="region" aria-label="Mata kuliah {{ $semester->name }}" tabindex="0">
                    <table class="dashboard-table">
                        <thead><tr><th scope="col">Kode</th><th scope="col">Mata Kuliah</th><th scope="col">SKS</th><th scope="col">Jenis</th><th scope="col">Catatan Prasyarat</th><th scope="col">RPS</th></tr></thead>
                        <tbody>
                            @foreach($semester->curriculumCourses as $assignment)
                                <tr>
                                    <td>{{ $assignment->course_code }}</td><th scope="row">{{ $assignment->course_name }}</th>
                                    <td>{{ number_format((float) $assignment->sks, 2, ',', '.') }}</td>
                                    <td>{{ $assignment->course_type->label() }}</td>
                                    <td>{{ $assignment->prerequisite_notes ?? '-' }}</td>
                                    <td>
                                        @if($assignment->relationLoaded('rpsDocument') && \App\Services\Document\RpsAccess::available($assignment->rpsDocument))
                                            <a href="{{ route('internal.rps.viewer', [$curriculum, $assignment, $assignment->rpsDocument, 'from' => $viewerSource]) }}">Lihat RPS</a><br>
                                            <a href="{{ route('internal.rps.download', [$curriculum, $assignment, $assignment->rpsDocument]) }}">Unduh RPS</a><br>
                                            {{ $assignment->rpsDocument->visibility->label() }}
                                        @else
                                            RPS belum tersedia
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @empty
        <section class="portal-card"><p class="dashboard-empty">Belum ada semester pada kurikulum ini.</p></section>
    @endforelse
    <section class="portal-card dashboard-section">
        <h2>Dokumen Kurikulum</h2>
        <ul class="dashboard-records">
            @forelse($curriculum->documents as $document)
                <li>
                    <h3>{{ $document->title }}</h3><p>{{ $document->document_type === \App\Models\Document::RATIFICATION_DECREE ? 'SK Pengesahan (privat)' : 'Dokumen Kurikulum' }}</p>
                    <p>{{ $document->file_name }} &middot; {{ $document->file_type }}</p>
                    <p>{{ $document->file_size === null ? 'Ukuran belum tercatat' : number_format($document->file_size / 1024, 2, ',', '.').' KB' }}
                        &middot; {{ $document->created_at?->format('d/m/Y H:i') ?? '-' }}</p>
                    @if($document->document_type === \App\Models\Document::CURRICULUM && \App\Services\Document\DocumentAccess::hasOwnedPath($document))
                        <a class="primary-button action-button secondary-button" href="{{ route('internal.documents.viewer', [$curriculum, $document, 'from' => $viewerSource]) }}">Lihat PDF</a>
                    @endif
                    <a class="primary-button action-button secondary-button" href="{{ route($downloadRoute, [$curriculum, $document]) }}">Unduh</a>
                </li>
            @empty
                <li class="dashboard-empty">Belum ada dokumen pada kurikulum ini.</li>
            @endforelse
        </ul>
    </section>
