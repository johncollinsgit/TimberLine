@extends('marketplace.management-layout', ['consoleRole' => 'operator', 'consoleContext' => 'Markets & Makers', 'consoleTab' => 'launch', 'consoleTitle' => 'Launch controls', 'consoleBase' => '/marketplace/operations'])
@section('title', 'Launch controls · Markets & Makers')
@push('head')
<style>
.mm-launch { max-width: 900px; margin-inline: auto; padding-block: .5rem 1.5rem; }
.mm-launch :is(h1,h2,p) { margin: 0; }
.mm-launch h1 { font-size: 1.4rem; }
.mm-launch h2 { font-size: 1rem; }
.mm-launch-header, .mm-launch-channel header, .mm-launch-check, .mm-launch-tools { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .5rem 1rem; }
.mm-launch-header { margin-bottom: .9rem; }
.mm-launch-meta { font-size: .8125rem; color: var(--muted); }
.mm-launch-meta time { white-space: nowrap; }
.mm-launch-tools { justify-content: flex-start; }
.mm-launch-tools :is(a,button), .mm-launch-check a, .mm-launch label, .mm-launch summary { min-height: 44px; display: inline-flex; align-items: center; }
.mm-launch :is(a,button) { overflow-wrap: anywhere; }
.mm-launch-channel { padding: .6rem 0; border-top: 1px solid var(--line); }
.mm-launch-channel header label { margin: 0; flex-direction: row; gap: .55rem; }
.mm-launch input[type="checkbox"] { flex: 0 0 auto; width: 18px; height: 18px; min-height: 0; margin: 0; padding: 0; accent-color: var(--leaf); }
.mm-launch-checks { list-style: none; padding: 0; margin: .4rem 0 0; }
.mm-launch-check { align-items: start; border-top: 1px solid var(--line); padding: .35rem 0; }
.mm-launch-check div { flex: 1 1 15rem; min-width: 0; }
.mm-launch-check p { color: var(--ink); line-height: 1.35; font-size: .9rem; }
.mm-launch-check a, .mm-launch-funds a {
    display: inline-flex; align-items: center; min-height: 44px; width: fit-content;
    padding: .3rem .7rem; border: 1px solid var(--line); border-radius: 8px;
    font-size: .875rem; line-height: 1.3; color: var(--leaf); font-weight: 600; text-decoration: none;
}
.mm-launch-check a:is(:hover, :focus-visible), .mm-launch-funds a:is(:hover, :focus-visible) { background: var(--paper); border-color: var(--leaf); }
.mm-launch-funds, .mm-launch-links { margin: 0; padding: .4rem 0; border-top: 1px solid var(--line); }
.mm-launch-funds p, .mm-launch-links p { margin-block: .25rem; font-size: .875rem; }
.mm-launch-funds-meta { display: flex; gap: .45rem .7rem; flex-wrap: wrap; align-items: center; }
.mm-launch summary { cursor: pointer; font-weight: 650; }
@media(max-width: 580px) {
    .mm-launch-check { gap: .3rem; }
    .mm-launch-check div { flex-basis: 100%; }
    .mm-launch-header .mm-launch-tools { width: 100%; }
}
</style>
@endpush
@section('content')
@php
    $eligible = collect($choices)->filter(fn ($choice) => $choice['blockers'] === [])->keys();
    $shops = $eligible->reject(fn ($key) => $key === 'marketplace');
    $defaults = $selected ?: ($shops->isNotEmpty() ? $shops->all() : $eligible->all());
