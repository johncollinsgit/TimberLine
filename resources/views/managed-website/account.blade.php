@extends('managed-website.store-layout')
@section('store-content')
@php
    $sawyer = data_get($site->settings, 'theme_key') === 'sawyer-naturals';
    $action = $sawyer ? 'sn-btn' : 'store-button';
@endphp
<style>
    .shopper-account{max-width:760px;padding-block:clamp(20px,4vw,44px);overflow-wrap:anywhere}
    .shopper-account h1{font-size:clamp(1.65rem,4vw,2.3rem);margin:0 0 12px}
    .shopper-account h2{font:inherit;font-weight:650;font-size:1.25rem;margin:0 0 8px}
    .shopper-account p{margin:0;line-height:1.45}
    .shopper-account a{color:inherit;text-underline-offset:.18em}
    .shopper-account section{margin-top:22px}
    .shopper-account button,.shopper-account input{font-family:inherit;font-size:1rem;min-height:46px}
    .shopper-account input{display:block;width:100%;box-sizing:border-box;margin-top:5px;border:1px solid #9caea4;border-radius:8px;padding:10px 12px;background:white;color:#172d23}
    .shopper-account .account-fields{display:grid;gap:12px;margin:14px 0;max-width:460px}
    .account-fields label{font-size:.9375rem;font-weight:600;min-width:0}
    .account-fields input{font-weight:400}
    .account-profile{grid-template-columns:repeat(2,minmax(0,1fr))}
    .account-profile label:last-of-type,.account-profile button{grid-column:1/-1}
    .account-summary{display:flex;align-items:center;justify-content:space-between;gap:12px;border-block:1px solid #d9ded6}
    .account-summary button{border:0;background:none;color:inherit;cursor:pointer;white-space:nowrap;text-decoration:underline;text-underline-offset:.18em}
    @media(min-width:600px){.account-profile button{justify-self:start}}
</style>
<section class="{{ $sawyer ? 'sn-wrap' : 'store-shell' }} shopper-account">
    <h1 class="{{ $sawyer ? 'sn-title' : '' }}">{{ $customer ? 'Your account' : 'Sign in' }}</h1>
    @if(session('account_status'))<p class="{{ $sawyer ? 'sn-alert' : 'store-notice' }}" role="status">{{ session('account_status') }}</p>@endif
    @if($errors->any())<p class="{{ $sawyer ? 'sn-alert sn-error' : 'store-notice' }}" role="alert">{{ $errors->first() }}</p>@endif
    @if(!$customer)
        <p>{{ ($returnToProduct ?? false) ? 'Enter your email for a secure link back to this product.' : 'Use your checkout email to see orders and tracking.' }}</p>
        <form class="account-fields" method="POST" action="{{ route('managed-website.store.account.link') }}">
            @csrf
            @if($returnToProduct ?? false)<input type="hidden" name="product" value="{{ request()->integer('product') }}">@endif
            <label>Email address<input required id="account-email" type="email" name="email" autocomplete="email"></label>
            <button class="{{ $action }}" type="submit">Email me a sign-in link</button>
        </form>
        <p>The link expires in 15 minutes. Keep it private.</p>
    @else
        <div class="account-summary">
            <p>{{ $customer->email }}</p>
            <form method="POST" action="{{ route('managed-website.store.account.logout') }}">@csrf<button type="submit">Sign out</button></form>
        </div>
        <section>
            <h2>Contact details</h2>
            <form method="POST" action="{{ route('managed-website.store.account.profile') }}" class="account-fields account-profile">
                @csrf
                <label>First name<input name="first_name" value="{{ $customer->first_name }}" autocomplete="given-name" maxlength="120"></label>
                <label>Last name<input name="last_name" value="{{ $customer->last_name }}" autocomplete="family-name" maxlength="120"></label>
                <label>Phone (optional)<input type="tel" name="phone" value="{{ $customer->phone }}" autocomplete="tel" maxlength="80"></label>
                <button class="{{ $action }}" type="submit">Save details</button>
            </form>
        </section>
        @if($savedProducts ?? null)
            @include('managed-website.account-wishlist')
        @endif
        <x-customer-commerce :snapshot="$customerCommerce ?? null" :rewards-label="$rewardsLabel ?? 'Rewards'" />
        <section>
            <h2>Order history</h2>
        @forelse($orders as $order)
            <article style="border-top:1px solid #d9ded6;padding:0 0 14px;display:flex;justify-content:space-between;gap:20px"><div><strong><a href="{{ route('managed-website.store.account.orders.show', ['number' => $order->number]) }}" style="display:inline-flex;align-items:center;min-height:44px;text-decoration:underline">{{ $order->number }}</a></strong><p style="color:#667068;font-size:13px">{{ $order->created_at->format('M j, Y') }} · {{ str($order->payment_status)->replace('_', ' ')->title() }} · {{ str($order->fulfillment_status)->replace('_', ' ')->title() }}</p><p style="font-size:13px">{{ $order->lines->pluck('title')->implode(', ') }}</p></div><strong style="margin-top:12px;white-space:nowrap">${{ number_format($order->total_cents/100,2) }}</strong></article>

        @empty
            <p class="{{ $sawyer ? 'sn-copy' : 'store-copy' }}">No orders yet.</p>
        @endforelse
        {{ $orders->links() }}
        </section>
    @endif
</section>
@endsection
