@extends('marketplace.layout')
@section('title', 'Shop again')
@push('head')
    @vite('resources/js/marketplace-shop-again.js')
@endpush
@section('content')
@php
    $selectable = $items->filter(fn ($item) => !empty($item['options']));
    // A single unavailable choice already has an instruction beside its controls.
    $priorGroup = $review[$items->keys()->first()]['group'] ?? null;
    $inlineChange = $items->count() === 1 && $review !== null && !isset($items->first()['options'][$priorGroup]);
@endphp
<div class="shop-again">
    <header>
        <div><h1>Shop again</h1><small>From order {{ $order->number }}</small></div>
        <a href="{{ route('marketplace.public.account.order', $order->id) }}" class="button secondary">View order</a>
    </header>
    @if($errors->repeat->any() && !$inlineChange)
        <p class="repeat-change" role="alert">{{ $errors->repeat->first() }}</p>
    @endif
    @unless($ready)<p class="notice">Checkout is paused. You can still visit the shops below.</p>@endunless
    <p class="repeat-resumed" data-repeat-resumed role="status" hidden>Choices restored. Review today’s prices and delivery.</p>
    <form action="{{ route('marketplace.public.account.shop-again', $order->id) }}" method="post" autocomplete="off"
        data-shop-again data-repeat-draft="{{ $draftKey }}" data-repeat-owner="{{ $draftOwner }}" @if($review !== null) data-repeat-revised @endif>
        @csrf
        <input type="hidden" name="attempt" value="{{ $attempt }}">
        @if($openCheckout)
            <div class="repeat-open">
                <p><strong>Checkout in progress</strong> Review your open payment for this delivery.</p>
                <a @class(['button', 'secondary' => $selectable->isNotEmpty()]) data-repeat-visit
                    href="{{ route('marketplace.public.checkout.status', $openCheckout->uuid) }}">Open checkout</a>
            </div>
        @endif
        <div class="repeat-items">
            @forelse($items as $id => $item)
                @php
                    $line = $item['line'];
                    $product = $item['listing'];
                    $choices = $item['options'];
                    $name = "items[$id]";
                    $title = $product?->title ?? $line->title;
                    $photo = $product?->images[0] ?? $order->itemPhoto($line);
                    $original = $item['units'];
                    $included = $review === null || isset($review[$id]);
                    $groupKey = $review[$id]['group'] ?? $item['preferred'];
                    $preferred = isset($choices[$groupKey]) ? $groupKey : null;
                    $limit = $choices[$preferred]['limit'] ?? 99;
                    $quantity = $review[$id]['quantity'] ?? min($limit, $original);
                @endphp
                <article class="repeat-card" @if($choices) data-repeat-item="{{ $item['price'] }}" data-repeat-line="{{ $id }}" @endif>
                    <div class="repeat-product">
                        @if($photo)<img src="{{ $photo }}" alt="" width="76" height="76" referrerpolicy="no-referrer">
                        @else<span class="repeat-placeholder">@include('marketplace.partials.maker-glyph', ['glyph' => 'bag'])</span>@endif
                        <div>
                            <h2>{{ $title }}</h2>
                            @if($product?->variant_label || $item['previousLabel'])<small>{{ $product?->variant_label ?: $item['previousLabel'] }}</small>@endif
                            @include('marketplace.partials.order-maker', ['maker' => $line->maker])
                            @if($choices)
                                <div class="repeat-price">
                                    <strong>${{ number_format($item['price'] / 100, 2) }} each</strong>
                                    @if($item['previous'] !== $item['price'])
                                        <small>Last time ${{ number_format($item['previous'] / 100, 2) }}</small>
                                    @endif
                                </div>
                            @endif
                        </div>
                    </div>
                    @if($choices)
                        <div class="repeat-controls">
                            @if($items->count() > 1 || !$included)
                                <label><input type="checkbox" data-include name="{{ $name }}[include]" value="1" @checked($included)>
                                    Include<span class="sr-only"> {{ $title }}</span></label>
                            @else
                                <input type="hidden" name="{{ $name }}[include]" value="1">
                            @endif
                            <label>Quantity<span class="sr-only"> of {{ $title }}</span>
                                <input data-quantity type="number" inputmode="numeric" min="1" max="99" name="{{ $name }}[quantity]" value="{{ $quantity }}" required>
                            </label>
                        </div>
                        @if($original > $limit && $review === null)<small>You ordered {{ $original }} last time. {{ $limit }} available for this option.</small>@endif
                        <small data-available role="status">@if(!$preferred)Choose a new delivery option.@endif</small>
                        <fieldset>
                            <legend class="sr-only">Delivery for {{ $title }}</legend>
                            @foreach($choices as $group => $option)
                                <div class="repeat-choice">
                                    <input type="hidden" name="{{ $name }}[offers][{{ $group }}]" value="{{ $option['token'] }}">
                                    <label>
                                        <input type="radio" name="{{ $name }}[group]" value="{{ $group }}" data-limit="{{ $option['limit'] }}" @checked($group === $preferred) required>
                                        <span>
                                            <strong>{{ $group === 'shipping' ? $option['title'] : 'Pickup · '.$option['title'] }}</strong>
                                            @if(!empty($option['address']))<small>{{ $option['address'] }}</small>@endif
                                            @if(isset($option['window']))
                                                <small>{{ $option['window'] }}{{ !empty($option['booth']) ? ' · '.$option['booth'] : '' }}</small>
                                                @include('marketplace.pickup.deadline', ['until' => \Carbon\Carbon::parse($option['cutoff_at']), 'formatted' => $option['cutoff']])
                                            @endif
                                        </span>
                                    </label>
                                    @if(isset($option['agreement']))
                                        <div class="repeat-terms">
                                            <details>
                                                <summary>Pickup terms</summary>
                                                <p class="preserve-lines">{{ $option['terms'] }}</p>
                                                @if(!empty($option['custom']))
                                                    <p>{{ $option['custom'] }}</p>
                                                @endif
                                            </details>
                                            @include('marketplace.pickup.attendance', ['eventSelected' => true])
                                            <label><input type="checkbox" name="{{ $name }}[accepted][{{ $group }}]" value="1" data-agree="{{ $group }}">I agree to these pickup terms</label>
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </fieldset>
                        @if(collect($choices)->contains(fn ($option) => isset($option['window'])))
                            <div class="repeat-expired" hidden>
                                <span>Pickup closed</span>
                                <a class="button secondary" data-repeat-visit href="{{ route('marketplace.public.maker', ['slug' => $line->maker->slug, 'section' => 'products']) }}">Visit shop</a>
                            </div>
                        @endif
                    @elseif($item['changed'])
                        <div class="repeat-missing">
                            <span>Check the current options.</span>
                            <a class="button secondary" data-repeat-visit href="{{ route('marketplace.public.product', $item['changed']->slug) }}">View item</a>
                        </div>
                    @elseif($item['already'])
                        <p>Already in your bag.</p>
                    @elseif($item['awaitingCheckout'])
                        <p>Delivery on hold</p>
                    @elseif($line->maker?->status === 'approved')
                        <div class="repeat-missing">
                            <span>{{ $product && $ready ? 'No delivery available' : 'Unavailable' }}</span>
                            <a class="button secondary" data-repeat-visit href="{{ route('marketplace.public.maker', ['slug' => $line->maker->slug, 'section' => 'products']) }}">Visit shop</a>
                        </div>
                    @else
                        <p>This item is no longer available.</p>
                    @endif
                </article>
            @empty
                <p>No items from this order are available.</p>
            @endforelse
        </div>
        <aside>
            @if($selectable->isNotEmpty())
                <div class="repeat-summary">
                    <div aria-live="polite" aria-atomic="true"><span data-units>Selected items</span><strong data-subtotal></strong></div>
                    <small>Delivery and tax are calculated at checkout.</small>
                    <button class="button" data-add-again>Add to bag</button>
                </div>
            @endif
            @if($hasBag)<a class="button secondary" href="{{ route('marketplace.public.cart') }}">View bag</a>@endif
            @if($suggestion)
                @php($gift = $suggestion['listing'])
                <section class="repeat-gift">
                    <h2>{{ $suggestion['heading'] }}</h2>
                    <div class="repeat-product">
                        @if($gift->images)<img src="{{ $gift->images[0] }}" alt="" width="76" height="76">@endif
                        <div><strong>{{ $gift->title }}</strong>@if($gift->variant_label)<small>{{ $gift->variant_label }}</small>@endif<small>{{ $gift->maker->name }} · ${{ number_format($suggestion['price'] / 100, 2) }}</small></div>
                    </div>
                    <a class="button secondary" data-repeat-visit href="{{ route('marketplace.public.product', $gift->slug) }}">{{ $suggestion['action'] }}</a>
                </section>
            @elseif($selectable->isEmpty() && !$hasBag && !$openCheckout)
                <a class="button" href="{{ route('marketplace.public.shop') }}">Explore the shop</a>
            @endif
        </aside>
    </form>
</div>
@endsection
