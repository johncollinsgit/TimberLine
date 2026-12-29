@extends('marketplace.layout')
@section('title', $listing->title ?: 'Untitled product')
@unless(isset($previewBack))
@section('public-share')
    @include('marketplace.partials.share-preview', ['share' => [
        'title' => $listing->title.(filled($listing->variant_label) ? ' · '.$listing->variant_label : ''),
        'description' => filled($listing->description) ? $listing->description : 'From '.$listing->maker->name.'.',
        'url' => route('marketplace.public.product', $listing->slug),
        'images' => $listing->images ?? [],
    ]])
@endsection
@endunless
@section('content')
@php($productPreview = isset($previewBack))
@php($productPhotos = $productPreview ? $listing->editorImages() : ($listing->images ?? []))
<article class="market-shop shop-good">
    @if($productPreview)
        <div class="shop-good-preview">
            <div><strong>Private preview</strong><small>{{ $listing->maker->name }}@if($listing->status === 'pending') · In review @elseif($listing->status === 'draft') · Draft @endif</small></div>
            <a class="button secondary compact" href="{{ $previewBack }}">{{ isset($previewOptions) ? 'Back to shop' : 'Back to product' }}</a>
        </div>
    @else
        <nav aria-label="Product navigation" class="shop-good-path">
            @include('marketplace.partials.repeat-return')
            <a href="{{ route('marketplace.public.shop') }}" data-shop-origin>Shop</a><span aria-hidden="true">/</span>
            <a href="{{ route('marketplace.public.maker', $listing->maker->slug) }}">{{ $listing->maker->name }}</a>
        </nav>
    @endif
    <div class="shop-good-intro">
        <div class="product-gallery" data-product-photos @if($productPreview)data-private-gallery @endif>
            @forelse($productPhotos as $image)
                <img class="shop-good-photo" src="{{ $image }}" alt="{{ $listing->title ?: 'Untitled product' }}{{ $loop->first ? '' : ', detail '.$loop->iteration }}" @if(!$loop->first) loading="lazy" @endif>
            @empty
                @if($productPreview)<p class="shop-good-no-photo">No product photos yet.</p>@endif
            @endforelse
            @if(count($productPhotos) > 1)
                <button type="button" class="product-gallery-open" data-product-open-gallery aria-haspopup="dialog" hidden>{{ count($productPhotos) }} photos</button>
            @endif
        </div>
        <div class="shop-good-summary">
            <div class="shop-good-title">
                <h1>{{ $listing->title ?: 'Untitled product' }}</h1>
                @if($productPreview && $listing->status === 'draft' && $listing->price_cents === 0)
                    <p class="detail-price">Price not set</p>
                @else
                    <p class="detail-price">${{ number_format($listing->price_cents / 100, 2) }}</p>
                @endif
            </div>
            @if($productPreview && isset($previewOptions) && $previewOptions->count() > 1)
                <nav class="maker-preview-actions" aria-label="Product options">
                    @foreach($previewOptions as $option)
                        <a class="button compact {{ $option->id === $listing->id ? '' : 'secondary' }}"
                            @if($option->id === $listing->id) aria-current="true" @endif
                            href="{{ route('marketplace.public.maker.product-preview', [$listing->maker_id, $option->id, 'from'=>'shop', 'page'=>max(1, request()->integer('page'))]) }}">{{ $option->variant_label }}</a>
                    @endforeach
                </nav>
            @elseif(!$productPreview && isset($publicOptions) && $publicOptions->count() > 1)
                <nav class="maker-preview-actions" aria-label="Product options">
                    @foreach($publicOptions as $option)
                        <a class="button compact {{ $option->is($listing) ? '' : 'secondary' }}"
                            @if($option->is($listing)) aria-current="true" @endif
                            href="{{ route('marketplace.public.product', $option->slug) }}">{{ $option->variant_label }} · {{ '$'.number_format($option->price_cents / 100, 2) }}</a>
                    @endforeach
                </nav>
            @elseif(filled($listing->variant_label))<p>{{ $listing->variant_label }}</p>@endif
            @unless($productPreview)
                @include('marketplace.reviews.summary')
                @if($inviteOnly)
                    @include('marketplace.partials.pickup-invitation')
                @else
                    @include('marketplace.pickup.product')
                @endif
                @include('marketplace.partials.bring-to-market', ['requestMaker' => $listing->maker, 'requestShopper' => $identity, 'requestItem' => 'listing:'.$listing->id])
            @endunless
            @if(filled($listing->description) && trim($listing->description) !== $listing->title)
                <p class="preserve-lines">{{ $listing->description }}</p>
            @endif
            @unless($productPreview)
                @include('marketplace.partials.product-preferences')
                @include('marketplace.partials.product-question', ['requestMaker' => $listing->maker, 'requestShopper' => $identity, 'requestItem' => 'listing:'.$listing->id])
                @include('marketplace.partials.product-links', ['maker' => $listing->maker])
            @endunless
        </div>
    </div>
    @unless($productPreview)
        @include('marketplace.reviews.product', ['signedIn' => !empty($identity)])
        @include('marketplace.partials.maker-people')
        @include('marketplace.partials.product-market-map', ['maker' => $listing->maker])
    @endunless
</article>
@endsection
