@php
    $delivery = [];
    if ($canPurchase && ($canShip ?? $listing->shipping)) {
        $delivery[] = ['key' => 'ship-order', 'group' => 'shipping', 'label' => 'Ship to my door', 'detail' => 'US delivery'];
    }
    if ($canPurchase) {
        foreach ($locations as $location) {
            $delivery[] = [
                'key' => 'collect-'.$location->id, 'group' => 'pickup:'.$location->id,
                'label' => 'Pick up at '.$location->name, 'detail' => $location->address, 'instructions' => $location->instructions,
            ];
        }
    }
    foreach (collect($eventChoices)->sortBy([['ready', 'desc'], ['offer.market.starts_at', 'asc']]) as $choice) {
        $offer = $choice['offer'];
        $event = $offer->market;
        $start = $event->starts_at->copy()->timezone($event->timezone);
        $end = $event->ends_at->copy()->timezone($event->timezone);
        $delivery[] = [
            'key' => 'event-pickup-'.$offer->id, 'group' => 'pickup:'.$event->pickup_location_id,
            'label' => 'Pickup at '.$event->name, 'choice' => $choice,
            'detail' => $start->format('D, M j · g:i a').' – '.$end->format($start->isSameDay($end) ? 'g:i a T' : 'D, M j · g:i a T'),
            'cutoff' => $choice['cutoff']->copy()->timezone($event->timezone),
        ];
    }
