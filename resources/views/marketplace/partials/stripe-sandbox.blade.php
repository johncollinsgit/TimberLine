@if(config('marketplace.checkout_provider') === 'everbranch')
<section class="panel" id="marketplace-stripe-sandbox">
    <h2>{{ config('marketplace.stripe_sandbox.own_account') ? 'Marketplace' : 'Direct checkout' }} · Stripe sandbox</h2>
    @if(\App\Models\Marketplace\Checkout::where('provider', 'stripe')->latest('id')->value('failure_code') === 'stripe_tax_setup')
        <p role="alert">Stripe blocked the last checkout. Check the head office address and default product tax code in Stripe Tax.</p>
    @endif
    @if($stripeSandbox->configured($merchantStore))
        @php($verifiedSandbox = $stripeSandbox->verified($merchantStore))
        @if($verifiedSandbox)
            <p>Stripe confirmed the $1 test on {{ \Illuminate\Support\Carbon::parse($verifiedSandbox->result['verified_at'])->timezone('America/New_York')->format('M j, Y \a\t g:i a T') }}.</p>
            <p>{{ $verifiedSandbox->payload['binding']['live_account_id'] ? 'The test matches this store’s Stripe account.' : 'Test again after linking the live merchant account.' }}</p>
        @else
            <p>Awaiting a verified test payment for the current merchant configuration.</p>
        @endif
        <form method="post" action="{{ route('marketplace.operator.stripe-sandbox') }}">
            @csrf
            <input type="hidden" name="uuid" value="{{ $stripeSandbox->requestId($merchantStore, auth()->user()) }}">
            <p>Use a Stripe test card and a fictional email. No money moves.</p>
            <button class="button" type="submit">{{ $verifiedSandbox ? 'Repeat $1 sandbox test' : 'Open $1.00 Stripe sandbox Checkout' }}</button>
        </form>
    @else
        <p>Configure this store’s Stripe sandbox account, test API key and sandbox webhook signing secret to run a test payment.</p>
    @endif
</section>
@endif
