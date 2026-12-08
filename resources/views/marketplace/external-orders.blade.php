@extends('marketplace.management-layout', ['consoleRole'=>'maker', 'consoleContext'=>$maker->name, 'consoleBase'=>'/maker/'.$maker->id])
@section('title', 'Store order delivery')
@section('content')
<main class="page-shell narrow">
    <a class="back-link" href="{{ route('marketplace.public.maker.dashboard', $maker->id) }}">Maker workspace</a>
    <h1>Store order delivery</h1>
    <p>Connect a product to receive its paid Markets &amp; Makers orders in Wix or Squarespace. Your store handles fulfillment. Customers use Markets &amp; Makers for payment and pickup confirmation.</p>
    @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
    @if($connections->isNotEmpty() && $listings->isNotEmpty())
        <form class="panel stack" method="post" action="{{ route('marketplace.public.external-orders.bind', $maker->id) }}">@csrf
            <label>Approved listing<select name="listing" required>@foreach($listings as $listing)<option value="{{ $listing->id }}">{{ $listing->title }}</option>@endforeach</select></label>
            <label>Verified store<select name="connection" required>@foreach($connections as $connection)<option value="{{ $connection->id }}">{{ ucfirst($connection->provider) }} · {{ $connection->external_account_label }}</option>@endforeach</select></label>
            <label>Store product ID<input name="product" required maxlength="100"></label><label>Store variant ID<input name="variant" required maxlength="100"></label>
            <label><input name="accept" value="1" type="checkbox" required>Send this listing’s paid orders and necessary delivery details to my store, using my agreed marketplace fees and return policy.</label>
            <button class="button">Verify and connect product</button>
        </form>
    @else<p>Order delivery becomes available once your store has verified catalog and order access and you have an approved product listing.</p>@endif
    @foreach($bindings as $binding)
        <article class="panel"><h2>{{ $listings->firstWhere('id', $binding->payload['listing'] ?? 0)?->title ?? 'Connected listing' }}</h2>
            <p>{{ ucfirst($binding->payload['provider']) }} · {{ ucfirst($binding->status) }}</p>
            @if($binding->status === 'active')<form method="post" action="{{ route('marketplace.public.external-orders.pause', [$maker->id,$binding->uuid]) }}">@csrf
                <button class="button secondary">Pause new orders</button></form>@endif
        </article>
    @endforeach
</main>
@endsection
