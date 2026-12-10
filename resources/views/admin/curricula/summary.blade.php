<section class="portal-card dashboard-section" aria-labelledby="curriculum-{{ $curriculum->id }}">
    <h2 id="curriculum-{{ $curriculum->id }}">{{ $heading }}</h2>
    <p><strong>{{ $curriculum->name }}</strong> &middot; Versi {{ $curriculum->version_number }}</p>
    <dl>
        <dt>Tahun Berlaku</dt><dd>{{ $curriculum->hasValidEffectiveYear() ? $curriculum->effective_year : 'Belum ditetapkan' }}</dd>
        <dt>Tahun Perbaikan Kurikulum</dt><dd>{{ $curriculum->year }}</dd>
        <dt>Tanggal Pengesahan</dt><dd>{{ $curriculum->ratified_at?->locale('id')->translatedFormat('j F Y') ?? 'Belum ditetapkan' }}</dd>
        @if($curriculum->update_type)
            <dt>Jenis Pembaruan</dt><dd>{{ $curriculum->update_type->label() }}</dd>
            <dt>Versi Sumber</dt><dd>{{ $curriculum->sourceCurriculum?->version_number }}</dd>
            <dt>Alasan Pembaruan</dt><dd>{{ $curriculum->update_reason }}</dd>
        @endif
    </dl>
    <x-internal.status-badge :status="$curriculum->status" />
    @unless($curriculum->status === \App\Enums\CurriculumStatus::PUBLISHED)
        <p>Versi ini belum dipublikasikan.</p>
    @endunless
    <div class="table-actions">
        @can('update', $curriculum)
            <a class="primary-button action-button" href="{{ route('admin.curricula.edit', $curriculum) }}">Lanjutkan Kurikulum</a>
        @endcan
        <a class="primary-button action-button secondary-button" href="{{ route('admin.curricula.show', $curriculum) }}">Lihat Detail</a>
    </div>
</section>
