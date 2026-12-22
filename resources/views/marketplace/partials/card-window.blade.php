@php
    $card = $attempt->provider_cart;
    $pay = !$checking && !$paused && $attempt->status === 'card_ready' && $attempt->expires_at->isFuture();
    $editable = app(\App\Services\Marketplace\MarketplaceCardWindow::class)->canChange($attempt);
    $preview = $editable && !$errors->any() ? ($card['preview'] ?? null) : null;
    $snapshot = $preview['snapshot'] ?? $attempt->snapshot;
    $totals = $preview['quote'] ?? $card['quote'] ?? null;
    $money = fn($cents) => '$'.number_format($cents/100, 2);
    $action = route('marketplace.public.checkout.cancel', $attempt->uuid);
    $oneTimeCard = $oneTimeCard ?? false;
    $paymentPage = route('marketplace.public.checkout.status', ['uuid' => $attempt->uuid, 'payment' => $oneTimeCard ? 'one-time' : null], false);
@endphp
@push('head')
<meta name="referrer" content="no-referrer">
<style>
    .mm-receipt .card-title { display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:6px 12px }
    .mm-receipt .card-time { color:#205943; font-weight:600; font-variant-numeric:tabular-nums }
    .mm-receipt .card-title .card-time { margin:0; font-size:14px; white-space:nowrap }
    .mm-receipt .card-time time { font-weight:700 }
    .mm-receipt .card-line { display:grid; grid-template-columns:52px minmax(0,1fr) auto; align-items:center; gap:8px 14px; padding:10px 0 }
    .mm-receipt .card-line + .card-line { border-top:1px solid var(--line) }
    .mm-receipt .card-photo { display:grid; place-items:center; position:relative; aspect-ratio:1; color:#325741; background:#e8eee3; border-radius:10px }
    .mm-receipt .card-photo img { position:absolute; inset:0; width:100%; height:100%; object-fit:cover; border-radius:inherit }
    .mm-receipt .card-qty { position:absolute; top:-6px; right:-6px; padding:0 5px; min-width:21px; text-align:center; color:white; background:#244d39; border-radius:12px; font:600 13px/21px var(--sans) }
    .mm-receipt .card-line small { display:block; color:var(--muted); margin-top:3px; font-size:14px }
    .mm-receipt .card-price { font-weight:600; font-variant-numeric:tabular-nums }
    .mm-receipt .card-line select { grid-column:2/-1; justify-self:end; min-height:44px; font-size:16px; width:auto; padding:6px 12px }
    .mm-receipt #mm-review { margin-top:8px }
    .mm-receipt #mm-review .summary { margin:2px 0 14px; padding:8px 0; border-bottom:0 }
    .mm-receipt #mm-review .charge { align-items:baseline; font-size:15px; line-height:1.55 }
    .mm-receipt #mm-review .charge span:last-child { text-align:right }
    .mm-receipt #mm-review .charge:last-child { border-top:1px solid var(--line); margin-top:8px; padding-top:6px; font-size:20px }
    .mm-receipt .card-action { display:block; width:100%; margin:8px auto 0; min-height:44px; background:#fff; border:1px solid #cbd6ce; border-radius:9px; color:var(--leaf); font-size:15px; font-weight:600; cursor:pointer }
    .mm-receipt .card-action:hover { background:#f4f7f3 }
    #mm-card [hidden], #mm-refresh:not(:has(button)) { display:none }
    #mm-card-progress { margin:0; color:var(--muted); text-align:center; font-size:14px }
    #mm-card-progress:not(:empty) { margin-bottom:8px }
    /* The payment step has a single order summary. On a phone the shopper can fold it away. */
    .market-public-site body.mm-paying {
        --checkout-width:1056px; --inset:clamp(16px,5vw,24px);
        --ink:#19231f; --muted:#58635e; --line:#dce1dd; --leaf:#143f31; --paper:#fff;
        --sans:system-ui,-apple-system,sans-serif;
        font:400 15px/1.45 var(--sans); background:#fff;
    }
    .mm-paying #main .page-shell.mm-receipt { width:100%; max-width:none; padding:0; margin:0 }
    .mm-paying .mm-receipt .panel { background:none; border:0; box-shadow:none; border-radius:0; margin:0; padding:0 }
    .mm-paying .card-head { background:#14372c; color:white }
    .mm-paying .card-head > div { max-width:var(--checkout-width); margin:auto; display:flex; align-items:center; justify-content:space-between; padding:6px var(--inset) }
    .mm-paying .card-head a { display:grid; place-items:center; min-width:44px; min-height:44px }
    .mm-paying .card-head img { height:42px; width:auto }
    .mm-paying .card-head .mh-icon { width:26px; height:26px; stroke-width:2 }
    html[data-basket-preview] .mm-paying .card-head { background:var(--mb-white); color:var(--mb-olive); border-bottom:1px solid var(--mb-line) }
    html[data-basket-preview] .mm-paying .card-head .basket-lockup .market-wordmark { height:42px; width:auto }
    .mm-paying .card-body { max-width:var(--checkout-width); margin:auto }
    .mm-paying .card-body[hidden],.mm-paying #mm-resume [hidden],.mm-paying #mm-resume[hidden] { display:none }
    .mm-paying .mm-receipt .panel:has(#mm-resume:not([hidden])) { background:var(--mb-ivory,#fbf8f1) }
    #mm-resume { display:grid; gap:12px; padding:32px 20px; max-width:420px; margin:auto; text-align:center }
    #mm-resume::before { content:''; height:100px; background:url('/images/marketplace/welcome/blue-ridge.webp') center 58%/cover; border-radius:14px }
    #mm-resume h2 { margin:0; font:500 24px/1.2 var(--market-display,Georgia,serif) }
    #mm-resume .button { margin:0; width:100%; min-height:48px; border-radius:10px }
    .mm-paying .card-main { min-width:0; padding:22px var(--inset) 10px }
    .mm-paying .mm-receipt #mm-review { margin:0; min-width:0 }
    .mm-paying #mm-review .card-photo { background:#fff; border:1px solid var(--line) }
    .mm-paying #mm-review .card-line strong { font-weight:600 }
    .mm-paying #mm-review .card-line small { font-size:13px }
    .mm-paying #mm-review .summary { margin:8px 0 0; padding:12px 0 0 }
    .mm-paying #mm-review .summary .charge { font-size:14px; line-height:1.85 }
    .mm-paying #mm-review .summary .charge:last-child { font-size:19px }
    .mm-paying #mm-summary { display:none }
    #mm-card .card-details { border:1px solid #d2d9d4; border-radius:10px; padding:0 14px; margin-bottom:24px }
    #mm-card .card-contact, #mm-card .card-pickup { display:grid; grid-template-columns:92px minmax(0,1fr); align-items:baseline; gap:10px; font-size:14px }
    #mm-card .card-contact label, #mm-card .card-pickup > span { color:var(--muted); font-size:14px; font-weight:400 }
    #mm-card .card-pickup { border-top:1px solid var(--line); padding-block:12px }
    #mm-card .card-pickup small { display:block; font-size:13px; line-height:1.5; color:var(--muted); margin-top:2px; text-wrap:pretty }
    #mm-card .card-email { display:block; width:100%; min-height:46px; font-size:16px; margin:0 }
    #mm-card .card-contact:has([readonly]) { align-items:center }
    #mm-card .card-email[readonly] { background:transparent; border:0; padding:0; color:inherit; text-overflow:ellipsis; font-size:14px; box-shadow:none }
    #mm-card .card-contact:has(:not([readonly]).card-email) { display:grid; grid-template-columns:1fr; gap:6px; margin-block:12px }
    #mm-card .card-title { margin:0 0 14px }
    #mm-card .card-title h2 { margin:0; font:650 21px/1.25 var(--sans); letter-spacing:-.035em }
    #mm-card .card-time { font-size:13px; font-weight:400; color:var(--muted) }
    #mm-card .card-time time { color:var(--leaf); font-weight:600 }
    #mm-card .fine-print { margin:-4px 0 14px; font-size:13px; line-height:1.5; color:var(--muted) }
    #mm-card-error:not(:empty) { margin:10px 0; color:#953a1e; font-weight:600 }
    #mm-card .card-retry-saved { margin-top:8px; }
    #mm-stripe { min-height:160px }
    #mm-stripe[data-returning] { min-height:0 }
    #mm-express:not([data-available]) { height:0; overflow:hidden; visibility:hidden }
    #mm-express .card-divider { display:flex; align-items:center; gap:12px; margin:14px 0; font-size:13px; color:var(--muted) }
    #mm-express .card-divider::before, #mm-express .card-divider::after { content:""; flex:1; border-top:1px solid var(--line) }
    #mm-card:has(#mm-express[data-available]) .card-title { margin-bottom:10px }
    #mm-card:has(#mm-stripe[hidden]) .card-divider,
    #mm-card:has(#mm-stripe[hidden]):not(:has(#mm-express[data-available])) .fine-print { display:none }
    .mm-paying .mm-receipt #mm-card .button { min-height:54px; border-radius:9px; font-size:16px; font-weight:600; gap:8px }
    .mm-paying .card-action { font-size:14px; color:var(--leaf) }
    @media (max-width:819px) {
        .mm-paying .card-body { max-width:560px }
        #mm-card .card-pickup small { max-width:24ch }
        .mm-paying #mm-summary:not([hidden]) {
            width:100%; padding:12px var(--inset); min-height:56px; gap:7px; display:flex; align-items:center;
            color:var(--leaf); background:#f5f7f4; border:0; border-bottom:1px solid var(--line); font-size:14px; font-weight:500;
        }
        .mm-paying #mm-summary img { width:40px; height:40px; border-radius:7px; margin-right:3px; border:1px solid var(--line) }
        .mm-paying #mm-summary strong { margin-left:auto; color:var(--ink); font-size:18px; letter-spacing:-.02em; font-weight:600 }
        .mm-paying #mm-summary .mh-icon { stroke-width:2.6 }
        .mm-paying #mm-summary[aria-expanded="true"] .mh-icon { transform:rotate(180deg) }
        .mm-paying #mm-summary[aria-expanded="true"] img,
        .mm-paying #mm-summary[aria-expanded="false"]:not([hidden]) + #mm-review { display:none }
        .mm-paying #mm-review { padding:10px var(--inset) 14px; background:#f5f7f4; border-bottom:1px solid var(--line) }
    }
    @media (min-width:820px) {
        .mm-paying .card-body {
            display:grid; grid-template-columns:minmax(0,53%) minmax(0,47%); min-height:calc(100svh - 148px);
            --space:clamp(30px,4vw,52px);
        }
        .mm-paying .card-head > div { padding-block:10px }
        .mm-paying .card-head img { height:50px }
        .mm-paying .card-main { grid-area:1/1; padding:var(--space) var(--space) 24px var(--inset) }
        .mm-paying .mm-receipt #mm-review { grid-area:1/2; padding:var(--space) var(--inset) 26px var(--space); border-left:1px solid var(--line) }
        .mm-paying .mm-receipt .card-body { background:linear-gradient(to right,#fff 53%,#f5f7f4 53%) }
        .mm-paying .mm-receipt .panel { background:linear-gradient(to right,#fff 50%,#f5f7f4 50%) }
        .mm-paying #mm-review::after {
            content:""; display:block; height:clamp(90px,10vw,134px); margin-top:32px; border-radius:10px;
            background:url('/images/marketplace/welcome/blue-ridge-email.jpg') center 52% / cover;
        }
        .mm-paying #mm-review .card-line { grid-template-columns:64px minmax(0,1fr) auto; padding:0 0 14px }
        .mm-paying #mm-review .card-line + .card-line { padding-top:14px }
        .mm-paying #mm-card .card-details { margin-bottom:30px }
    }
</style>
@endpush
@if($pay)
    @section('body-mode', 'mm-paying')
    <header class="card-head">
        <div>
            <a href="{{ route('marketplace.public.home') }}">
                @if($basketPreview ?? false)
                    @include('marketplace.partials.basket-wordmark')
                @else
                    <img src="/images/marketplace/markets-makers-wordmark.png?v=tent" alt="Markets &amp; Makers" width="800" height="270">
                @endif
            </a>
            <a href="/cart" aria-label="Shopping bag">@include('marketplace.partials.maker-glyph', ['glyph'=>'bag'])</a>
        </div>
    </header>
    <h1 class="sr-only">Secure checkout</h1>
    @if($attempt->identity_id)
        <section id="mm-resume" aria-labelledby="mm-resume-title" hidden>
            <h2 id="mm-resume-title" role="status">Checking checkout…</h2>
            <button type="button" class="button" hidden>Try again</button>
            <a class="button" data-checkout-sign-in href="{{ $paymentPage }}" hidden>Sign in to continue</a>
            <a class="button secondary" href="{{ route('marketplace.public.cart') }}">Back to bag</a>
        </section>
    @endif
    <div class="card-body">
@else
    <h1>{{ $paused ? 'Checkout paused' : ($editable ? ($preview ? 'Review changes' : 'Order placed') : 'Checking payment') }}</h1>
@endif
@if($checking)
    <p role="status">Check your payment status before trying again. Your bag is saved.</p>
@elseif($paused)
    <p role="status">This checkout is no longer available. Check payment status or close it to edit your bag.</p>
@elseif($editable)
    <p class="card-time">Cancel items for <time id="card-countdown" data-left="{{ max(0,$card['cancel_until']-now()->timestamp) }}">{{ gmdate('i:s', max(0,$card['cancel_until']-now()->timestamp)) }}</time></p>
    @if($preview)
        <p class="fine-print">Confirm before time runs out or we’ll charge the current total of {{ $money($card['quote']['total']) }}.</p>
    @else
        <p class="fine-print">Your card has a temporary hold. We’ll collect the final total when the timer ends.</p>
    @endif
@elseif(!$pay)
    <p role="status">We’re confirming your payment status. Keep this page open or return from your bag.</p>
@endif
@if($totals)
    @if($preview)
        <p>Canceling @foreach($attempt->snapshot['lines'] as $line)@if($count = $preview['remove'][$line['listing_id']] ?? 0)<strong>{{ $count }} × {{ $line['title'] }}</strong> @endif @endforeach</p>
    @endif
    @if($pay)
        <button type="button" id="mm-summary" aria-controls="mm-review" aria-expanded="false" hidden>
            @if($photo = $snapshot['lines'][0]['images'][0] ?? null)
                <img src="{{ $photo }}" alt="" referrerpolicy="no-referrer" onerror="this.remove()">
            @endif
            Order summary
            @include('marketplace.partials.maker-glyph', ['glyph'=>'down'])
            <strong>{{ $money($totals['total']) }}</strong>
        </button>
    @endif
    <form action="{{ $action }}" method="post" id="mm-review" aria-label="Order summary">
        @csrf
        <input type="hidden" name="revision" value="{{ $card['revision'] }}">
        @foreach($snapshot['lines'] as $line)
            <div class="card-line">
                <span class="card-photo">
                    @include('marketplace.partials.maker-glyph', ['glyph'=>'bag'])
                    @if($photo = $line['images'][0] ?? null)
                        <img src="{{ $photo }}" alt="" referrerpolicy="no-referrer" onerror="this.remove()">
                    @endif
                    <span class="card-qty"><span class="sr-only">Quantity </span>{{ $line['quantity'] }}</span>
                </span>
                <span>
                    <strong>{{ $line['title'] }}</strong>
                    @if($name = $makerNames[$line['maker_id']] ?? null)<small>{{ $name }}</small>@endif
                </span>
                <span class="card-price">{{ $money($line['quantity']*$line['net_unit_cents']) }}</span>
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
            @elseif(!$pay)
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
@if($pay)<div class="card-main">@endif
<form method="post" id="mm-refresh" action="{{ route('marketplace.public.checkout.refresh', ['uuid' => $attempt->uuid, 'payment' => $oneTimeCard ? 'one-time' : null]) }}">
    @csrf
    @unless($editable || $pay)<button class="button">Check again</button>@endunless
</form>
@if($pay)
    <form id="mm-card" method="post" action="{{ route('marketplace.public.checkout.refresh', $attempt->uuid) }}">
        @csrf
        <div class="card-details">
            <div class="card-contact">
                <label for="mm-email">Receipt email</label>
                <input class="card-email" type="email" autocomplete="email" required maxlength="254" id="mm-email" @readonly($attempt->identity_id) value="{{ app(\App\Services\Marketplace\MarketplaceAccess::class)->identity(request())?->email }}">
            </div>
            @if($attempt->group_key !== 'shipping')
                <div class="card-pickup">
                    <span>Pickup</span>
                    <div>{{ $snapshot['pickup']['name'] }}
                        @if(filled($snapshot['pickup']['address'] ?? null))
                            <small>{{ $snapshot['pickup']['address'] }}</small>
                        @endif
                    </div>
                </div>
                @include('marketplace.pickup.attendance', ['attendanceOrder' => $attempt])
            @endif
        </div>
        <div class="card-title">
            <h2>Payment</h2>
            @php($secondsLeft = max(0, $attempt->expires_at->timestamp - now()->timestamp))
            <p class="card-time">Time to pay <time id="mm-pay-clock" data-left="{{ $secondsLeft }}">{{ gmdate('i:s', $secondsLeft) }}</time></p>
        </div>
        <p class="fine-print">Cancel items for 30 minutes after approval. Then we charge the final total.</p>
        <div id="mm-express">
            <div id="mm-wallets"></div>
            <div class="card-divider">or pay by card</div>
        </div>
        @if($oneTimeCard)
            <p class="fine-print" role="status">Use a card for this order only.</p>
        @elseif(isset($card['stripe_customer']) && empty($customerSession))
            <p class="fine-print" role="status">Saved cards unavailable. Enter a card for this order.</p>
        @endif
        <div id="mm-stripe"></div>
        <div role="alert" id="mm-card-error" aria-atomic="true"></div>
        <p role="status" id="mm-card-progress"></p>
        <button class="button" disabled>
            <svg aria-hidden="true" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round">
                <rect x="4" y="10" width="16" height="12" rx="3"/><path d="M7 10V7a5 5 0 0 1 10 0v3M12 15v2"/>
            </svg>
            Place order · {{ $money($totals['total']) }}
        </button>
        @if($oneTimeCard)
            <a class="button secondary card-retry-saved" href="{{ route('marketplace.public.checkout.status', $attempt->uuid) }}">Try saved cards again</a>
        @endif
        <button type="button" class="button" id="mm-card-status" hidden>Check payment status</button>
        @if(!empty($customerSession))
            <a class="button" href="{{ route('marketplace.public.checkout.status', ['uuid' => $attempt->uuid, 'payment' => 'one-time']) }}" id="mm-one-time" hidden>Pay with a new card</a>
        @endif
        <a class="button secondary" href="{{ $paymentPage }}" id="mm-card-retry" hidden>Reload card form</a>
    </form>
    @push('scripts')
    <script>
        document.getElementById('mm-pay-clock').dataset.started = Date.now();
        (() => {
            const toggle = document.getElementById('mm-summary');
            toggle.addEventListener('click', () => {
                toggle.setAttribute('aria-expanded', toggle.getAttribute('aria-expanded') !== 'true');
            });
            toggle.hidden = false;
        })();
    </script>
    <script src="https://js.stripe.com/clover/stripe.js"></script>
    <script>
    (() => {
        const paymentPage = new URL(@js($paymentPage), location.origin).href;
        const error = document.getElementById('mm-card-error');
        const form = document.getElementById('mm-card');
        const check = document.getElementById('mm-refresh');
        const progress = document.getElementById('mm-card-progress');
        const statusButton = document.getElementById('mm-card-status');
        const button = form.querySelector('button.button');
        const email = document.getElementById('mm-email');
        const express = document.getElementById('mm-express');
        let cardReady = false;
        let sheetOpen = false;
        const clock = document.getElementById('mm-pay-clock');
        const started = Number(clock.dataset.started);
        const elapsed = Date.now()-started;
        const mounted = performance.now();
        const remaining = () => Number(clock.dataset.left)*1000 - Math.max(elapsed+performance.now()-mounted, Date.now()-started);
        let submitting = false;
        let reconciling = false;
        let confirmationTimer;
        const resume = document.getElementById('mm-resume');
        const locked = () => resume && !resume.hidden;
        const checkPayment = () => {
            if (reconciling) return;
            reconciling = submitting = true;
            clearTimeout(confirmationTimer);
            button.disabled = true;
            express.inert = true;
            statusButton.hidden = true;
            progress.textContent = 'Checking payment status…';
            check.submit();
        };
        statusButton.addEventListener('click', checkPayment);
        const updateClock = () => {
            const left = Math.max(0, Math.ceil(remaining()/1000));
            clock.textContent = Math.floor(left/60) + ':' + String(left%60).padStart(2,'0');
            if (left || locked() || sheetOpen) return;
            clearInterval(ticker);
            button.disabled = true;
            express.inert = true;
            if (!submitting) checkPayment();
        };
        const ticker = setInterval(updateClock, 1000);
        window.addEventListener('pageshow', updateClock);
        document.addEventListener('visibilitychange', updateClock);
        const retry = () => {
            if (reconciling) return;
            clearTimeout(confirmationTimer);
            if (!statusButton.hidden && cardReady) button.hidden = false;
            statusButton.hidden = true;
            progress.textContent = '';
            submitting = false;
            if (remaining() <= 0) return updateClock();
            express.inert = locked();
            button.disabled = !cardReady || button.hidden || locked();
        };
        const unavailable = (savedFailure = false) => {
            cardReady = false;
            const oneTime = savedFailure ? document.getElementById('mm-one-time') : null;
            error.textContent = oneTime ? 'Couldn’t load saved cards.' : 'Card form unavailable.';
            button.disabled = true;
            button.hidden = true;
            document.getElementById('mm-stripe').hidden = true;
            document.getElementById('mm-card-retry').hidden = false;
            if (oneTime) oneTime.hidden = false;
        };
        if (new URLSearchParams(location.search).has('returned')) {
            history.replaceState({}, '', paymentPage);
            checkPayment();
            return;
        }
        // A restored tab must recheck the current shopper before revealing the payment form.
        // Only the read-only order status is used here. Never create a payment approval.
        let signInRequired = () => location.replace(paymentPage);
        if (resume) {
            const body = form.closest('.card-body');
            const message = resume.querySelector('h2');
            const again = resume.querySelector('button');
            const signIn = resume.querySelector('[data-checkout-sign-in]');
            let pending;
            const conceal = (auth = false) => {
                pending?.abort();
                pending = null;
                body.inert = body.hidden = true;
                resume.hidden = false;
                again.hidden = true;
                signIn.hidden = !auth;
                message.textContent = auth ? 'You’re signed out' : 'Checking checkout…';
            };
            signInRequired = () => conceal(true);
            const suspend = () => {
                if (!sheetOpen && !submitting && signIn.hidden) conceal();
            };
            const reopen = async () => {
                if (!locked() || !signIn.hidden || document.hidden || pending) return;
                const controller = new AbortController();
                pending = controller;
                const timeout = setTimeout(() => controller.abort(), 8000);
                again.hidden = true;
                message.textContent = 'Checking checkout…';
                try {
                    const response = await fetch(location.pathname, {
                        headers:{Accept:'application/json'}, cache:'no-store', redirect:'error', signal:controller.signal
                    });
                    if (pending !== controller) return;
                    if (response.status === 401) return signInRequired();
                    if ([403,404,419].includes(response.status)) return location.replace('/cart');
                    if (!response.ok) throw new Error();
                    const state = await response.json();
                    if (pending !== controller || document.hidden) return;
                    if (!state.card_state) throw new Error();
                    if (state.card_state !== 'card_ready' || remaining() <= 0) return location.replace(paymentPage);
                    resume.hidden = true;
                    body.hidden = body.inert = false;
                    retry();
                    updateClock();
                } catch {
                    if (pending !== controller) return;
                    message.textContent = 'Can’t reconnect to checkout';
                    again.hidden = false;
                } finally {
                    clearTimeout(timeout);
                    if (pending === controller) pending = null;
                }
            };
            document.addEventListener('visibilitychange', () => document.hidden ? suspend() : reopen());
            window.addEventListener('pagehide', suspend);
            window.addEventListener('pageshow', event => {
                if (event.persisted && (submitting || sheetOpen)) return location.replace(paymentPage);
                reopen();
            });
            again.addEventListener('click', reopen);
            if (document.hidden) suspend();
        }
        const poll = setInterval(async () => {
            if (locked() || reconciling) return;
            try {
                const response = await fetch(location.pathname,{headers:{Accept:'application/json'},cache:'no-store'});
                if (response.status === 401) return signInRequired();
                const state = response.ok ? await response.json() : {};
                // Let our own refresh finish. Other tabs should immediately lose the payment form.
                if (submitting && state.card_state === 'checking') return;
                if (response.status === 404 || (state.card_state && state.card_state !== 'card_ready')) {
                    clearInterval(poll);
                    location.replace(response.status === 404 ? '/cart' : paymentPage);
                }
            } catch {}
        }, 10000);
        if (!window.Stripe) {
            unavailable();
            return;
        }
        let stripe, elements;
        try {
            stripe = Stripe(@js(config('marketplace.stripe_platform.publishable_key')));
            elements = stripe.elements({
                clientSecret: @js($card['client_secret']),
                @if(!empty($customerSession))
                customerSessionClientSecret: @js($customerSession),
                @endif
                appearance: {
                    theme: 'stripe',
                    labels: 'floating',
                    variables: {
                        colorPrimary: '#204f3b', colorText: '#172d23', colorDanger: '#953a1e',
                        fontSizeBase: '16px', fontFamily: 'system-ui, sans-serif', borderRadius: '8px', spacingUnit: '4px'
                    },
                    rules: {
                        '.Input': { border: '1px solid #b6c5bb', boxShadow: 'none' }
                    }
                }
            });
        } catch {
            unavailable(true);
            return;
        }
        try {
            const payment = elements.create('payment', {
                fields: {billingDetails: {email: 'never'}},
                layout: {type: 'accordion', defaultCollapsed: false},
                wallets: {applePay: 'never', googlePay: 'never', link: 'never'}
            });
            payment.on('ready', () => {
                cardReady = true;
                @if(!empty($customerSession))
                document.getElementById('mm-stripe').toggleAttribute('data-returning', true);
                @endif
                if (!submitting && !sheetOpen) retry();
            });
            payment.on('loaderror', () => unavailable(true));
            payment.mount('#mm-stripe');
        } catch {
            unavailable(true);
        }

        // Every method confirms the same reserved, server-quoted PaymentIntent.
        const confirmOrder = async (wallet = null) => {
            if (submitting || locked()) return;
            if (remaining() <= 0) {
                wallet?.paymentFailed();
                return updateClock();
            }
            submitting = true;
            button.disabled = true;
            express.inert = true;
            error.textContent = '';
            progress.textContent = 'Checking checkout…';
            const fail = message => {
                error.textContent = message;
                wallet?.paymentFailed({reason: 'fail', message});
                retry();
            };
            if (wallet) {
                if (!email.readOnly && !email.value.trim()) email.value = wallet.billingDetails?.email || '';
                if (!email.value.trim() || !email.validity.valid) {
                    fail('Enter a valid receipt email.');
                    email.focus();
                    return;
                }
                try {
                    const {error: invalid} = await elements.submit();
                    if (invalid) return fail(invalid.message || 'Check your wallet details.');
                } catch {
                    return fail('Try your wallet again or pay by card.');
                }
            }
            @if($attempt->identity_id || isset($attempt->snapshot['pilot_factor_version']))
            const access = new AbortController();
            const accessTimeout = setTimeout(() => access.abort(), 8000);
            try {
                const response = await fetch(@js(route('marketplace.public.checkout.check-access', $attempt->uuid)), {
                    method:'POST', headers:{Accept:'application/json','X-CSRF-TOKEN':form.elements._token.value}, cache:'no-store', signal:access.signal
                });
                if (response.status === 401) {
                    wallet?.paymentFailed();
                    submitting = false;
                    return signInRequired();
                }
                if ([403,404,409,419].includes(response.status)) {
                    wallet?.paymentFailed();
                    location.replace([409,419].includes(response.status) ? paymentPage : '/cart');
                    return;
                }
                if (!response.ok || (await response.json()).approved !== true) throw new Error();
            } catch {
                return fail('We couldn’t check your bag. Please try again.');
            } finally {
                clearTimeout(accessTimeout);
            }
            @endif
            if (remaining() <= 0) {
                wallet?.paymentFailed();
                return checkPayment();
            }
            progress.textContent = 'Confirming payment…';
            confirmationTimer = setTimeout(() => {
                progress.textContent = 'Still waiting for confirmation';
                button.hidden = true;
                statusButton.hidden = false;
            }, 12000);
            try {
                const result = await stripe.confirmPayment({elements, redirect:'if_required', confirmParams:{
                    return_url:paymentPage,
                    payment_method_data:{billing_details:{email:email.value.trim()}}
                }});
                if (reconciling) return;
                if (result.error && ['validation_error','card_error'].includes(result.error.type)) {
                    return fail(result.error.message || 'Check your payment details.');
                }
            } catch {
                // The bank may have approved the hold. Reconcile before permitting another attempt.
            }
            checkPayment();
        };
        form.addEventListener('submit', event => {
            event.preventDefault();
            if (!button.disabled && !sheetOpen) confirmOrder();
        });

        const hideWallets = () => {
            express.removeAttribute('data-available');
            sheetOpen = false;
            if (!submitting) retry();
        };
        try {
            const wallets = elements.create('expressCheckout', {
                paymentMethods: {
                    applePay: 'auto', googlePay: 'auto',
                    amazonPay: 'never', paypal: 'never', klarna: 'never', link: 'never'
                },
                emailRequired: !email.readOnly,
                buttonHeight: 48,
                layout: {maxColumns: 2, maxRows: 2, overflow: 'auto'}
            });
            wallets.on('ready', ({availablePaymentMethods: methods}) => {
                express.toggleAttribute('data-available', !!(methods?.applePay || methods?.googlePay));
            });
            wallets.on('loaderror', hideWallets);
            wallets.on('click', event => {
                if (submitting || locked() || sheetOpen || remaining() <= 0) return event.reject();
                sheetOpen = true;
                button.disabled = true;
                event.resolve({});
            });
            wallets.on('cancel', () => {
                sheetOpen = false;
                if (!submitting) retry();
            });
            wallets.on('confirm', event => {
                if (!sheetOpen || submitting) return;
                sheetOpen = false;
                confirmOrder(event);
            });
            wallets.mount('#mm-wallets');
        } catch {
            hideWallets();
        }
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
@if($pay)
    </div>
</div>
@endif
@unless($pay || $checking)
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
                    if (state.finished || (state.card_state && state.card_state !== @js($paused ? 'paused' : $attempt->status))) location.replace(@js($paymentPage));
                } catch {}
            }, 4000);
        }
    })();
    </script>
    @endpush
@endunless
