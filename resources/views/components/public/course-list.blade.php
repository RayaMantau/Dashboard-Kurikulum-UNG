@props(['attachments', 'studyProgram'])

@if($attachments->isEmpty())
    <p class="public-empty">Belum ada mata kuliah pada semester ini.</p>
@else
    <ul class="public-course-list">
        @foreach($attachments as $attachment)
            @php($rpsParameters = \App\Services\Document\RpsAccess::available($attachment->rpsDocument) ? [$studyProgram->slug, $attachment->curriculum_id, $attachment, $attachment->rpsDocument] : null)
            <li>
                <div class="public-course-identity">
                    <span class="faculty-code">{{ $attachment->course_code }}</span>
                    @if($rpsParameters)
                        <strong><a href="{{ route('study-programs.curricula.rps.viewer', $rpsParameters) }}">{{ $attachment->course_name }}</a></strong>
                    @else
                        <strong>{{ $attachment->course_name }}</strong>
                    @endif
                </div>
                <div class="public-course-facts"><span>{{ $attachment->sks }} SKS</span><span class="public-badge public-badge-archive">{{ $attachment->course_type->label() }}</span></div>
                <x-public.rps-action :assignment="$attachment" :parameters="$rpsParameters" />
                @if(filled($attachment->prerequisite_notes))
                    <p class="public-course-prerequisite preserve-lines"><strong>Prasyarat:</strong> {{ $attachment->prerequisite_notes }}</p>
                @endif
            </li>
        @endforeach
    </ul>
@endif
