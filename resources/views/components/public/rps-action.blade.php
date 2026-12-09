@props(['assignment', 'studyProgram'])

@if(\App\Services\Document\RpsAccess::available($assignment->rpsDocument))
    <a class="public-card-link" href="{{ route('study-programs.curricula.rps.download', [$studyProgram->slug, $assignment->curriculum_id, $assignment, $assignment->rpsDocument]) }}"
        aria-label="Unduh RPS {{ $assignment->course_code }}">Unduh RPS</a>
@else
    <p>RPS belum tersedia.</p>
@endif
