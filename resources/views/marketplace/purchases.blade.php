@extends('marketplace.layout')
@section('title', 'Makers I’ve bought from')
@push('head')
    <link rel="stylesheet" href="/images/marketplace/basket/purchases.css">
@endpush
@section('content')
@if(!$customer)
    <div class="maker-history">
        <section class="mh-card mh-empty">
            <img src="/images/marketplace/basket/basket.svg" alt="" width="70" height="70">
            <h1>Your purchases are private</h1>
            <a class="button" href="{{ route('marketplace.public.account') }}">Sign in</a>
        </section>
    </div>
@else
@php($choosing = $find !== '' || $shop)
<div class="maker-history">
    <header>
        <h1>{{ $choosing ? 'Add a receipt' : 'Your purchases' }}</h1>
        <a class="button secondary" href="{{ route($choosing ? 'marketplace.public.purchases' : 'marketplace.public.account.orders') }}">{{ $choosing ? 'All purchases' : 'Orders' }}</a>
    </header>
    <div class="mh-columns">
        @unless($choosing)
            <section aria-label="Makers I’ve bought from" class="mh-shops">
                @forelse($groups as $id => $purchases)
                    @php($maker = $makers->get($id))
                    <article class="mh-card">
                        @if($maker?->status === 'approved')
                            <header>
                                <a class="mh-maker" href="{{ route('marketplace.public.maker', $maker->slug) }}">
                                    @include('marketplace.partials.craft-avatar')
                                    <span><strong>{{ $maker->name }}</strong><small>{{ $maker->city }}</small></span>
                                </a>
                                <a class="button" href="{{ route('marketplace.public.maker', ['slug'=>$maker->slug,'section'=>'products']) }}#maker-goods" aria-label="Shop again at {{ $maker->name }}">Shop again</a>
                            </header>
                        @else
                            <strong>{{ $maker?->name ?? 'Previous maker' }}</strong> · Shop unavailable
                        @endif
                        @foreach($purchases as $purchase)
                            <div class="mh-order">
                                <div>
                                    <small>{{ \Carbon\CarbonImmutable::parse($purchase['purchased'])->format('M j, Y') }} · {{ $purchase['label'] }}</small>
                                    @foreach($purchase['items'] as $line)
                                        <p><strong>{{ $line['title'] }}</strong>@if(!empty($line['option'])) · {{ $line['option'] }}@endif @if(($line['quantity'] ?? 0)>1)<span>× {{ $line['quantity'] }}</span>@endif</p>
                                    @endforeach
                                </div>
                                @if(isset($purchase['receipt']))
                                    <a class="button secondary" href="{{ $purchase['receipt'] }}">Receipt</a>
                                @elseif(isset($purchase['uuid']))
                                    <form action="{{ route('marketplace.public.purchases.forget', $purchase['uuid']) }}" method="post">@csrf @method('DELETE')
                                        <button class="button secondary">Remove note</button>
                                    </form>
                                @endif
                            </div>
                        @endforeach
                    </article>
                @empty
                    <div class="mh-card mh-empty">
                        <img src="/images/marketplace/basket/basket.svg" width="70" height="70" alt="">
                        <h2>No purchases yet</h2>
                        <a class="button" href="{{ route('marketplace.public.shop') }}">Explore the shop</a>
                    </div>
                @endforelse
            </section>
        @endunless
        <div class="mh-tools">
            @if(!$choosing && $requests->isNotEmpty())
                <section class="mh-card"><h2>Receipt requests</h2>
                    @foreach($requests as $note)
                        <div class="mh-request">
                            <strong>{{ $note->payload['product'] }}</strong>
                            <small>{{ $makers->get($note->payload['maker_id'])?->name ?? 'Previous maker' }} · {{ \Carbon\CarbonImmutable::parse($note->payload['purchased'])->format('M j, Y') }}</small>
                            <p>{{ $note->status === 'pending' ? 'Waiting for maker confirmation' : 'The maker couldn’t confirm this receipt' }}</p>
                            <form action="{{ route('marketplace.public.purchases.forget', $note->uuid) }}" method="post">@csrf @method('DELETE')
                                <button class="button secondary">{{ $note->status === 'pending' ? 'Cancel request' : 'Remove request' }}</button>
                            </form>
                        </div>
                    @endforeach
                </section>
            @endif
            <section id="add-receipt" class="mh-card">
                @unless($choosing)<h2>Add a receipt</h2>@endunless
                @if(!$shop)
                    <form method="get" action="{{ route('marketplace.public.purchases') }}" class="mh-lookup">
                        <label>Maker name<input type="search" name="find" maxlength="80" required value="{{ $find }}" placeholder="Search shops"></label>
                        <button class="button{{ $choosing ? '' : ' secondary' }}">Search</button>
                    </form>
                    @if($find !== '')
                        @forelse($matches as $maker)
                            <a class="mh-maker mh-match" href="{{ route('marketplace.public.purchases', ['maker'=>$maker->id]) }}">
                                @include('marketplace.partials.craft-avatar')
                                <span><strong>{{ $maker->name }}</strong><small>{{ $maker->city }}</small></span>
                                <span class="button secondary">Select</span>
                            </a>
                        @empty
                            <p>No matching maker. Try part of their name.</p>
                        @endforelse
                    @endif
                @else
                    <header>
                        <div class="mh-maker">
                            @include('marketplace.partials.craft-avatar',['maker'=>$shop])
                            <span><strong>{{ $shop->name }}</strong><small>{{ $shop->city }}</small></span>
                        </div>
                        <a class="button secondary" href="{{ route('marketplace.public.purchases',['find'=>Str::limit($shop->name, 80, '')]) }}">Change</a>
                    </header>
                    <form action="{{ route('marketplace.public.purchases.claim') }}" method="post" class="mh-claim">@csrf
                        <input type="hidden" name="maker" value="{{ $shop->id }}">
                        <label>Where did you buy it?<select name="source" required>
                            <option value="">Choose a source</option>
                            @foreach($sources as $key=>$label)<option value="{{ $key }}" @selected(old('source') === $key)>{{ $label }}</option>@endforeach
                        </select></label>
                        <label>Order or receipt number<input name="reference" required autocomplete="off" maxlength="80" aria-describedby="receipt-privacy"></label>
                        <small id="receipt-privacy">Leave out card details, addresses and links.</small>
                        <label>Purchase date<input type="date" name="purchased" value="{{ old('purchased') }}" max="{{ now()->toDateString() }}" required></label>
                        <label>Product name<input name="product" value="{{ old('product') }}" maxlength="120" required></label>
                        <label class="mh-consent"><input type="checkbox" name="consent" value="1" required><span>Share {{ $customer->email }} and these receipt details with {{ $shop->name }} to confirm my purchase.</span></label>
                        <button class="button">Request confirmation</button>
                        <small>Confirmation adds a private note. No charge, new order or automatic follow.</small>
                    </form>
                @endif
            </section>
        </div>
    </div>
</div>
@endif
@endsection
