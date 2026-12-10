@props(['assignment', 'parameters', 'viewerContext' => []])

@if($parameters)
    <a class="public-card-link" href="{{ route('study-programs.curricula.rps.viewer', [...$parameters, ...$viewerContext]) }}"
        aria-label="Lihat RPS {{ $assignment->course_code }}">Lihat RPS</a>
    <a class="public-card-link" href="{{ route('study-programs.curricula.rps.download', $parameters) }}"
        aria-label="Unduh RPS {{ $assignment->course_code }}">Unduh RPS</a>
@else
    <p>RPS belum tersedia.</p>
@endif
