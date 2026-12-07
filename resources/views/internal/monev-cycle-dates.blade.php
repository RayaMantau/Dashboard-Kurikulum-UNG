<p>Kurikulum pembuka {{ $cycle->anchorCurriculum->name }} &middot; Versi {{ $cycle->anchorCurriculum->version_number }}</p>
<dl>
    <dt>Tanggal acuan siklus</dt>
    <dd><time datetime="{{ $cycle->anchor_on->toDateString() }}">{{ $cycle->anchor_on->locale('id')->translatedFormat('j F Y') }}</time></dd>
    @foreach($cycle->obligations->sortBy('due_on') as $obligation)
        <dt>Jatuh tempo {{ $obligation->type->label() }}</dt>
        <dd>
            <time datetime="{{ $obligation->due_on->toDateString() }}">{{ $obligation->due_on->locale('id')->translatedFormat('j F Y') }}</time> &middot; {{ $obligation->calendarLabel() }}
            <br>{{ \App\Models\MonevReportAttempt::STATES[$obligation->reportState()] }} &middot; {{ $obligation->completionLabel() }}
            @foreach($obligation->curriculumUpdates->where('study_program_id', $cycle->study_program_id) as $update)
                <br>Pembaruan versi {{ $update->version_number }} <x-internal.status-badge :status="$update->status" />
            @endforeach
            <br><a href="{{ route('internal.monev-reports.show', [$cycle->study_program_id, $obligation]) }}">{{ auth()->user()->can('submit', $obligation) && $obligation->acceptsSubmission() ? ($obligation->reportState() === 'revision' ? 'Unggah Ulang' : 'Upload Laporan') : 'Lihat Laporan' }}</a>
        </dd>
    @endforeach
</dl>
