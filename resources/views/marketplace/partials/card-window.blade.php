@php
    $card = $attempt->provider_cart;
    $pay = !$paused && $attempt->status === 'card_ready' && $attempt->expires_at->isFuture();
    $editable = app(\App\Services\Marketplace\MarketplaceCardWindow::class)->canChange($attempt);
    $preview = $editable && !$errors->any() ? ($card['preview'] ?? null) : null;
    $snapshot = $preview['snapshot'] ?? $attempt->snapshot;
    $totals = $preview['quote'] ?? $card['quote'] ?? null;
    $money = fn($cents) => '$'.number_format($cents/100, 2);
    $action = route('marketplace.public.checkout.cancel', $attempt->uuid);
@endphp
@push('head')
<meta name="referrer" content="no-referrer">
<style>
    .mm-receipt .card-line{display:grid;grid-template-columns:minmax(0,1fr) auto;align-items:center;gap:5px 12px;padding:9px 0;border-bottom:1px solid #d9e4dc}
    .mm-receipt .card-line select{min-height:44px;font:inherit;width:auto;padding:6px 12px}
    .mm-receipt .card-line small{display:block}
    .mm-receipt .card-time{color:#205943;font-weight:700;font-variant-numeric:tabular-nums}
    .mm-receipt .card-action{display:block;margin:6px auto 0;min-height:44px;background:none;border:0;color:inherit;text-decoration:underline;text-underline-offset:4px;font:inherit}
    .mm-receipt .card-email{display:block;width:100%;min-height:46px;font-size:16px;margin:6px 0 12px}
    #mm-card [hidden]{display:none}
    #mm-stripe{min-height:60px}
</style>
@endpush
<h1>{{ $paused ? 'Checkout paused' : ($pay ? 'Secure checkout' : ($editable ? ($preview ? 'Review changes' : 'Order placed') : 'Checking payment')) }}</h1>
@if($paused)
    <p role="status">This checkout is no longer available. Check payment status or close it to edit your bag.</p>
@elseif($editable)
    <p class="card-time">Cancel items for <time id="card-countdown" data-left="{{ max(0,$card['cancel_until']-now()->timestamp) }}">{{ gmdate('i:s', max(0,$card['cancel_until']-now()->timestamp)) }}</time></p>
    @if($preview)
        <p class="fine-print">Confirm before time runs out or we’ll charge the current total of {{ $money($card['quote']['total']) }}.</p>
    @else
        <p class="fine-print">Your card has a temporary hold. We’ll collect the final total when the timer ends.</p>
    @endif
@elseif($pay)
    @php($secondsLeft = max(0, $attempt->expires_at->timestamp - now()->timestamp))
    <p class="card-time">Time to pay <time id="mm-pay-clock" data-left="{{ $secondsLeft }}">{{ gmdate('i:s', $secondsLeft) }}</time></p>
    <p class="fine-print">Cancel items for 30 minutes after card approval. We’ll charge the final total after that.</p>
@else
    <p role="status">We’re confirming your payment status. Keep this page open or return from your bag.</p>
@endif
@if($totals)
    @if($preview)
        <p>Canceling @foreach($attempt->snapshot['lines'] as $line)@if($count = $preview['remove'][$line['listing_id']] ?? 0)<strong>{{ $count }} × {{ $line['title'] }}</strong> @endif @endforeach</p>
    @endif
    <form action="{{ $action }}" method="post" id="mm-review">
        @csrf
        <input type="hidden" name="revision" value="{{ $card['revision'] }}">
        @foreach($snapshot['lines'] as $line)
            <div class="card-line">
                <span>{{ $line['quantity'] }} × {{ $line['title'] }}<small>{{ $money($line['quantity']*$line['net_unit_cents']) }}</small></span>
                @if($editable && !$preview && (count($snapshot['lines'])>1 || $line['quantity']>1))
                    <select name="remove[{{ $line['listing_id'] }}]" aria-label="Cancel quantity for {{ $line['title'] }}">
                        <option value="0">Keep</option>
                        @for($n=1; $n<=$line['quantity']; $n++)<option value="{{ $n }}">Cancel {{ $n }}</option>@endfor
                    </select>
                @endif
            </div>
        @endforeach
        <div class="summary">
            @if($attempt->group_key === 'shipping')
                <div class="charge"><span>Shipping</span><span>{{ $money($snapshot['shipping_cents']) }}</span></div>
            @else
                <div class="charge"><span>Pickup</span><span>{{ $snapshot['pickup']['name'] }}</span></div>
            @endif
            <div class="charge"><span>Sales tax</span><span>{{ $money($totals['tax']) }}</span></div>
            <div class="charge"><span>{{ $preview ? 'New total' : 'Total' }}</span><span>{{ $money($totals['total']) }}</span></div>
        </div>
        @if($editable && $preview)
            <input type="hidden" name="change" value="{{ $preview['id'] }}">
            <button class="button" name="action" value="confirm">Confirm cancellation</button>
            <button class="button secondary" name="action" value="discard">Keep current order</button>
        @elseif($editable && (count($snapshot['lines'])>1 || $snapshot['lines'][0]['quantity']>1))
            <button class="button secondary" name="action" value="preview">Review changes</button>
            <p class="fine-print">If we can’t verify a new total or it goes up, we’ll release the hold so you can reorder.</p>
        @endif
    </form>
@endif
<form method="post" id="mm-refresh" action="{{ route('marketplace.public.checkout.refresh', $attempt->uuid) }}">
    @csrf
    @unless($editable || $pay)<button class="button">Check again</button>@endunless
</form>
@if($pay)
    <form id="mm-card" method="post" action="{{ route('marketplace.public.checkout.refresh', $attempt->uuid) }}">
        @csrf
        <label for="mm-email">Receipt email</label>
        <input class="card-email" type="email" autocomplete="email" required maxlength="254" id="mm-email" @readonly($attempt->identity_id) value="{{ app(\App\Services\Marketplace\MarketplaceAccess::class)->identity(request())?->email }}">
        <div id="mm-stripe"></div>
        <div role="alert" id="mm-card-error"></div>
        <button class="button" disabled>Place order · {{ $money($totals['total']) }}</button>
        <a class="button" href="{{ route('marketplace.public.checkout.status', $attempt->uuid) }}" id="mm-card-retry" hidden>Reload card form</a>
    </form>
    @push('scripts')
    <script>
        document.getElementById('mm-pay-clock').dataset.started = Date.now();
    </script>
    <script src="https://js.stripe.com/clover/stripe.js"></script>
    <script>
    (() => {
        const error = document.getElementById('mm-card-error');
        const form = document.getElementById('mm-card');
        const check = document.getElementById('mm-refresh');
        const button = form.querySelector('button');
        const clock = document.getElementById('mm-pay-clock');
        const started = Number(clock.dataset.started);
        const elapsed = Date.now()-started;
        const mounted = performance.now();
        const remaining = () => Number(clock.dataset.left)*1000 - Math.max(elapsed+performance.now()-mounted, Date.now()-started);
        let submitting = false;
        const updateClock = () => {
            const left = Math.max(0, Math.ceil(remaining()/1000));
            clock.textContent = Math.floor(left/60) + ':' + String(left%60).padStart(2,'0');
            if (left) return;
            clearInterval(ticker);
            button.disabled = true;
            if (!submitting) {
                submitting = true;
                check.submit();
            }
        };
        const ticker = setInterval(updateClock, 1000);
        window.addEventListener('pageshow', updateClock);
        document.addEventListener('visibilitychange', updateClock);
        const retry = () => {
            submitting = false;
            if (remaining() <= 0) return updateClock();
            if (!button.hidden) button.disabled = false;
        };
        const unavailable = () => {
            error.textContent = 'Card form unavailable.';
            button.disabled = true;
            button.hidden = true;
            document.getElementById('mm-stripe').hidden = true;
            document.getElementById('mm-card-retry').hidden = false;
        };
        if (new URLSearchParams(location.search).has('returned')) {
            history.replaceState({}, '', location.pathname);
            check.submit();
            return;
        }
        const poll = setInterval(async () => {
            try {
                const response = await fetch(location.pathname,{headers:{Accept:'application/json'},cache:'no-store'});
                const state = response.ok ? await response.json() : {};
                if (response.status === 404 || (state.card_state && state.card_state !== 'card_ready')) {
                    clearInterval(poll);
                    location.replace(response.status === 404 ? '/cart' : location.pathname);
                }
            } catch {}
        }, 10000);
        if (!window.Stripe) {
            unavailable();
            return;
        }
        const stripe = Stripe(@js(config('marketplace.stripe_platform.publishable_key')));
        const elements = stripe.elements({ clientSecret: @js($card['client_secret']), appearance: { variables: {colorPrimary:'#24533e',borderRadius:'10px'} } });
        const payment = elements.create('payment', {fields:{billingDetails:{email:'never'}}});
        payment.on('ready', () => { if (!submitting) retry(); });
        payment.on('loaderror', unavailable);
        payment.mount('#mm-stripe');
        form.addEventListener('submit', async event => {
            event.preventDefault();
            if (submitting || button.disabled) return;
            if (remaining() <= 0) return updateClock();
            submitting = true;
            button.disabled = true;
            error.textContent = '';
            @if(isset($attempt->snapshot['pilot_factor_version']))
            try {
                const response = await fetch(@js(route('marketplace.public.checkout.check-access', $attempt->uuid)), {
                    method:'POST', headers:{Accept:'application/json','X-CSRF-TOKEN':form.elements._token.value}, cache:'no-store'
                });
                if ([403,404,409,419].includes(response.status)) {
                    location.replace(response.status === 409 ? location.pathname : '/cart');
                    return;
                }
                if (!response.ok || (await response.json()).approved !== true) throw new Error();
            } catch {
                error.textContent = 'We couldn’t check your bag. Please try again.';
                retry();
                return;
            }
            @endif
            if (remaining() <= 0) return check.submit();
            try {
                const result = await stripe.confirmPayment({elements, redirect:'if_required', confirmParams:{
                    return_url:location.origin + location.pathname,
                    payment_method_data:{billing_details:{email:document.getElementById('mm-email').value.trim()}}
                }});
                if (result.error && ['validation_error','card_error'].includes(result.error.type)) {
                    error.textContent = result.error.message;
                    retry();
                    return;
                }
            } catch {}
            check.submit();
        });
    })();
    </script>
    @endpush
@endif
@if($pay || $editable || $paused)
    <form action="{{ $action }}" method="post" onsubmit="return confirm('Cancel this entire checkout? Your items will stay in your bag.')">
        @csrf
        <input type="hidden" name="revision" value="{{ $card['revision'] }}">
        <button class="card-action" name="action" value="all">{{ $editable ? 'Cancel entire order' : 'Close checkout and edit bag' }}</button>
    </form>
@endif
@unless($pay)
    @push('scripts')
    <script>
    (() => {
        const timer = document.getElementById('card-countdown');
        const end = Date.now() + Number(timer?.dataset.left || 0) * 1000;
        const tick = setInterval(async () => {
            const seconds = Math.max(0, Math.ceil((end-Date.now())/1000));
            if (seconds && timer) {
                timer.textContent = Math.floor(seconds/60) + ':' + String(seconds%60).padStart(2,'0');
            } else if (timer) {
                clearInterval(tick);
                document.getElementById('mm-refresh').submit();
            }
        }, 1000);
        if (!timer) {
            clearInterval(tick);
            let attempts = 0;
            const poll = setInterval(async () => {
                if (++attempts >= 10) clearInterval(poll);
                try {
                    const response = await fetch(location.pathname,{headers:{Accept:'application/json'},cache:'no-store'});
                    const state = response.ok ? await response.json() : {};
                    if (state.finished || (state.card_state && state.card_state !== @js($paused ? 'paused' : $attempt->status))) location.replace(location.pathname);
                } catch {}
            }, 4000);
        }
    })();
    </script>
    @endpush
@endunless
