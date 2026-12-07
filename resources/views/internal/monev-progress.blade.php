@if($cycle = $monevProgram->currentMonevCycle)
    @if($detailedMonev ?? false)
        @include('internal.monev-cycle-dates')
    @else
        @foreach($cycle->obligations->sortBy('due_on') as $obligation)
            <p><strong>{{ $obligation->type->label() }}</strong>
                <br>{{ $obligation->type === \App\Enums\MonevObligationType::MINOR ? 'Minor' : 'Rekonstruksi' }}: <time datetime="{{ $obligation->due_on->toDateString() }}">{{ $obligation->due_on->locale('id')->translatedFormat('j F Y') }}</time>
                <br>{{ $obligation->calendarLabel() }} &middot; {{ \App\Models\MonevReportAttempt::STATES[$obligation->reportState()] }}
                <br>{{ $obligation->completionLabel() }}
            </p>
        @endforeach
    @endif
@elseif($monevProgram->publication_history_exists)
    <p>Perlu Resolusi LPMPP. Jadwal Monev belum dapat dihitung.</p>
@else
    <p>Siklus Monev tersedia setelah publikasi kurikulum awal dengan bukti pengesahan.</p>
@endif
<a href="{{ route('internal.monev-cycles.show', $monevProgram) }}">Lihat Siklus dan Laporan Monev</a>
