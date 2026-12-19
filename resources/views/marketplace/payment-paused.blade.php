@extends('marketplace.layout')
@section('title', 'Review your bag')
@section('content')
    <div class="page-shell narrow">
        <section class="panel stack">
            <h1>Review your bag</h1>
            <p>{{ $checkout->provider === 'shop_pay' ? 'Shop Pay' : 'PayPal' }} is unavailable for this order. Return to your bag to cancel this unpaid checkout.</p>
            <form method="post" action="/checkout/{{ $checkout->uuid }}/{{ $checkout->provider === 'shop_pay' ? 'shop-pay/cancel' : 'paypal' }}">
                @csrf
                <button class="button" name="action" value="cancel">Return to bag</button>
            </form>
        </section>
    </div>
@endsection
