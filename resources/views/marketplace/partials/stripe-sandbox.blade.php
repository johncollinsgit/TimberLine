@if(config('marketplace.checkout_provider') === 'everbranch')
<section class="panel">
    <h2>Stripe sandbox callback</h2>
    @if(\App\Models\Marketplace\Checkout::where('provider', 'stripe')->latest('id')->value('failure_code') === 'stripe_tax_setup')
        <p role="alert">Stripe blocked the last checkout. Check the head office address and default product tax code in Stripe Tax.</p>
    @endif
    @if($stripeSandbox->configured($merchantStore))
        @php($verifiedSandbox = $stripeSandbox->verified($merchantStore))
        @if($verifiedSandbox)
            <p>Signed callback received for a $1.00 test payment on {{ $verifiedSandbox->result['verified_at'] }}.</p>
            <p>{{ $verifiedSandbox->payload['binding']['live_account_id'] ? 'This check matches the configured live merchant mapping.' : 'This check covers only the sandbox account. Verify again after the live merchant is mapped.' }}</p>
        @else
            <p>Awaiting a verified test payment for the current merchant configuration.</p>
        @endif
        <form method="post" action="{{ route('marketplace.operator.stripe-sandbox') }}">
            @csrf
            <input type="hidden" name="uuid" value="{{ $stripeSandbox->requestId($merchantStore, auth()->user()) }}">
            <p>Use a Stripe test card and a synthetic email address. Public checkout and maker balances stay as configured.</p>
            <button class="button" type="submit">Open $1.00 Stripe sandbox Checkout</button>
        </form>
    @else
        <p>Configure this store’s Stripe sandbox account, test API key and sandbox webhook signing secret to run a test payment.</p>
    @endif
</section>
@endif
