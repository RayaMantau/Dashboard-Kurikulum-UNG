<div class="form-field">
    <label for="monev">Progres Monev</label>
    <select name="monev" id="monev">
        <option value="">Semua Progres</option>
        @foreach(\App\Services\Curriculum\MonevProgressService::FILTERS as $value => $label)
            <option value="{{ $value }}" @selected(($filters['monev'] ?? '') === $value)>{{ $label }}</option>
        @endforeach
    </select>
</div>
