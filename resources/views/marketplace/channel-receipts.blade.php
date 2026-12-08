@extends('marketplace.layout')
@section('title', 'Store receipts')
@section('content')
<main class="page-shell narrow"><h1>Your store receipts</h1>
    @forelse($receipts as $checkout)
        <a class="order-summary panel" href="{{ route('marketplace.public.channel.receipt', $checkout->uuid) }}"><strong>{{ $checkout->snapshot['title'] }}</strong><span>{{ $checkout->snapshot['maker'] }} · {{ $checkout->paid_at ? str($checkout->status)->replace('_', ' ')->ucfirst() : 'Awaiting payment confirmation' }}</span></a>
    @empty<p>Purchases you start with a connected Shopify maker appear here.</p>@endforelse
    {{ $receipts->links('marketplace.partials.pagination') }}
</main>
@endsection
