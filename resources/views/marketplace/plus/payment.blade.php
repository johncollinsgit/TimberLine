@extends('marketplace.layout')
@section('title', 'Maker Plus checkout')
@push('head')
<script src="https://js.stripe.com/clover/stripe.js" defer></script>
<style>
.plus-payment{max-width:46rem;margin-inline:auto;padding:clamp(.9rem,3vw,2rem);display:grid;gap:.8rem}
.plus-payment h1{font-size:clamp(1.6rem,4vw,2.2rem);margin:0}
.plus-payment p{margin:0}
.plus-payment nav{display:flex;align-items:center;gap:.6rem;justify-content:space-between;flex-wrap:wrap}
.plus-payment .button{border-radius:.7rem;min-height:44px;padding-inline:.8rem}
.plus-payment #maker-plus-payment-frame:empty{display:none}
.plus-payment .plus-summary{color:#4a5d50;font-size:.9rem}
</style>
@endpush
@section('content')
<section class="plus-payment">
    <nav aria-label="Maker Plus checkout">
        <h1>Maker Plus checkout</h1>
        <a class="button secondary" href="{{ route('marketplace.public.plus.workspace', $id) }}">Back to Maker Plus</a>
    </nav>
    <p class="plus-summary">Cancel anytime in Manage billing.</p>
    <p id="maker-plus-payment-state" role="status">Loading secure payment…</p>
    <div id="maker-plus-payment-frame"></div>
    <form method="post" action="{{ route('marketplace.public.plus.checkout', $id) }}">
        @csrf
        <input type="hidden" name="billing_offer" value="{{ $offer }}">
        <input type="hidden" name="presentation" value="hosted">
        <button class="button secondary" name="billing_consent" value="yes">Use Stripe’s checkout page</button>
    </form>
</section>
<script>
document.addEventListener('DOMContentLoaded', async () => {
    const state = document.getElementById('maker-plus-payment-state');
    try {
        const stripe = Stripe(@js(config('marketplace.stripe_platform.publishable_key')));
        const checkout = await stripe.createEmbeddedCheckoutPage({
            fetchClientSecret: async () => @js($secret),
            onComplete: () => window.location.replace(@js(route('marketplace.public.plus.workspace', ['id'=>$id,'payment'=>'submitted']))),
        });
        checkout.mount('#maker-plus-payment-frame');
        state.hidden = true;
    } catch {
        state.textContent = 'The secure form did not load. Retry from Maker Plus or continue on Stripe.';
    }
});
</script>
@endsection
