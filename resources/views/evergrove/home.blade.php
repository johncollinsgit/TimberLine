@extends('evergrove.layout')

@section('content')
    <section class="hero" id="home">
        <div class="wrap">
            <h1>We build websites<br><em>that grow with you.</em></h1>
            <p>Work directly with John to turn more visits into bookings, orders or quote requests. We also create videos, 3D models and custom software.</p>
        </div>
    </section>
    <div class="wrap">
        <div id="services" class="row">
            <h2>What brings you by?</h2>
            <button class="plain" id="help">Help me choose</button>
        </div>
        <div class="paths">
            @foreach(config('evergrove_site.cards') as $key => $card)
                <a class="tile {{ $key }}" href="/services/{{ $key }}">
                    <img src="{{ $card['pic'] }}" alt="">
                    <div class="copy">
                        <h3 class="title">
                            <span class="wide-copy">{{ $card['short'] }}</span>
                            <span class="phone-copy">{{ $card['phone']['title'] }}</span>
                        </h3>
                        <p><span class="wide-copy">{{ $card['line'] }}</span><span class="phone-copy">{{ $card['phone']['summary'] }}</span></p>
                        <span class="plain"><span class="wide-copy">{{ $card['go'] }}</span><span class="phone-copy">{{ $card['phone']['action'] }}</span></span>
                    </div>
                </a>
            @endforeach
        </div>
    </div>
    @include('evergrove.partials.gallery', ['galleryId' => 'work'])
    <section class="wrap" id="pricing" aria-label="Everbranch pricing">
        <div class="eg-pricing-card">
            <div><h2>Everbranch Simple</h2><p>{{ config('product_surfaces.public_offer.summary') }}</p></div>
            <a class="plain" href="/services/pricing">All service pricing</a>
        </div>
    </section>
@endsection
