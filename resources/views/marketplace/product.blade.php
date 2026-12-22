@extends('marketplace.layout')
@section('title', $listing->title)
@section('public-share')
    @include('marketplace.partials.share-preview', ['share' => [
        'title' => $listing->title.(filled($listing->variant_label) ? ' · '.$listing->variant_label : ''),
        'description' => filled($listing->description) ? $listing->description : 'From '.$listing->maker->name.'.',
        'url' => route('marketplace.public.product', $listing->slug),
        'images' => $listing->images ?? [],
    ]])
@endsection
@section('content')
<article class="market-shop shop-good">
    <nav aria-label="Product navigation" class="shop-good-path">
        @include('marketplace.partials.repeat-return')
        <a href="{{ route('marketplace.public.shop') }}" data-shop-origin>Shop</a><span aria-hidden="true">/</span>
        <a href="{{ route('marketplace.public.maker', $listing->maker->slug) }}">{{ $listing->maker->name }}</a>
    </nav>
    <div class="shop-good-intro">
        <div class="product-gallery" data-product-photos>
            @foreach($listing->images ?? [] as $image)
                <img class="shop-good-photo" src="{{ $image }}" alt="{{ $listing->title }}{{ $loop->first ? '' : ', detail '.$loop->iteration }}" @if(!$loop->first) loading="lazy" @endif>
            @endforeach
        </div>
        <div class="shop-good-summary">
            <div class="shop-good-title">
                <h1>{{ $listing->title }}</h1>
                <p class="detail-price">${{ number_format($listing->price_cents / 100, 2) }}</p>
            </div>
            @if($listing->variant_label)<p>{{ $listing->variant_label }}</p>@endif
            @if($inviteOnly)
                @include('marketplace.partials.pickup-invitation')
            @else
                @include('marketplace.pickup.product')
            @endif
            @if(filled($listing->description) && trim($listing->description) !== $listing->title)
                <p class="preserve-lines">{{ $listing->description }}</p>
            @endif
            @include('marketplace.partials.product-preferences')
            @include('marketplace.partials.bring-to-market', ['requestMaker' => $listing->maker, 'requestShopper' => $identity, 'requestItem' => 'listing:'.$listing->id])
            @include('marketplace.partials.product-links', ['maker' => $listing->maker])
        </div>
    </div>
    @include('marketplace.reviews.product', ['signedIn' => !empty($identity)])
    @include('marketplace.partials.maker-people')
    @include('marketplace.partials.product-market-map', ['maker' => $listing->maker])
</article>
@endsection
