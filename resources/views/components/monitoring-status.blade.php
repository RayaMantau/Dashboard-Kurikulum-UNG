@props(['cycle' => null])
@php($schedule = app(\App\Services\Curriculum\MonevProgressService::class)->publicSchedule($cycle))
<span class="monitoring-status monitoring-{{ $schedule['state'] }}">{{ $schedule['label'] }}</span>
@if($schedule['minor'])
    <small class="table-support">Minor: {{ $schedule['minor']->locale('id')->translatedFormat('j F Y') }}</small>
@endif
@if($schedule['reconstruction'])
    <small class="table-support">Rekonstruksi: {{ $schedule['reconstruction']->locale('id')->translatedFormat('j F Y') }}</small>
@endif
