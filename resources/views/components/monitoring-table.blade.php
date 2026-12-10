@props(['programs', 'internal' => false, 'homepage' => false, 'downloadIds' => [], 'viewerContext' => []])
<div class="monitoring-table-wrap" tabindex="0" role="region" aria-label="Monitoring kurikulum program studi">
    <table class="monitoring-table{{ $homepage ? ' homepage-curriculum-table' : '' }}">
        <caption class="monitoring-caption">Monitoring kurikulum yang sedang dipublikasikan per Program Studi</caption>
        <thead><tr>
            <th scope="col">Fakultas</th><th scope="col">Program Studi</th><th scope="col">Tahun Perbaikan Kurikulum</th>
            <th scope="col">Tanggal Pengesahan</th>
            @unless($homepage)<th scope="col">Dokumen</th>@endunless
            <th scope="col">Link File Kurikulum</th><th scope="col">Monev Kurikulum</th>
            @if($internal)<th scope="col">Status Versi Terbaru</th>@endif
        </tr></thead>
        <tbody>
            @foreach($programs as $program)
                @php
                    $current = $program->curricula->first();
                    $public = $program->is_active && $program->faculty?->is_active;
                    $externalUrl = $homepage ? null : $current?->safeExternalDocumentUrl();
                @endphp
                @continue($homepage && ! $current)
                <tr>
                    <td>{{ $program->faculty?->name }}</td>
                    <th scope="row">
                        {{ $program->name }}
                        @if($homepage)
                            <small><a href="{{ route('study-programs.curricula.show', [$program->slug, $current->id]) }}">{{ $current->name }}</a></small>
                        @elseif($current)<small>{{ $current->name }}</small>
                        @else<small>Belum ada kurikulum yang dipublikasikan.</small>@endif
                    </th>
                    <td>{{ $current?->year ?? 'Belum tersedia' }}</td>
                    <td>{{ $current?->ratified_at?->locale('id')->translatedFormat('j F Y') ?? 'Belum ditetapkan' }}</td>
                    @unless($homepage)
                    <td>
                        @if($current && $current->documents_count > 0)
                            @if($public)
                                <a class="{{ $internal ? 'primary-button action-button secondary-button' : 'public-button secondary' }}" href="{{ route('study-programs.curricula.show', [$program->slug, $current->id]) }}#documents-title">Lihat Dokumen ({{ $current->documents_count }})</a>
                            @else
                                {{ $current->documents_count }} dokumen (akses publik tidak tersedia)
                            @endif
                        @else
                            Belum tersedia
                        @endif
                    </td>
                    @endunless
                    <td>
                        @if($homepage)
                            @if($downloadId = $downloadIds[$current->id] ?? null)
                                <a class="public-button secondary" href="{{ route('study-programs.curricula.documents.viewer', [$program->slug, $current->id, $downloadId, ...$viewerContext]) }}" aria-label="Lihat PDF {{ $current->name }}">Lihat PDF</a>
                            @else
                                PDF belum tersedia
                            @endif
                        @elseif($externalUrl)<a class="{{ $internal ? 'primary-button action-button secondary-button' : 'public-button secondary' }}" href="{{ $externalUrl }}" target="_blank" rel="noopener noreferrer">Buka File Kurikulum</a>
                        @else Belum tersedia @endif
                    </td>
                    <td>
                        @if($internal)
                            @if($public)
                                @include('internal.monev-progress', ['monevProgram' => $program])
                            @endif
                        @else
                            <x-monitoring-status :cycle="$current ? $program->currentMonevCycle : null" />
                        @endif
                    </td>
                    @if($internal)<td><x-internal.status-badge :status="$program->latest_curriculum_status" /></td>@endif
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
