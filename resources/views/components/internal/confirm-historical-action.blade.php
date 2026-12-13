@props(['action', 'button', 'id', 'confirmation', 'danger' => false])

<form method="POST" action="{{ $action }}" class="management-form" data-pending-form>
    @csrf
    {{ $slot }}
    <div class="form-field">
        <label for="{{ $id }}-reason">Alasan</label>
        <textarea id="{{ $id }}-reason" name="reason" rows="3" maxlength="10000" required></textarea>
    </div>
    <label class="checkbox-label">
        <input type="checkbox" name="confirm" value="1" required> {{ $confirmation }}
    </label>
    <div class="form-actions">
        <button @class(['primary-button action-button', 'danger-button' => $danger]) type="submit">{{ $button }}</button>
    </div>
</form>
