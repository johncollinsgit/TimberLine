@extends('marketplace.layout')
@section('title', $listing->title)
@push('head') @vite('resources/js/marketplace-map.js') @endpush
@section('content')
<div class="page-shell"><a class="back-link" href="/shop">Back to shopping</a><div class="product-detail"><div class="product-gallery" data-product-photos>@foreach($listing->images ?? [] as $image)<img src="{{ $image }}" alt="{{ $listing->title }}{{ $loop->first ? '' : ', detail '.$loop->iteration }}" @if(!$loop->first) loading="lazy" @endif>@endforeach</div><div class="product-details"><span class="eyebrow">{{ $listing->category }}@if(filled($listing->maker->city)) · {{ $listing->maker->city }}, SC @endif</span><h1>{{ $listing->title }}</h1>@if($listing->variant_label)<p>{{ $listing->variant_label }}</p>@endif<div class="detail-price">${{ number_format($listing->price_cents/100,2) }}</div><p class="preserve-lines">{{ $listing->description }}</p><a class="maker-byline" href="/makers/{{ $listing->maker->slug }}">Made by {{ $listing->maker->name }}</a>
@include('marketplace.partials.product-preferences')
@if(filled($listing->lead_time))<p><strong>Maker’s estimate</strong> · {{ $listing->lead_time }}</p>@endif
@include('marketplace.pickup.product')
@if($canPurchase && (($canShip ?? $listing->shipping) || $locations->isNotEmpty()))<form action="/cart/add" method="post" class="stack">@csrf<input type="hidden" name="listing_id" value="{{ $listing->id }}"><label>Get it your way<select name="group" required>@if(($canShip ?? $listing->shipping))<option value="shipping">Ship to my door · US delivery</option>@endif @foreach($locations as $location)<option value="pickup:{{ $location->id }}">Pick up at {{ $location->name }}</option>@endforeach</select></label><label>Quantity<input name="quantity" type="number" value="1" min="1" max="99" required></label><button class="button wide">Add to your bag @include('marketplace.partials.icon', ['name'=>'bag'])</button></form>
    <p class="fine-print">Your checkout shows any shipping and taxes for the delivery option you choose.</p>
    <details><summary>Shipping, pickup & returns</summary><p>Items with different delivery methods or pickup locations have separate checkouts.</p><p><a href="/policies/shipping">Shipping & pickup policy</a> · <a href="/policies/return">Return policy</a></p></details>
@elseif(empty($eventChoices))
    <p>Online ordering is unavailable for this product. You can save it to your favorites.</p>
@endif
@include('marketplace.partials.bring-to-market', ['requestMaker'=>$listing->maker, 'requestShopper'=>$identity, 'requestItem'=>'listing:'.$listing->id])
</div></div></div>
@if($people->isNotEmpty())<div class="page-shell">@include('marketplace.partials.maker-people')</div>@endif
<div class="page-shell">@include('marketplace.partials.product-market-map', ['maker' => $listing->maker])</div>
@endsection
