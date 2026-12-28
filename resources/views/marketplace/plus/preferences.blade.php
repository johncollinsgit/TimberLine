@extends('marketplace.layout')
@section('title', 'Market alerts')
@push('head')
<link rel="stylesheet" href="/images/marketplace/basket/market-alerts.css?v=1">
@endpush
@section('content')
<div class="alert-settings">
    <header>
        <h1>Market alerts</h1>
        <a class="button secondary" href="{{ route('marketplace.public.account.notifications.preferences') }}">All alert settings</a>
    </header>
    <div class="alert-grid">
        <section class="panel alert-stack" aria-labelledby="texts-title">
            <h2 id="texts-title">Text alerts</h2>
            @if(!$smsReady && $reminderReady)
                <p class="alert-state">Day-before reminders are available. Other texts are paused.</p>
            @elseif(!$smsReady)
                <p class="alert-state"><strong>Text delivery is paused.</strong> {{ $connected || $canLink ? 'Save your choices for later.' : 'Phone verification is unavailable.' }}</p>
            @elseif(!$reminderReady)
                <p class="alert-state">Day-before reminders are paused.</p>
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
            @endif
        </section>
        <div class="alert-stack">
            @if($workDates?->isNotEmpty())
                <section id="work-dates" class="alert-stack panel">
                    <h2>Confirmed work dates</h2>
                    <p>One text the day before each market. Muting a date covers all roles.</p>
                    @foreach($workDates as $date)
                        @php($muted = $mutedDates->contains($date->id))
                        <form id="work-date-{{ $date->id }}" class="work-date" method="post" action="{{ route('marketplace.public.plus.work-reminder', $date->id) }}">
                            @csrf
                            <input type="hidden" name="revision" value="{{ $phone['revision'] }}">
                            <input type="hidden" name="mute" value="{{ $muted ? 0 : 1 }}">
                            <div>
                                <h3>{{ $date->name }}</h3>
                                <p>{{ $date->dateLabel() }}</p>
                            </div>
                            <button @class(['button', 'restore' => $muted]) aria-label="{{ $muted ? 'Restore reminder' : 'Mute this date' }} · {{ $date->name }} · {{ $date->dateLabel() }}">{{ $muted ? 'Restore' : 'Mute' }}</button>
                        </form>
                    @endforeach
                    {{ $workDates->links('marketplace.partials.pagination') }}
                </section>
            @endif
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
                    <p>Choose extra texts per date. Muting a day-before reminder covers all roles. Changes and cancellations are separate.</p>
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
                                    @php($reminding = $market->text_reminder && !$mutedDates->contains($market->id))
                                    <input type="hidden" name="text_reminder" value="{{ $reminding ? 0 : 1 }}">
                                    <button class="button secondary">{{ $reminding ? 'Turn off this reminder' : 'Text me the day before' }}</button>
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
    </div>
</div>
@endsection
