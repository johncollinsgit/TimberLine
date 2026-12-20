@extends('marketplace.layout')
@section('title', $row->title)
@section('content')
<article @class(['page-shell narrow', 'hosted-product' => $canShopPay]) data-store-product="{{ $row->id }}">
    @if($canShopPay && filled($row->snapshot['photo'] ?? null))
        <img class="hosted-product-photo" src="{{ $row->snapshot['photo'] }}" alt="{{ $row->title }}" width="580" height="580">
    @endif
    <div class="hosted-product-details">
        <div class="hosted-product-maker">
            <a class="text-link" href="{{ route('marketplace.public.maker', $row->maker->slug) }}">{{ $row->maker->name }}</a>
            @if($viewer)
                <form action="{{ route('marketplace.public.selected-catalog.save', $row->id) }}" method="post">@csrf
                    <input type="hidden" name="selected" value="{{ $saved ? 0 : 1 }}">
                    <button class="hosted-product-save" aria-pressed="{{ $saved ? 'true' : 'false' }}" aria-label="{{ $saved ? 'Remove from favorites' : 'Save product' }}">
                        <svg aria-hidden="true" width="18" height="20" viewBox="0 0 18 20" fill="{{ $saved ? 'currentColor' : 'none' }}" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"><path d="M3 2h12v16l-6-4.5L3 18z"/></svg>
                        {{ $saved ? 'Saved' : 'Save' }}
                    </button>
                </form>
            @else
                <a class="hosted-product-save" href="{{ route('marketplace.public.account') }}">Sign in to save</a>
            @endif
        </div>
        <h1>{{ $row->title }}</h1>
        @if(!$canShopPay && filled($row->snapshot['photo'] ?? null))
            <img class="store-preview-photo" src="{{ $row->snapshot['photo'] }}" alt="{{ $row->title }}" width="580" height="580">
        @endif
        <p data-store-price>@if($options->count() <= 1 && filled($row->snapshot['option'] ?? null) && $row->snapshot['option'] !== 'Default Title'){{ $row->snapshot['option'] }} · @endif<strong>${{ number_format($row->snapshot['price_cents'] / 100, 2) }}</strong></p>
        @if($options->count() > 1)
            <fieldset class="store-product-options">
                <legend>Options</legend>
                <div>
                    @foreach($options as $option)
                        @php($label = filled($option->snapshot['option'] ?? null) && $option->snapshot['option'] !== 'Default Title' ? $option->snapshot['option'] : 'Option '.$loop->iteration)
                        @if($option->snapshot['available'] ?? false)
                            <a href="{{ route('marketplace.public.selected-catalog.visit', $option->id) }}"
                                data-store-option="{{ $option->id }}" @if($option->is($row)) aria-current="true" @endif>{{ $label }}</a>
                        @else
                            <span aria-disabled="true">{{ $label }} · Sold out</span>
                        @endif
                    @endforeach
                </div>
            </fieldset>
        @endif
        <p class="sr-only" data-store-option-status role="status"></p>
        @if($canBuy)
            @if(app()->environment('review'))
                <p class="fine-print"><strong>Development store. Use Shopify test payment details.</strong></p>
            @endif
            <form method="post" action="{{ route('marketplace.public.channel.checkout', $row->id) }}" @class(['hosted-pay-options' => $canShopPay])>@csrf
                <input type="hidden" name="key" value="{{ (string) Str::uuid() }}">
                <div class="hosted-product-pick">
                    <label>Quantity<input type="number" inputmode="numeric" min="1" max="99" name="quantity" value="1" required></label>
                    <button class="button" formaction="{{ route('marketplace.public.channel.bag.add', $row->id) }}">Add to bag</button>
                </div>
                @if($canShopPay)
                    @include('marketplace.partials.hosted-shop-pay')
                @endif
                <button class="{{ $canShopPay ? 'hosted-pay-other' : 'button secondary' }}">{{ $canShopPay ? 'Other payment methods' : 'Continue to Shopify checkout' }}</button>
                <p class="fine-print">{{ $row->maker->name }} handles delivery and returns.</p>
            </form>
        @else<p>Preview this find and save it to your favorites.</p>@endif
    </div>
</article>
@endsection
