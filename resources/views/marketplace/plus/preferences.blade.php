@extends('marketplace.layout')
@section('title', 'Event alerts and saved markets')
@section('content')
<div class="page-shell narrow">
    <a class="text-link" href="/account">Your account</a>
    <h1>Event alerts</h1>
    <h2>Market Monday</h2>
    <p>Weekly emails include featured appearances from the makers you choose. @unless(app(\App\Services\Marketplace\MakerPlus::class)->digestReady())Email delivery has not started yet.@endunless</p>
    @forelse($subscriptions as $shop)
        <form method="post" action="{{ route('marketplace.public.plus.subscribe',$shop->id) }}" class="panel">@csrf @method('DELETE')
            <strong>{{ $shop->name }}</strong> <button class="button secondary">Turn off emails</button>
        </form>
    @empty <p>Choose “Get event alerts” on a maker’s page for a weekly email about their upcoming appearances.</p>@endforelse
    <h2>Day-before texts</h2>
    @if($connected)
        <p>Your phone is connected. Choose the individual events you want reminders for.</p>
        <form method="post" action="{{ route('marketplace.public.plus.phone') }}">@csrf @method('DELETE')<button class="button secondary">Turn off all event texts</button></form>
    @elseif(config('marketplace_alerts.sms_enabled'))
        @if(session('plus_code'))
            <p>From your phone, send <strong>MARKETS JOIN {{ session('plus_code') }}</strong> to {{ config('marketplace.support_phone') }} within 15 minutes. Refresh this page after sending.</p>
            <a class="button" href="sms:{{ config('marketplace.support_phone') }}?body={{ rawurlencode('MARKETS JOIN '.session('plus_code')) }}">Open text message</a>
        @else
            <form method="post" action="{{ route('marketplace.public.plus.phone') }}">@csrf
                <label><input type="checkbox" name="consent" value="1" required> Connect my phone for the event texts I choose. Each day-before reminder sends one text. Date, venue and cancellation updates are optional for each event. Message frequency varies. Message and data rates may apply. Reply STOP to opt out.</label>
                <button class="button">Connect my phone</button>
            </form>
        @endif
    @else <p>Text reminders are being tested. You can save an event now.</p>@endif
    <h2>Saved events</h2>
    @forelse($events as $market)
        <article class="panel"><h3>{{ $market->name }}</h3><p>{{ $market->dateLabel() }}<br>{{ $market->address }}</p>
            @if($market->status === 'published' && ! $market->superseded_by_market_id)
                <a class="text-link" href="{{ route('marketplace.public.markets.show',$market->slug) }}">View event and current lineup</a>
                @if($connected && $market->ends_at->isFuture())
                    <form method="post" action="{{ route('marketplace.public.plus.event',$market->id) }}">@csrf
                        <input type="hidden" name="text_reminder" value="{{ $market->text_reminder ? 0 : 1 }}">
                        <button class="button secondary">{{ $market->text_reminder ? 'Turn off this reminder' : 'Text me the day before' }}</button>
                    </form>
                @endif
            @else <p>{{ $market->status === 'cancelled' ? 'This event was cancelled.' : 'This listing is no longer current.' }}</p>@endif
            @foreach(['email' => 'Email', 'sms' => 'Text'] as $channel => $label)
                @php($enabled = (bool) $market->{$channel.'_change_watch'})
                @if($enabled || ($market->status === 'published' && ! $market->superseded_by_market_id && $market->ends_at->isFuture() && config('marketplace_alerts.'.$channel.'_enabled') && ($channel !== 'sms' || ($connected && config('marketplace_alerts.messaging_service')))))
                    <form method="post" action="{{ route('marketplace.public.plus.changes', $market->id) }}">@csrf
                        <input type="hidden" name="channel" value="{{ $channel }}"><input type="hidden" name="enabled" value="{{ $enabled ? 0 : 1 }}">
                        <button class="button secondary">{{ $enabled ? 'Turn off '.strtolower($label).' updates for this event' : $label.' me date, venue and cancellation updates' }}</button>
                        @if($channel === 'sms' && ! $enabled)<p class="fine-print">Message frequency varies with changes. Message and data rates may apply. Reply STOP to opt out.</p>@endif
                    </form>
                @endif
            @endforeach
            <form method="post" action="{{ route('marketplace.public.plus.event',$market->id) }}">@csrf @method('DELETE')<button class="text-button">Remove saved event</button></form>
        </article>
    @empty <p>Choose “Save this event” on a market page to find it here.</p>@endforelse
    {{ $events->links('marketplace.partials.pagination') }}
</div>
@endsection
