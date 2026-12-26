@extends('marketplace.layout')
@section('title', 'Connect Shopify')
@section('content')
<div class="page-shell narrow shopify-signup">
    <h1>Connect Shopify</h1>
    <p>{{ $maker->name }} · {{ $maker->status === 'pending' ? 'Private preview' : 'Choose what to share' }}</p>
    @foreach($stores as $store)
        <section class="panel stack">
            <strong style="overflow-wrap:anywhere">{{ $store->payload['domain'] }}</strong>
            <a class="button" href="{{ route('marketplace.public.bring', ['id' => $maker->id, 'store' => $store->id]) }}">Choose products</a>
        </section>
    @endforeach
    @if($enabled && $stores->isEmpty())
        <form method="post" class="panel stack" action="{{ route('marketplace.public.channel.setup', $maker->id) }}">
            @csrf
            <label>Shopify store address
                <input name="store" required maxlength="100" autocapitalize="none" inputmode="url" spellcheck="false" placeholder="yourshop.myshopify.com" value="{{ old('store') }}">
            </label>
            @error('store')<small role="alert">{{ $message }}</small>@enderror
            <small>In Shopify, choose <strong>Connect my maker profile</strong>.</small>
            <button class="button">Continue to Shopify</button>
        </form>
    @elseif(!$enabled && $stores->isEmpty())
        <p class="notice">Shopify setup is paused. You can finish your application and connect later.</p>
    @endif
    @include('marketplace.applications.resume', ['maker' => $maker])
    <a class="button secondary" href="{{ route('marketplace.public.maker.dashboard', $maker->id) }}">Back to my shop</a>
</div>
@endsection
