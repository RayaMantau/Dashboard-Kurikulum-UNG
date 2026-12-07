<p><a class="primary-button action-button" href="{{ route('university-admin.publications.index') }}">Publikasi Kurikulum</a></p>
<p><a href="{{ route('monitoring.index') }}">Monitoring Kurikulum Publik</a> — jadwal Monev kurikulum aktif seluruh Program Studi.</p>
<div class="dashboard-columns">
    <section class="portal-card dashboard-section" aria-labelledby="dashboard-monev">
    <h2 id="dashboard-monev">Progres Monev</h2>
    <p>Kategori kewajiban dapat tumpang tindih. Ringkasan mencakup siklus terkini Program Studi aktif di Fakultas aktif.</p>
    <dl class="dashboard-stats">
        @foreach($content['monevCounts'] as $state => $total)
            <div>
                <dt><a href="{{ route('university-admin.monitoring.index', ['monev' => $state]) }}">{{ \App\Services\Curriculum\MonevProgressService::FILTERS[$state] }}</a></dt>
                <dd>{{ $total }} {{ $state === 'unresolved' ? 'Program Studi' : 'kewajiban' }}</dd>
            </div>
        @endforeach
    </dl>
    <p><a href="{{ route('university-admin.monev-reports.index', ['state' => 'pending']) }}">Buka Antrean Verifikasi Monev</a></p>
</section>

<section class="portal-card dashboard-section">
        <h2>Ringkasan Status Kurikulum</h2>
        <p class="dashboard-muted">Seluruh versi kurikulum di lingkungan universitas.</p>
        <dl class="dashboard-status-list">
            @foreach(\App\Enums\CurriculumStatus::cases() as $status)
                <div><dt><x-internal.status-badge :status="$status" /></dt><dd>{{ number_format($statusCounts[$status->value], 0, ',', '.') }}</dd></div>
            @endforeach
        </dl>
    </section>
    <section class="portal-card dashboard-section">
        <h2>Aktivitas Terbaru</h2>
        <p class="dashboard-muted">Maksimal 5 aktivitas workflow kurikulum terbaru.</p>
        <ul class="dashboard-records">
            @forelse($content['activities'] as $activity)
                <li>
                    <strong>{{ $content['activityLabels'][$activity->action] }}</strong>
                    <p>{{ $activity->user?->name ?? 'Pengguna tidak tersedia' }}</p>
                    <time datetime="{{ $activity->created_at->toIso8601String() }}">{{ $activity->created_at->format('d/m/Y H:i') }}</time>
                </li>
            @empty
                <li class="dashboard-empty">Belum ada aktivitas terbaru.</li>
            @endforelse
        </ul>
    </section>
</div>
