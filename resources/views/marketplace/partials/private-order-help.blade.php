@php
    $helpLine ??= null;
    $forReview = isset($helpLine);
    $sameForm = (string) old('order_id') === (string) $order->id
        && (string) old('order_line_id') === (string) $helpLine?->id;
    $supportBrand = ($basketPreview ?? false) ? 'Maker & Basket' : 'Markets & Makers';
@endphp
<details class="order-problem" @if($sameForm) open @endif>
    <summary>{{ ($compactReceipt ?? false) ? 'Report a problem' : 'Report a problem privately' }}</summary>
    <form class="stack" method="post" action="{{ route('marketplace.public.help.send') }}" data-private-order-help>
        @csrf
        <input type="hidden" name="request_id" value="{{ (string) Str::uuid() }}">
        <input type="hidden" name="order_id" value="{{ $order->id }}">
        @if($forReview)<input type="hidden" name="order_line_id" value="{{ $helpLine->id }}">@endif
        <input type="hidden" name="topic" value="Orders">
        <label>What happened{{ $forReview ? ' with this item' : ' with order '.$order->number }}?
            <textarea name="message" rows="3" required minlength="5" maxlength="3000" aria-describedby="support-privacy">{{ $sameForm && is_string(old('message')) ? old('message') : '' }}</textarea>
        </label>
        <small id="support-privacy">Only {{ $supportBrand }} support sees this message.</small>
        <button type="submit" class="button compact">Send to support</button>
    </form>
    <p role="status" aria-live="polite" tabindex="-1" hidden></p>
</details>
@push('scripts')
<script>
(() => {
    const form = document.querySelector('[data-private-order-help]');
    if (!form || !window.fetch || !window.AbortController) return;
    const submit = form.querySelector('button');
    const message = form.elements.message;
    const status = form.nextElementSibling;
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
            const response = await fetch(form.action, {
                method:'POST', mode:'same-origin', redirect:'error', signal:request.signal,
                headers:{Accept:'application/json'}, body:new FormData(form),
            });
            if (response.ok) {
                const result = await response.json();
                if (!/^MM-[1-9]\d*$/.test(result.reference)) throw new Error();
                status.textContent = 'Sent privately to support. Reference ' + result.reference + '.';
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
                status.textContent = 'Your session expired. Sign in again before sending.';
            } else if (response.status === 409) {
                status.textContent = 'Your earlier message was received. Send these changes as a new request.';
                form.elements.request_id.value = @json((string) Str::uuid());
                submit.textContent = 'Send new request';
            } else {
                throw new Error();
            }
        } catch {
            status.textContent = 'We couldn’t confirm delivery. Retry with the same message.';
        } finally {
            clearTimeout(timeout);
            if (!sent) {
                submit.disabled = false;
                message.readOnly = false;
                if (submit.textContent === 'Sending…') submit.textContent = 'Try again';
            }
            status.hidden = false;
            status.focus({preventScroll:true});
            status.scrollIntoView({block:'nearest'});
        }
    });
})();
</script>
@endpush
