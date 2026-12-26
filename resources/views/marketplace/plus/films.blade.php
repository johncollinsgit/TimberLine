@extends('marketplace.layout')
@section('title', 'Maker Plus films')
@push('head')
    <meta name="robots" content="noindex,nofollow,noarchive">
    @vite('resources/js/marketplace-plus-films.js')
@endpush
@section('content')
<section class="plus-library" aria-labelledby="plus-title">
    <div class="plus-screen">
        <div class="plus-tape" data-plus-feed role="region" aria-label="Maker Plus films. Scroll to change films." tabindex="0">
            @foreach($films as $film)
                <article aria-label="{{ $film['title'] }}" data-plus-slide>
                    <video controls muted playsinline preload="none" aria-label="{{ $film['title'] }}"
                        controlslist="nodownload" disablepictureinpicture
                        poster="{{ route('marketplace.public.plus.asset', [$film['id'], 'poster']) }}"
                        src="{{ route('marketplace.public.plus.asset', [$film['id'], 'video']) }}">
                        <track kind="captions" srclang="en" label="English" src="{{ route('marketplace.public.plus.asset', [$film['id'], 'captions']) }}">
                    </video>
                </article>
            @endforeach
        </div>
    </div>
    <div class="plus-companion">
        <p class="craft-kicker">Private screening</p>
        <h1 id="plus-title">Maker Plus</h1>
        <div class="plus-navigator" aria-label="Film controls" role="group">
            <button type="button" data-plus-step="-1" aria-label="Previous film" disabled>↑</button>
            <span data-plus-count aria-live="polite">1 of {{ count($films) }}</span>
            <button type="button" data-plus-step="1" aria-label="Next film">↓</button>
        </div>
        <button class="plus-sound" type="button" data-plus-sound aria-pressed="false" aria-label="Sound" hidden>Sound off</button>
        @foreach($films as $film)
            <div data-plus-copy @if(!$loop->first) hidden @endif>
                <h2>{{ $film['title'] }}</h2>
                <p class="plus-length">{{ gmdate('i:s', (int) round($film['duration'])) }} · Scroll for the next film</p>
                <details><summary>About this film</summary><p>{{ $film['caption'] }}</p></details>
            </div>
        @endforeach
        <section class="plus-action" aria-labelledby="plus-monday">
            <h2 id="plus-monday">Market Monday</h2>
            <p>Shoppers who opt in get a weekly email with confirmed market dates from makers they choose.</p>
            @unless($digestReady)
                <p>Weekly email delivery hasn’t started yet.</p>
            @endunless
            @include('marketplace.plus.benefits')
            @foreach($shops as $shop)
                @if(in_array($shop->id, $activeIds, true) && (!$trials->has($shop->id) || now()->gte($trials[$shop->id])))
                    <p>{{ $shop->name }} · Maker Plus active</p>
                @elseif($trials->has($shop->id))
                    <p><strong>{{ $shop->name }}</strong> · Your trial {{ now()->lt($trials[$shop->id]) ? 'ends' : 'ended' }} {{ \Illuminate\Support\Carbon::parse($trials[$shop->id])->format('M j, Y') }}.</p>
                @else
                    @include('marketplace.plus.invitation', ['pending'=>$requested->has($shop->id)])
                @endif
                <a class="text-link" href="{{ route('marketplace.public.plus.workspace', $shop->id) }}">{{ $shop->name }} · Open Maker Plus</a>
            @endforeach
            @if($organizes)
                <p>Organizing a market? Ask approved shop owners to open <strong>Promote your shop</strong> to start their own free trial.</p>
                <a class="text-link" href="{{ route('marketplace.public.organizer.dashboard') }}">Market dashboard</a>
            @endif
        </section>
    </div>
</section>
@endsection
