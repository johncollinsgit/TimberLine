@extends('marketplace.layout')
@section('title', 'Disconnect your Shopify store')
@section('content')
<section class="page-shell narrow ms-link">
    <h1>Disconnect your Shopify store?</h1>
    <p>You’re disconnecting <strong>{{ $domain }}</strong> from <strong>{{ $maker->name }}</strong>.</p>
    <form class="panel stack" method="post" action="{{ route('marketplace.public.channel.disconnect.submit', $handle) }}">
        @csrf
        <p>Shopify will remove this channel’s product feeds. New orders through this connection will stop. You still need to fulfill existing orders.</p>
        @if($direct)
            <p>Products shared through this connection will disappear from your maker page. You’ll need to select them again if you reconnect.</p>
        @else
            <p>Your separate Everbranch retail connection will stay in place.</p>
        @endif
        <p>Markets &amp; Makers will stay installed in Shopify. You can reconnect later from {{ $direct ? 'Shopify' : 'Connected store products in your workspace' }}.</p>
        <button class="button" name="disconnect" value="1">Disconnect maker account</button>
        <a class="text-link" href="{{ route('marketplace.public.maker.dashboard', $maker->id) }}">Keep connected</a>
    </form>
</section>
@endsection
