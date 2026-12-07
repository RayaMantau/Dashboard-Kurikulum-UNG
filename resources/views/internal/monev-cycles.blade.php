@extends('layouts.application')
@section('title', 'Siklus Monev')
@php($breadcrumbs = [['label' => 'Dashboard', 'url' => route('dashboard')], ['label' => 'Siklus Monev']])

@section('content')
    <header class="management-heading">
        <div>
            <h1>Siklus Monev</h1>
            <p>Program Studi {{ $studyProgram->name }}</p>
        </div>
    </header>
    <p>Pengingat otomatis sementara masih mengikuti tanggal pengesahan kurikulum aktif.</p>
    @if($unresolved)
        <section class="portal-card dashboard-section">
            <h2>Bukti Siklus Perlu Ditinjau</h2>
            <p>{{ $unresolved }} Hubungi LPMPP untuk meninjau bukti historis.</p>
        </section>
    @elseif($cycles->isEmpty())
        <p>Siklus tersedia setelah publikasi kurikulum awal dengan bukti pengesahan.</p>
    @endif
    @foreach($cycles as $cycle)
        <section class="portal-card dashboard-section">
            <h2>{{ $cycle->closed_at ? 'Siklus Terdahulu' : 'Siklus Aktif' }}</h2>
            @include('internal.monev-cycle-dates')
            @if($cycle->closed_at)
                <p>Ditutup {{ $cycle->closed_at->timezone(\App\Models\MonevObligation::TIMEZONE)->locale('id')->translatedFormat('j F Y') }}</p>
            @endif
        </section>
    @endforeach
@endsection
