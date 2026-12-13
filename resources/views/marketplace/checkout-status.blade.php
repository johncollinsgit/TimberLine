@extends('marketplace.layout')
@section('title', 'Your checkout')
@section('content')
<div class="page-shell narrow">
    <section class="panel">
        <span class="eyebrow">{{ $attempt->status === 'paid' ? 'THANK YOU FOR SHOPPING SMALL.' : 'YOUR CHECKOUT' }}</span>
        <h1>{{ $attempt->status === 'paid' ? 'A good find, confirmed.' : 'Checking your order.' }}</h1>
        @if($attempt->status === 'paid')
            <p>Your payment has been verified. {{ isset($choices) ? 'Open Your orders for tracking and pickup details.' : 'Sign in with your checkout email for tracking and pickup details.' }}</p>
        @else
            <p>We’re waiting for your payment confirmation. This may take a moment. You can return to your bag while we check.</p>
        @endif
        @if($attempt->order)<p>Order {{ $attempt->order->number }} · ${{ number_format($attempt->order->total_cents/100,2) }}</p>@endif
        @if($attempt->status === 'paid')
            <p>Your payment was collected by Markets &amp; Makers by Evergrove Software LLC. To request a return, open the item in Your orders and contact its maker.</p>
        @endif
        <div class="inline-actions">
            <a class="button" href="{{ route('marketplace.public.account.orders') }}">Your orders</a>
            @if($attempt->status === 'paid')<a class="text-link" href="{{ route('marketplace.public.market-life') }}">My Markets</a>@endif
            <a href="/cart">Back to your bag</a>
        </div>
    </section>
    @if($attempt->status === 'paid' && isset($choices))
        @include('marketplace.partials.market-connections')
    @endif
</div>
@endsection
