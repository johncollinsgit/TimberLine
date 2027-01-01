@extends('marketplace.management-layout', ['consoleRole' => 'operator', 'consoleContext' => 'Markets & Makers', 'consoleTab' => 'launch', 'consoleTitle' => 'Launch controls', 'consoleBase' => '/marketplace/operations'])
@section('title', 'Launch controls · Markets & Makers')
@push('head')
<style>
.mm-launch {
    --launch-control-border: #b5c7b8;
    --launch-surface: #fff;
    --launch-green: #164532;
    max-width: 900px;
    margin-inline: auto;
    padding-block: .35rem 1.25rem;
}
.mm-launch :is(h1, h2, p, summary, details, form) { margin: 0; }
.mm-launch h1 { font-size: clamp(1.15rem, 3.9vw, 1.45rem); line-height: 1.2; }
.mm-launch h2 { font-size: 1rem; line-height: 1.25; }
.mm-launch-meta { font-size: .8125rem; line-height: 1.4; color: var(--muted); }
.mm-launch-header, .mm-launch-channel header { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .5rem .75rem; }
.mm-launch-header {
    margin-bottom: .65rem;
    padding: .65rem .75rem;
    border: 1px solid var(--line);
    border-radius: 12px;
    background: #edf4eb;
}
.mm-launch-header > div:first-child { flex: 1 1 9rem; min-width: 0; }
.mm-launch-header .mm-launch-meta { margin-top: .15rem; }
.mm-launch-tools { display: flex; flex-wrap: wrap; align-items: center; gap: .4rem; }
.mm-launch :is(a, button, h1, h2, p) { overflow-wrap: anywhere; }
.mm-launch .mm-launch-control, .mm-launch summary {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: .4rem;
    box-sizing: border-box;
    min-height: 44px;
    max-width: 100%;
    padding: .32rem .65rem;
    border: 1px solid var(--launch-control-border);
    border-radius: 8px;
    background: var(--launch-surface);
    color: var(--launch-green);
    font: inherit;
    font-size: .875rem;
    font-weight: 650;
    line-height: 1.25;
    text-align: center;
    text-decoration: none;
    cursor: pointer;
    -webkit-tap-highlight-color: transparent;
}
.mm-launch :is(.mm-launch-control, summary):is(:hover, :focus-visible) { background: #eef4eb; border-color: var(--launch-green); }
.mm-launch :is(.mm-launch-control, summary):active { background: #e4efe3; }
.mm-launch :is(.mm-launch-control, summary):focus-visible { outline: 2px solid var(--launch-green); outline-offset: 2px; }
.mm-launch .mm-launch-primary { background: var(--launch-green); border-color: var(--launch-green); color: #fff; }
.mm-launch .mm-launch-primary:is(:hover, :focus-visible, :active) { background: #23563f; }
.mm-launch .mm-launch-control svg { width: 1rem; height: 1rem; flex: none; }
.mm-launch-channel {
    margin-bottom: .55rem;
    border: 1px solid var(--line);
    border-radius: 12px;
    background: var(--launch-surface);
}
.mm-launch-channel header { padding: .42rem .75rem; min-height: 44px; }
.mm-launch-channel header label { display: flex; align-items: center; margin: 0; flex-direction: row; gap: .55rem; min-height: 44px; }
.mm-launch input[type="checkbox"] { flex: 0 0 auto; width: 18px; height: 18px; min-height: 0; margin: 0; padding: 0; accent-color: var(--leaf); }
.mm-launch-channel > .mm-launch-meta { padding: 0 .75rem .55rem; }
.mm-launch-checks { list-style: none; padding: 0; margin: 0; }
.mm-launch-check {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(0, clamp(8rem, 30%, 12rem));
    align-items: center;
    gap: .35rem .65rem;
    border-top: 1px solid var(--line);
    padding: .45rem .75rem;
}
.mm-launch-check div { min-width: 0; }
.mm-launch-check p { color: var(--ink); line-height: 1.3; font-size: .9rem; }
.mm-launch-check .mm-launch-control { width: 100%; }
.mm-launch-funds { display: grid; gap: .3rem; padding: .55rem .75rem; border-top: 1px solid var(--line); }
.mm-launch-funds p { font-size: .875rem; line-height: 1.4; color: var(--ink); }
.mm-reserve-amounts { display: grid; grid-template-columns: repeat(auto-fit, minmax(4.6rem, 1fr)); gap: .5rem; margin: .15rem 0; }
.mm-reserve-amounts dt { font-size: .8125rem; color: var(--muted); }
.mm-reserve-amounts dd { margin: 0; font-weight: 650; font-variant-numeric: tabular-nums; }
.mm-launch-funds-meta { display: flex; gap: .4rem .65rem; flex-wrap: wrap; align-items: center; justify-content: space-between; }
.mm-launch .mm-launch-links { padding: 0; border: 0; background: none; }
.mm-launch .mm-launch-links summary { width: 100%; justify-content: space-between; list-style: none; }
.mm-launch summary::-webkit-details-marker { display: none; }
.mm-launch summary::after { content: none; }
.mm-launch-disclosure {
    display: grid;
    place-items: center;
    width: 1.45rem;
    height: 1.45rem;
    flex: none;
    border-radius: 50%;
    background: #e4efe3;
}
.mm-launch-disclosure::before {
    content: '';
    width: .48rem;
    height: .48rem;
    border-right: 2px solid currentColor;
    border-bottom: 2px solid currentColor;
    transform: translateY(-.08rem) rotate(45deg);
}
.mm-launch-links[open] .mm-launch-disclosure::before { transform: translateY(.08rem) rotate(225deg); }
.mm-launch-links .mm-launch-tools { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(11rem, 100%), 1fr)); margin-block: .45rem; }
.mm-launch-links .mm-launch-control { justify-content: start; text-align: start; }
.mm-launch-links p { margin: .35rem 0; font-size: .875rem; }
@media(max-width: 580px) {
    .mm-launch-header, .mm-launch-channel header, .mm-launch-check, .mm-launch-funds { padding-inline: .6rem; }
    .mm-launch-check { grid-template-columns: minmax(0, 1fr) minmax(0, 43%); }
    .mm-launch .mm-launch-control { padding-inline: .48rem; }
    .mm-launch-header .mm-launch-tools:has(.mm-launch-primary) { flex-basis: 100%; }
    .mm-launch-links .mm-launch-tools { grid-template-columns: repeat(auto-fit, minmax(min(8.6rem, 100%), 1fr)); }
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
                <button form="mm-launch-form" type="submit" class="mm-launch-control mm-launch-primary">{{ $selected ? 'Save open channels' : (app()->isProduction() ? 'Open checkout' : 'Rehearse launch') }}</button>
            @endif
            <a class="mm-launch-control" href="{{ route('marketplace.operator.launch') }}">Recheck launch</a>
            @if($selected)
                <button form="mm-launch-pause" type="submit" class="mm-launch-control">Pause new checkouts</button>
            @endif
        </div>
    </header>
    <section class="mm-launch-channel" id="announcement" aria-labelledby="opening-title">
        <header>
            <div>
                <h2 id="opening-title">January announcement · {{ $opening['mode'] === 'live' ? 'Off' : ($opening['expired'] ? 'Expired' : 'Early access') }}</h2>
                <p class="mm-launch-meta">{{ $opening['signups'] }} {{ Str::plural('signup', $opening['signups']) }} · {{ $opening['mode'] === 'early' && !$opening['expired'] ? 'Go live hides the banner, popup and signup form.' : 'Signups closed.' }}</p>
                <p class="mm-launch-meta">Checkout stays unchanged. No emails are sent.</p>
            </div>
            @unless($opening['expired'])
                <form method="post" action="{{ route('marketplace.operator.launch.announcement') }}">
                    @csrf
                    <input type="hidden" name="opening_revision" value="{{ $opening['revision'] }}">
                    <button class="mm-launch-control" type="submit" name="mode" value="{{ $opening['mode'] === 'early' ? 'live' : 'early' }}">{{ $opening['mode'] === 'early' ? 'Go live' : 'Restore early access' }}</button>
                </form>
            @endunless
        </header>
    </section>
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
                                <a class="mm-launch-control" href="{{ $check['href'] }}">{{ $check['action'] }}</a>
                            </li>
                        @endforeach
                    </ul>
                @elseif($key !== 'marketplace')
                    <p class="mm-launch-meta">{{ $choice['description'] }}</p>
                @endif
                @if($key === 'marketplace' && ($funds || $sandboxVerifiedAt))
                    <div class="mm-launch-funds" id="launch-refund-reserve">
                        @if($funds)
                            <p><strong>Refund reserve</strong> · {{ ($funds['waiting_for_reserve'] ?? false) ? 'Deposit pending' : match ($funds['state']) {
                                'protected', 'sales_only' => 'Verified', 'stale' => 'Check needed', 'review' => 'Needs review', default => 'Setup needed',
                            } }}</p>
                            <p>{{ $funds['message'] }}</p>
                            @if(isset($funds['refund_target_cents'], $funds['reserve_cents']))
                                @php($money = \App\Services\Marketplace\MarketCloseout::money(...))
                                <dl class="mm-reserve-amounts">
                                    <div><dt>Available</dt><dd>{{ $money($funds['reserve_cents']) }}</dd></div>
                                    <div><dt>Required</dt><dd>{{ $money($funds['refund_target_cents']) }}</dd></div>
                                    @if(($funds['refund_pending_cents'] ?? 0) > 0)
                                        <div><dt>Pending</dt><dd>{{ $money($funds['refund_pending_cents']) }}</dd></div>
                                    @endif
                                </dl>
                            @endif
                            <div class="mm-launch-funds-meta">
                                @if($funds['checked_at'])
                                    <span class="mm-launch-meta">Last funds check <time datetime="{{ $funds['checked_at'] }}">{{ \Illuminate\Support\Carbon::parse($funds['checked_at'])->timezone($reviewedAt->timezone)->format('M j, g:i a T') }}</time></span>
                                @endif
                                @if($funds['state'] !== 'setup')
                                    <button form="mm-launch-funds-check" type="submit" class="mm-launch-control">Check marketplace funds</button>
                                @else
                                    <a class="mm-launch-control" href="{{ route('marketplace.operator.index', ['tab' => 'payments']) }}#mm-funds-title">Review marketplace funds</a>
                                @endif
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
    @if($funds && $funds['state'] !== 'setup')
        <form id="mm-launch-funds-check" method="post" action="{{ route('marketplace.operator.launch.funds') }}">
            @csrf
        </form>
    @endif
    @if($selected)
        <form id="mm-launch-pause" method="post" action="{{ route('marketplace.operator.launch.pause') }}">
            @csrf
            <input type="hidden" name="revision" value="{{ $revision }}">
        </form>
    @endif
    <details class="mm-launch-links">
        <summary>Orders, sellers and support <span class="mm-launch-disclosure" aria-hidden="true"></span></summary>
        <div class="mm-launch-tools">
            <a class="mm-launch-control" href="{{ route('marketplace.operator.sellers') }}">@include('marketplace.partials.icon', ['name' => 'user']) <span>Seller readiness</span></a>
            <a class="mm-launch-control" href="{{ route('marketplace.operator.channel-commissions') }}">@include('marketplace.partials.header-icon', ['icon' => 'shop']) <span>Shopify commissions</span></a>
            <a class="mm-launch-control" href="{{ route('marketplace.operator.index', ['tab' => 'orders']) }}">@include('marketplace.partials.icon', ['name' => 'bag']) <span>Manage orders</span></a>
            <a class="mm-launch-control" href="{{ route('marketplace.operator.pickup') }}">@include('marketplace.partials.icon', ['name' => 'pin']) <span>Manage market pickups</span></a>
            <a class="mm-launch-control" href="{{ route('marketplace.operator.support') }}">@include('marketplace.partials.header-icon', ['icon' => 'stories']) <span>Open support inbox</span></a>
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
                    <button class="mm-launch-control">Check delivery receipt</button>
                </form>
            @endif
        @endif
    </details>
</div>
@endsection
