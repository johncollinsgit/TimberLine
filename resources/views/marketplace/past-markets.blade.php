@extends('marketplace.layout')
@section('title', 'Find a past maker')
@push('head')
    <link rel="stylesheet" href="/images/marketplace/basket/market-profile.css">
    <link rel="stylesheet" href="/images/marketplace/basket/market-archive.css">
@endpush
@section('content')
<section class="page-shell past-makers maker-archive" data-maker-archive>
    <a class="archive-back" href="{{ route('marketplace.public.markets') }}"><span aria-hidden="true">←</span> Markets</a>
    <h1>Find a past maker</h1>
    <p class="past-scope">Past listings · Partial records, attendance unverified</p>
    @if($groups)
        <div class="archive-search" hidden>
            <div class="past-controls">
                <label>
                    <svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></svg>
                    <input type="search" autocomplete="off" maxlength="100" aria-label="Market, maker, town or product" placeholder="Market, maker, town or product">
                </label>
            </div>
            <div class="archive-picks" aria-label="Search by product">
                @foreach(['Pottery', 'Candles', 'Jewelry', 'Woodwork', 'Soap', 'Honey'] as $topic)
                    <button type="button" aria-pressed="false">{{ $topic }}</button>
                @endforeach
            </div>
            <p class="archive-status" role="status"></p>
        </div>
        <div class="archive-events">
            @foreach($groups as $group)
                <article class="archive-event" data-place="{{ $group['address'] }}">
                    <a class="archive-header" href="{{ $group['url'] }}#past-makers">
                        <span><strong>{{ $group['name'] }}</strong><small>{{ $group['when'] }}</small></span>
                        <span class="archive-tally">{{ count($group['makers']) }} {{ Str::plural('maker', count($group['makers'])) }}</span>
                        <span aria-hidden="true">→</span>
                    </a>
                    <div class="archive-matches" hidden></div>
                    <script type="application/json">@json($group['makers'])</script>
                </article>
            @endforeach
        </div>
        <div class="past-none" hidden><p>No past listings match.</p><button type="button">Clear search</button></div>
        <script type="module" src="/images/marketplace/basket/market-archive.js"></script>
    @else
        <p>No past listings available.</p>
    @endif
</section>
@endsection
