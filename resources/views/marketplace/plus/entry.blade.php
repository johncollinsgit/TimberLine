@extends('marketplace.layout')
@section('title', 'Maker Plus')
@push('head')
    <link rel="stylesheet" href="/images/marketplace/basket/maker-plus.css?v=4">
@endpush
@section('content')
<div class="page-shell mplus">
    <section class="mplus-offer" aria-labelledby="plus-title">
        <div class="mplus-photo"><img src="/images/marketplace/welcome/market.webp" alt="" fetchpriority="high">
            <span class="mplus-badge">@include('marketplace.partials.maker-glyph', ['glyph'=>'star']) Maker Plus</span>
        </div>
        <div class="mplus-copy">
            @if($shops->isNotEmpty())
                <h1 id="plus-title">Choose your shop</h1>
                @foreach($shops as $shop)
                    <a class="mplus-choice" href="{{ route('marketplace.public.plus.workspace', $shop->id) }}">
                        <div>
                            <strong>{{ $shop->name }}</strong>
                            @if($shop->status === 'suspended')<small>Billing only</small>@endif
                            @if($shop->city)<small>{{ $shop->city }}</small>@endif
                        </div>
                        <span class="sr-only">Open Maker Plus</span>
                        @include('marketplace.partials.maker-glyph', ['glyph'=>'next'])
                    </a>
                @endforeach
            @else
                @include('marketplace.plus.offer')
                @if(!$signedIn)
                    <form class="mplus-start" method="post" action="{{ route('marketplace.public.plus.sign-in') }}">
                        @csrf
                        <button class="button" type="submit">Sign in as a maker</button>
                    </form>
                    <div class="mplus-links"><a href="{{ url('/join/maker') }}">Start a free shop</a></div>
                @elseif($pending)
                    <a class="button mplus-start" href="{{ route('marketplace.public.sell') }}">Review shop setup</a>
                    <p class="mplus-hint">Sign in again to verify your account and use Plus during review.</p>
                @else
                    <a class="button mplus-start" href="{{ route('marketplace.public.sell') }}">Open a free shop</a>
                @endif
                @unless($pending)
                    <p class="mplus-hint">Optional. Start before shop approval. Cancel anytime.</p>
                @endunless
            @endif
        </div>
    </section>
    @if($shops->isEmpty())
        @include('marketplace.plus.included')
    @endif
</div>
@endsection
