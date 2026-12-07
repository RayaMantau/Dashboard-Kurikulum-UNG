@if(($obligation = $curriculum->monevObligation) && $obligation->cycle->study_program_id === $curriculum->study_program_id)
    <br><a href="{{ route('internal.monev-reports.show', [$curriculum->study_program_id, $obligation]) }}">{{ $obligation->type->label() }}</a>
    &middot; {{ \App\Models\MonevReportAttempt::STATES[$obligation->reportState()] }}
    @if($curriculum->status === \App\Enums\CurriculumStatus::APPROVED)
        <br>{{ $obligation->reportState() === 'verified' ? 'Menunggu Publikasi Kurikulum oleh LPMPP' : 'Publikasi menunggu laporan terverifikasi' }}
    @endif
@else
    <br>Kewajiban Monev terkait perlu dikonfirmasi sebelum publikasi.
@endif
