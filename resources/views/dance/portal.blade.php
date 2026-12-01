@extends('dance.layout')

@section('title', $portal === 'studio' ? 'Studio management' : 'Family registration')

@push('head')
    @viteReactRefresh
    @vite(['resources/css/dance-portal.css', 'resources/js/dance/portal.tsx'])
@endpush

@section('content')
    @php
        $selection = request()->query('program');
        $session = request()->query('session');
        $portalData = [
            'portal' => $portal,
            'email' => auth()->user()?->email ?? '',
            'programId' => is_string($selection) ? $selection : '',
            'sessionId' => is_string($session) ? $session : '',
            'programs' => \App\Services\Dance\DanceCatalog::programs(),
            'sessions' => \App\Services\Dance\DanceCatalog::sessions(),
        ];
    @endphp
    <div id="dance-portal" data-bootstrap="{{ json_encode($portalData, JSON_THROW_ON_ERROR) }}">
        <p class="dance-loading" role="status">Loading the {{ $portal === 'studio' ? 'studio roster' : 'family portal' }}…</p>
        <noscript>Turn on JavaScript to use dance registration.</noscript>
    </div>
@endsection
