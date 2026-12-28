@extends('marketplace.layout')
@section('title', 'Connect your Shopify store')
@push('head') @vite('resources/js/marketplace-account.js') @endpush
@section('content')
<section class="page-shell narrow ms-link shopify-signup">
    <header>
        <h1>Connect Shopify</h1>
        <p>{{ $domain }}</p>
    </header>
    @if(!$identity)
        @if(session('mm_shopify_signin.expires', 0) > now()->timestamp)
            <form method="post" action="{{ route('marketplace.public.channel.login', $handle) }}" data-shopify-login hidden>
                @csrf
                <input type="hidden" name="proof" autocomplete="off">
                <p>First time? Confirm your Shopify email once, then choose what to import.</p>
                <button class="button secondary" type="submit" aria-label="Sign in with Shopify">@include('marketplace.partials.shopify-label', ['verb' => 'Sign in with'])</button>
            </form>
        @endif
        <p data-shopify-alternative>Sign in to {{ \App\Services\Marketplace\MarketplaceBrand::name() }} to choose your maker page.</p>
        <a class="button" href="{{ route('marketplace.public.account', ['role' => 'maker']) }}">Sign in</a>
        <a class="text-link" href="{{ route('marketplace.public.join', ['role' => 'maker']) }}">Create a maker account</a>
    @elseif($shops->isEmpty())
        <a class="button" href="{{ route('marketplace.public.sell') }}">Create your maker profile</a>
    @else
        @foreach($shops as $shop)
            @if(in_array($shop->status, ['pending', 'approved'], true))
                <form class="panel stack" method="post" action="{{ route('marketplace.public.channel.authorize', $handle) }}">@csrf
                    <h2>{{ $shop->name }}</h2>
                    <input type="hidden" name="maker_id" value="{{ $shop->id }}">
                    @if($shop->status === 'pending')
                        <p>Track stock privately. Share after approval.</p>
                    @else
                        <p>Linking lets you share products you publish to {{ \App\Services\Marketplace\MarketplaceBrand::name() }}. Paid checkout requires a separate fee agreement.</p>
                    @endif
                    @include('marketplace.partials.channel-consent')
                    <button class="button" name="accept" value="1">Link {{ $shop->name }} in Shopify</button>
                </form>
            @else
                <p>{{ $shop->name }} · {{ ucfirst($shop->status) }}. You can connect once your maker profile is approved.</p>
                <a class="text-link" href="{{ route('marketplace.public.maker.dashboard', $shop->id) }}">Open maker workspace</a>
            @endif
        @endforeach
    @endif
</section>
@endsection