@endphp
<div class="mm-launch" aria-labelledby="launch-title">
    <header class="mm-launch-header">
        <div>
            <h1 id="launch-title">{{ $selected ? 'Checkout on for '.count($selected).' '.Str::plural('channel', count($selected)) : 'Paid checkout is paused' }}</h1>
            <p class="mm-launch-meta">Settings checked <time datetime="{{ $reviewedAt->toIso8601String() }}">{{ $reviewedAt->format('M j, g:i a T') }}</time></p>
        </div>
        <div class="mm-launch-tools">
            @if($eligible->isNotEmpty())
                <button form="mm-launch-form" type="submit" class="button">{{ $selected ? 'Save open channels' : (app()->isProduction() ? 'Go live' : 'Rehearse launch') }}</button>
            @endif
            <a @class(['button secondary' => $eligible->isNotEmpty(), 'button' => $eligible->isEmpty()]) href="{{ route('marketplace.operator.launch') }}">Recheck launch</a>
        </div>
    </header>
    <form id="mm-launch-form" method="post" action="{{ route('marketplace.operator.launch.activate') }}">
        @csrf
        <input type="hidden" name="revision" value="{{ $revision }}">
        @foreach($choices as $key => $choice)
            <section class="mm-launch-channel">
                <header>
                    @if($choice['checks'])
                        <h2>{{ $choice['name'] }}</h2>
                    @else
                        <label><input type="checkbox" name="channels[]" value="{{ $key }}" @checked(in_array($key, (array) old('channels', $defaults), true))> <strong>{{ $choice['name'] }}</strong></label>
                    @endif
                    <span class="badge">{{ $choice['checks'] ? count($choice['checks']).' '.Str::plural('check', count($choice['checks'])).' open' : (in_array($key, $selected, true) ? 'Open' : 'Ready') }}</span>
                </header>
                @if($choice['checks'])
                    <ul class="mm-launch-checks" aria-label="{{ $choice['name'] }} checks">
                        @foreach($choice['checks'] as $check)
                            <li class="mm-launch-check">
                                <div><span class="mm-launch-meta">{{ $check['owner'] }}</span><p>{{ $check['reason'] }}</p></div>
                                <a href="{{ $check['href'] }}">{{ $check['action'] }}</a>
                            </li>
                        @endforeach
                    </ul>
                @elseif($key !== 'marketplace')
                    <p class="mm-launch-meta">{{ $choice['description'] }}</p>
                @endif
                @if($key === 'marketplace' && ($funds || $sandboxVerifiedAt))
                    <div class="mm-launch-funds">
                        @if($funds)
                            <p><strong>Refund reserve</strong> · {{ match ($funds['state']) {
                                'protected' => 'Verified', 'stale' => 'Check needed', 'review' => 'Needs review', default => 'Setup needed',
                            } }}</p>
                            <p>{{ $funds['message'] }}</p>
                            <div class="mm-launch-funds-meta">
                                @if($funds['checked_at'])
                                    <span class="mm-launch-meta">Last funds check <time datetime="{{ $funds['checked_at'] }}">{{ \Illuminate\Support\Carbon::parse($funds['checked_at'])->timezone($reviewedAt->timezone)->format('M j, g:i a T') }}</time></span>
                                @endif
                                <a href="{{ route('marketplace.operator.index', ['tab' => 'payments']) }}#mm-funds-title">Review marketplace funds</a>
                            </div>
                        @endif
                        @if($sandboxVerifiedAt)
                            <p class="mm-launch-meta">Saved Stripe sandbox test <time datetime="{{ $sandboxVerifiedAt }}">{{ \Illuminate\Support\Carbon::parse($sandboxVerifiedAt)->timezone($reviewedAt->timezone)->format('M j, g:i a T') }}</time></p>
                        @endif
                    </div>
                @endif
            </section>
        @endforeach
    </form>
    @if($selected)
        <form method="post" action="{{ route('marketplace.operator.launch.pause') }}">
            @csrf
            <input type="hidden" name="revision" value="{{ $revision }}">
            <button class="button secondary">Pause new checkouts</button>
        </form>
    @endif
    <details class="mm-launch-links">
        <summary>Orders, sellers and support</summary>
        <div class="mm-launch-tools">
            <a href="{{ route('marketplace.operator.sellers') }}">Seller readiness</a>
            <a href="{{ route('marketplace.operator.channel-commissions') }}">Shopify commissions</a>
            <a href="{{ route('marketplace.operator.index', ['tab' => 'orders']) }}">Manage orders</a>
            <a href="{{ route('marketplace.operator.pickup') }}">Manage market pickups</a>
            <a href="{{ route('marketplace.operator.support') }}">Open support inbox</a>
        </div>
        @if($support)
            <p>Support text for MM-{{ $support->subject_id }} · {{ match($support->status) {
                'paused' => 'Inbox only', 'accepted' => 'Awaiting delivery receipt', 'delivered' => 'Delivered',
                'undelivered', 'failed' => 'Delivery failed', 'review' => 'Delivery needs review', default => ucfirst($support->status),
            } }}
                @if($support->result['error_code'] ?? null)
                    (Twilio {{ $support->result['error_code'] }})
                    @if((int) $support->result['error_code'] === 30034) · Sender registration required @endif
                @endif
            </p>
            @if($support->status === 'accepted')
                <form action="{{ route('marketplace.operator.launch.receipt') }}" method="post">
                    @csrf
                    <button class="button secondary compact">Check delivery receipt</button>
                </form>
            @endif
        @endif
    </details>
</div>
@endsection
