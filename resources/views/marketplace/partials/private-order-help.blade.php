@php
    $helpLine ??= null;
    $forReview = isset($helpLine);
    $sameForm = (string) old('order_id') === (string) $order->id
        && (string) old('order_line_id') === (string) $helpLine?->id;
    $supportBrand = ($basketPreview ?? false) ? 'Maker & Basket' : 'Markets & Makers';
    $helpPage = $forReview ? route('marketplace.public.reviews.show', [$order->id, $helpLine->id])
        : route('marketplace.public.account.order', $order->id);
    $helpScope = hash_hmac('sha256', 'order-help:'.session('marketplace_identity').':'.$order->id.':'.$helpLine?->id, config('app.key'));
@endphp
@if($supportReference ?? null)
    <p class="order-help-receipt" id="order-help-receipt" role="status">
        <span>Private report received</span><strong>{{ $supportReference }}</strong>
    </p>
@endif
@push('head')
<style>
.order-help-actions {display:grid;gap:8px}
.order-help-actions:has([data-order-help-sign-in]:not([hidden])) {grid-template-columns:repeat(2,minmax(0,1fr))}
.order-help-actions .button {display:flex;align-items:center;justify-content:center;width:100%;min-height:44px}
</style>
@endpush
<details class="order-problem" @if($sameForm) open @endif>
    <summary>{{ ($compactReceipt ?? false) ? 'Report a problem' : 'Report a problem privately' }}</summary>
    <form class="stack" method="post" action="{{ route('marketplace.public.help.send') }}" data-private-order-help="{{ $helpScope }}">
        @csrf
        <input type="hidden" name="request_id" value="{{ (string) Str::uuid() }}">
        <input type="hidden" name="order_id" value="{{ $order->id }}">
        @if($forReview)<input type="hidden" name="order_line_id" value="{{ $helpLine->id }}">@endif
        <input type="hidden" name="topic" value="Orders">
        <label>What happened{{ $forReview ? ' with this item' : ' with order '.$order->number }}?
            <textarea name="message" rows="3" required minlength="5" maxlength="3000" aria-describedby="support-privacy">{{ $sameForm && is_string(old('message')) ? old('message') : '' }}</textarea>
        </label>
        <small id="support-privacy">Only {{ $supportBrand }} support sees this message.</small>
        <div class="order-help-actions">
            <div data-order-help-sign-in hidden>
                <a class="button compact" href="{{ $helpPage }}" target="_blank" rel="noopener">Sign in</a>
            </div>
            <button type="submit" class="button compact">Send to support</button>
        </div>
    </form>
    <p role="status" aria-live="polite" tabindex="-1" hidden></p>
</details>
@push('head')
<style>
.order-help-receipt:not([hidden]) {display:flex;flex-wrap:wrap;justify-content:space-between;gap:4px 12px;padding:10px 12px;margin:0 0 8px;border-radius:10px;background:#edf2e8;color:#263d30;font-size:.9rem;scroll-margin-top:6rem}
.mb-order-care > .order-help-receipt {grid-column:1/-1;margin:0}
.order-problem > summary {display:flex;align-items:center;gap:8px;list-style:none}
.order-problem > summary::-webkit-details-marker {display:none}
.order-problem > summary::after {content:'';flex:none;width:9px;height:9px;margin-inline-start:auto;border:solid currentColor;border-width:0 2.5px 2.5px 0;transform:translateY(-2px) rotate(45deg)}
.order-problem[open] > summary::after {transform:translateY(2px) rotate(225deg)}
</style>
@endpush
@push('scripts')
<script>
(() => {
    const form = document.querySelector('[data-private-order-help]');
    if (!form || !window.fetch || !window.AbortController) return;
    const submit = form.querySelector('button');
    const message = form.elements.message;
    const status = form.nextElementSibling;
    const recovery = form.querySelector('[data-order-help-sign-in]');
    const signIn = recovery.querySelector('a');
    const signInMessage = 'Your message is still here. Sign in, then return to this tab and try again.';
    let needsSession = false;

    async function reopenOrder(signal) {
        const response = await fetch(signIn.href, {mode:'same-origin', redirect:'manual', cache:'no-store', signal});
        if (response.status === 404) {
            status.textContent = 'This order isn’t available to the signed-in account. Use the account that placed the order.';
            return false;
        }
        if (response.type === 'opaqueredirect' || [401,403,419].includes(response.status)) {
            status.textContent = signInMessage;
            return false;
        }
        if (!response.ok) throw new Error();
        const page = document.createElement('template');
        page.innerHTML = await response.text();
        const reopened = page.content.querySelector('[data-private-order-help]');
        const token = reopened?.elements._token?.value;
        if (!token || reopened.dataset.privateOrderHelp !== form.dataset.privateOrderHelp) {
            status.textContent = signInMessage;
            return false;
        }
        form.elements._token.value = token;
        needsSession = false;
        recovery.hidden = true;
        return true;
    }

    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (submit.disabled) return;
        const request = new AbortController();
        const timeout = setTimeout(() => request.abort(), 15000);
        submit.disabled = true;
        submit.textContent = 'Sending…';
        message.readOnly = true;
        status.hidden = true;
        let sent = false;
        try {
            if (needsSession && !await reopenOrder(request.signal)) return;
            const response = await fetch(form.action, {
                method:'POST', mode:'same-origin', redirect:'error', signal:request.signal,
                headers:{Accept:'application/json'}, body:new FormData(form),
            });
            if (response.ok) {
                const result = await response.json();
                if (!/^MM-[1-9]\d*$/.test(result.reference)) throw new Error();
                status.textContent = 'Sent privately to support. Reference ' + result.reference + '.';
                const receipt = document.getElementById('order-help-receipt');
                if (receipt) receipt.hidden = true;
                message.value = '';
                form.classList.remove('stack');
                form.hidden = true;
                sent = true;
            } else if (response.status === 429) {
                const minutes = Math.max(1, Math.ceil((Number(response.headers.get('Retry-After')) || 600) / 60));
                status.textContent = 'Too many attempts. Retry in ' + minutes + (minutes === 1 ? ' minute.' : ' minutes.');
            } else if (response.status === 422) {
                status.textContent = 'Describe the problem in 5 to 3,000 characters.';
            } else if ([401,403,419].includes(response.status)) {
                needsSession = true;
                recovery.hidden = false;
                status.textContent = signInMessage;
            } else if (response.status === 404) {
                status.textContent = 'This order isn’t available to the signed-in account. Use the account that placed the order.';
                needsSession = true;
                recovery.hidden = false;
            } else if (response.status === 409) {
                status.textContent = 'Your earlier message was received. Send these changes as a new request.';
                form.elements.request_id.value = @json((string) Str::uuid());
                submit.textContent = 'Send new request';
            } else {
                throw new Error();
            }
        } catch {
            status.textContent = needsSession ? 'We couldn’t reopen this order. Check your connection and try again.'
                : 'We couldn’t confirm delivery. Retry with the same message.';
        } finally {
            clearTimeout(timeout);
            if (!sent) {
                submit.disabled = false;
                message.readOnly = false;
                if (submit.textContent === 'Sending…') submit.textContent = 'Try again';
            }
            status.hidden = false;
            submit.classList.toggle('secondary', needsSession);
            const focus = needsSession ? signIn : status;
            focus.focus({preventScroll:true});
            focus.scrollIntoView({block:'nearest'});
        }
    });
})();
</script>
@endpush
