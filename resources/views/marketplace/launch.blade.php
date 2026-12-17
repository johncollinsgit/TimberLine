@extends('marketplace.management-layout', ['consoleRole' => 'operator', 'consoleContext' => 'Markets & Makers', 'consoleTab' => 'launch', 'consoleTitle' => 'Launch controls', 'consoleBase' => '/marketplace/operations'])
@section('title', 'Launch controls · Markets & Makers')
@section('content')
@php
    $eligible = collect($choices)->filter(fn ($choice) => $choice['blockers'] === [])->keys();
    $shops = $eligible->reject(fn ($key) => $key === 'marketplace');
    $defaults = $selected ?: ($shops->isNotEmpty() ? $shops->all() : $eligible->all());
@endphp
<div class="page-shell">
    <h1>Launch controls</h1>
    <p>{{ $selected ? 'Checkout is switched on for '.count($selected).' sales channel'.(count($selected) === 1 ? '.' : 's.') : 'Paid checkout is paused.' }} People can still discover makers and browse the catalog.</p>
    <form method="post" action="{{ route('marketplace.operator.launch.activate') }}">
        @csrf
        <input type="hidden" name="revision" value="{{ $revision }}">
        <h2>Where shoppers can pay</h2>
        @foreach($choices as $key => $choice)
            <section class="panel">
                <div class="heading-row">
                    <label><input type="checkbox" name="channels[]" value="{{ $key }}" @checked(in_array($key, (array) old('channels', $defaults), true)) @disabled($choice['blockers'])> <strong>{{ $choice['name'] }}</strong></label>
                    <span class="badge">{{ $choice['blockers'] ? 'Needs setup' : (in_array($key, $selected, true) ? 'Open' : 'Ready') }}</span>
                </div>
                <p>{{ $choice['description'] }}</p>
                @if($choice['blockers'])
                    <ul>@foreach($choice['blockers'] as $reason)<li>{{ $reason }}</li>@endforeach</ul>
                @endif
                <a href="{{ $choice['setup'] }}">{{ $choice['action'] }}</a>
                @if($key === 'marketplace' && $merchant)
                    · <a href="{{ route('tenant-payments.index', ['tenant' => $merchant->slug]) }}">Finish Stripe onboarding for {{ $merchant->name }}</a>
                @endif
            </section>
        @endforeach
        @if(count($choices) === 1)
            <section class="panel"><h3>Maker-hosted Shopify checkout</h3><p>Connect an approved maker’s Shopify store and publish a product. Each participating shop takes a separate payment and fulfills its own order.</p><a href="{{ route('marketplace.operator.index', ['tab'=>'makers']) }}">Review makers</a> · <a href="{{ route('marketplace.operator.channel-commissions') }}">Review store commissions</a></section>
        @endif
        @if($eligible->isEmpty())<p>Complete the setup for at least one sales channel to open checkout.</p>@endif
        <button type="submit" class="button" @disabled($eligible->isEmpty())>{{ $selected ? 'Save open channels' : (app()->isProduction() ? 'Go live' : 'Rehearse launch') }}</button>
    </form>
    @if($selected)
        <form class="section-box" method="post" action="{{ route('marketplace.operator.launch.pause') }}">@csrf<input type="hidden" name="revision" value="{{ $revision }}"><button class="button secondary">Pause new checkouts</button></form>
    @endif
    <section class="panel section-box"><h2>After the sale</h2>
        <div class="inline-actions"><a href="{{ route('marketplace.operator.index', ['tab'=>'orders']) }}">Manage orders</a><a href="{{ route('marketplace.operator.pickup') }}">Manage market pickups</a><a href="{{ route('marketplace.operator.support') }}">Open support inbox</a></div>
        @if($support)
            <p>Latest support text for MM-{{ $support->subject_id }} · {{ match($support->status) {
                'paused' => 'Inbox only', 'accepted' => 'Accepted by Twilio, awaiting a delivery receipt', 'delivered' => 'Delivered',
                'undelivered', 'failed' => 'Delivery failed', 'review' => 'Delivery needs review', default => ucfirst($support->status)
            } }}
                @if($support->result['error_code'] ?? null)
                    (Twilio {{ $support->result['error_code'] }})
                    @if((int) $support->result['error_code'] === 30034)
                        · Sender registration required
                    @endif
                @endif
            </p>
            @if($support->status === 'accepted')
                <form action="{{ route('marketplace.operator.launch.receipt') }}" method="post">@csrf<button class="button secondary compact">Check delivery receipt</button></form>
            @endif
        @else
            <p>Support texts have no delivery history yet. Tickets appear in the support inbox.</p>
        @endif
    </section>
</div>
@endsection
