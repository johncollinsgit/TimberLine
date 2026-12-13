@extends('marketplace.layout')
@section('title', $row->title)
@section('content')
<article class="page-shell narrow">
    <a class="text-link" href="{{ route('marketplace.public.maker', $row->maker->slug) }}">{{ $row->maker->name }}</a>
    <h1>{{ $row->title }}</h1>
    @if($row->snapshot['photo'])<img src="{{ $row->snapshot['photo'] }}" alt="{{ $row->title }}" width="580" loading="lazy">@endif
    <p>{{ $row->snapshot['option'] }} · ${{ number_format($row->snapshot['price_cents'] / 100, 2) }}</p>
    @if($canBuy)
        <form method="post" action="{{ route('marketplace.public.channel.checkout', $row->id) }}">@csrf
            <input type="hidden" name="key" value="{{ (string) Str::uuid() }}">
            <label>Quantity<input type="number" min="1" max="99" name="quantity" value="1" required></label>
            <button class="button" formaction="{{ route('marketplace.public.channel.bag.add', $row->id) }}">Add to bag</button>
            <button class="button secondary">Continue to Shopify checkout</button>
            <p class="fine-print">{{ $row->maker->name }} receives your order, fulfills it, and handles returns. Shop Pay appears when available.</p>
        </form>
    @else<p>Preview this find and save it to your favorites.</p>@endif
    @if($viewer)
        <form action="{{ route('marketplace.public.selected-catalog.save', $row->id) }}" method="post">@csrf
            <input type="hidden" name="selected" value="{{ $saved ? 0 : 1 }}">
            <button class="button" aria-pressed="{{ $saved ? 'true' : 'false' }}">{{ $saved ? 'Remove from favorites' : 'Save product' }}</button>
        </form>
    @else<a class="button" href="{{ route('marketplace.public.account') }}">Sign in to save</a>@endif
</article>
@endsection
