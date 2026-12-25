@if($handoffs->total() || $packingTotals->isNotEmpty() || $resolutions->total() || $asks->total())
<nav class="feed-tabs" aria-label="Event pickup tasks">
    <a href="#packing">Handoffs ({{ $handoffs->total() }})</a>
    <a href="#offers">Offers</a>
    <a href="{{ $asks->total() ? '#requests' : '#arrangements' }}">Requests ({{ $asks->total() + $resolutions->total() }})</a>
    <a href="#pickup-policy">Shop policy</a>
</nav>
<section id="packing">
    <h2>Pack for pickup</h2>
    @if($handoffs->onFirstPage())
        @include('marketplace.pickup.totals')
    @else
        <a class="text-link" href="{{ $handoffs->url(1) }}">See event totals</a>
    @endif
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
            @if(in_array($pickup->status, ['reserved', 'alternative_offered', 'alternative_confirmed'], true))
                @include('marketplace.pickup.work-review', ['pickup' => $pickup, 'role' => 'maker'])
            @endif
            @if(!$item->order->test_mode && $item->order->status === 'paid' && $maker->status === 'approved')
                <p><a class="button secondary compact" href="{{ route('marketplace.public.maker.order-contact', [$item->order_id, $maker->id]) }}">Contact &amp; order messages</a></p>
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
            @if($ready && isset($namePickups[$item->id]))
                @include('marketplace.partials.confirmed-pickup')
            @endif
        </article>
    @empty
        <p>{{ $packingTotals->isEmpty() ? 'Your paid event pickups will appear here.' : 'No handoffs ready yet.' }}</p>
    @endforelse
    {{ $handoffs->links('marketplace.partials.pagination') }}
</section>
@endif
<details id="pickup-policy" class="panel" @if($errors->hasAny(\App\Services\Marketplace\EventPickupPolicy::CUTOFF_FIELDS)) open @endif>
    <summary>Pickup settings</summary>
    <form class="stack" method="post" action="{{ route('marketplace.public.pickup.policy', $maker->id) }}">
        @csrf
        <input type="hidden" name="version" value="{{ $policy['version'] }}">
        @include('marketplace.pickup.order-cutoff')
        <label>Hold missed pickups for
            <select name="hours" required>
                @foreach(\App\Services\Marketplace\EventPickupPolicy::HOURS as $hours)
                    <option value="{{ $hours }}" @selected($policy['hours'] === $hours)>{{ $hours }} hours{{ $hours === 48 ? ' · recommended' : '' }}</option>
                @endforeach
            </select>
        </label>
        <label class="check"><input type="checkbox" name="alternative" value="1" @checked($policy['alternative'])> Allow another pickup</label>
        <label class="check"><input type="checkbox" name="shipping" value="1" @checked($policy['shipping'])> Offer paid shipping by quote</label>
        <small>New reservations only. Unclaimed resellable items are refunded after the hold.</small>
        <button class="button compact" type="submit">Save shop policy</button>
    </form>
</details>
