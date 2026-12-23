@extends('marketplace.layout')
@section('title', 'Market alerts')
@push('head')
@if($ending) @vite('resources/js/marketplace-account.js') @endif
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
.alert-settings :is(#pickup-mobile,#pickup-code){min-width:0;width:100%;font-size:18px;min-height:48px;padding:10px;border:1px solid #93a799;border-radius:10px}
.alert-settings #pickup-code{letter-spacing:.35em;text-align:center;font-size:24px;font-variant-numeric:tabular-nums}
.alert-settings .saved-event{display:grid;gap:8px;border-top:1px solid var(--line);padding-top:12px}
.alert-settings .saved-event .button{width:100%}
@media(min-width:820px){.alert-settings .alert-grid{grid-template-columns:1.08fr 1fr}}
</style>
@endpush
@section('content')
<div class="alert-settings">
    <header>
        <h1>Market alerts</h1>
        <a class="button secondary" href="{{ route('marketplace.public.account.notifications.preferences') }}">All alert settings</a>
    </header>
    <div class="alert-grid">
        <div class="alert-stack">
        @if($pickupEmail && !$pickupReturn)
            <section class="panel alert-stack" id="pickups" aria-labelledby="pickup-email-title">
                <h2 id="pickup-email-title">Pickup emails</h2>
                <p>Get the market, time and directions the day before your pickup.</p>
                <form method="post" action="{{ route('marketplace.public.plus.pickup-email') }}">
                    @csrf
                    <input type="hidden" name="revision" value="{{ $pickupEmail['revision'] }}">
                    <input type="hidden" name="enabled" value="{{ $pickupEmail['enabled'] ? '0' : '1' }}">
                    <button class="button{{ $pickupEmail['enabled'] ? ' secondary' : '' }}">{{ $pickupEmail['enabled'] ? 'Turn off pickup emails' : 'Turn on pickup emails' }}</button>
                </form>
            </section>
        @endif
        <section class="panel alert-stack" aria-labelledby="texts-title">
            <h2 id="texts-title">{{ $offerCode && !$challenge ? 'Pickup texts' : 'Text alerts' }}</h2>
            @if($offerCode && !$challenge)
                @if($ending)
                    <form method="post" class="alert-stack" action="{{ route('marketplace.public.plus.pickup-confirm') }}">
                        @csrf
                        <label for="pickup-code">Code sent to •••• {{ $ending }}</label>
                        <input id="pickup-code" name="pickup_code" type="text" autocomplete="one-time-code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required aria-describedby="code-note" data-pickup-code>
                        <small id="code-note">Entering the code turns on pickup texts.</small>
                        <button class="button">Confirm pickup texts</button>
                    </form>
                @endif
                @if($ending)<details><summary>Resend or change number</summary>@endif
                <form method="post" class="alert-stack" action="{{ route('marketplace.public.plus.pickup-code') }}">
                    @csrf
                    <label for="pickup-mobile">US mobile number</label>
                    <input id="pickup-mobile" type="tel" inputmode="tel" name="mobile" autocomplete="tel" maxlength="26" required>
                    <p>Enter the code we send to get automated pickup texts from Markets &amp; Makers.</p>
                    <button class="button">Text me a code</button>
                </form>
                @if($ending)</details>@endif
            @elseif($challenge && !$connected)
                <div class="verify-code">
                    <p>Send this from your phone within 15 minutes.</p>
                    <strong>MARKETS JOIN {{ $challenge }}</strong>
                    <p>To {{ config('marketplace.support_phone') }}</p>
                </div>
                <a class="button" href="sms:{{ config('marketplace.support_phone') }}?body={{ rawurlencode('MARKETS JOIN '.$challenge) }}">Open text message</a>
                <a class="button secondary" href="{{ route('marketplace.public.plus.preferences') }}">Check connection</a>
            @elseif($pickupTexts && !$smsReady)
                <p>Only pickup reminders and ready texts are live. Other choices are saved for later.</p>
            @elseif(!$smsReady)
                <p class="alert-state"><strong>Text delivery is paused.</strong> {{ $connected || $canLink ? 'Save your choices for later.' : 'Phone verification is unavailable.' }}</p>
            @endif
            @if($connected)
                <div class="alert-phone">
                    <strong>Verified ···· {{ $phone['ending'] }}</strong>
                    <form method="post" action="{{ route('marketplace.public.plus.phone') }}">
                        @csrf @method('DELETE')
                        <button class="text-button">Disconnect &amp; stop all texts</button>
                    </form>
                </div>
                <p>I agree to receive automated Markets &amp; Makers texts for the topics I select.</p>
            @elseif($canLink && !$challenge && !$offerCode)
                <p>{{ $pickupTexts && !$smsReady ? 'Connect your phone, then select Pickups. Connecting alone leaves texts off.' : 'Choose Markets & Makers texts for events, pickups, deliveries or cancellations. Connecting a phone leaves all texts off.' }}</p>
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
                    @if($offerCode)
                        One confirmation, then pickup reminders and ready alerts. Frequency varies. Message and data rates may apply. Texts are optional. STOP to opt out, HELP for help.
                    @else
                        We send one confirmation when texts start. Message frequency varies. Message and data rates may apply. Consent is optional for purchases and membership.
                        Text STOP to opt out or HELP for help.
                    @endif
                    <span style="white-space:nowrap"><a href="{{ route('marketplace.public.policy', 'privacy') }}">Privacy</a> ·
                    <a href="{{ route('marketplace.public.policy', 'terms') }}">Terms</a></span>
                </p>
            @endif
            @if($connected)
                    <button class="button">Save text preferences</button>
                </form>
            @elseif($challenge)
                <form method="post" action="{{ route('marketplace.public.plus.phone') }}">
                    @csrf
                    <button class="text-button">Get a new code</button>
                </form>
            @elseif($canLink && !$offerCode)
                <form class="alert-stack" method="post" action="{{ route('marketplace.public.plus.phone') }}">
                    @csrf
                    <button class="button">Connect my phone</button>
                </form>
            @endif
            @if($pickupReturn)
                <form method="post" class="alert-stack" action="{{ route('marketplace.public.plus.pickup-skip') }}">
                    @csrf
                    <button class="button secondary">Continue without setting up texts</button>
                </form>
            @endif
        </section>
        </div>
        @unless($pickupReturn)
        <div class="alert-stack">
            <section class="alert-stack panel">
                <h2>Market Monday</h2>
                <p>Weekly market updates from makers you choose.</p>
                @unless(app(\App\Services\Marketplace\MakerPlus::class)->digestReady())
                    <p class="alert-state">Market Monday emails are paused.</p>
                @endunless
                @forelse($subscriptions as $shop)
                    <form method="post" action="{{ route('marketplace.public.plus.subscribe', $shop->id) }}" class="alert-phone">
                        @csrf @method('DELETE')
                        <strong>{{ $shop->name }}</strong><button class="button secondary">Turn off emails</button>
                    </form>
                @empty
                    <a class="button secondary" href="{{ route('marketplace.public.makers') }}">Browse makers</a>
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
                    <a class="button secondary" href="{{ route('marketplace.public.markets') }}">Find markets</a>
                @endforelse
                {{ $events->links('marketplace.partials.pagination') }}
            </section>
        </div>
        @endunless
    </div>
</div>
@endsection
