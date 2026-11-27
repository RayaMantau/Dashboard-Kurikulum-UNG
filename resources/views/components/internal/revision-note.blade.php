@props(['curriculum'])
@if($curriculum->status === \App\Enums\CurriculumStatus::REVISION && $curriculum->latestRevision)
    <div class="revision-note" role="region" aria-label="Catatan Kaprodi" tabindex="0">
        <strong>Catatan Kaprodi</strong>
        <p>{{ $curriculum->latestRevision->notes }}</p>
        @if($curriculum->latestRevision->reviewed_at)<time datetime="{{ $curriculum->latestRevision->reviewed_at->toIso8601String() }}">{{ $curriculum->latestRevision->reviewed_at->format('d/m/Y H:i') }}</time>@endif
    </div>
@endif
