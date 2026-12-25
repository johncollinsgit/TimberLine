@extends('marketplace.layout')
@section('title', 'Review cancellation · '.$market->name)
@push('head')<link rel="stylesheet" href="/images/marketplace/basket/date-board.css">@endpush
@section('content')
<div class="date-board">
    <header>
        <h1>Cancel this date?</h1>
        <strong>{{ $market->name }}</strong>
        <p>{{ $market->dateLabel() }}<br>{{ $market->address }}</p>
    </header>
    <section class="date-card">
        <h2>Who’s affected</h2>
        <dl class="date-reach">
            <div><dt>Pickup orders</dt><dd>{{ $impact['orders'] }}</dd></div>
            <div><dt>Booth fees</dt><dd>{{ $impact['booths'] }}</dd></div>
        </dl>
        @if($impact['orders'])
            <p>Shoppers with standard pickups have 48 hours to choose an alternative before an automatic refund.</p>
        @endif
        <h2>Booth cancellation policy</h2>
        <p class="preserve-lines">{{ $policy ?: 'No default policy. Check each vendor’s accepted terms.' }}</p>
        @if($policy)<small>Existing agreements keep their original terms.</small>@endif
    </section>
    <form class="date-card" method="post" action="{{ route('marketplace.public.organizer.cancel.confirm', $market->id) }}">
        @csrf
        <input type="hidden" name="proof" value="{{ $proof }}">
        <input type="hidden" name="expires" value="{{ $expires }}">
        <label class="date-confirm"><input type="checkbox" name="confirm" value="1" required>
            <span>Cancel {{ $market->name }} on {{ $market->starts_at->timezone($market->timezone)->format('M j, Y') }} only.</span></label>
        <button class="button date-cancel">Cancel this date</button>
        <a class="button secondary" href="{{ route('marketplace.public.organizer.dashboard', ['date' => $market->id]) }}">Keep this date</a>
    </form>
</div>
@endsection
