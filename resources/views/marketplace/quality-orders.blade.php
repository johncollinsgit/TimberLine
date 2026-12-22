@extends('marketplace.management-layout', ['consoleRole' => 'maker', 'consoleTab' => 'quality', 'consoleTitle' => 'Order timing', 'consoleContext' => $maker->name, 'consoleBase' => '/maker/'.$maker->id])
@section('title', 'Order timing')
@section('content')
<section class="maker-quality">
    <header>
        @if($order)
            <a class="mq-action mq-secondary" href="{{ route('marketplace.public.maker.quality.timing', ['id' => $maker->id, 'number' => $number === '' ? null : $number]) }}">{{ $number === '' ? 'Back to timing list' : 'Back to results' }}</a>
        @else
            <a class="mq-action mq-secondary" href="{{ route('marketplace.public.maker.quality', $maker->id) }}">Back to Top Maker</a>
        @endif
        <h1>Order timing</h1>
    </header>
    @if($order)
        <article class="mq-card">
            <div class="mq-context">
                <h2>{{ $order['number'] }}</h2><span>{{ $order['result'] }}</span>
            </div>
            @include('marketplace.partials.quality-timing', ['timingOrder' => $order])
            @if($pending)
                <a class="mq-action mq-secondary" href="{{ route('marketplace.public.maker.quality', $maker->id) }}#quality-review">View review status</a>
            @else
                <a class="mq-action" href="{{ route('marketplace.public.maker.quality', ['id' => $maker->id, 'order' => $order['id']]) }}#quality-request">Request a review</a>
            @endif
        </article>
    @else
        <section class="mq-card" aria-labelledby="mq-timing-heading">
            <h2 id="mq-timing-heading">{{ $number === '' ? 'Recent orders' : 'Matching orders' }}</h2>
            <form method="get" class="mq-search" action="{{ route('marketplace.public.maker.quality.timing', $maker->id) }}">
                <label>Order number<input name="number" maxlength="100" value="{{ $number }}"></label>
                <button>Find order</button>
            </form>
            @forelse($records as $record)
                <a class="mq-order-link" href="{{ route('marketplace.public.maker.quality.timing', ['id' => $maker->id, 'orderId' => $record['id'], 'number' => $number === '' ? null : $number]) }}">
                    <span><strong>{{ $record['number'] }}</strong><small>{{ \Illuminate\Support\Carbon::parse($record['fulfilled'])->timezone(config('marketplace.timezone'))->format('M j, Y') }}</small></span>
                    <span>{{ $record['result'] }}</span>
                </a>
            @empty
                <p>No eligible orders found in the last 90 days.</p>
            @endforelse
        </section>
    @endif
</section>
@endsection
