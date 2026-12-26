@php($findMarket = route('marketplace.public.organizer.setup', ['view' => 'claim', 'q' => $search ?: null]))
@if($claimDate || $setupView === 'unlisted')
    <form class="panel stack" method="post" action="{{ route('marketplace.public.organizer.claim') }}" aria-labelledby="claim-title">
        @csrf
        <h2 id="claim-title">Request organizer access</h2>
        @if($claimDate)
            <div class="chosen-market">
                <strong>{{ $claimDate->claim_label ?? $claimDate->name }}</strong>
                <a class="button compact secondary" href="{{ $findMarket }}">Change market</a>
                @unless($claimDate->claim_label)<p>{{ $claimDate->dateLabel() }}</p>@endunless
                @if($claimDate->address)<p>{{ $claimDate->address }}</p>@endif
            </div>
            <input type="hidden" name="market_id" value="{{ $claimDate->id }}">
        @else
            <p>Know your first date? <a class="button compact secondary" href="{{ route('marketplace.public.organizer.setup', ['action' => 'propose']) }}">Start a new market</a></p>
            <label>Market name<input name="requested_name" maxlength="160" value="{{ old('requested_name') }}" required></label>
        @endif
        <label>
            How can we verify you organize this market?
            <textarea name="context" rows="3" required maxlength="1500" aria-describedby="claim-privacy"
                placeholder="Your role and a link to the official event page">{{ old('context') }}</textarea>
        </label>
        <small id="claim-privacy">Only the review team sees this. Leave out passwords, payment details and ID numbers.</small>
        <button class="button">Submit request</button>
        @unless($claimDate)<a class="button secondary" href="{{ $findMarket }}">Back to market search</a>@endunless
    </form>
@else
    <section class="panel" aria-labelledby="find-market-title">
        <h2 id="find-market-title">Find your market</h2>
        @if($selectedMarket)
            <p role="status">This date is no longer available to claim. Choose another market or send an unlisted request.</p>
        @endif
        <form class="claim-search" method="get" action="{{ route('marketplace.public.organizer.setup') }}" role="search" aria-label="Find a listed market">
            <input type="hidden" name="view" value="claim">
            <label>Market name, town or venue<input type="search" name="q" maxlength="100" value="{{ $search }}"></label>
            <button class="button">Search</button>
        </form>
        @if($markets->isNotEmpty())
            <ul class="request-rows" aria-label="{{ $search !== '' ? 'Matching markets' : 'Upcoming markets' }}">
                @foreach($markets->take(10) as $market)
                    <li>
                        <a class="claim-choice" href="{{ route('marketplace.public.organizer.setup', ['claim_market' => $market->id, 'q' => $search ?: null]) }}">
                            <strong>{{ $market->claim_label ?? $market->name }}</strong>
                            <small>{{ $market->dateLabel() }}@if($market->address) · {{ $market->address }}@endif</small>
                        </a>
                    </li>
                @endforeach
            </ul>
            @if($markets->count() > 10)<p>Showing the first 10 markets. Search by name or town to narrow the list.</p>@endif
        @elseif($search !== '')
            <p>No markets found.</p>
        @endif
        <a class="button secondary" href="{{ route('marketplace.public.organizer.setup', ['view' => 'unlisted', 'q' => $search ?: null]) }}">My market isn’t listed</a>
    </section>
@endif
