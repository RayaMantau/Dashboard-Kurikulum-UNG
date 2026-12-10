@props(['curriculum', 'studyProgram'])

<article class="curriculum-card">
    <span class="public-badge {{ $curriculum->status === \App\Enums\CurriculumStatus::ARCHIVED ? 'public-badge-archive' : '' }}">{{ $curriculum->status === \App\Enums\CurriculumStatus::ARCHIVED ? 'Arsip' : 'Kurikulum Aktif' }}</span>
    <h3>{{ $curriculum->name }}</h3>
    <p>Versi {{ $curriculum->version_number }} &middot; Tahun: {{ $curriculum->year }}</p>
    <p>Tahun Berlaku: {{ $curriculum->hasValidEffectiveYear() ? $curriculum->effective_year : 'Belum ditetapkan' }}</p>
    <p>Total SKS: {{ $curriculum->total_sks }}</p>
    <p>Jumlah semester: {{ $curriculum->total_semesters }}</p>
    <a class="public-card-link" href="{{ route('study-programs.curricula.show', [$studyProgram->slug, $curriculum->id]) }}" aria-label="Lihat Kurikulum: {{ $curriculum->name }}, versi {{ $curriculum->version_number }}">Lihat Kurikulum <span aria-hidden="true">&rarr;</span></a>
</article>
