@extends('marketplace.management-layout', ['consoleRole' => 'operator', 'consoleBase' => route('marketplace.operator.index'), 'consoleContext' => 'Marketplace operations'])
@section('title', 'Pickup reviews')
@section('content')
<div class="page-shell">
    <div class="inline-actions">
        <h1>Pickup reviews</h1>
        <a class="button compact secondary" href="{{ route('marketplace.operator.pickup') }}">Pickup operations</a>
        <a class="button compact secondary" href="{{ route('marketplace.operator.pickup.disputes', ['resolved' => $resolved ? 0 : 1]) }}">{{ $resolved ? 'Open reviews' : 'Past decisions' }}</a>
    </div>
    @forelse($reviews as $pickup)
        @php
            $log = $pickup->private_details;
            $dispute = $log['dispute'];
            $line = $pickup->line;
        @endphp
        <article class="panel stack" id="pickup-review-{{ $pickup->order_line_id }}">
            <h2>{{ $line->title }} · {{ $line->order->number }}</h2>
            <p>{{ $line->maker->name }} · {{ $pickup->terms['market'] }} · {{ ucfirst($pickup->terms['kind']) }}</p>
            <details>
                <summary>Original pickup terms</summary>
                <p class="preserve-lines">{{ $pickup->terms['terms'] }}</p>
            </details>
            @include('marketplace.pickup.work-history', ['role' => 'staff'])
            @if($dispute['status'] === 'open')
                <form class="stack" method="post" action="{{ route('marketplace.operator.pickup.decide', $pickup->order_line_id) }}">
                    @csrf
                    <input type="hidden" name="revision" value="{{ $dispute['revision'] }}">
                    <label>Next step
                        <select name="decision" required>
                            <option value="">Choose a resolution</option>
                            <option value="arrange">Arrange another pickup</option>
                            <option value="refund">Review refund amount and payment</option>
                        </select>
                    </label>
                    <label>Decision for the maker and shopper<textarea name="decision_note" required rows="3" maxlength="1000"></textarea></label>
                    <small>Keep private notes out of this message. Refunds require separate approval.</small>
                    <button class="button compact">Send decision</button>
                </form>
            @endif
            <a class="button secondary compact" href="{{ route('marketplace.operator.index', ['tab'=>'orders', 'order'=>$line->order_id]) }}">{{ ($dispute['decision'] ?? '') === 'refund' ? 'Review payment and refund' : 'Review order' }}</a>
        </article>
    @empty
        <p>{{ $resolved ? 'No decisions yet.' : 'No pickup issues awaiting review.' }}</p>
    @endforelse
    {{ $reviews->links('marketplace.partials.pagination') }}
</div>
@endsection
