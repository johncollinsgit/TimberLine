@extends('marketplace.layout')
@section('title', 'Maker Plus · '.$maker->name)
@push('head')
    <link rel="stylesheet" href="/images/marketplace/basket/maker-plus.css?v=8">
    @if($eligible) @vite(['resources/css/marketplace-maker-notes.css', 'resources/js/marketplace-maker-notes.js']) @endif
@endpush
@section('content')
@php
    $cents = $billing['monthly_cents'];
    $price = $cents === null ? null : '$'.number_format($cents / 100, $cents % 100 ? 2 : 0);
    $date = fn ($value) => \Illuminate\Support\Carbon::parse($value)->timezone('America/New_York')->format('M j, Y');
    $workspace = route('marketplace.public.plus.workspace', $maker->id);
    $finder = route('marketplace.public.maker.dashboard', ['id' => $maker->id, 'tab' => 'markets']);
    $ending = $billing['cancel_at_period_end'];
    $previousAccess = ($trial && now()->gte($trial->ends_at)) || $billing['receipts'] || $billing['paid_through'] || $billing['status'] === 'canceled';
    $showApplications = config('marketplace.applications', false) && ($eligible || $previousAccess) && \Illuminate\Support\Facades\Route::has('marketplace.public.assistant.index');
@endphp
<div class="page-shell mplus" data-plus-shop="{{ $maker->id }}">
    <div class="mplus-top">
        <a class="mplus-back" href="{{ route($maker->status === 'pending' ? 'marketplace.public.maker.setup' : 'marketplace.public.maker.dashboard', $maker->id) }}">
            <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><path d="m15 5-7 7 7 7"/></svg>
            <span class="mplus-shop-name" title="{{ $maker->name }}">{{ $maker->name }}</span>
            @if($showOffer && $maker->status === 'pending')
                <span class="mplus-shop-status" role="status">In review</span>
            @endif
        </a>
        @if($showOffer)
            <span class="mplus-local-label">@include('marketplace.partials.maker-glyph', ['glyph'=>'star']) Maker Plus</span>
        @elseif($activeTrial)
            <details class="mplus-status">
                <summary>Access until {{ $date($trial->ends_at) }} @include('marketplace.partials.maker-glyph', ['glyph'=>'down'])</summary>
                <p>{{ $price }}/month plus applicable tax if you continue. No automatic charge.</p>
            </details>
        @elseif($paid)
            <details class="mplus-status">
                <summary>Billing @include('marketplace.partials.maker-glyph', ['glyph'=>'down'])</summary>
                <p>{{ $ending ? 'Ends' : 'Paid through' }} {{ $date($billing['paid_through']) }}<br>
                    @if($price){{ $price }}/month plus applicable tax · @endif{{ $ending ? 'Automatic renewal is off.' : 'Renews automatically' }}</p>
                @include('marketplace.plus.portal')
            </details>
        @endif
    </div>
    @if($showOffer && $showApplications)
        <a class="mplus-drafts" href="{{ route('marketplace.public.assistant.index', $maker->id) }}">My applications</a>
    @endif
    @if($confirming)
        <section class="mplus-renew mplus-confirming" data-plus-confirming>
            @include('marketplace.plus.tool-icon', ['icon'=>'tracker'])
            <h1>Checking your payment</h1>
            <p role="status">We’ll open your planner when Stripe confirms payment. You can leave this page and come back to Maker Plus.</p>
            <a class="button secondary" href="{{ $workspace }}?checkout=return">Check status</a>
        </section>
        <script src="/images/marketplace/basket/plus-return.js" defer></script>
    @elseif($showOffer)
        <section class="mplus-offer" aria-labelledby="plus-title">
            @include('marketplace.plus.market-preview')
            <div class="mplus-copy">
                @include('marketplace.plus.offer', [
                    'resume' => $billing['status'] === 'checkout',
                    'renew' => $previousAccess,
                    'rate' => $price,
                    'paused' => !$billing['can_checkout'],
                ])
                @if($billing['can_checkout'])
                    <div class="mplus-choice-row">
                        <form class="mplus-start" action="{{ route('marketplace.public.plus.checkout', $maker->id) }}" method="post">
                            @csrf
                            <input type="hidden" name="billing_offer" value="{{ $billing['offer'] }}">
                            <button type="submit" class="button" name="billing_consent" value="yes">{{ $billing['status'] === 'checkout' ? 'Resume checkout' : 'Continue to Stripe' }}</button>
                        </form>
                        @if($maker->status === 'pending')
                            <a class="button secondary" href="{{ route('marketplace.public.maker.setup', ['id' => $maker->id, 'setup' => 'free']) }}">Continue free setup</a>
                        @else
                            <a class="button secondary" href="{{ $finder }}">Find an event</a>
                        @endif
                    </div>
                @else
                    @if($maker->status === 'pending')
                        <a class="button secondary" href="{{ route('marketplace.public.maker.setup', ['id' => $maker->id, 'setup' => 'free']) }}">Continue free setup</a>
                    @elseif($requested)
                        <p class="mplus-hint" role="status">Invitation requested</p>
                    @else
                        <form class="mplus-start" action="{{ route('marketplace.public.plus.invite', $maker->id) }}" method="post">
                            @csrf
                            <button type="submit" class="button">Request an invite</button>
                        </form>
                    @endif
                @endif
            </div>
        </section>
        @unless($billing['can_checkout'])
            @include('marketplace.plus.included')
        @endunless
    @else
        <div class="mplus-heading">
            <h1>Maker Plus</h1>
            @if($showApplications)
                <a class="mplus-drafts" href="{{ route('marketplace.public.assistant.index', $maker->id) }}">@include('marketplace.partials.maker-glyph', ['glyph'=>'fees']) My applications</a>
            @endif
            @if($paid && $ending)<span class="mplus-pill">Ends {{ $date($billing['paid_through']) }}</span>@endif
        </div>
        @if(!$eligible && $trial && now()->lt($trial->started_at))
            <p>Your access starts {{ $date($trial->started_at) }}.</p>
        @elseif(!$eligible)
            <section class="mplus-renew">
                @if($price && in_array($billing['status'], ['pending','review','active','checkout','past_due'], true))
                    <p>{{ $price }}/month plus applicable tax</p>
                @endif
                @if($billing['can_manage'])
                    <h2>Check your subscription</h2>
                    <p>{{ $billing['status'] === 'past_due' ? 'Update your payment method to continue.' : 'Check your payment before trying again.' }}</p>
                    @include('marketplace.plus.portal')
                @elseif(in_array($billing['status'], ['pending','review','active','checkout','past_due'], true))
                    <h2>Payment confirmation pending</h2>
                    <p>Check your status before paying again. Only the owner who started checkout can manage billing.</p>
                    <a class="button secondary" href="{{ $workspace }}">Check status</a>
                @else
                    @if($trial)<h2>Access ended {{ $date($trial->ends_at) }}</h2>@endif
                    <p>Plus signup is paused. You can still apply for free.</p>
                    <a class="button" href="{{ $finder }}">Find an event</a>
                @endif
            </section>
        @endif
        @if($eligible)
            @if($firstLook)
                @include('marketplace.plus.first-plan')
            @endif
            <nav class="mplus-nav" aria-label="Maker Plus tools">
                @foreach(['markets' => 'Markets', 'tracker' => 'Tracker', 'booth' => 'Costs', 'kit' => 'Booth kit'] as $key => $label)
                    <a href="{{ $workspace }}{{ $key === 'markets' ? '' : '?tool='.$key }}" @if($tool === $key) aria-current="page" @endif @if($key === 'booth') aria-label="Booth calculator" @endif>
                        @include('marketplace.plus.tool-icon', ['icon'=>$key])
                        <span>{{ $label }}</span>
                    </a>
                @endforeach
            </nav>
            @if($tool === 'booth')
                <section id="booth">@include('marketplace.plus.earnings')</section>
            @elseif($tool !== 'kit')
                @if($tool === 'markets')
                    @if(\App\Services\Marketplace\MakerEventDirectory::inBeta($maker))
                    <a class="mn-explore mn-directory" href="{{ route('marketplace.public.plus.directory', $maker->id) }}">
                        @include('marketplace.plus.tool-icon', ['icon'=>'markets'])
                        <strong>Event directory</strong>
                        @include('marketplace.partials.maker-glyph', ['glyph'=>'next'])
                    </a>
                    @endif
                    <a class="mn-explore" href="{{ route('marketplace.public.plus.notes', $maker->id) }}">
                        @include('marketplace.plus.tool-icon', ['icon'=>'notes'])
                        <strong>What makers say</strong>
                        @include('marketplace.partials.maker-glyph', ['glyph'=>'next'])
                    </a>
                @endif
                @include('marketplace.plus.planner')
            @endif
        @endif
    @endif
    @if($billing['receipts'])
        <details class="mplus-extra">
            <summary>Payment history @include('marketplace.partials.maker-glyph', ['glyph'=>'down'])</summary>
            @foreach($billing['receipts'] as $receipt)
                <p>{{ $date($receipt['date']) }} · {{ '$'.number_format($receipt['plus_cents'] / 100, 2) }} + {{ '$'.number_format($receipt['plus_tax_cents'] / 100, 2) }} tax
                    · {{ '$'.number_format(($receipt['plus_cents'] + $receipt['plus_tax_cents']) / 100, 2) }} total{{ !empty($receipt['review']) ? ' · Under review' : '' }}</p>
            @endforeach
        </details>
    @endif
    @if($eligible ? $tool === 'kit' : $events->isNotEmpty())
        <section id="appearances" class="mplus-shows">
            <h2>{{ $eligible ? 'Booth kit' : 'Upcoming markets' }}</h2>
            @forelse($events as $event)
                <article>
                    <h3>{{ $event->name }}</h3>
                    @include('marketplace.plus.appearance')
                    @if($eligible)
                        <div class="mplus-actions">
                            <a class="button" href="{{ route('marketplace.public.plus.booth-kit', [$maker->id, $event->market_id]) }}">QR sign &amp; Story graphic</a>
                            @if($digestReady || $featured->contains($event->market_id))
                                <form method="post" action="{{ route('marketplace.public.plus.feature', [$maker->id,$event->market_id]) }}">@csrf
                                    @if($featured->contains($event->market_id)) @method('DELETE') @endif
                                    <button class="button secondary">{{ $featured->contains($event->market_id) ? 'Remove from Market Monday' : 'Feature in Market Monday' }}</button>
                                </form>
                            @endif
                        </div>
                    @endif
                    @if($saved = $saves[$event->market_id] ?? 0)
                        <small>{{ $saved }} {{ Str::plural('save', $saved) }} across this market</small>
                    @endif
                </article>
            @empty
                <p>Once a market confirms your booth, make a QR sign and a Story graphic here.</p>
            @endforelse
            @if($eligible && array_sum($counts->all()))
                <p>Market Monday · {{ $counts['delivered'] ?? 0 }} delivered · {{ $counts['accepted'] ?? 0 }} pending · {{ $counts['failed'] ?? 0 }} failed</p>
            @endif
        </section>
    @endif
    @if($hasFilms && ! $showOffer)
        <div class="mplus-links"><a href="{{ route('marketplace.public.plus.films') }}">Maker Plus Clips</a></div>
    @endif
</div>
@endsection
