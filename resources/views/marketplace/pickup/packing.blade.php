<nav class="feed-tabs" aria-label="Event pickup tasks">
    <a href="#packing">Handoffs ({{ $handoffs->total() }})</a>
    <a href="#arrangements">Requests ({{ $resolutions->total() }})</a>
    <a href="#pickup-policy">Shop policy</a>
</nav>
<section id="packing">
    <h2>Pack for pickup</h2>
    @forelse($handoffs as $pickup)
        @php
            $item = $pickup->line;
            $rescheduled = $pickup->status === 'alternative_confirmed';
            $date = $rescheduled ? $pickup->private_details['alternative_at'] : $pickup->terms['starts_at'];
            $ready = $item->fulfillment_status === 'ready';
        @endphp
        <article class="panel">
            <div class="heading-row">
                <h3>{{ $item->quantity - $item->refunded_quantity }} × {{ $item->title }}</h3>
                <span class="badge">{{ $ready ? 'Ready to collect' : 'To pack' }}</span>
            </div>
            <p>{{ $item->order->number }} · {{ $rescheduled ? 'Replacement pickup' : $pickup->terms['market'] }} · {{ \Illuminate\Support\Carbon::parse($date)->timezone($pickup->terms['timezone'])->format('M j, g:i a T') }}</p>
            @if(!$item->order->test_mode && $item->order->status === 'paid' && $maker->status === 'approved')
                <p><a class="text-link" href="{{ route('marketplace.public.maker.order-contact', [$item->order_id, $maker->id]) }}">Contact &amp; order messages</a></p>
            @endif
            @if($rescheduled)
                <p class="preserve-lines">{{ $pickup->private_details['alternative_terms'] }}</p>
            @elseif($pickup->status !== 'reserved')
                <a class="text-link" href="#arrangements">Check the requested changes before handoff</a>
            @endif
            <details><summary>Agreed terms · version {{ $pickup->terms['policy']['version'] ?? 1 }}</summary>
                <p>{{ $pickup->terms['terms'] }}</p>
                <p>Resolve by {{ $pickup->resolve_at->timezone($pickup->terms['timezone'])->format('M j, g:i a T') }}.</p>
            </details>
            <form method="post" action="{{ route('marketplace.public.maker.fulfill', [$maker->id, $item->id]) }}" class="stack">
                @csrf
                <input type="hidden" name="uuid" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                @if($ready)
                    <p>Check the code shown on the buyer’s order before releasing the item. Record who collects it.</p>
                    <label>Pickup code<input name="pickup_code" required maxlength="12" autocapitalize="characters" autocomplete="off"></label>
                    @pushOnce('scripts', 'marketplace-pickup-scan')
                        @vite('resources/js/marketplace-pickup-scan.js')
                    @endPushOnce
                    <div data-pickup-scanner hidden>
                        <button type="button" class="button secondary compact" aria-expanded="false">Scan pickup QR</button>
                        <div hidden data-camera>
                            <video muted playsinline aria-label="Scan the buyer’s pickup code" style="width:100%;max-height:16rem;border-radius:12px"></video>
                        </div>
                        <span class="fine-print" role="status"></span>
                    </div>
                    <label>Collected by<input name="collector_name" required maxlength="120" autocomplete="off"></label>
                    <button class="button compact" name="action" value="collected">Confirm collection</button>
                @else
                    <button class="button compact" name="action" value="ready">Mark ready for collection</button>
                @endif
            </form>
            @if($ready && !request()->attributes->has('studio_maker') && app(\App\Services\Marketplace\OrderCorrespondence::class)->offersNamePickup($item))
                @include('marketplace.partials.confirmed-pickup')
            @endif
        </article>
    @empty
        <p>Your paid event pickups will appear here. We’ll add a packing reminder to your inbox the day before collection.</p>
    @endforelse
    {{ $handoffs->links('marketplace.partials.pagination') }}
</section>
<details id="pickup-policy" class="panel">
    <summary>Pickup policy for {{ $maker->name }} · version {{ $policy['version'] }}</summary>
    <p>These settings apply only to new reservations for this business. If you change them, shoppers with open requests or bag items must review the new terms.</p>
    <form class="stack" method="post" action="{{ route('marketplace.public.pickup.policy', $maker->id) }}">
        @csrf
        <input type="hidden" name="version" value="{{ $policy['version'] }}">
        <label>Time to resolve a missed collection
            <select name="hours" required>
                @foreach(\App\Services\Marketplace\EventPickupPolicy::HOURS as $hours)
                    <option value="{{ $hours }}" @selected($policy['hours'] === $hours)>{{ $hours }} hours{{ $hours === 48 ? ' · recommended' : '' }}</option>
                @endforeach
            </select>
        </label>
        <label class="check"><input type="checkbox" name="alternative" value="1" @checked($policy['alternative'])> Let buyers request a replacement pickup</label>
        <label class="check"><input type="checkbox" name="shipping" value="1" @checked($policy['shipping'])> Let buyers request paid shipping with a separate approved quote</label>
        <p>After the deadline, unresolved resellable items go to the original payment method for a refund. Perishable and personalized goods require separate terms and review. Event changes and maker withdrawals pause these rules.</p>
        <button class="button compact" type="submit">Save shop policy</button>
    </form>
</details>
