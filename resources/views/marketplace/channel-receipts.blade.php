@extends('marketplace.layout')
@section('title', 'Shopify receipts')
@push('head')
    <link rel="stylesheet" href="/images/marketplace/basket/store-receipts.css">
@endpush
@section('content')
<div class="store-proof">
    <header>
        <h1>Shopify receipts</h1>
        <a class="button secondary" href="{{ route($signedIn ? 'marketplace.public.account.orders' : 'marketplace.public.cart') }}">{{ $signedIn ? 'Orders' : 'My bag' }}</a>
    </header>
    @forelse($receipts as $checkout)
        @include('marketplace.partials.store-receipt', ['detail' => false])
    @empty
        <div class="sr-card sr-empty">
            <img src="/images/marketplace/basket/basket.svg" width="64" height="64" alt="">
            <h2>No Shopify checkouts yet</h2>
            <a class="button" href="{{ route('marketplace.public.shop') }}">Explore the shop</a>
        </div>
    @endforelse
    {{ $receipts->links('marketplace.partials.pagination') }}
</div>
@endsection
