@if($marketRequest)
    @php($appearance = $marketRequest['market'])
    <section class="panel" aria-labelledby="bring-review">
        <span class="eyebrow">Bring it to market</span>
        <h2 id="bring-review">Review your request</h2>
        <p><a class="text-link" href="{{ $marketRequest['product'] }}">{{ $marketRequest['label'] }}</a><br>
            <a class="text-link" href="{{ route('marketplace.public.markets.show', $appearance->slug) }}">{{ $appearance->name }}</a> · {{ $appearance->dateLabel() }}<br>{{ $appearance->address }}</p>
        <form action="{{ $endpoint }}" method="post" class="stack">
            @csrf
            <input type="hidden" name="action" value="market_send">
            <input type="hidden" name="request_id" value="{{ (string) Str::uuid() }}">
            <input type="hidden" name="bring_item" value="{{ $marketRequest['key'] }}">
            <input type="hidden" name="bring_market" value="{{ $appearance->id }}">
            <input type="hidden" name="stamp" value="{{ $marketRequest['stamp'] }}">
            <div class="notice">{{ $marketRequest['question'] }}</div>
            <label>Personal note (optional)<textarea name="note" rows="2" maxlength="600" placeholder="I’d love to see the colors in daylight.">{{ old('bring_item') === $marketRequest['key'] && (int) old('bring_market') === $appearance->id && is_string(old('note')) ? old('note') : '' }}</textarea></label>
            <small>Only {{ $maker->name }} receives this message. Wait for a reply before traveling. This won’t hold the item or place an order.</small>
            <button class="button">Send private request</button>
            <div class="inline-actions">
                <a class="text-link" href="{{ $marketRequest['product'] }}?ask=1#bring-to-market">Change market</a>
                <a class="text-link" href="{{ route('marketplace.public.account.maker-messages', $maker->id) }}">Cancel</a>
            </div>
        </form>
    </section>
@else
    <p class="notice">This item or market is no longer available. <a class="text-link" href="{{ route('marketplace.public.maker', ['slug'=>$maker->slug, 'section'=>'markets']) }}">Check upcoming markets</a></p>
@endif
