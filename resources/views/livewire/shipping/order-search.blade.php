<div class="mf-queue-lookup" role="search" aria-label="Shipping order lookup"
     x-data="{
        typed: $wire.search,
        init() { this.$watch('$wire.search', value => { if (this.$refs.field.value === value) this.typed = value; }); },
        actions() {
            const list = this.$refs.matches;
            return list && this.$refs.field.value.trim() === list.dataset.query
                ? Array.from(list.querySelectorAll('[data-queue-action]')) : [];
        },
        keys(event) {
            if (event.isComposing || event.metaKey || event.ctrlKey || event.altKey) return;
            const field = this.$refs.field;
            if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                field.focus();
                if (field.value) { field.value = ''; field.dispatchEvent(new Event('input', { bubbles: true })); }
                return;
            }
            const actions = this.actions();
            if (!actions.length) return;
            if (event.key === 'Enter' && event.target === field) {
                event.preventDefault();
                actions[0].click();
                return;
            }
            if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') return;
            const where = actions.indexOf(event.target);
            const next = event.key === 'ArrowDown' ? Math.min(actions.length - 1, where + 1) : where - 1;
            event.preventDefault();
            (next < 0 ? field : actions[next]).focus();
        }
     }"
     @keydown="keys($event)"
     @keydown.window="if ($event.key === '/' && !$event.defaultPrevented && !$event.metaKey && !$event.ctrlKey && !$event.altKey && !$event.target.isContentEditable && !$event.target.closest('input, textarea, select, [role=dialog]') && !Array.from(document.querySelectorAll('dialog[open], [aria-modal=true]')).some(dialog => dialog.getClientRects().length)) { $event.preventDefault(); $refs.field.focus(); $refs.field.select(); }">
    <label for="shipping-queue-search">Find a shipping order</label>
    <div class="mf-queue-field">
        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="10" cy="10" r="6.5"/><path d="m15 15 5 5"/></svg>
        <input id="shipping-queue-search" type="search" x-ref="field" autocomplete="off" maxlength="100"
               wire:model.live.debounce.120ms="search" @input="typed = $event.target.value"
               aria-describedby="shipping-queue-keys" aria-keyshortcuts="/"
               placeholder="Order #, customer, product or SKU">
        <kbd aria-hidden="true">/</kbd>
    </div>
    <span id="shipping-queue-keys" class="sr-only">Use the down arrow to choose a result, Enter to open it, or Escape to clear.</span>
    <span role="status" wire:loading.delay.shorter wire:target="search" class="mf-queue-hint">Searching orders…</span>
    @if(trim($search) !== '')
        <div wire:key="shipping-lookup-{{ sha1($search) }}-{{ $orders->currentPage() }}" x-ref="matches"
             data-query="{{ trim($search) }}" x-show="typed.trim() === $el.dataset.query">
            <p class="mf-queue-hint" role="status">
                @if($orders->total())
                    {{ number_format($orders->total()) }} {{ $orders->total() === 1 ? 'matching order' : 'matching orders' }}
                    @if($orders->total() > min($orders->count(), 5))
                        · Showing {{ $orders->firstItem() }}–{{ $orders->firstItem() + min($orders->count(), 5) - 1 }} here
                    @endif
                @else
                    No matching orders. Check the spelling or adjust the queue filters.
                @endif
            </p>
            @if($orders->count())
                <ul class="mf-queue-results" aria-label="Matching orders">
                    @foreach($orders->getCollection()->take(5) as $match)
                        @php
                            $packingUrl = $orderDeskUrl($match);
                            $number = $match->shopify_name ?: $match->order_number;
                            $name = $match->customer_name ?: $match->shipping_name ?: $match->order_label ?: $match->container_name;
                        @endphp
                        <li wire:key="shipping-found-{{ $match->id }}">
                            @if($packingUrl)
                                <a href="{{ $packingUrl }}" data-queue-action>
                            @else
                                <button type="button" wire:click="openQueueResult({{ $match->id }})" data-queue-action>
                            @endif
                                <span class="mf-queue-identity"><strong>{{ $number ?: 'Order '.$match->id }}</strong>
                                    <span>{{ collect([$name, $match->status ? $fmtStatus($match->status) : null])->filter()->join(' · ') }}</span>
                                </span>
                                <span class="mf-queue-action">{{ $packingUrl ? 'Open packing' : 'View in queue' }} <span aria-hidden="true">→</span></span>
                            @if($packingUrl)</a>@else</button>@endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endif
</div>
