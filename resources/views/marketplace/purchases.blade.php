@extends('marketplace.layout')
@section('title', 'Makers I’ve bought from')
@section('content')
<div class="page-shell narrow">
    <a class="text-link" href="{{ route('marketplace.public.account.orders') }}">Back to your orders</a>
    <h1>Makers I’ve bought from</h1>
    <p>Private to you. Find a shop again, see where the maker will be next or add a purchase from a different shop.</p>
    <a class="button secondary" href="#add-receipt">Add a past purchase</a>
    @forelse($groups as $id => $purchases)
        @php($maker = $makers->get($id))
        <article class="panel">
            @if($maker?->status === 'approved')
                <a class="board-maker" href="{{ route('marketplace.public.maker', $maker->slug) }}">
                    @include('marketplace.partials.craft-avatar')
                    <span><strong>{{ $maker->name }}</strong><small>{{ $maker->city }}</small></span>
                </a>
                <div class="creator-links">
                    <a class="text-link" href="{{ route('marketplace.public.maker', ['slug'=>$maker->slug,'section'=>'products']) }}">Shop again</a>
                    <a class="text-link" href="{{ route('marketplace.public.maker', $maker->slug) }}">Visit maker page</a>
                </div>
            @else
                <strong>{{ $maker?->name ?? 'Previous maker' }}</strong> · Shop unavailable
            @endif
            @foreach($purchases as $purchase)
                <div class="section-box">
                    <strong>{{ $purchase['product'] }}</strong>
                    <p>{{ $purchase['purchased'] }} · {{ $purchase['label'] }}</p>
                    @if(isset($purchase['receipt']))
                        <a class="text-link" href="{{ $purchase['receipt'] }}">See receipt</a>
                    @else
                        <form method="post" action="{{ route('marketplace.public.purchases.forget', $purchase['uuid']) }}">@csrf @method('DELETE')
                            <button class="text-button">Remove this purchase note</button>
                        </form>
                    @endif
                </div>
            @endforeach
        </article>
    @empty
        <p class="notice">Your paid marketplace purchases will appear here. Bought something at a booth? Find the maker below.</p>
    @endforelse

    @if($requests->isNotEmpty())
        <section class="panel"><h2>Receipt requests</h2>
            @foreach($requests as $note)
                <div class="section-box">
                    <strong>{{ $makers->get($note->payload['maker_id'])?->name ?? 'Previous maker' }} · {{ $note->payload['product'] }}</strong>
                    <p>{{ $note->payload['purchased'] }} · {{ $note->status === 'pending' ? 'Waiting for maker confirmation' : 'The maker couldn’t confirm this receipt' }}</p>
                    <form action="{{ route('marketplace.public.purchases.forget', $note->uuid) }}" method="post">@csrf @method('DELETE')
                        <button class="text-button">{{ $note->status === 'pending' ? 'Cancel request' : 'Remove request' }}</button>
                    </form>
                </div>
            @endforeach
        </section>
    @endif

    <section id="add-receipt" class="panel">
        <h2>Add a past purchase</h2>
        @if(!$shop)
            <form method="get" action="{{ route('marketplace.public.purchases') }}#add-receipt" class="stack">
                <label>Who made it?<input type="search" name="find" maxlength="80" placeholder="Search by shop name" required value="{{ $find }}"></label>
                <button class="button">Find the maker</button>
            </form>
            @if($find !== '')
                @forelse($matches as $maker)
                    <a class="board-maker" href="{{ route('marketplace.public.purchases', ['maker'=>$maker->id]) }}#add-receipt">
                        @include('marketplace.partials.craft-avatar')
                        <span><strong>{{ $maker->name }}</strong><small>{{ $maker->city }}</small></span>
                    </a>
                @empty
                    <p>No matching maker. Try part of their name.</p>
                @endforelse
            @endif
        @else
            <h3>{{ $shop->name }} · {{ $shop->city }}</h3>
            <a class="text-link" href="{{ route('marketplace.public.purchases') }}#add-receipt">Choose another maker</a>
            <p>Use your order number and the product name. Leave out card details, addresses and receipt links. Only request purchases made with your account email.</p>
            <form action="{{ route('marketplace.public.purchases.claim') }}" method="post" class="stack">@csrf
                <input type="hidden" name="maker" value="{{ $shop->id }}">
                <label>Where did you buy it?<select name="source" required>
                    <option value="">Choose a source</option>
                    @foreach($sources as $key => $label)<option value="{{ $key }}" @selected(old('source') === $key)>{{ $label }}</option>@endforeach
                </select></label>
                <label>Order or receipt number<input name="reference" required autocomplete="off" maxlength="80"></label>
                <label>Purchase date<input type="date" name="purchased" value="{{ old('purchased') }}" max="{{ now()->toDateString() }}" required></label>
                <label>Product name<input name="product" value="{{ old('product') }}" maxlength="120" required></label>
                <label class="check"><input type="checkbox" name="consent" value="1" required>Share my email ({{ $customer->email }}) and these receipt details with {{ $shop->name }} to confirm this purchase.</label>
                <button class="button">Ask the maker to confirm</button>
                <small>We’ll save a private note if the maker confirms. This won’t place another order, charge you, or follow the shop.</small>
            </form>
        @endif
    </section>
</div>
@endsection
