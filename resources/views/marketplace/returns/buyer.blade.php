@php
    $canRequestReturn = $line->fulfillment_status === 'fulfilled' && $line->refunded_quantity < $line->quantity
        && $line->returns->every(fn ($case) => $case->status === 'declined' || $case->refundConfirmed());
@endphp
@if($canRequestReturn || $line->returns->isNotEmpty())
    <section @class(['section-box stack' => $line->returns->isNotEmpty() || (empty($progress) && empty($compactReceipt))])>
        @if($line->returns->isNotEmpty() || (empty($progress) && empty($compactReceipt)))
            <h3>Returns with {{ $line->maker->name }}</h3>
        @endif
        @foreach($line->returns as $case)
            <p><strong>{{ $case->label() }}</strong> · {{ $case->quantity }} {{ Str::plural('item', $case->quantity) }}</p>
            <p class="preserve-lines">{{ $case->buyer_message }}</p>
            @if($case->maker_message)<p class="preserve-lines"><strong>Maker’s reply</strong><br>{{ $case->maker_message }}</p>@endif
        @endforeach
        @if($canRequestReturn)
            <details>
                <summary>{{ ($reviewPair ?? false) ? 'Return item' : 'Request a return' }}</summary>
                <form class="stack" method="post" action="{{ route('marketplace.public.returns.request', [$order->id, $line->id]) }}">
                    @csrf
                    <input type="hidden" name="request_key" value="{{ Str::uuid() }}">
                    <label>How many items?<input type="number" name="quantity" min="1" max="{{ min(99, $line->quantity - $line->refunded_quantity) }}" value="1" required></label>
                    <label>Tell the maker what happened<textarea name="message" maxlength="1200" required></textarea></label>
                    <p class="fine-print">Wait for the maker’s instructions before sending anything back. Approved refunds go to your original payment method.</p>
                    <button class="button compact">Send to {{ $line->maker->name }}</button>
                </form>
            </details>
        @endif
    </section>
@endif
