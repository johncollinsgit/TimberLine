@extends('marketplace.layout')
@section('title', 'My Markets')
@push('head')
<style>
    .mm-life { width:min(1040px,93%); margin:1.7rem auto 4rem; overflow-wrap:anywhere }
    .mm-life h1 { font:650 clamp(2.55rem,6vw,4.5rem)/1.05 var(--market-display); letter-spacing:-.04em; margin:.65rem 0 1.4rem }
    .mm-life h2 { margin:0; font-size:clamp(1.4rem,3vw,1.85rem) }
    .mm-life h3 { margin:0; font-size:1.2rem }
    .mm-life .panel { margin:0; padding:clamp(16px,3vw,26px) }
    .mm-life-grid { display:grid; grid-template-columns:1.25fr 1fr; gap:18px; align-items:start }
    .mm-life-grid>div { min-width:0; display:grid; gap:18px }
    .mm-life .inline-actions { display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:.5rem; margin:.8rem 0 0; padding-top:.75rem; border-top:1px solid var(--line) }
    .mm-life .inline-actions a { flex:1 1 160px }
    .mm-life .inline-actions>a:has(small) { display:block }
    .mm-life small { display:block; margin:.4rem 0; font-size:.88rem; line-height:1.45 }
    .mm-life .button,.mm-life summary { min-height:44px; cursor:pointer }
    .mm-life .mm-earned-stamp,.mm-life .perk { scroll-margin-top:9rem }
    .mm-life .mm-earned-stamp { padding:.75rem 0; border-bottom:1px solid var(--line) }
    .mm-earned-stamp .stamp { display:inline-grid; place-content:center; margin-right:.5rem; min-width:2.4rem; aspect-ratio:1; border:3px double currentColor; border-radius:50%; color:var(--leaf); background:#eef5e8; font-size:1.05rem }
    @media(prefers-reduced-motion:no-preference){
        .mm-earned-stamp:target .stamp { animation:mm-apply-ink .38s ease-out }
        @keyframes mm-apply-ink { from { transform:rotate(-19deg) scale(1.55); opacity:.15 } 65% { transform:rotate(2deg) scale(.92) } }
    }
    .mm-life .perk { background:#fbf2d7; padding:1rem; margin:1rem 0; border-radius:.8rem; border:1px dashed #ba975b }
    .mm-life .perk p { margin:.6rem 0 }
    .mm-life .perk code { font-weight:bold; font-size:clamp(1rem,3vw,1.4rem); letter-spacing:.035em }
    .mm-life .perk summary { display:list-item; padding:.55rem 0; font-weight:650; color:var(--leaf) }
    @media(max-width:760px){.mm-life-grid{grid-template-columns:minmax(0,1fr)}}
</style>
<link rel="stylesheet" href="/images/marketplace/preferences.css">
@endpush
@section('content')
<div class="mm-life">
    <a class="text-link" href="{{ route('marketplace.public.account') }}">Your account</a>
    <h1>My Markets</h1>
    <div class="mm-life-grid">
        <div>
            <section class="panel">
                <h2>Going</h2>
                @forelse($plans as $market)
                    <div class="inline-actions">
                        <a href="{{ route('marketplace.public.markets.show', $market->slug) }}">@if($market->hasCancellationNotice)<strong>Cancelled · </strong>@endif{{ $market->name }} · {{ $market->dateLabel() }}
                            @if($name = config('marketplace_venues')[$market->source?->venue_slug]['name'] ?? null)
                                @if($name !== $market->name)<small>{{ $name }}</small>@endif
                            @endif
                        </a>
                        @include('marketplace.partials.going', ['planner'=>$identity, 'going'=>true])
                    </div>
                @empty
                    <a class="text-link" href="{{ route('marketplace.public.markets') }}">Find a market</a>
                @endforelse
            </section>
            <section class="panel">
                <h2>Saved dates</h2>
                @forelse($saved as $event)
                    <div class="inline-actions">
                        <a class="text-link" href="{{ route('marketplace.public.markets.show', $event->slug) }}">@if($event->hasCancellationNotice)<strong>Cancelled · </strong>@endif{{ $event->name }}</a>
                        <small>{{ $event->dateLabel() }}</small>
                    </div>
                @empty
                    <p>Save a market to keep its next date here.</p>
                    <a class="button secondary" href="{{ route('marketplace.public.markets') }}">Find a market</a>
                @endforelse
                <p><a class="text-link" href="{{ route('marketplace.public.plus.preferences') }}">All saved dates and event alerts</a></p>
            </section>
            @include('marketplace.partials.market-connections')
            <section class="panel mm-preferences" id="passport">
                <h2>Private passport</h2>
                <p>Collect one stamp for each verified market pickup or eligible booth purchase. Some markets offer perks while supplies last.</p>
                <form class="stack" method="post" action="{{ route('marketplace.public.market-life.preferences') }}">@csrf
                    <input type="hidden" name="section" value="passport">
                    <x-marketplace.preference-switch name="passport" glyph="stamp" label="Earn stamps and claim perks"
                        hint="Only you can see these stamps. Turning this off keeps your reservations."
                        :checked="$preferences?->passport_at" />
                    <button class="button">Save passport choice</button>
                </form>
                <a class="text-link" href="{{ route('marketplace.public.social.hub') }}#preferences">Manage public profile badges</a>
                @foreach($counts as $id => $count)
                    @if(isset($markets[$id]))
                        <div class="mm-earned-stamp" id="stamp-{{ $id }}"><strong class="stamp" aria-label="{{ $count }} {{ Str::plural('stamp', $count) }}">{{ $count }}</strong> {{ $markets[$id] }}</div>
                    @endif
                @endforeach
                @foreach($stamps as $stamp)
                    <form class="inline-actions" method="post" action="{{ route('marketplace.public.market-life.stamp') }}">@csrf
                        <input type="hidden" name="receipt" value="{{ $stamp['receipt'] }}">
                        <div><strong>{{ $stamp['market'] }}</strong><small>{{ $stamp['maker'] }} · {{ $stamp['kind'] }}</small></div>
                        <button class="button compact">Collect stamp</button>
                    </form>
                @endforeach
                @if($preferences?->passport_at && empty($counts) && $stamps->isEmpty())
                    <p>No eligible purchases yet. Imported receipts don’t earn stamps.</p>
                @endif
                @foreach($offers as $perk)
                    @php($claim = $claims->get($perk->id))
                    @php($deadline = $perk->ends_at->min($perk->market->ends_at)->timezone($perk->market->timezone))
                    <article class="perk" id="perk-{{ $perk->id }}">
                        <small>{{ $perk->market->name }} · {{ $perk->label() }}</small>
                        <h3>{{ $perk->title }}</h3>
                        <p>{{ $perk->description }}</p>
                        @if($claim?->redeemed_at)
                            <strong>Redeemed</strong>
                        @else
                            <small>Use by {{ $deadline->format('M j, Y · g:i a T') }}</small>
                            @if($claim && ! $claim->code)
                                <strong>Reservation on hold</strong>
                                <p>We couldn’t confirm the original purchase or funding. Ask the market desk for help.</p>
                            @elseif($claim)
                                <details>
                                    <summary>Reserved · Show private code</summary>
                                    <code>{{ implode(' ', str_split($claim->code, 4)) }}</code>
                                    <small>Show this once to the organizer at {{ $perk->market->name }}.</small>
                                </details>
                            @elseif(($counts[$perk->market_id] ?? 0) >= $perk->threshold)
                                <form method="post" action="{{ route('marketplace.public.market-life.claim', $perk->id) }}">@csrf
                                    <button class="button compact">Reserve perk</button>
                                </form>
                            @else
                                <strong>{{ $counts[$perk->market_id] ?? 0 }} of {{ $perk->threshold }} stamps</strong>
                            @endif
                        @endif
                    </article>
                @endforeach
            </section>
        </div>
        <div>
            <section class="panel mm-preferences" id="roundup">
                <h2>Market Mondays</h2>
                <p>Find upcoming markets in Georgia and the Carolinas.</p>
                <form class="stack" method="post" action="{{ route('marketplace.public.market-life.preferences') }}">@csrf
                    <input type="hidden" name="section" value="roundup">
                    <label>Where to look
                        <select name="area" required>
                            @foreach($areas as $code => $name)
                                <option value="{{ $code }}" @selected(($preferences->area ?? 'ALL') === $code)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <div>
                        <x-marketplace.preference-switch name="mondays" glyph="email" label="Weekly market roundup"
                            hint="Email me upcoming market dates." :checked="$preferences?->mondays_at" />
                        <x-marketplace.preference-switch name="sponsors" glyph="gift" label="Include sponsored perks"
                            hint="Labeled sponsors and perks appear only in the roundup. This won’t start emails."
                            :checked="$preferences?->sponsors_at" />
                    </div>
                    @unless($delivery)
                        <div class="mm-preference-note">
                            @include('marketplace.partials.maker-glyph', ['glyph' => 'info'])
                            Delivery is paused. We’ll keep your choices.
                        </div>
                    @endunless
                    <button class="button">Save email choices</button>
                </form>
                <a class="text-link" href="{{ route('marketplace.public.mondays', ['area' => $preferences->area ?? 'ALL']) }}">Read this week’s edition</a>
            </section>
            <section class="panel">
                <h2>Find a maker again</h2>
                <p>Look up a past purchase or add a receipt to remember a favorite booth.</p>
                <a class="text-link" href="{{ route('marketplace.public.purchases') }}">Makers I’ve bought from</a>
            </section>
        </div>
    </div>
</div>
@endsection
