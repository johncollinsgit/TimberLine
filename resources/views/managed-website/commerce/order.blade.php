<x-layouts::app.sidebar :title="$order->number">
    @php($fulfillmentAddress = $order->fulfillmentAddress())
    <flux:main>
        <div class="eb-order-view mx-auto max-w-6xl space-y-5 pb-10">
            @include('managed-website.catalog.nav')
            @if($errors->any())<div class="border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950" role="alert">{{ $errors->first() }}</div>@endif
            @if(session('status'))<div class="border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-950" role="status">{{ session('status') }}</div>@endif
            <x-ui.operational-header :title="$order->number" :description="$order->created_at->format('M j, Y g:i A')" :back="['href' => route('managed-website.orders.index', ['tenant' => $tenant->slug]), 'label' => 'Orders']">
                <x-ui.status-badge :tone="$order->order_status === 'draft' ? 'warning' : 'neutral'">{{ str($order->order_status)->headline() }}</x-ui.status-badge>
                <x-ui.status-badge :tone="$order->payment_status === 'paid' ? 'success' : 'neutral'">{{ str($order->payment_status)->headline() }}</x-ui.status-badge>
                <x-ui.status-badge :tone="$order->fulfillment_status === 'fulfilled' ? 'success' : 'warning'">{{ str($order->fulfillment_status)->headline() }}</x-ui.status-badge>
            </x-ui.operational-header>
            @php($showHandoff = $canManageOrders && ($canManageShipping ?? false) && $order->payment_status === 'paid'
                && !$order->cancelled_at && $order->order_status !== 'cancelled' && $order->fulfillment_method !== 'ship'
                && ($pendingRefunds ?? collect())->isEmpty() && ($order->fulfillment_status === 'unfulfilled'
                    || ($order->localPreparationStatus() && $order->fulfillment_status === $order->localPreparationStatus())))
            @if($showHandoff)
                @include('managed-website.commerce.handoff')
            @endif
            @foreach($order->payments as $receipt)
                @php($redemption = data_get($receipt->metadata, 'native_redemption'))
                @if($redemption && $receipt->tenant_id === $order->tenant_id)
                    <section class="rounded-xl border bg-white p-5 text-sm" aria-label="Reward credit used">
                        <h2 class="font-semibold">Reward credit · {{ '$'.number_format($redemption['amount_cents'] / 100, 2) }}</h2>
                        <p>{{ match ($redemption['status']) {
                            'reserved' => 'Held for checkout until payment, confirmed cancellation or expiry.',
                            'redeemed' => 'Applied to merchandise before tax.',
                            'released' => 'Returned after checkout ended unpaid.',
                            'restored' => 'Returned after a confirmed full refund.',
                            'partial_review' => 'Review the partial refund. No credit was returned. A full refund returns the entire original credit automatically.',
                            default => 'Review needed. Compare the original wallet, payment and refund before making any adjustment.',
                        } }}</p>
                    </section>
                @endif
                @php($credit = data_get($receipt->metadata, 'native_rewards'))
                @if($credit && $receipt->tenant_id === $order->tenant_id)
                    <section class="rounded-xl border bg-white p-5 text-sm" aria-label="Store purchase rewards">
                        <h2 class="font-semibold">Store purchase rewards</h2>
                        <p>Checkout rate · {{ number_format($credit['rate_bps'] / 100, 2) }}%. Net credit · USD {{ number_format($credit['posted_cents'] / 100, 2) }}.</p>
                        <p>{{ match ($credit['status']) {
                            'applied' => 'Credit recorded for eligible merchandise.',
                            'refunded' => 'Fully refunded. No purchase credit remains.',
                            'allocation_review' => 'Review needed. Confirm the merchandise portion of this refund or discount before adjusting credit.',
                            'balance_review' => 'Review needed. Credit may have been spent. No automatic debit was made.',
                            'identity_review' => 'Review needed. Check the original verified customer association.',
                            'ledger_review' => 'Review needed. Compare the payment, refund and rewards history.',
                            'not_eligible', 'no_credit' => 'No credit issued for this order.',
                            default => 'Waiting for payment and refund verification.',
                        } }}</p>
                    </section>
                @endif
            @endforeach
            @if(in_array($order->source,['staff_quote','staff_draft_invoice'],true) && app(\App\Services\ManagedWebsite\WebsiteQuoteOrderService::class)->enabledFor($tenant))<a class="fb-btn fb-btn-secondary" href="{{ route('managed-website.invoices.show',$order) }}">Open quote and invoice details</a>@endif

            @if($order->order_status === 'draft')
                <p class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950">Draft only. No charge, stock reservation, label or message yet.</p>
            @endif
            @php($showShipping = ($canManageShipping ?? false) && !$order->localPreparationStatus())
            <details class="eb-order-docs">
                <summary>{{ $showShipping ? 'Packing, shipping and printing' : 'Print documents' }}</summary>
                <div>
                    @if($showShipping)
                        <a class="fb-btn fb-btn-secondary" href="{{ route('operations-orders.show', ['source' => 'native', 'order' => $order->id, 'tenant' => $tenant->id]) }}">Packing &amp; shipping</a>
                    @endif
                    <a class="fb-btn fb-btn-secondary" href="{{ route('managed-website.orders.print',['order'=>$order,'document'=>'packing-slip']) }}" target="_blank" rel="noopener noreferrer">Print packing slip</a>
                    @if(app(\App\Services\Tenancy\TenantFinancialAccess::class)->allows(auth()->user(),$tenant))
                        <a class="fb-btn fb-btn-secondary" href="{{ route('managed-website.orders.print',['order'=>$order,'document'=>'invoice']) }}" target="_blank" rel="noopener noreferrer">Print order invoice</a>
                    @endif
                </div>
            </details>
            @if(!$order->localPreparationStatus() && in_array($order->source, ['native', 'staff_quote', 'staff_draft_invoice'], true) && $order->lines->contains('product_type', 'physical') && app(\App\Services\ManagedWebsite\WebsiteShippingAccessService::class)->canManage($tenant, auth()->user()) && app(\App\Services\Tenancy\TenantFinancialAccess::class)->allows(auth()->user(), $tenant))<a class="fb-btn fb-btn-secondary" href="{{ route('managed-website.orders.freight', $order) }}">Freight quotes and booking records</a>@endif
            @if($shippingInstructions ?? null)<section class="rounded-xl border bg-white p-5"><h2 class="font-semibold">{{ $shippingInstructions['heading'] }}</h2><p class="mt-1 text-sm">{{ $shippingInstructions['service'] }}</p><ol class="mt-3 list-decimal space-y-2 pl-5 text-sm">@foreach($shippingInstructions['steps'] as $step)<li>{{ $step }}</li>@endforeach</ol>@foreach($shippingInstructions['links'] as $label=>$url)<a href="{{ $url }}" target="_blank" rel="noopener noreferrer" class="mt-3 mr-4 inline-block text-sm underline">{{ $label }}</a>@endforeach</section>@endif
            <div class="grid gap-5 lg:grid-cols-[minmax(0,1.55fr)_minmax(280px,.75fr)]">
                <div class="space-y-5">
                    <section class="overflow-hidden border border-zinc-200 bg-white"><div class="flex items-center justify-between px-4 py-3"><h2 class="text-sm font-semibold text-zinc-950">Items</h2><span class="text-sm text-zinc-500">{{ $order->lines->sum('quantity') }} item{{ $order->lines->sum('quantity') === 1 ? '' : 's' }}</span></div><div class="divide-y divide-zinc-100">@foreach($order->lines as $line)<div class="flex items-start justify-between gap-4 px-4 py-3"><div><strong class="text-sm font-medium text-zinc-950">{{ $line->title }}</strong><p class="mt-0.5 text-xs text-zinc-500">{{ data_get($line->snapshot, 'variant_title') }}@if(data_get($line->snapshot, 'sku')) · {{ data_get($line->snapshot, 'sku') }}@endif</p></div><div class="text-right text-sm text-zinc-700">{{ $line->quantity }} × ${{ number_format($line->unit_price_cents / 100, 2) }}<strong class="mt-0.5 block font-medium text-zinc-950">${{ number_format($line->line_total_cents / 100, 2) }}</strong></div></div>@endforeach</div><div class="space-y-2 border-t border-zinc-200 px-4 py-3 text-sm text-zinc-700"><div class="flex justify-between"><span>Subtotal</span><span>${{ number_format($order->subtotal_cents / 100, 2) }}</span></div>@if($order->discount_cents > 0)<div class="flex justify-between"><span>Discount</span><span>−${{ number_format($order->discount_cents / 100, 2) }}</span></div>@endif<div class="flex justify-between"><span>Shipping</span><span>${{ number_format($order->shipping_cents / 100, 2) }}</span></div><div class="flex justify-between"><span>Tax</span><span>${{ number_format($order->tax_cents / 100, 2) }}</span></div><div class="flex justify-between border-t border-zinc-200 pt-2 font-semibold text-zinc-950"><span>Total</span><span>${{ number_format($order->total_cents / 100, 2) }}</span></div></div></section>
                    <section class="overflow-hidden border border-zinc-200 bg-white"><x-ui.operational-toolbar><h2 class="text-sm font-semibold text-zinc-950">Timeline</h2><span class="text-xs text-zinc-500">Staff-visible history</span></x-ui.operational-toolbar><ol class="divide-y divide-zinc-100">@forelse($order->events as $event)<li class="px-4 py-3"><p class="text-sm text-zinc-800">{{ $event->message }}</p><p class="mt-1 text-xs text-zinc-500">{{ $event->created_at->format('M j, Y g:i A') }} · {{ str($event->event_type)->headline() }}</p></li>@empty<li class="px-4 py-5 text-sm text-zinc-500">New operational events will appear here.</li>@endforelse</ol></section>
                </div>
                <aside class="space-y-5">
                    <section class="border border-zinc-200 bg-white p-4"><h2 class="text-sm font-semibold text-zinc-950">Customer</h2><p class="mt-3 text-sm font-medium text-zinc-900">{{ data_get($order->customer_snapshot, 'name', 'Website shopper') }}</p><p class="mt-1 text-sm text-zinc-600">{{ data_get($order->customer_snapshot, 'email', 'No email') }}</p><p class="text-sm text-zinc-600">{{ data_get($order->customer_snapshot, 'phone') }}</p>@if($order->website_customer_id)<a class="mt-3 inline-block text-sm font-medium text-emerald-800 hover:underline" href="{{ route('managed-website.customers.show', $order->website_customer_id) }}">Open customer</a>@endif</section>
                    @include('managed-website.commerce.shipment-actions')
                    @include('managed-website.commerce.payment-actions')
                    @include('managed-website.commerce.notification-actions')
                </aside>
            </div>
        </div>
    </flux:main>
</x-layouts::app.sidebar>
