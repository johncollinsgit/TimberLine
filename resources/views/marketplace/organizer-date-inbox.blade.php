@extends('marketplace.management-layout', ['consoleRole' => 'operator', 'consoleBase' => route('marketplace.operator.index'), 'consoleContext' => 'Marketplace operations'])
@section('title', 'Event date proposals')
@section('content')
<div class="page-shell"><a class="text-link" href="{{ route('marketplace.operator.index', ['tab' => 'markets']) }}">Market operations</a>
    <h1>Event date proposals</h1>
    @forelse($requests as $proposal)
        <article class="panel"><h2>{{ $proposal->payload['name'] }}</h2>
            <p>{{ $proposal->payload['market_id'] ? 'Change to an existing market' : 'New market date' }} · {{ \Illuminate\Support\Carbon::parse($proposal->payload['starts_at'])->timezone($proposal->payload['timezone'])->format('M j, Y · g:i a T') }}</p>
            <a class="button" href="{{ route('marketplace.operator.markets.date-request', $proposal->id) }}">Review proposal</a>
        </article>
    @empty<p>No event dates are waiting for review.</p>@endforelse
    {{ $requests->links('marketplace.partials.pagination') }}
</div>
@endsection
