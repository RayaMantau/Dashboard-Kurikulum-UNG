<form method="POST" action="{{ route('internal.monev-cycles.resolve', $studyProgram) }}" class="management-filters">
    @csrf
    <div class="form-field">
        <label for="anchor_curriculum_id">Kurikulum Pembuka Siklus</label>
        <select id="anchor_curriculum_id" name="anchor_curriculum_id" required>
            <option value="">Pilih bukti kurikulum</option>
            @foreach($anchors as $anchor)
                <option value="{{ $anchor->id }}" @selected((string) (is_scalar(old('anchor_curriculum_id')) ? old('anchor_curriculum_id') : '') === (string) $anchor->id)>
                    {{ $anchor->name }} &middot; Versi {{ $anchor->version_number }} &middot; SK {{ $anchor->ratified_at?->format('d/m/Y') }}
                </option>
            @endforeach
        </select>
        @error('anchor_curriculum_id')<p class="field-error" role="alert">{{ $message }}</p>@enderror
    </div>
    <div class="form-field">
        <label for="ratified_on">Tanggal Pengesahan pada SK</label>
        <input id="ratified_on" name="ratified_on" type="date" value="{{ is_string(old('ratified_on')) ? old('ratified_on') : '' }}" required>
        @error('ratified_on')<p class="field-error" role="alert">{{ $message }}</p>@enderror
    </div>
    <div class="form-field">
        <label for="reason">Alasan Resolusi</label>
        <textarea id="reason" name="reason" maxlength="10000" required>{{ is_string(old('reason')) ? old('reason') : '' }}</textarea>
        @error('reason')<p class="field-error" role="alert">{{ $message }}</p>@enderror
    </div>
    <label><input type="checkbox" name="confirmed" value="1" @checked(old('confirmed')) required> Saya mengonfirmasi bahwa SK dan riwayat publikasi menetapkan kurikulum ini sebagai pembuka siklus.</label>
    @error('confirmed')<p class="field-error" role="alert">{{ $message }}</p>@enderror
    <button type="submit" class="primary-button action-button">Tetapkan Siklus Monev</button>
</form>
<ul>
    @foreach($anchors as $anchor)
        <li><a href="{{ route('university-admin.publications.show', $anchor) }}">Periksa Bukti {{ $anchor->name }} (Versi {{ $anchor->version_number }})</a></li>
    @endforeach
</ul>
