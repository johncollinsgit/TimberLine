@extends('marketplace.layout')
@section('title', 'What makers say · Maker Plus')
@push('head')
    @vite(['resources/css/marketplace-maker-notes.css', 'resources/js/marketplace-maker-notes.js'])
@endpush
@section('content')
<div class="page-shell mn-page">
    <div class="mn-top">
        <a class="mn-back" href="{{ route('marketplace.public.plus.workspace', $maker->id) }}">@include('marketplace.partials.maker-glyph', ['glyph'=>'next']) Maker Plus</a>
        @if($hasPast)<a class="mn-button" href="{{ route('marketplace.public.plus.notes.mine', $maker->id) }}">Add a note</a>@endif
    </div>
    @if($event)
        @include('marketplace.plus.notes-detail')
    @else
        @if(\App\Services\Marketplace\MakerEventDirectory::inBeta($maker))
        <a class="mn-explore" href="{{ route('marketplace.public.plus.directory', $maker->id) }}">
            @include('marketplace.plus.tool-icon', ['icon'=>'markets'])
            <strong>Event directory</strong>
            @include('marketplace.partials.maker-glyph', ['glyph'=>'next'])
        </a>
        @endif
        <div class="mn-heading">
            <h1>What makers say</h1>
            <label hidden data-search-notes>@include('marketplace.partials.icon', ['name'=>'search'])
                <input type="search" placeholder="Market, town or maker" aria-label="Search market notes" autocomplete="off">
            </label>
        </div>
        <div class="mn-grid">
            @forelse($entries as $entry)
                @include('marketplace.plus.notes-card')
            @empty
                <p>No notes to show yet.</p>
            @endforelse
        </div>
        <p data-no-notes hidden role="status">No matching notes. Try another town or market.</p>
    @endif
</div>
@endsection
