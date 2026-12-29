@once
    <link rel="stylesheet" href="/images/marketplace/basket/attendance.css">
@endonce
@php
    // One lookup per viewer per request, including a directory with dozens of dates.
    $key = 'market-attendance-'.$planner->id;
    if (!request()->attributes->has($key)) {
        request()->attributes->set($key, app(\App\Services\Marketplace\MarketReminders::class)->settings($planner) + [
            'pickups' => app(\App\Services\Marketplace\PaidMarketAttendance::class)->marketIds($planner->id),
        ]);
    }
    $settings = request()->attributes->get($key);
    $plan = $settings['plans']->get($market->id);
    $paid = $settings['pickups']->containsStrict((int)$market->id);
    $attends = $paid || $plan;
    $name = $settings['publicName'];
    $id = 'attendance-'.$market->id.'-'.\Illuminate\Support\Str::random(6);
    $action = route('marketplace.public.market-life.going', $market->id);
    $canRemind = $market->starts_at->copy()->timezone($market->timezone)->subDay()->setTime(18,0)->isFuture();
@endphp
<div class="market-going">
    <button type="button" popovertarget="{{ $id }}" aria-pressed="{{ $attends ? 'true' : 'false' }}"
            aria-label="{{ $attends ? 'Attending' : 'Attend' }} · {{ $market->name }} · {{ $market->dateLabel() }}">{{ $attends ? '✓ Going' : 'Attend' }}</button>
</div>
<section id="{{ $id }}" class="mb-attend-panel" popover="auto" role="dialog" aria-labelledby="{{ $id }}-title">
    <header>
        <h2 id="{{ $id }}-title">{{ $market->name }}</h2>
        <button type="button" popovertarget="{{ $id }}" popovertargetaction="hide" aria-label="Close"><svg width="23" height="23" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-width="2.3" aria-hidden="true"><path d="M6 6L18 18M18 6L6 18"/></svg></button>
    </header>
    <p>{{ $market->pickupWindow() }}</p>
    <form action="{{ $action }}" method="post">
        @csrf
        <input type="hidden" name="going" value="1">
        @if($paid)
            <p class="mb-paid-plan">Your paid pickup counts you in. We’ll email your pickup reminder.</p>
        @elseif($canRemind && $settings['emailReady'])
            <input type="hidden" name="email_reminder" value="0">
            <label><input type="checkbox" name="email_reminder" value="1" @checked($plan->email_reminder ?? false)> Email me the day before</label>
        @endif
        @if($canRemind && $settings['smsReady'] && $settings['linkedTexts']->contains($market->id))
            <a href="{{ route('marketplace.public.plus.preferences') }}">{{ $settings['muted']->contains($market->id) ? 'Reminder muted · Manage' : 'Manage day-before text' }}</a>
        @elseif($canRemind && $settings['smsReady'] && $settings['events'])
            <input type="hidden" name="revision" value="{{ $settings['phone']['revision'] }}">
            @php($hasReminder = ($plan->text_reminder ?? false) && !$settings['muted']->contains($market->id))
            @if($hasReminder)<input type="hidden" name="text_reminder" value="0">@endif
            <label><input type="checkbox" name="text_reminder" value="1" @checked($hasReminder)> Text me the day before</label>
        @elseif($canRemind && $settings['smsReady'])
            <a href="{{ route('marketplace.public.plus.preferences') }}">Set up text alerts</a>
        @endif
        @if(filled($name))
            <input type="hidden" name="share_friends" value="0">
            <label><input type="checkbox" name="share_friends" value="1" @checked($settings['friendShares']->get($market->id) === $market->starts_at->timestamp)> Show friends I’m going</label>
            <input type="hidden" name="share_name" value="0">
            <label><input type="checkbox" name="share_name" value="1" @checked($plan->share_name ?? false)> Show “{{ $name }}” to the organizer</label>
        @else
            <input type="hidden" name="share_name" value="0">
            <p>You’re counted without showing your name.</p>
        @endif
        @if(!$paid || filled($name) || ($canRemind && $settings['smsReady'] && $settings['events']))
            <button class="mb-attend-primary">{{ $attends ? 'Save changes' : 'I’m attending' }}</button>
        @else
            <button class="mb-attend-primary" type="button" popovertarget="{{ $id }}" popovertargetaction="hide">Done</button>
        @endif
    </form>
    @if($plan && !$paid)
        <form method="post" action="{{ $action }}">
            @csrf
            <input type="hidden" name="going" value="0">
            <button>Can’t make it</button>
        </form>
    @endif
</section>
