@extends('marketplace.layout')
@section('title', $listing->title)
@push('head') @vite('resources/js/marketplace-map.js') @endpush
@section('content')
<div class="page-shell"><a class="back-link" href="/shop">Back to shopping</a><div class="product-detail"><div class="product-gallery" data-product-photos>@foreach($listing->images ?? [] as $image)<img src="{{ $image }}" alt="{{ $listing->title }}{{ $loop->first ? '' : ', detail '.$loop->iteration }}" @if(!$loop->first) loading="lazy" @endif>@endforeach</div><div class="product-details"><span class="eyebrow">{{ $listing->category }}@if(filled($listing->maker->city)) · {{ $listing->maker->city }}, SC @endif</span><h1>{{ $listing->title }}</h1>@if($listing->variant_label)<p>{{ $listing->variant_label }}</p>@endif<div class="detail-price">${{ number_format($listing->price_cents/100,2) }}</div><p class="preserve-lines">{{ $listing->description }}</p><a class="maker-byline" href="/makers/{{ $listing->maker->slug }}">Made by {{ $listing->maker->name }}</a>
@include('marketplace.partials.product-preferences')
@include('marketplace.pickup.product')
@include('marketplace.partials.bring-to-market', ['requestMaker'=>$listing->maker, 'requestShopper'=>$identity, 'requestItem'=>'listing:'.$listing->id])
</div></div></div>
@if($people->isNotEmpty())<div class="page-shell">@include('marketplace.partials.maker-people')</div>@endif
<div class="page-shell">@include('marketplace.partials.product-market-map', ['maker' => $listing->maker])</div>
@endsection
