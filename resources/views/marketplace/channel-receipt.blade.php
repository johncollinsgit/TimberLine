@extends('marketplace.layout')
@section('title', 'Shopify order')
@section('content')
<article class="page-shell narrow">
    <a class="back-link" href="{{ route('marketplace.public.channel.receipts') }}">Your store receipts</a>
    <h1>{{ $checkout->snapshot['title'] }}</h1>
    <p>{{ $checkout->snapshot['maker'] }} · Quantity {{ $checkout->snapshot['quantity'] }}</p>
    @if(count($checkout->snapshot['lines'] ?? []) > 1)
        <ul>@foreach($checkout->snapshot['lines'] as $item)
            <li>{{ $item['title'] }} @if(filled($item['option'] ?? null) && $item['option'] !== 'Default Title') · {{ $item['option'] }} @endif · Qty {{ $item['quantity'] }}</li>
        @endforeach</ul>
    @endif
    @if($receipt = $checkout->provider_cart['receipt'] ?? null)
        <h2>Order {{ $receipt['number'] }}</h2>
        <p>{{ str($receipt['payment'])->replace('_', ' ')->lower()->ucfirst() }} · {{ str($receipt['fulfillment'])->replace('_', ' ')->lower()->ucfirst() }}</p>
        <p>Order total ${{ number_format($receipt['gross_cents'] / 100, 2) }}@if($receipt['refund_cents']) · Refunded ${{ number_format($receipt['refund_cents'] / 100, 2) }}@endif</p>
        <p>Contact {{ $checkout->snapshot['maker'] }} using your Shopify order confirmation for shipping and returns.</p>
        @if($receipt['test'])<p>Development store test order</p>@endif
    @else
        <p>Awaiting payment confirmation from Shopify.</p>
        @if($canResume)
            <form method="post" action="{{ route('marketplace.public.channel.resume', $checkout->uuid) }}">
                @csrf
                <button class="button" type="submit">Return to Shopify checkout</button>
            </form>
        @endif
    @endif
</article>
@endsection
