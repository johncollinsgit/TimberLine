@extends('marketplace.layout')
@section('title', 'Market organizer setup')
@section('content')
<div class="page-shell narrow">
    <a class="text-link" href="{{ route('marketplace.public.account') }}">Your account</a>
    <h1>Market organizer setup</h1>
    <p>Tell us which market you organize. The marketplace team reviews each request before opening its private roster and pickup dashboard.</p>
    @if($claims->isNotEmpty())
        <section class="panel"><h2>Your requests</h2>
            @foreach($claims as $claim)
                <div class="heading-row"><strong>{{ $claim->requested_name }}</strong><span class="badge">{{ match ($claim->status) { 'requested' => 'Awaiting review', 'matched' => 'Matched to existing event', default => ucfirst($claim->status) } }}</span></div>
                @if($claim->market)<p>{{ $claim->market->dateLabel() }}</p>@endif
                @if($claim->status === 'approved')<a class="text-link" href="{{ route('marketplace.public.organizer.dashboard') }}">Open market dashboard</a>@endif
            @endforeach
            {{ $claims->links('marketplace.partials.pagination') }}
        </section>
    @endif
    <form class="panel stack" method="post" action="{{ route('marketplace.public.organizer.claim') }}">@csrf
        <h2>Request organizer access</h2>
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
        <label>How can we verify that you organize this event?<textarea name="context" rows="3" required maxlength="1500" placeholder="For example, share the event website and your role.">{{ old('context') }}</textarea></label>
        <button class="button">Submit request</button>
    </form>
</div>
@endsection
