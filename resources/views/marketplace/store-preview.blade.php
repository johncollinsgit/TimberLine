@extends('marketplace.layout')
@section('title', $row->title)
@section('content')
<a class="hosted-watch-back" data-shop-origin hidden href="{{ route('marketplace.public.shop') }}">Shop</a>
<article class="page-shell narrow hosted-product store-selection" data-store-product="{{ $row->id }}">
    @if($gallery)
        <div class="store-gallery" data-store-gallery role="group" aria-label="Product photos">
            <div class="store-slides" data-store-slides>
                @foreach($gallery as $photo)
                    <a href="{{ $photo['src'] }}" data-photo-group="store-product" data-photo-title="{{ $row->title }}"
                        data-option-label="{{ $photo['option'] }}" aria-haspopup="dialog" draggable="false">
                        <img class="hosted-product-photo store-preview-photo" src="{{ $photo['src'] }}" alt="{{ $photo['alt'] }}"
                            width="580" height="580" draggable="false" @if(!$loop->first) loading="lazy" @endif>
                    </a>
                @endforeach
            </div>
            @if(count($gallery) > 1)
                <div class="store-photo-controls" hidden>
                    @foreach(['Previous', 'Next'] as $direction)
                        <button type="button" aria-label="{{ $direction }} photo" data-photo-step="{{ $loop->first ? -1 : 1 }}">
                            <svg width="26" height="26" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round">
                                <path d="{{ $loop->first ? 'm15 5-7 7 7 7' : 'm9 5 7 7-7 7' }}"/>
                            </svg>
                        </button>
                    @endforeach
                    <span class="store-photo-count" role="status" aria-atomic="true"></span>
                </div>
            @endif
        </div>
    @endif
    <div class="hosted-product-details">
        <div class="hosted-product-maker" id="product-actions" data-item="store-{{ $row->id }}">
            <a class="text-link" href="{{ route('marketplace.public.maker', $row->maker->slug) }}">{{ $row->maker->name }}</a>
            @if($viewer)
                <form data-product-choice action="{{ route('marketplace.public.selected-catalog.save', $row->id) }}" method="post"
                    data-choice-login="{{ route('marketplace.public.account', ['role' => 'customer', 'return_store' => $row->id]) }}">@csrf
                    <input type="hidden" name="selected" value="{{ $saved ? 0 : 1 }}">
                    <button class="hosted-product-save" data-off="Save" data-on="Saved" data-label-off="Save product" data-label-on="Remove from favorites" aria-pressed="{{ $saved ? 'true' : 'false' }}" aria-label="{{ $saved ? 'Remove from favorites' : 'Save product' }}">
                        <svg aria-hidden="true" width="18" height="20" viewBox="0 0 18 20" fill="{{ $saved ? 'currentColor' : 'none' }}" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"><path d="M3 2h12v16l-6-4.5L3 18z"/></svg>
                        <span data-choice-label>{{ $saved ? 'Saved' : 'Save' }}</span>
                    </button>
                    <small role="status"></small>
                </form>
            @else
                <a class="hosted-product-save" data-item-login href="{{ route('marketplace.public.account', ['role'=>'customer', 'return_store'=>$row->id]) }}">Sign in to save</a>
            @endif
        </div>
        <div class="store-selection-title">
            <h1>{{ $row->title }}</h1>
            <p data-store-price><strong>${{ number_format($row->snapshot['price_cents'] / 100, 2) }}</strong></p>
        </div>
        @if($options->count() > 1)
            <div class="store-variant-field" data-store-variant-field hidden>
                <label for="store-option">Option</label>
                <select id="store-option" data-store-options>
                    @foreach($options as $option)
                        @php($available = $option->snapshot['available'] ?? false)
                        <option value="{{ $option->id }}" @selected($option->is($row)) @disabled(!$available)
                            @if($available) data-url="{{ route('marketplace.public.selected-catalog.visit', $option->id) }}" @endif>
                            {{ ($option->snapshot['option'] ?? null) === 'Default Title' ? 'Standard' : ($option->snapshot['option'] ?? 'Option '.$loop->iteration) }}{{ $available ? '' : ' · Sold out' }}
                        </option>
                    @endforeach
                </select>
            </div>
            <noscript>
                <div class="store-variant-links">
                    @foreach($options->filter(fn ($option) => $option->snapshot['available'] ?? false) as $option)
                        <a href="{{ route('marketplace.public.selected-catalog.visit', $option->id) }}" @if($option->is($row)) aria-current="true" @endif>{{ $option->snapshot['option'] ?? 'Option '.$loop->iteration }}</a>
                    @endforeach
                </div>
            </noscript>
        @elseif(filled($row->snapshot['option'] ?? null) && $row->snapshot['option'] !== 'Default Title')
            <small class="store-current-option">{{ $row->snapshot['option'] }}</small>
        @endif
        <p class="sr-only" data-store-option-status role="status"></p>
        @if($viewer)
            <div class="store-question">
                @include('marketplace.partials.product-question', ['requestMaker' => $row->maker, 'requestShopper' => $viewer, 'requestItem' => 'selection:'.$row->id, 'selectionId' => $row->id])
            </div>
        @endif
        @if($canBuy)
            @if(app()->environment('review'))
                <p class="fine-print"><strong>Development store. Use Shopify test payment details.</strong></p>
            @endif
            <form method="post" action="{{ route('marketplace.public.channel.checkout', $row->id) }}" @class(['store-selection-purchase', 'hosted-pay-options' => $canShopPay])>@csrf
                <input type="hidden" name="key" value="{{ (string) Str::uuid() }}">
                <div class="hosted-product-pick">
                    @php($quantity = $errors->has('wallet') ? min(99, max(1, (int) old('quantity', 1))) : 1)
                    <label>Quantity<input type="number" inputmode="numeric" min="1" max="99" name="quantity" value="{{ $quantity }}" required></label>
                    <button class="button" formaction="{{ route('marketplace.public.channel.bag.add', $row->id) }}">Add to bag</button>
                </div>
                @if($canShopPay)
                    @include('marketplace.partials.hosted-shop-pay')
                @endif
                <button class="store-checkout-link">{{ $canShopPay ? 'Other payment methods' : 'Continue to Shopify checkout' }}</button>
                <p class="fine-print">{{ $row->maker->name }} handles delivery and returns.</p>
            </form>
        @else
            <div class="store-preview-note">
                <small>Preview only · Checkout unavailable</small>
                @if(!$viewer && $row->maker->memberships()->where('active', true)->where('role', 'owner')->whereHas('identity', fn ($member) => $member->where('active', true))->exists())
                    <a class="button" href="{{ route('marketplace.public.account', ['role'=>'customer', 'return_store'=>$row->id]) }}">Sign in to ask about availability</a>
                @endif
                <a class="button secondary" href="{{ route('marketplace.public.maker', $row->maker->slug) }}">Visit {{ $row->maker->name }}</a>
                @if($viewer && $saved)
                    <a class="text-link" href="{{ route('marketplace.public.account.favorites', ['view'=>'saved']) }}">View saved items</a>
                @endif
            </div>
        @endif
    </div>
</article>
@endsection
