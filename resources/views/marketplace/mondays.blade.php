@extends('marketplace.layout')
@section('title','Market Mondays')
@push('head')
<style>
.mondays-page { width:min(1140px,94%); margin:clamp(18px,4vw,50px) auto 4rem; color:var(--ink) }
.mondays-page header { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:1rem; }
.mondays-page h1 { margin:0; font:650 clamp(2.3rem,6vw,4.3rem)/1.08 var(--market-display); letter-spacing:-.04em; }
.mondays-page h2 { font-size:clamp(1.35rem,3vw,2rem); margin:1.6rem 0 1rem; }
.mondays-page h3 { font-size:1.3rem; line-height:1.25; margin:.55rem 0; }
.mondays-page nav { display:flex; gap:.5rem 1.2rem; flex-wrap:wrap; border-bottom:1px solid var(--line); margin:1rem 0; }
.mondays-page nav a { display:flex; align-items:center; min-height:44px; }
.mondays-page nav [aria-current] { font-weight:650; box-shadow:inset 0 -3px var(--leaf); }
.monday-list { display:grid; grid-template-columns:repeat(auto-fill,minmax(min(285px,100%),1fr)); gap:16px; }
.monday-list article { padding:16px; background:white; border:1px solid var(--line); border-radius:14px; overflow-wrap:anywhere; min-width:0; }
.monday-list .monday-feature { background:#e2ecdf; }
.monday-list .monday-funded { background:#f9eed5; }
.monday-list p { line-height:1.5; margin:.6rem 0; }
.monday-list a.text-link { display:inline-flex; align-items:center; min-height:44px; }
.monday-list figure { margin:0 0 12px; }
</style>
@endpush
@section('content')
<div class="mondays-page">
    <header>
        <div><h1>Market Mondays</h1><p>The next seven days in Georgia and the Carolinas.</p></div>
        <a class="button" href="{{ route('marketplace.public.market-life') }}">Choose my weekly emails</a>
    </header>
    <nav aria-label="Filter by state">
        @foreach($areas as $code => $name)
            <a href="{{ route('marketplace.public.mondays', ['area' => $code]) }}" @if($area === $code) aria-current="page" @endif>{{ $name }}</a>
        @endforeach
    </nav>
    @if($features->isNotEmpty())
        <h2>Worth a stop</h2>
        <div class="monday-list">
            @foreach($features as $feature)
                <article class="{{ $feature->kind === 'editorial' ? 'monday-feature' : 'monday-funded' }}">
                    <strong>{{ $feature->label() }}</strong>
                    <h3>{{ $feature->title }}</h3>
                    <p>{{ $feature->description }}</p>
                    @if($feature->kind === 'perk')
                        <a class="text-link" href="{{ route('marketplace.public.market-life') }}">Check perk eligibility</a><br>
                    @endif
                    <a class="text-link" href="{{ route('marketplace.public.markets.show', $feature->market->slug) }}">{{ $feature->market->name }} →</a>
                </article>
            @endforeach
        </div>
    @endif
    <h2>This week’s markets</h2>
    <div class="monday-list">
        @forelse($markets as $market)
            <article>
                @include('marketplace.partials.event-cover', ['size' => 'card'])
                <small>{{ $market->dateLabel() }}</small>
                <h3>{{ $market->name }}</h3>
                <p>{{ $market->address }}</p>
                <a class="text-link" href="{{ route('marketplace.public.markets.show', $market->slug) }}">Market details →</a>
            </article>
        @empty
            <p>No published dates here in the next seven days. <a class="text-link" href="{{ route('marketplace.public.markets') }}">See the full calendar</a></p>
        @endforelse
    </div>
</div>
@endsection
