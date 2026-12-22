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
                <dt>Ready on time</dt>
                <dd>{{ $score['timed'] ? floor(1000 * $score['onTime'] / $score['timed']) / 10 .'%' : 'Unknown' }} · Goal 95%</dd>
                @if($score['orders'])
                    <dd class="mq-detail">
                        @if($score['timed']){{ $score['onTime'] }} of {{ $score['timed'] }} ready by market opening.@endif
                        @if($score['orders'] > $score['timed'])
                            Timing unavailable for {{ $score['orders'] - $score['timed'] }} {{ Str::plural('order', $score['orders'] - $score['timed']) }}.
                        @endif
                    </dd>
                @endif
            </div>
            <div><dt>Weeks with helpful replies</dt><dd>{{ $score['weeks'] }} of 3</dd></div>
            @if($score['shipped'])
                <div><dt>Shipped orders with carrier scans</dt><dd>{{ $score['carrierScanned'] }} of {{ $score['shipped'] }}</dd></div>
            @endif
        </dl>
        <details>
            <summary>What counts?</summary>
            <p>Each paid order from a signed-in shopper counts once after your items are fulfilled. We skip test orders, your team’s purchases, full refunds and orders under review.</p>
            <p>For market pickup, we compare the first ready time for every item with market opening. For shipping, we report scan coverage when every package has a verified scan. Shipping timing is unscored.</p>
            <p>A week counts when the original poster likes your public reply in Community or Watch. Weeks start Monday in UTC.</p>
            <p>Reviews and ads have no effect. This preview gives no public badge or search boost.</p>
        </details>
    </div>
    @if($pending || $appeal)
        <section class="mq-card" role="status">
            <h2>{{ $pending ? 'Review requested' : 'Review complete' }}</h2>
            @if($appeal)
                <small>{{ \App\Services\Marketplace\MakerQuality::REASONS[$appeal->payload['reason']] }} · {{ $appeal->created_at->format('M j') }}</small>
                <p>{{ $appeal->payload['note'] }}</p>
                @unless($pending)<strong>Team reply</strong><p>{{ $appeal->result['answer'] }}</p>@endunless
            @endif
            @if($pending)<p>Check here for the team’s reply.</p>@endif
        </section>
    @endif
    @unless($pending)
        <details class="mq-card" @if($errors->any()) open @endif>
            <summary>Request a review</summary>
            <form method="post" action="{{ route('marketplace.public.maker.quality.appeal', $maker->id) }}">
                @csrf
                <input type="hidden" name="request_key" value="{{ Str::uuid() }}">
                <label>What looks wrong?
                    <select name="reason" required>
                        @foreach(\App\Services\Marketplace\MakerQuality::REASONS as $key => $reason)
                            <option value="{{ $key }}" @selected(old('reason') === $key)>{{ $reason }}</option>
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
