@extends('marketplace.layout')
@section('title', 'Market organizer setup')
@section('content')
<div class="page-shell organizer-setup">
    <a class="text-link" href="{{ route('marketplace.public.account') }}">Your account</a>
    <h1>Market organizer setup</h1>
    <nav class="feed-tabs" aria-label="Organizer setup">
        <a href="{{ route('marketplace.public.organizer.setup') }}" @if(! $change && request('action') !== 'propose') aria-current="page" @endif>Claim a market</a>
        <a href="{{ route('marketplace.public.organizer.setup', ['action'=>'propose']) }}" @if(! $change && request('action') === 'propose') aria-current="page" @endif>Propose a date</a>
        @if($claims->isNotEmpty() || $proposals->isNotEmpty())<a href="#requests">Your requests</a>@endif
    </nav>
    <div class="organizer-setup-grid">
    @if($change || request('action') === 'propose')
        <form class="panel stack" method="post" action="{{ route('marketplace.public.organizer.dates.store') }}">@csrf
            <h2>{{ $change ? 'Request a date or venue change' : 'Propose a market date' }}</h2>
            <p>Staff review the proposed date and venue before the public calendar changes.</p>
            <input type="hidden" name="request_id" value="{{ old('request_id', (string) Str::uuid()) }}">
            @if($change)<input type="hidden" name="market_id" value="{{ $change->id }}">@endif
            <label>Event name<input name="name" maxlength="160" required value="{{ old('name', $change?->name) }}"></label>
            <label>Venue and public address<input name="address" maxlength="1000" required value="{{ old('address', $change?->address) }}"></label>
            <div class="form-grid">
                <label>Starts<input type="datetime-local" name="starts_at" required value="{{ old('starts_at', $change?->starts_at?->timezone($change->timezone)->format('Y-m-d\TH:i')) }}"></label>
                <label>Ends<input type="datetime-local" name="ends_at" required value="{{ old('ends_at', $change?->ends_at?->timezone($change->timezone)->format('Y-m-d\TH:i')) }}"></label>
            </div>
            <label>Time zone<input name="timezone" required value="{{ old('timezone', $change?->timezone ?? config('marketplace.timezone')) }}"></label>
            <label>{{ $change ? 'What should staff know about this change?' : 'How can staff verify your role?' }}<textarea name="context" maxlength="1500" rows="2" required>{{ old('context') }}</textarea></label>
            <button class="button">Send date proposal</button>
        </form>
    @else
    <form class="panel stack" method="post" action="{{ route('marketplace.public.organizer.claim') }}">@csrf
        <h2>Request organizer access</h2>
        @if($claimDate = $markets->firstWhere('id', $selectedMarket))
            <p class="event-claim-selection"><strong>{{ $claimDate->name }}</strong><br>{{ $claimDate->dateLabel() }}<br>{{ $claimDate->address }}</p>
        @endif
        <p>We’ll verify your role before giving you access. You can publish updates and keep using your own maker application process.</p>
        @if($selectedMarket && ! $markets->contains('id', $selectedMarket))
            <p role="status">This date is no longer available to claim. Choose another date or enter an unlisted event.</p>
        @endif
        @if($markets->isNotEmpty())
            <label>Listed event<select name="market_id">
                <option value="">My event is not listed</option>
                @foreach($markets as $market)
                    <option value="{{ $market->id }}" @selected((int) old('market_id', $selectedMarket) === $market->id)>{{ $market->name }} · {{ $market->starts_at->timezone($market->timezone)->format('M j, Y · g:i a T') }}</option>
                @endforeach
            </select></label>
        @endif
        <label>{{ $markets->isEmpty() ? 'Event name' : 'Event name if unlisted' }}<input name="requested_name" maxlength="160" value="{{ old('requested_name') }}" @required($markets->isEmpty())></label>
        <label>How can we verify that you organize this event?<textarea name="context" rows="2" required maxlength="1500" placeholder="For example, share the event website and your role.">{{ old('context') }}</textarea></label>
        <button class="button">Submit request</button>
    </form>
    @endif
    <aside id="requests" aria-label="Your requests">
    @if($claims->isNotEmpty())
        <section class="panel"><h2>Organizer access requests</h2>
            @foreach($claims as $claim)
                <div class="heading-row"><strong>{{ $claim->requested_name }}</strong><span class="badge">{{ match ($claim->status) { 'requested' => 'Awaiting review', 'matched' => 'Matched to existing event', default => ucfirst($claim->status) } }}</span></div>
                @if($claim->market)<p>{{ $claim->market->dateLabel() }}</p>@endif
                @if($claim->status === 'approved')<a class="text-link" href="{{ route('marketplace.public.organizer.dashboard') }}">Open market dashboard</a>@endif
            @endforeach
            {{ $claims->links('marketplace.partials.pagination') }}
        </section>
    @endif
    @if($proposals->isNotEmpty())
        <section class="panel"><h2>Your date proposals</h2>
        @foreach($proposals as $proposal)
            <p><strong>{{ $proposal->payload['name'] }}</strong> · {{ match($proposal->status) {'requested'=>'Awaiting review','applied'=>'Date saved by staff',default=>'Declined'} }}<br>
            {{ \Illuminate\Support\Carbon::parse($proposal->payload['starts_at'])->timezone($proposal->payload['timezone'])->format('M j, Y · g:i a T') }} · {{ $proposal->payload['address'] }}</p>
        @endforeach
        {{ $proposals->fragment('requests')->links('marketplace.partials.pagination') }}
        </section>
    @endif
    </aside></div>
</div>
@endsection
