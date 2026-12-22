@extends('marketplace.management-layout', ['consoleRole' => 'maker', 'consoleTab' => 'quality', 'consoleTitle' => 'Order timing', 'consoleContext' => $maker->name, 'consoleBase' => '/maker/'.$maker->id])
@section('title', 'Order timing')
@section('content')
<section class="maker-quality">
    <header>
        <a class="mq-action mq-secondary" href="{{ route($order ? 'marketplace.public.maker.quality.timing' : 'marketplace.public.maker.quality', $maker->id) }}">{{ $order ? 'Back to orders' : 'Back to Top Maker' }}</a>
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
                <a class="mq-order-link" href="{{ route('marketplace.public.maker.quality.timing', [$maker->id, $record['id']]) }}">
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
