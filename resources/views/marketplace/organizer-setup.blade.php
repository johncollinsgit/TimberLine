@extends('marketplace.layout')
@section('title', 'Market organizer setup')
@include('marketplace.partials.organizer-style')
@if($change || request('action') === 'propose')
    @push('head') @vite('resources/js/marketplace-map.js') @endpush
@endif
@section('content')
<div class="page-shell organizer-setup event-desk">
    <a class="text-link" href="{{ route('marketplace.public.account') }}">Your account</a>
    <h1>Market organizer setup</h1>
    <nav class="desk-tabs" aria-label="Organizer setup">
        <a href="{{ route('marketplace.public.organizer.setup') }}" @if(! $change && request('action') !== 'propose') aria-current="page" @endif>Claim a market</a>
        <a href="{{ route('marketplace.public.organizer.setup', ['action'=>'propose']) }}" @if(! $change && request('action') === 'propose') aria-current="page" @endif>Propose a date</a>
        @if($claims->isNotEmpty() || $proposals->isNotEmpty())<a href="#requests">Your requests</a>@endif
    </nav>
    <div class="organizer-setup-grid">
    @if($change || request('action') === 'propose')
        <form class="panel stack" method="post" action="{{ route('marketplace.public.organizer.dates.store') }}">@csrf
            <h2>{{ $change ? 'Edit market & location' : 'Propose a market date' }}</h2>
            @if($change)
                <p>Small corrections go live when you save. Staff review changes to the schedule and moves that affect vendors or pickups.</p>
                <input type="hidden" name="revision" value="{{ old('revision', \App\Services\Marketplace\MarketLocation::version($change)) }}">
            @else
                <p>Staff review the proposed date and venue before the public calendar changes.</p>
            @endif
            <input type="hidden" name="request_id" value="{{ old('request_id', (string) Str::uuid()) }}">
            @if($change)<input type="hidden" name="market_id" value="{{ $change->id }}">@endif
            <label>Event name<input name="name" maxlength="160" required value="{{ old('name', $change?->name) }}"></label>
            @include('marketplace.partials.market-location', ['event' => $change])
            <div class="form-grid">
                <label>Starts<input type="datetime-local" name="starts_at" required value="{{ old('starts_at', $change?->starts_at?->timezone($change->timezone)->format('Y-m-d\TH:i')) }}"></label>
                <label>Ends<input type="datetime-local" name="ends_at" required value="{{ old('ends_at', $change?->ends_at?->timezone($change->timezone)->format('Y-m-d\TH:i')) }}"></label>
            </div>
            <label>Time zone<input name="timezone" required value="{{ old('timezone', $change?->timezone ?? config('marketplace.timezone')) }}"></label>
            @unless($change)
                <details class="desk-box" id="repeat-dates" @if(old('occurrences', 1) > 1) open @endif>
                    <summary>Repeat this market</summary>
                    <div class="form-grid">
                        <label>How often<select name="weeks">
                            @foreach([1 => 'Weekly', 2 => 'Every two weeks', 4 => 'Every four weeks'] as $weeks => $label)
                                <option value="{{ $weeks }}" @selected((int)old('weeks', 1) === $weeks)>{{ $label }}</option>
                            @endforeach
                        </select></label>
                        <label>Total dates, including the first<input type="number" name="occurrences" min="1" max="12" inputmode="numeric" value="{{ old('occurrences', 1) }}"></label>
                    </div>
                    <p id="repeat-preview" aria-live="polite"></p>
                    <p>Each date keeps the same local time and gets its own review and roster.</p>
                </details>
                @push('scripts')
                    <script>
                    (() => {
                        const form = document.getElementById('repeat-dates').closest('form');
                        const preview = document.getElementById('repeat-preview');
                        const format = new Intl.DateTimeFormat('en-US', {weekday:'short',month:'short',day:'numeric',timeZone:'UTC'});
                        function refresh() {
                            const start = new Date(form.elements.starts_at.value.slice(0,10) + 'T00:00:00Z');
                            const count = Math.min(12, Number(form.elements.occurrences.value) || 1);
                            const days = 7 * Number(form.elements.weeks.value);
                            preview.textContent = !Number.isFinite(start.getTime()) ? 'Choose a start date first.' :
                                Array.from({length: count}, (_, i) => format.format(start.getTime() + i * days * 86400000)).join(' · ');
                            document.getElementById('send-dates').textContent = count > 1 ? 'Submit ' + count + ' dates' : 'Send date proposal';
                        }
                        form.addEventListener('input', refresh);
                        refresh();
                    })();
                    </script>
                @endpush
            @endunless
            <label>{{ $change ? 'Notes for staff (optional)' : 'How can staff verify your role?' }}<textarea name="context" maxlength="1500" rows="2" @required(! $change)>{{ old('context') }}</textarea></label>
            <button class="button" id="send-dates">{{ $change ? 'Save changes' : 'Send date proposal' }}</button>
        </form>
    @else
    <form class="panel stack" method="post" action="{{ route('marketplace.public.organizer.claim') }}">@csrf
        <h2>Request organizer access</h2>
        @if($claimDate = $markets->firstWhere('id', $selectedMarket))
            <p class="event-claim-selection"><strong>{{ $claimDate->claim_label ?? $claimDate->name }}</strong><br>{{ $claimDate->dateLabel() }}<br>{{ $claimDate->address }}</p>
        @endif
        <p>Choose your market. One verified claim covers all its listed dates, including past dates. New dates need a separate review.</p>
        @if($selectedMarket && ! $markets->contains('id', $selectedMarket))
            <p role="status">This date is no longer available to claim. Choose another date or enter an unlisted event.</p>
        @endif
        @if($markets->isNotEmpty())
            <label hidden data-claims-filter>Find your market by name, town or venue<input type="search" autocomplete="off" placeholder="Market name or town"></label>
            <label>Listed market<select name="market_id" data-claim-select>
                <option value="">My event is not listed</option>
                @foreach($markets as $market)
                    @php($venue = config('marketplace_venues')[$market->source?->venue_slug] ?? null)
                    <option value="{{ $market->id }}" data-venue="{{ implode(' ', [$venue['name'] ?? '', $venue['place'] ?? '', ...($venue['aliases'] ?? [])]) }}" data-address="{{ $market->address }}" @selected((int) old('market_id', $selectedMarket) === $market->id)>@if($market->claim_label){{ $market->claim_label }}@else{{ $market->name }} · {{ $market->starts_at->timezone($market->timezone)->format('M j, Y · g:i a T') }}{{ $venue && $market->name !== $venue['name'] ? ' · '.$venue['name'] : '' }}@endif</option>
                @endforeach
            </select></label>
            <small data-claim-count role="status"></small>
            @push('scripts')
            <script>
            (() => {
                const filter = document.querySelector('[data-claims-filter]'), menu = document.querySelector('[data-claim-select]');
                if (!filter || !menu) return;
                const options = [...menu.options], entry = filter.querySelector('input');
                const summary = document.querySelector('[data-claim-count]');
                filter.hidden = false;
                function display(){
                    const choice = menu.selectedOptions[0], selected = document.querySelector('.event-claim-selection');
                    if (selected) selected.hidden = true;
                    summary.textContent = choice?.value ? choice.dataset.address : (menu.length > 1 ? (menu.length - 1)+' matching markets' : 'No markets found. Enter your event name below.');
                }
                entry.addEventListener('input', () => {
                    const normalize = text => text.toLowerCase().replaceAll('travellers', 'travelers').replace(/[’']/g, '').trim();
                    const term = normalize(entry.value), previous = menu.value;
                    menu.replaceChildren(...options.filter(o => !o.value || normalize(o.text+' '+o.dataset.address+' '+o.dataset.venue).includes(term)));
                    menu.value = [...menu.options].some(o => o.value === previous) ? previous : '';
                    display();
                });
                menu.addEventListener('change',display);
            })();
            </script>
            @endpush
        @endif
        <label>{{ $markets->isEmpty() ? 'Event name' : 'Event name if unlisted' }}<input name="requested_name" maxlength="160" value="{{ old('requested_name') }}" @required($markets->isEmpty())></label>
        <label>How can we verify that you organize this event?<textarea name="context" rows="2" required maxlength="1500" placeholder="Share your role, the official event website and where we can confirm that you manage it.">{{ old('context') }}</textarea></label>
        <small>Only the review team sees your evidence. Leave out passwords, financial details and ID numbers.</small>
        <button class="button">Submit request</button>
    </form>
    @endif
    <aside id="requests" aria-label="Your requests">
    @if($claims->isNotEmpty())
        <section class="panel"><h2>Organizer access requests</h2>
            @foreach($claims as $claim)
                <div class="heading-row"><strong>{{ $claim->requested_name }}</strong><span class="badge">{{ match ($claim->status) { 'requested' => 'Awaiting review', 'matched' => 'Matched to existing event', default => ucfirst($claim->status) } }}</span></div>
                @if($scope = $claimScopes->get($claim->id))<p>{{ count($scope->payload['dates']) }} posted dates</p>
                @elseif($claim->market)<p>{{ $claim->market->dateLabel() }}</p>@endif
                @if($claim->status === 'approved' && $claim->market)
                    <a class="text-link" href="{{ route('marketplace.public.organizer.dashboard', ['date' => $claim->market->id, 'when' => $claim->market->ends_at->isPast() ? 'past' : null]) }}">Open market dashboard</a>
                @endif
            @endforeach
            {{ $claims->links('marketplace.partials.pagination') }}
        </section>
    @endif
    @if($proposals->isNotEmpty())
        <section class="panel"><h2>Your date proposals</h2>
        @foreach($proposals as $proposal)
            <p><strong>{{ $proposal->payload['name'] }}</strong> · {{ match($proposal->status) {'requested'=>'Awaiting review','applied'=>'Saved',default=>'Declined'} }}<br>
            {{ \Illuminate\Support\Carbon::parse($proposal->payload['starts_at'])->timezone($proposal->payload['timezone'])->format('M j, Y · g:i a T') }} · {{ $proposal->payload['address'] }}</p>
        @endforeach
        {{ $proposals->fragment('requests')->links('marketplace.partials.pagination') }}
        </section>
    @endif
    </aside></div>
</div>
@endsection
