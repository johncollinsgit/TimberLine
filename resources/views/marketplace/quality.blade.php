@extends('marketplace.management-layout', ['consoleRole' => 'maker', 'consoleTab' => 'quality', 'consoleTitle' => 'Top Maker', 'consoleContext' => $maker->name, 'consoleBase' => '/maker/'.$maker->id])
@section('title', 'Top Maker')
@section('content')
<section class="maker-quality">
    <header>
        <small>Private preview · Last 90 days</small>
        <h1>Top Maker</h1>
        @if($score['meets'])<p>You meet all four targets.</p>@endif
    </header>
    <div class="mq-card">
        <dl>
            <div><dt>Fulfilled orders</dt><dd>{{ $score['orders'] }} of 10</dd></div>
            <div><dt>Independent shoppers</dt><dd>{{ $score['shoppers'] }} of 5</dd></div>
            <div>
                <dt>On time <span class="mq-target">· Goal 95%</span></dt>
                <dd>{{ $score['timed'] && $score['timed'] === $score['orders'] ? floor(1000 * $score['onTime'] / $score['timed']) / 10 .'%' : 'Incomplete' }}</dd>
                @if($score['orders'])
                    <dd class="mq-detail">
                        @if($score['timed']){{ $score['onTime'] }} of {{ $score['timed'] }} on time.@endif
                        @if($score['orders'] > $score['timed'])
                            Timing unavailable for {{ $score['orders'] - $score['timed'] }} {{ Str::plural('order', $score['orders'] - $score['timed']) }}.
                        @endif
                        <a class="mq-action" href="{{ route('marketplace.public.maker.quality.timing', $maker->id) }}">Review order timing</a>
                    </dd>
                @endif
            </div>
            @if($score['shipped'])
                <div><dt>Orders with tracking scans</dt><dd>{{ $score['carrierScanned'] }} of {{ $score['shipped'] }}</dd></div>
            @endif
            <div><dt>Weeks with helpful replies</dt><dd>{{ $score['weeks'] }} of 3</dd></div>
        </dl>
        <details>
            <summary>What counts?</summary>
            <p>Each paid order from a signed-in shopper counts once after your items are fulfilled. We skip test orders, your team’s purchases, full refunds and orders under review.</p>
            <p>Have every pickup ready by market opening. For shipping, FedEx must scan each package by the estimated ship date. Changed pickups or missing times leave the goal open.</p>
            <p>A week counts when the original poster likes your public reply in Community or Watch. Weeks start Monday in UTC.</p>
            <p>Reviews and ads have no effect. This preview gives no public badge or search boost.</p>
        </details>
    </div>
    @if($pending || $appeal)
        @php($reviewPending = $appeal ? $appeal->status === 'pending' : $pending)
        <section class="mq-card" role="status" id="quality-review">
            <h2>{{ $reviewPending ? 'Review requested' : 'Review complete' }}</h2>
            @if($appeal)
                <small>{{ \App\Services\Marketplace\MakerQuality::REASONS[$appeal->payload['reason']] }} · {{ $appeal->created_at->format('M j') }}</small>
                @if($reviewedOrder = $appeal->payload['timing_order'] ?? null)
                    <p><strong>{{ $reviewedOrder['number'] }}</strong> · {{ $reviewedOrder['result'] }} at submission</p>
                @endif
                <p>{{ $appeal->payload['note'] }}</p>
                @unless($reviewPending)<strong>Team reply</strong><p>{{ $appeal->result['answer'] }}</p>@endunless
            @endif
            @if($reviewPending)<p>We’ll notify you when the team replies.</p>@endif
            @if($historical)<a class="button compact secondary" href="{{ route('marketplace.public.maker.quality', $maker->id) }}">Back to Top Maker</a>@endif
        </section>
    @endif
    @unless($pending || $historical)
        <details class="mq-card" id="quality-request" @if($errors->any() || $order || $missingOrder) open @endif>
            <summary>Request a review</summary>
            <form method="post" action="{{ route('marketplace.public.maker.quality.appeal', $maker->id) }}">
                @csrf
                <input type="hidden" name="request_key" value="{{ Str::uuid() }}">
                @if($order)
                    <input type="hidden" name="order_id" value="{{ $order['id'] }}">
                    <div class="mq-context">
                        <strong>{{ $order['number'] }}</strong><span>{{ $order['result'] }}</span>
                    </div>
                @elseif($missingOrder)
                    <p>This order is no longer eligible. You can still request a general review.</p>
                @endif
                <label>What looks wrong?
                    <select name="reason" required>
                        @foreach(\App\Services\Marketplace\MakerQuality::REASONS as $key => $reason)
                            <option value="{{ $key }}" @selected(old('reason', $order ? 'ready' : '') === $key)>{{ $reason }}</option>
                        @endforeach
                    </select>
                </label>
                <label>What should we check?
                    <textarea rows="3" name="note" required maxlength="800" placeholder="Include an order number or post date.">{{ old('note') }}</textarea>
                </label>
                <button>Send for review</button>
            </form>
        </details>
    @endunless
</section>
@endsection
