@extends('marketplace.layout')
@section('title', 'Market dashboard')
@section('content')
<div class="page-shell">
    <a class="text-link" href="{{ route('marketplace.public.account') }}">Your account</a>
    <div class="heading-row"><h1>Market dashboard</h1><div class="inline-actions"><a class="text-link" href="{{ route('marketplace.public.market-feed') }}#share">Share a market post</a><a class="text-link" href="{{ route('marketplace.public.organizer.setup') }}">Request another event</a></div></div>
    <nav class="feed-tabs" aria-label="Your market dates">
        <a href="{{ route('marketplace.public.organizer.dashboard') }}" @unless($past) aria-current="page" @endunless>Upcoming dates</a>
        <a href="{{ route('marketplace.public.organizer.dashboard', ['when' => 'past']) }}" @if($past) aria-current="page" @endif>Past dates</a>
    </nav>
    @if(! $past && $markets->isNotEmpty())
        <form class="shop-tools" method="get" action="{{ route('marketplace.public.organizer.dashboard') }}">
            <input type="hidden" name="page" value="{{ $markets->currentPage() }}">
            <label>Find a maker to invite <input type="search" name="search" maxlength="160" value="{{ $search }}" placeholder="Maker name"></label>
            <button class="button compact secondary">Search makers</button>
        </form>
        @if($search !== '' && $candidates->isEmpty())<p>No makers matched “{{ $search }}”.</p>@endif
    @endif
    @forelse($markets as $market)
        @php
            $start = $market->starts_at->timezone($market->timezone);
            $end = $market->ends_at->timezone($market->timezone);
            $roster = $rosters->get($market->id, collect());
            $editable = ! $past && in_array($market->status, ['draft','published'], true);
            $pickup = $pickups->get('pickup:'.$market->pickup_location_id);
        @endphp
        <article class="panel">
            <header class="heading-row"><h2>{{ $market->name }}</h2><span class="badge">{{ ucfirst($market->status) }}</span></header>
            <p><time datetime="{{ $start->toIso8601String() }}">{{ $start->format('D, M j, Y · g:i a') }}</time>–<time datetime="{{ $end->toIso8601String() }}">{{ $end->format($start->isSameDay($end) ? 'g:i a T' : 'D, M j, Y · g:i a T') }}</time><br>{{ $market->address }}</p>
            @if($editable || $market->cover_photo)
                @include('marketplace.partials.event-cover-form')
            @endif
            @if($editable && $market->pickup_location_id)
                <form class="inline-actions" method="post" action="{{ route('marketplace.public.pickup.program', $market->id) }}">@csrf
                    <button class="text-button" name="enabled" value="1">Open event pickup reservations</button>
                    <button class="text-button" name="enabled" value="0">Close new reservations</button>
                </form>
            @endif
            @foreach(['applied' => 'Maker requests', 'approved' => 'Approved roster', 'invited' => 'Open invitations'] as $status => $heading)
                <section class="section-box"><h3>{{ $heading }} ({{ $roster->where('status', $status)->count() }})</h3>
                    @foreach($roster->where('status', $status) as $participant)
                        <div class="section-box">
                            <strong>{{ $participant->name }}</strong>@if($participant->booth)<span> · Booth {{ $participant->booth }}</span>@endif
                            @if($editable)
                                <form class="inline-actions" method="post" action="{{ route('marketplace.public.organizer.participants', $market->id) }}">@csrf
                                    <input type="hidden" name="maker_id" value="{{ $participant->id }}">
                                    @if($status !== 'invited')
                                        <label>Booth<input name="booth" maxlength="100" value="{{ $participant->booth }}"></label>
                                        <button class="button compact" name="action" value="{{ $status === 'applied' ? 'approve' : 'booth' }}">{{ $status === 'applied' ? 'Approve request' : 'Save booth' }}</button>
                                    @endif
                                    <button class="button compact secondary" name="action" value="decline">{{ match ($status) { 'invited' => 'Cancel invitation', 'approved' => 'Remove from roster', default => 'Decline request' } }}</button>
                                </form>
                            @endif
                        </div>
                    @endforeach
                </section>
            @endforeach
            @if($editable && $candidates->isNotEmpty())
                @php($eligible = $candidates->whereNotIn('id', $roster->pluck('id')))
                @if($eligible->isNotEmpty())
                    <form class="inline-actions" method="post" action="{{ route('marketplace.public.organizer.participants', $market->id) }}">@csrf
                        <label>Invite to {{ $market->name }}<select name="maker_id" required>
                            @foreach($eligible as $candidate)<option value="{{ $candidate->id }}">{{ $candidate->name }} · {{ $candidate->city }}</option>@endforeach
                        </select></label>
                        <button class="button compact" name="action" value="invite">Invite maker</button>
                    </form>
                @else
                    <p>Matching makers are already on this roster or have an open request or invitation.</p>
                @endif
            @endif
            <section class="section-box"><h3>Pickup activity</h3>
                @if($pickupIds->contains($market->pickup_location_id))
                    <dl class="inline-actions">
                        <div><dt>To prepare</dt><dd>{{ (int) $pickup?->waiting }}</dd></div>
                        <div><dt>Ready to collect</dt><dd>{{ (int) $pickup?->ready }}</dd></div>
                        <div><dt>Units on hold</dt><dd>{{ (int) $pickup?->held }}</dd></div>
                    </dl>
                    @if($pickup?->held)
                        <p>The marketplace team reviews held orders with the customer and maker.
                            @if($support)<a class="text-link" href="mailto:{{ $support }}?subject={{ rawurlencode('Pickup review for '.$market->name) }}">Contact the marketplace team</a>@endif
                        </p>
                    @endif
                @elseif($market->pickup_location_id)<p>The marketplace team manages pickup counts for this shared location.</p>
                @else<p>Pickup is not set up for this event.</p>@endif
            </section>
        </article>
    @empty
        <div class="craft-empty"><h2>{{ $past ? 'No past dates' : 'No upcoming dates' }}</h2>
            <a class="text-link" href="{{ route('marketplace.public.organizer.setup') }}">View your organizer requests</a>
        </div>
    @endforelse
    {{ $markets->links('marketplace.partials.pagination') }}
    @if($unsettled || $statements->isNotEmpty())
        <section class="panel"><h2>Your pickup earnings</h2><p>Awaiting weekly review <strong>${{ number_format($unsettled/100,2) }}</strong></p>
            @foreach($statements as $statement)<p>Week ending {{ $statement->week_ending->format('M j, Y') }} · ${{ number_format($statement->amount_cents/100,2) }} · {{ ucfirst($statement->status) }}</p>@endforeach
        </section>
    @endif
</div>
@endsection
