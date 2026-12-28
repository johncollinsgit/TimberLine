@extends('marketplace.layout')
@section('title', 'Market dashboard')
@include('marketplace.partials.organizer-style')
@section('content')
<div class="page-shell event-desk{{ ($basketPreview ?? false) ? ' mb-organizer' : '' }}">
    @if($basketPreview ?? false)
        <div class="desk-line mb-desk-title">
            <div>
                <span class="mb-desk-label">Organizer workspace</span>
                <h1>{{ $past ? 'Past events' : ($dateFilter ? 'This event' : 'All events') }}</h1>
            </div>
            <div class="mb-date-filter">
                @if($dateFilter || $past)
                    <a class="mb-date-all" data-organizer-all href="{{ route('marketplace.public.organizer.dashboard') }}">All events</a>
                @endif
                @if($selected)
                    <button type="button" class="button compact secondary" popovertarget="mb-choose-date">
                        Change date @include('marketplace.partials.maker-glyph', ['glyph' => 'down'])
                    </button>
                @else
                    <a class="button compact" href="{{ route('marketplace.public.organizer.setup', ['action' => 'propose']) }}">
                        @include('marketplace.partials.maker-glyph', ['glyph' => 'plus']) Add a date
                    </a>
                @endif
            </div>
        </div>
    @else
    <div class="desk-line"><h1>Market dashboard</h1><a class="button compact secondary" href="{{ route('marketplace.public.organizer.setup', ['action' => 'propose']) }}">Add date</a></div>
    @endif
    @if(($basketPreview ?? false) && $selected)
        <section popover id="mb-choose-date" class="mb-desk-panel" aria-labelledby="mb-date-title">
            @php $markets->fragment('mb-choose-date'); @endphp
            <div class="desk-line">
                <h2 id="mb-date-title">Choose a date</h2>
                <button type="button" class="button compact secondary" popovertarget="mb-choose-date" popovertargetaction="hide">Close</button>
            </div>
    @endif
    <nav class="desk-tabs" aria-label="Your market dates">
        <a href="{{ route('marketplace.public.organizer.dashboard') }}" @unless($past) aria-current="page" @endunless>Upcoming dates</a>
        <a href="{{ route('marketplace.public.organizer.dashboard', ['when' => 'past']) }}" @if($past) aria-current="page" @endif>Past dates</a>
        @if(($basketPreview ?? false) && $selected)
            <a href="{{ route('marketplace.public.organizer.setup', ['action' => 'propose']) }}">Add a date</a>
        @endif
        @unless(($basketPreview ?? false) && $selected)
            <a href="{{ route('marketplace.public.account') }}">Your account</a>
            <a href="{{ route('marketplace.public.plus.preferences') }}">Text alerts</a>
        @endunless
    </nav>
    @if($markets->total() > 1 || (($basketPreview ?? false) && $selected))
        <nav class="desk-dates" aria-label="Choose a date">
            @foreach($markets as $option)
                <a href="{{ route('marketplace.public.organizer.dashboard', ['date' => $option->id, 'when' => $past ? 'past' : null]) }}" @if($option->is($selected) && ($dateFilter || $past || !($basketPreview ?? false))) aria-current="page" @endif>
                    <strong>{{ $option->starts_at->timezone($option->timezone)->format('D, M j · g:i a') }}</strong><span>{{ $option->name }}</span>
                </a>
            @endforeach
            @if($markets->previousPageUrl())<a href="{{ $markets->previousPageUrl() }}">Previous dates</a>@endif
            @if($markets->nextPageUrl())<a href="{{ $markets->nextPageUrl() }}">More dates</a>@endif
        </nav>
    @endif
    @if(($basketPreview ?? false) && $selected)
        </section>
        @if($markets->hasPages())
            <script>
                if (location.hash === '#mb-choose-date') document.getElementById('mb-choose-date').showPopover?.();
            </script>
        @endif
    @endif
    @if(($basketPreview ?? false) && !$past)
        @include('marketplace.partials.organizer-home')
    @endif
    @if($selected)
        @php
            $market = $selected;
            $confirmed = $attendance->where('confirmed', true);
            $map = route('marketplace.public.organizer.layout', $market->id);
            $applications = route('marketplace.public.applications.manage', [
                'marketId' => $market->id,
                'queue' => $submitted ? 'review' : null,
                'settings' => $needsApplicationSetup ? 1 : null,
            ]).($needsApplicationSetup ? '#settings' : '#review');
            $applicationsTitle = $needsApplicationSetup ? 'Set up applications' : 'Applications';
            $start = $market->starts_at->timezone($market->timezone);
            $end = $market->ends_at->timezone($market->timezone);
            $roster = $rosters->get($market->id, collect());
            $editable = ! $past && in_array($market->status, ['draft','published'], true);
            $rosterEditable = $editable && !$market->hasCancellationNotice;
            $pickup = $pickups->get('pickup:'.$market->pickup_location_id);
            $cutoff = app(\App\Services\Marketplace\EventPickupOffers::class)->cutoff($market)->timezone($market->timezone);
            $available = !$market->hasCancellationNotice && $market->status === 'published' && $market->pickupLocation?->active && $cutoff->isFuture();
            $program = $market->pickupProgram;
            $designated = $program ? $market->organizers->firstWhere('id', $program->organizer_assignment_id) : null;
            $open = $available && $program?->active && $designated;
            $manager = $program ? $designated : ($market->organizers->count() === 1 ? $market->organizers->first() : null);
        @endphp
        <article id="market-tools">
            @if($basketPreview ?? false)
                @include('marketplace.partials.basket-organizer-event')
                <section popover id="mb-date-tools" class="mb-desk-panel" aria-labelledby="mb-tools-title">
                    <div class="desk-line">
                        <h2 id="mb-tools-title">More tools</h2>
                        <button type="button" class="button compact secondary" popovertarget="mb-date-tools" popovertargetaction="hide">Close</button>
                    </div>
            @else
            <header class="desk-line"><h2>{{ $market->name }}</h2><span class="badge">{{ $market->hasCancellationNotice ? 'Canceled' : ucfirst($market->status) }}</span></header>
            <p><time datetime="{{ $start->toIso8601String() }}">{{ $start->format('D, M j, Y · g:i a') }}</time>–<time datetime="{{ $end->toIso8601String() }}">{{ $end->format($start->isSameDay($end) ? 'g:i a T' : 'D, M j, Y · g:i a T') }}</time><br>{{ $market->address }}</p>
            @includeWhen($shopperRsvps !== null, 'marketplace.partials.organizer-shopper-rsvps')
            @if($market->status === 'published' && !$market->superseded_by_market_id && !($past && $market->hasCancellationNotice))
                <a class="button secondary" href="{{ route('marketplace.public.organizer.story', $market->id) }}">{{ $market->hasCancellationNotice ? 'Post update' : ($past ? 'Write a recap' : 'Share a market story') }}</a>
            @endif
            <nav class="desk-links" aria-label="Run this date">
                <a href="{{ $map }}"><strong>Booth map</strong><span>{{ $confirmed->filter(fn ($row) => blank($row['booth']))->count() }} to place</span></a>
                <a href="{{ $map }}#check-in"><strong>{{ $market->hasCancellationNotice ? 'Attendance' : 'Check-in' }}</strong><span>{{ $confirmed->whereNotNull('arrived')->count() }} of {{ $confirmed->count() }} here</span></a>
                <a href="{{ $applications }}"><strong>{{ $applicationsTitle }}</strong><span>{{ $market->hasCancellationNotice ? 'History' : ($needsApplicationSetup ? 'Listing only' : $submitted.' to review') }}</span></a>
                <a href="{{ route('marketplace.public.organizer.vendors', $market->id) }}"><strong>Vendor desk</strong><span>{{ $attendance->sum('forms') }} missing forms</span></a>
                <a href="{{ route('marketplace.public.organizer.payments', $market->id) }}"><strong>Booth payments</strong><span>{{ '$'.number_format($attendance->sum('balance')/100, 2) }} due</span></a>
                <a href="{{ route('marketplace.public.organizer.messages', $market->id) }}"><strong>Messages</strong><span>Team &amp; vendors</span></a>
            </nav>
            @endif
            <nav class="desk-tabs" aria-label="More date tools">
                @if($market->status === 'published' && !$market->superseded_by_market_id)
                    <a href="{{ route('marketplace.public.market.questions', [$market->id, 'public']) }}">Market Q&amp;A</a>
                    @unless($past || $market->hasCancellationNotice)
                        <a href="{{ route('marketplace.public.organizer.weather', $market->id) }}">Weather update</a>
                    @endunless
                    @if(!$past && app(\App\Services\Marketplace\MarketSeries::class)->canCancel($identity, $market))
                        <a href="{{ route('marketplace.public.organizer.cancel', $market->id) }}">Review cancellation</a>
                    @endif
                @endif
                @if(($basketPreview ?? false) && !$past && !$market->hasCancellationNotice && $market->status === 'published' && !$market->superseded_by_market_id)
                    <a href="{{ route('marketplace.public.organizer.story', $market->id) }}">{{ $past ? 'Write a recap' : 'Share a market story' }}</a>
                @endif
                @if($market->status === 'published' && $market->source?->venue_slug === \App\Services\Marketplace\TravelersRest::VENUE)
                    <a href="{{ route('marketplace.public.tr.admin', ['date' => $market->id]) }}">TR organizer desk</a>
                @endif
                @if($rosterEditable)
                    <a href="{{ route('marketplace.public.organizer.vendors', ['marketId'=>$market->id,'reminders'=>1]) }}#reminders">Reminders</a>
                @endif
                @include('marketplace.partials.organizer-inbox-link')
                @if($editable)<a href="{{ route('marketplace.public.organizer.design', $market->id) }}">Customize page</a>@endif
                @if($editable && $market->starts_at->isFuture() && !$market->hasCancellationNotice)
                    <a href="{{ route('marketplace.public.organizer.policies', $market->id) }}">Policies &amp; setup</a>
                @endif
                @if($market->status === 'published')
                    <a href="{{ route('marketplace.public.organizer.closeout', $market->id) }}">Cash box &amp; SNAP</a>
                    <a href="{{ route('marketplace.public.markets.show', $market->slug) }}">Public page</a>
                @endif
                @if($basketPreview ?? false)
                    <a href="{{ route('marketplace.public.account') }}">Your account</a>
                    <a href="{{ route('marketplace.public.plus.preferences') }}">Text alerts</a>
                @endif
            </nav>
            @if($basketPreview ?? false)
                </section>
            @endif
            <section class="event-work" aria-label="Manage this date">
            @if($editable || $market->cover_photo)
                <details data-panel="Details" id="event-photos" class="desk-box" @if(request()->boolean('photos')) open @endif><summary>Event details &amp; photos</summary>
                    @include('marketplace.partials.event-cover-form')
                    @if($editable)<a class="text-link" href="{{ route('marketplace.public.organizer.setup', ['change_market' => $market->id]) }}">Edit market &amp; location</a>@endif
                </details>
            @endif
            @if($rosterEditable)
                <details data-panel="Invite" class="desk-box" @if($search !== '') open @endif><summary>Invite a maker</summary>
                    <form class="inline-actions" method="get" action="{{ route('marketplace.public.organizer.dashboard') }}">
                        <input type="hidden" name="date" value="{{ $market->id }}">
                        <label>Find a maker to invite <input type="search" name="search" maxlength="160" value="{{ $search }}" placeholder="Maker name"></label>
                        <button class="button compact secondary">Search makers</button>
                    </form>
                    @if($search !== '' && $candidates->isEmpty())<p>No makers matched “{{ $search }}”.</p>@endif
                    @if($candidates->isNotEmpty())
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
                    <a class="text-link" href="{{ route('marketplace.public.organizer.vendors', $market->id) }}">Invite an outside vendor</a>
                </details>
            @endif
            @foreach(['applied' => 'Maker requests', 'approved' => 'Approved roster', 'invited' => 'Open invitations'] as $status => $heading)
                @continue($roster->where('status', $status)->isEmpty())
                <details data-panel="{{ ['approved' => 'Roster', 'applied' => 'Requests', 'invited' => 'Invited'][$status] }}" class="desk-box" @if($status === 'applied') open @endif><summary>{{ $heading }} ({{ $roster->where('status', $status)->count() }})</summary>
                    @foreach($roster->where('status', $status) as $participant)
                        <div class="section-box roster-person">
                            <strong>{{ $participant->name }}</strong>@if($participant->booth) <span class="roster-position">{{ preg_match('/^booth\b/i', $participant->booth) ? $participant->booth : 'Booth '.$participant->booth }}</span>@endif
                            @if($editable)
                                <form class="inline-actions {{ $status === 'approved' ? 'roster-actions' : '' }}" method="post" action="{{ route('marketplace.public.organizer.participants', $market->id) }}">@csrf
                                    <input type="hidden" name="maker_id" value="{{ $participant->id }}">
                                    @if($rosterEditable && $status === 'applied')
                                        <button class="button compact" name="action" value="approve">Approve request</button>
                                    @elseif($rosterEditable && $status === 'approved')
                                        @if($market->status === 'published' && !$market->superseded_by_market_id && $market->ends_at->isFuture())
                                            <a class="button compact" href="{{ route('marketplace.public.organizer.story', ['id' => $market->id, 'introduce' => $participant->id]) }}" aria-label="Introduce {{ $participant->name }}">Introduce</a>
                                        @endif
                                        <a class="button compact secondary" href="{{ $map }}#vendor-m{{ $participant->id }}">{{ $participant->booth ? 'Edit booth' : 'Assign booth' }}</a>
                                    @endif
                                    @if($status === 'approved')
                                        <details>
                                            <summary aria-label="Remove {{ $participant->name }} from roster">@include('marketplace.partials.maker-glyph', ['glyph'=>'more'])</summary>
                                            <p>Remove {{ $participant->name }} from {{ $market->name }}? Their booth and introduction link will disappear.</p>
                                            <button class="button compact secondary" name="action" value="decline">Confirm removal</button>
                                        </details>
                                    @else
                                        <button class="button compact secondary" name="action" value="decline">{{ $status === 'invited' ? 'Cancel invitation' : 'Decline request' }}</button>
                                    @endif
                                </form>
                            @endif
                        </div>
                    @endforeach
                </details>
            @endforeach
            <details data-panel="Pickups" id="event-pickups" class="desk-box"><summary>Pickup activity @if($pickup?->ready) · {{ $pickup->ready }} ready @endif</summary>
                @if($market->pickup_location_id)
                    <p><strong>New reservations {{ $open ? 'open' : 'closed' }}</strong><br>Reservation cutoff <time datetime="{{ $cutoff->toIso8601String() }}">{{ $cutoff->format('M j, Y · g:i a T') }}</time></p>
                    @if($available && (int) $manager?->identity_id === (int) $identity->id)
                        <form method="post" action="{{ route('marketplace.public.pickup.program', $market->id) }}">@csrf
                            <button class="button compact secondary" name="enabled" value="{{ $open ? '0' : '1' }}">{{ $open ? 'Close new reservations' : 'Open event pickup reservations' }}</button>
                        </form>
                        <p class="fine-print">Closing reservations keeps existing pickup orders in place.</p>
                    @elseif($available)
                        <p>{{ $manager ? 'The designated organizer manages reservations for this date.' : 'Ask the marketplace team to designate a pickup organizer for this date.' }}</p>
                    @endif
                @endif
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
                @else<p>Pickup is not set up for this event. @if($support)<a class="text-link" href="mailto:{{ $support }}?subject={{ rawurlencode('Set up pickup for '.$market->name.' · '.$start->toDateString()) }}">Ask the marketplace team to set up pickup</a>.@else Ask the marketplace team to add a pickup location and collection instructions for this date.@endif</p>@endif
            </details>
            </section>
            @include('marketplace.partials.organizer-panels')
        </article>
    @elseif(!($basketPreview ?? false) || $past)
        <div class="craft-empty"><h2>{{ $past ? 'No past dates' : 'No upcoming dates' }}</h2>
            <a class="text-link" href="{{ route('marketplace.public.organizer.setup') }}">View your organizer requests</a>
        </div>
    @endif
    @if($unsettled || $statements->isNotEmpty())
        <section class="panel"><h2>Your pickup earnings</h2><p>Awaiting weekly review <strong>${{ number_format($unsettled/100,2) }}</strong></p>
            @foreach($statements as $statement)<p>Week ending {{ $statement->week_ending->format('M j, Y') }} · ${{ number_format($statement->amount_cents/100,2) }} · {{ ucfirst($statement->status) }}</p>@endforeach
        </section>
    @endif
    @if($plusFeature)
        @include('marketplace.plus.feature', $plusFeature)
    @endif
</div>
@endsection
@push('scripts')
<script>
(() => {
    const chosen = document.querySelector('.desk-dates [aria-current]');
    if (chosen) chosen.parentElement.scrollLeft = chosen.offsetLeft - chosen.parentElement.offsetLeft;
})();
</script>
@endpush