@endphp
@if($delivery)
    @push('head')
        <style>
            .product-delivery { margin-block:1.2rem; padding-top:1rem; border-top:1px solid var(--line); overflow-wrap:anywhere; }
            .product-delivery h2 { margin:0; font-size:1.45rem; }
            .product-delivery p { margin:0; font-size:.94rem; line-height:1.45; }
            .product-delivery .delivery-options { display:flex; flex-direction:column; gap:7px; margin:12px 0; }
            .product-delivery .delivery-option { display:contents; }
            .product-delivery .delivery-label { display:flex; flex-direction:row; align-items:center; gap:10px; background:white; padding:10px 12px; min-height:46px; border:1px solid var(--line); border-radius:12px; cursor:pointer; font-size:1rem; line-height:1.35; }
            .product-delivery .delivery-label:has(:checked) { background:#edf3e9; border-color:var(--leaf); }
            .product-delivery .delivery-label:focus-within { outline:2px solid var(--leaf); outline-offset:2px; }
            .product-delivery .delivery-label input,.product-delivery .check input { accent-color:var(--leaf); width:18px; height:18px; min-height:0; flex:none; margin:0; scroll-margin-top:100px; }
            .product-delivery small { display:block; font-size:.88rem; line-height:1.4; color:var(--muted); }
            .product-delivery .delivery-body { display:grid; order:1; gap:10px; margin-top:4px; }
            .product-delivery .delivery-option:has(.delivery-label input:not(:checked)) .delivery-body { display:none; }
            .product-delivery .delivery-body form { display:grid; gap:10px; margin:0; }
            .product-delivery .delivery-action { display:grid; grid-template-columns:5.2rem minmax(0,1fr); align-items:end; gap:10px; }
            .product-delivery .delivery-action input,.product-delivery .delivery-action button { width:100%; min-height:48px; margin:0; padding:9px; font-size:1rem; }
            .product-delivery .delivery-action label { margin:0; gap:4px; }
            .product-delivery .check { display:flex; flex-direction:row; align-items:center; gap:10px; min-height:44px; font-size:1rem; }
            .product-delivery .delivery-note { font-size:.88rem; color:var(--muted); }
            .product-delivery .request-status { display:inline-block; padding:2px 7px; margin-top:3px; border-radius:6px; background:#f2e9d9; color:#61452d; font-size:.79rem; font-weight:650; line-height:1.45; }
            .product-delivery details.pickup-rules { margin:0; padding:0; }
            .product-delivery .pickup-rules summary { display:flex; align-items:center; justify-content:space-between; min-height:44px; cursor:pointer; list-style:none; font-size:15px; padding:0; margin:0; font-weight:600; color:var(--leaf); }
            .product-delivery .pickup-rules summary::-webkit-details-marker { display:none; }
            .product-delivery .pickup-rules summary svg { flex:none; }
            .product-delivery .pickup-rules[open] summary svg { transform:rotate(180deg); }
            .product-delivery .pickup-rules p { margin:0 0 8px; line-height:1.4; }
            .product-delivery .text-link { color:var(--leaf); font-weight:600; text-decoration:underline; text-underline-offset:3px; }
            .product-delivery .delivery-policies { display:flex; align-items:center; gap:16px; font-size:.9rem; flex-wrap:wrap; }
            .product-delivery .delivery-policies a { display:inline-flex; align-items:center; min-height:44px; }
        </style>
    @endpush
    <section @class(['product-delivery', 'single-method' => count($delivery) === 1]) aria-labelledby="delivery-heading">
        <h2 id="delivery-heading" @class(['sr-only' => count($delivery) === 1])>{{ $canPurchase && ($canShip ?? $listing->shipping) ? 'Pickup & delivery' : 'Pickup options' }}</h2>
        @if(!isset($prepDays) && filled($listing->lead_time))
            <p><strong>Maker’s estimate</strong> · {{ $listing->lead_time }}</p>
        @elseif(isset($prepDays))
            <p><strong>Maker’s estimate</strong> · {{ $prepDays ? $prepDays.' business '.Str::plural('day', $prepDays).' to prepare' : 'Prepared the same day' }}</p>
        @endif
        <div class="delivery-options" role="group" aria-labelledby="delivery-heading">
            @foreach($delivery as $option)
                @php
                    $choice = $option['choice'] ?? null;
                    $askFirst = $choice && ! $choice['ready'];
                @endphp
                <div class="delivery-option">
                    <label class="delivery-label">
                        <input type="radio" name="delivery-method" id="{{ $option['key'] }}" @checked($loop->first) @if(count($delivery) === 1) hidden @endif>
                        <span>
                            <strong>{{ $option['label'] }}</strong>
                            @if(filled($option['detail']))<small>{{ $option['detail'] }}</small>@endif
                            @if($choice)
                                @if($booth = app(\App\Services\Marketplace\EventBooths::class)->current($choice['offer']->market_id, $listing->maker_id))<small>{{ $booth }}</small>@endif
                                @if($askFirst)<small class="request-status">Request only</small>@endif
                                @include('marketplace.pickup.deadline', ['until' => $option['cutoff'], 'deadlineLabel' => $askFirst ? 'Ask by' : 'Start checkout by'])
                            @endif
                        </span>
                    </label>
                    <div class="delivery-body">
                        @if($choice)
                            <p>{{ $choice['offer']->market->address }}</p>
                            <details class="pickup-rules" @if($choice['offer']->kind !== 'resellable') open @endif>
                                <summary>Pickup terms <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></summary>
                                <p class="preserve-lines">{{ $choice['terms'] }}</p>
                                @if($choice['offer']->kind !== 'resellable')
                                    <p>{{ \App\Services\Marketplace\EventPickupPolicy::options($choice['policy']) }} The maker reviews missed pickups under the item terms above.</p>
                                @endif
                                @unless($askFirst)<p class="delivery-note">Bring your order code. Event changes and maker cancellations are reviewed separately.</p>@endunless
                            </details>
                            @unless($askFirst)@include('marketplace.pickup.attendance', ['eventSelected' => true])@endunless
                        @elseif(filled($option['instructions'] ?? null))
                            <p class="preserve-lines">{{ $option['instructions'] }}</p>
                        @endif
                        @if($choice && ! $identity)
                            <a class="button" href="{{ route('marketplace.public.account') }}">{{ $askFirst ? 'Sign in to ask the maker' : 'Sign in to reserve event pickup' }}</a>
                        @else
                            <form action="{{ $askFirst ? route('marketplace.public.pickup.ask', $choice['offer']->id) : route('marketplace.public.cart.add') }}" method="post" @if(!$askFirst) data-add-to-bag @endif>
                                @csrf
                                @if($askFirst)
                                    <input type="hidden" name="request_key" value="{{ (string) Str::uuid() }}">
                                    <p class="delivery-note">Free request. You can order once the maker approves it.</p>
                                @else
                                    <input type="hidden" name="addition" value="{{ (string) Str::uuid() }}">
                                    <input type="hidden" name="listing_id" value="{{ $listing->id }}">
                                    <input type="hidden" name="group" value="{{ $option['group'] }}">
                                    @if($choice)
                                        @if($choice['ask'])<input type="hidden" name="ask_id" value="{{ $choice['ask']->id }}">@endif
                                        <label class="check"><input type="checkbox" name="agreement" value="{{ $choice['agreement'] }}" required> I agree to these pickup terms.</label>
                                    @endif
                                @endif
                                <div class="delivery-action">
                                    <label>Quantity<input name="quantity" type="number" inputmode="numeric" min="1" max="{{ $choice && !$askFirst ? $choice['max'] : 99 }}" value="1" required></label>
                                    <button type="submit" @class(['button', 'secondary' => $askFirst])>{{ $askFirst ? 'Ask maker first' : 'Add to your bag' }}</button>
                                </div>
                            </form>
                        @endif
                        @if($choice)
                            <a class="{{ config('marketplace.market_reminders') ? 'button secondary' : 'text-link' }}" href="{{ route('marketplace.public.markets.shop',$choice['offer']->market->slug) }}">More from this market</a>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
        @if($canPurchase && ($canShip ?? $listing->shipping))<p class="delivery-note">Your checkout shows applicable shipping and tax.</p>@endif
        @if(count($delivery) > 1)<p class="delivery-note">Each delivery option has its own checkout.</p>@endif
        <div class="delivery-policies"><a href="/policies/shipping">Shipping &amp; pickup</a><a href="/policies/return">Returns</a></div>
    </section>
    @push('scripts')
        <script>
            for (const form of document.querySelectorAll('[data-add-to-bag]')) {
                const button = form.querySelector('button[type="submit"]');
                form.addEventListener('submit', event => {
                    if (button.disabled) return event.preventDefault();
                    button.disabled = true;
                    button.textContent = 'Adding…';
                });
                window.addEventListener('pageshow', event => {
                    if (!event.persisted || !button.disabled) return;
                    if (window.crypto?.randomUUID) form.elements.addition.value = crypto.randomUUID();
                    button.disabled = false;
                    button.textContent = 'Add to your bag';
                });
            }
        </script>
    @endpush
    @if($eventChoices)
        @push('scripts')
            <script>
                // Event pages link straight to that date, even when shipping is the default.
                (() => {
                    function selectMarket() {
                        const option = document.getElementById(location.hash.slice(1));
                        if (option?.matches('.product-delivery input[name="delivery-method"]')) option.checked = true;
                    }
                    selectMarket();
                    window.addEventListener('hashchange', selectMarket);
                })();
            </script>
        @endpush
    @endif
@else
    @if(!isset($prepDays) && filled($listing->lead_time))<p><strong>Maker’s estimate</strong> · {{ $listing->lead_time }}</p>@endif
    <p>Online ordering is unavailable.</p>
@endif
