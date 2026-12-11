@extends('marketplace.layout')
@section('title', 'Connect your Shopify store')
@section('content')
<section class="page-shell narrow">
    <h1>Connect your Shopify store</h1>
    <p>Choose the maker profile that owns <strong>{{ $domain }}</strong>.</p>
    @if(!$identity)
        <a class="button" href="{{ route('marketplace.public.join', ['role' => 'maker']) }}">Create a maker account</a>
        <a class="text-link" href="{{ route('marketplace.public.account', ['role' => 'maker']) }}">Sign in</a>
    @elseif($shops->isEmpty())
        <a class="button" href="{{ route('marketplace.public.sell') }}">Create your maker profile</a>
    @else
        @foreach($shops as $shop)
            @if($shop->status === 'approved')
                <form class="panel stack" method="post" action="{{ route('marketplace.public.channel.authorize', $handle) }}">@csrf
                    <h2>{{ $shop->name }}</h2>
                    <input type="hidden" name="maker_id" value="{{ $shop->id }}">
                    <label class="check"><input type="checkbox" required name="accept" value="1"> I manage this maker profile and want to share products published to Markets &amp; Makers from {{ $domain }}.</label>
                    <p>You choose products in Shopify. Enabling paid checkout requires a separate fee agreement.</p>
                    <button class="button">Confirm in Shopify</button>
                </form>
            @else
                <p>{{ $shop->name }} · {{ ucfirst($shop->status) }}. You can connect once your maker profile is approved.</p>
                <a class="text-link" href="{{ route('marketplace.public.maker.dashboard', $shop->id) }}">Open maker workspace</a>
            @endif
        @endforeach
    @endif
</section>
@endsection
