<p>Kurikulum pembuka {{ $cycle->anchorCurriculum->name }} &middot; Versi {{ $cycle->anchorCurriculum->version_number }}</p>
<dl>
    <dt>Tanggal acuan siklus</dt>
    <dd><time datetime="{{ $cycle->anchor_on->toDateString() }}">{{ $cycle->anchor_on->locale('id')->translatedFormat('j F Y') }}</time></dd>
    @foreach($cycle->obligations->sortBy('due_on') as $obligation)
        <dt>Jatuh tempo {{ $obligation->type->label() }}</dt>
        <dd><time datetime="{{ $obligation->due_on->toDateString() }}">{{ $obligation->due_on->locale('id')->translatedFormat('j F Y') }}</time> &middot; {{ $obligation->isDue() ? 'Sudah Jatuh Tempo' : 'Belum Jatuh Tempo' }}</dd>
    @endforeach
</dl>
