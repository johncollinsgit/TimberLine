@extends('marketplace.layout')
@section('title', 'Text alerts and saved markets')
@push('head')
<style>
.alert-settings{max-width:1060px;margin:auto;padding:16px;overflow-wrap:anywhere}
.alert-settings :is(h1,h2,h3,p){margin:0}
.alert-settings header{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;margin-bottom:12px}
.alert-settings h1{font-size:clamp(28px,4vw,40px)}
.alert-settings h2{font-size:24px}
.alert-settings h3{font-size:19px}
.alert-settings p{font-size:15px;line-height:1.4}
.alert-settings .alert-grid,.alert-settings .alert-stack{display:grid;gap:16px;align-items:start;min-width:0}
.alert-settings .panel{padding:clamp(16px,3vw,24px);margin:0;gap:12px}
.alert-settings .button{min-height:44px;padding:12px;gap:8px;font-size:15px}
.alert-settings .text-button,.alert-settings .text-link{display:inline-flex;align-items:center;min-height:42px;font-size:14px;text-decoration:underline;text-underline-offset:3px}
.alert-settings .alert-state{padding:10px 12px;background:#faf2dd;color:#66410c;border-radius:9px;font-size:14px}
.alert-settings .alert-phone{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;row-gap:0}
.alert-settings .text-rules{font-size:14px;line-height:1.5}
.alert-settings .text-rules a{text-decoration:underline;text-underline-offset:3px;display:inline-block;padding:4px 2px}
.alert-settings .text-options{display:grid;gap:0}
.alert-settings .text-options label{display:flex;align-items:center;flex-direction:row;gap:12px;min-height:52px;padding:8px 0;cursor:pointer;border-bottom:1px solid var(--line)}
.alert-settings .text-options input{flex:none;width:21px;height:21px;min-height:0;margin:0;accent-color:var(--leaf)}
.alert-settings .text-options strong{display:block;font-size:16px}
.alert-settings .text-options small{display:block;color:var(--muted);font-size:14px;font-weight:400;line-height:1.35}
.alert-settings .text-options .button{margin-top:10px}
.alert-settings .text-options .text-rules{margin-top:12px}
.alert-settings .verify-code{background:#edf3eb;border-radius:10px;padding:14px;display:grid;gap:6px}
.verify-code strong{font-size:clamp(15px,4.7vw,19px);font-variant-numeric:tabular-nums;user-select:all}
.alert-settings .saved-event{display:grid;gap:8px;border-top:1px solid var(--line);padding-top:12px}
.alert-settings .saved-event .button{width:100%}
@media(min-width:820px){.alert-settings .alert-grid{grid-template-columns:1.08fr 1fr}}
</style>
@endpush
@section('content')
<div class="alert-settings">
    <header>
        <h1>Alert settings</h1>
        <a class="text-link" href="{{ route('marketplace.public.account') }}">Your account</a>
    </header>
    <div class="alert-grid">
        <section class="panel alert-stack" aria-labelledby="texts-title">
            <h2 id="texts-title">Text alerts</h2>
            @unless($smsReady)
                <p class="alert-state"><strong>Text delivery is paused.</strong> @if($connected || $canLink)Save your choices now for later.@endif</p>
            @endunless
            @if($connected)
                <div class="alert-phone">
                    <strong>Verified ···· {{ $phone['ending'] }}</strong>
                    <form method="post" action="{{ route('marketplace.public.plus.phone') }}">
                        @csrf @method('DELETE')
                        <button class="text-button">Disconnect &amp; stop all texts</button>
                    </form>
                </div>
                <p>I agree to receive automated Markets &amp; Makers texts for the topics I select.</p>
            @elseif($canLink)
                <p>Choose Markets &amp; Makers texts for events, pickups, deliveries or cancellations. Connecting a phone leaves all texts off.</p>
            @endif
            @if($connected)
                <form class="text-options" method="post" action="{{ route('marketplace.public.plus.texts') }}">
                    @csrf
                    <input type="hidden" name="revision" value="{{ $phone['revision'] }}">
                    @foreach(\App\Services\Marketplace\MakerPlus::TEXT_TOPICS as $topic => [$label, $description])
                        <label>
                            <input type="checkbox" name="choices[]" value="{{ $topic }}" @checked(isset($phone['choices'][$topic]))>
                            <span><strong>{{ $label }}</strong><small>{{ $description }}</small></span>
                        </label>
                    @endforeach
            @endif
            @if($connected || $canLink)
                <p class="text-rules">
                    We send one confirmation when texts start. Message frequency varies. Message and data rates may apply. Consent is optional for purchases and membership.
                    Text STOP to opt out or HELP for help.
                    <span style="white-space:nowrap"><a href="{{ route('marketplace.public.policy', 'privacy') }}">Privacy</a> ·
                    <a href="{{ route('marketplace.public.policy', 'terms') }}">Terms</a></span>
                </p>
            @endif
            @if($connected)
                    <button class="button">Save text preferences</button>
                </form>
            @elseif($challenge)
                <div class="verify-code">
                    <p>From your own phone, send this message within 15 minutes.</p>
                    <strong>MARKETS JOIN {{ $challenge }}</strong>
                    <p>To {{ config('marketplace.support_phone') }}</p>
                </div>
                <a class="button" href="sms:{{ config('marketplace.support_phone') }}?body={{ rawurlencode('MARKETS JOIN '.$challenge) }}">Open text message</a>
                <p>After sending, check your connection here. Your phone can only be linked to one account.</p>
                <a class="button secondary" href="{{ route('marketplace.public.plus.preferences') }}">Check connection</a>
                <form method="post" action="{{ route('marketplace.public.plus.phone') }}">
                    @csrf
                    <button class="text-button">Get a new code</button>
                </form>
            @elseif($canLink)
                <form class="alert-stack" method="post" action="{{ route('marketplace.public.plus.phone') }}">
                    @csrf
                    <button class="button">Connect my phone</button>
                </form>
            @else
                <p>Phone verification is unavailable right now.</p>
            @endif
        </section>
        <div class="alert-stack">
            <section class="alert-stack panel">
                <h2>Market Monday</h2>
                <p>Weekly emails feature upcoming markets from makers you choose. @unless(app(\App\Services\Marketplace\MakerPlus::class)->digestReady())Email delivery has not started yet.@endunless</p>
                @forelse($subscriptions as $shop)
                    <form method="post" action="{{ route('marketplace.public.plus.subscribe', $shop->id) }}" class="alert-phone">
                        @csrf @method('DELETE')
                        <strong>{{ $shop->name }}</strong><button class="button secondary">Turn off emails</button>
                    </form>
                @empty
                    <p>Choose “Get event alerts” on a <a class="text-link" href="{{ route('marketplace.public.makers') }}">maker’s page</a>.</p>
                @endforelse
            </section>
            <section class="alert-stack panel">
                <h2>Saved events</h2>
                @if($connected && $events->isNotEmpty())
                    <p>Choose extra texts for a single date, including cancellations. Matching alerts combine into one text. Turning these off keeps your account alerts. Disconnect to stop all texts.</p>
                @endif
                @forelse($events as $market)
                    <article class="saved-event">
                        <h3>{{ $market->name }}</h3>
                        <p>{{ $market->dateLabel() }}<br>{{ $market->address }}</p>
                        @if($market->status === 'published' && ! $market->superseded_by_market_id)
                            <a class="text-link" href="{{ route('marketplace.public.markets.show', $market->slug) }}">View event and current lineup</a>
                            @if($connected && $market->ends_at->isFuture())
                                <form method="post" action="{{ route('marketplace.public.plus.event', $market->id) }}">
                                    @csrf
                                    <input type="hidden" name="revision" value="{{ $phone['revision'] }}">
                                    <input type="hidden" name="text_reminder" value="{{ $market->text_reminder ? 0 : 1 }}">
                                    <button class="button secondary">{{ $market->text_reminder ? 'Turn off this reminder' : 'Text me the day before' }}</button>
                                </form>
                            @endif
                        @else
                            <p>{{ $market->status === 'cancelled' ? 'This event was cancelled.' : 'This listing is no longer current.' }}</p>
                        @endif
                        @foreach(['email' => 'Email', 'sms' => 'Text'] as $channel => $label)
                            @php($enabled = (bool) $market->{$channel.'_change_watch'})
                            @if($enabled || ($market->status === 'published' && ! $market->superseded_by_market_id && $market->ends_at->isFuture() && ($channel === 'sms' ? $connected : config('marketplace_alerts.email_enabled'))))
                                <form method="post" action="{{ route('marketplace.public.plus.changes', $market->id) }}">
                                    @csrf
                                    @if($channel === 'sms' && $connected)<input type="hidden" name="revision" value="{{ $phone['revision'] }}">@endif
                                    <input type="hidden" name="channel" value="{{ $channel }}">
                                    <input type="hidden" name="enabled" value="{{ $enabled ? 0 : 1 }}">
                                    <button class="button secondary">{{ $enabled ? 'Turn off '.strtolower($label).' updates for this event' : $label.' me date, venue and cancellation updates' }}</button>
                                </form>
                            @endif
                        @endforeach
                        <form method="post" action="{{ route('marketplace.public.plus.event', $market->id) }}">
                            @csrf @method('DELETE')
                            <button class="text-button">Remove saved event</button>
                        </form>
                    </article>
                @empty
                    <p>Choose “Save this event” on a <a class="text-link" href="{{ route('marketplace.public.markets') }}">market page</a>.</p>
                @endforelse
                {{ $events->links('marketplace.partials.pagination') }}
            </section>
        </div>
    </div>
</div>
@endsection
