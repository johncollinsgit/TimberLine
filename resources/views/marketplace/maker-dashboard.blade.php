@extends('marketplace.management-layout', ['consoleRole'=>'maker', 'consoleContext'=>$maker->name, 'consoleTab'=>$tab, 'consoleBase'=>'/maker/'.$maker->id])
@section('title', $maker->name.' workspace')
@if(in_array($tab,['products','orders'],true))
@push('head')
<style>
.mh-main .mh-options .button{min-height:44px;font-size:15px}
.maker-quick,.maker-sales-links{display:flex;flex-wrap:wrap;gap:8px;margin:14px 0}
.mh-main .maker-quick a,.mh-main .maker-sales-links a{display:flex;align-items:center;justify-content:center;gap:6px;min-height:46px;font-size:15px;font-weight:600}
.mh-main .maker-quick a{background:#fff;color:var(--mh-green);border:1px solid var(--mh-border);border-radius:10px;text-decoration:none;padding:8px 14px}
.mh-main .maker-quick a:hover{background:#f2f7ee;border-color:var(--mh-green)}
.mh-main .maker-sales-links{column-gap:20px}
.mh-main #new-product>summary{display:flex;align-items:center;justify-content:space-between;font-weight:600;font-size:16px;min-height:46px;cursor:pointer;list-style:none}
.mh-main #new-product>summary::-webkit-details-marker{display:none}
.mh-main #new-product>summary::after{content:'+';font-size:22px}
.mh-main #new-product[open]>summary::after{content:'−'}
.mh-main #new-product label{font-size:15px}
.mh-main #orders .dashboard-list>p{font-size:16px}
@media(max-width:700px){
    .mh-main .maker-quick a{flex:1 1 auto;padding:8px;white-space:nowrap}
    .mh-main .maker-sales-links{justify-content:space-between;gap:4px}
}
</style>
@endpush
@endif
@section('content')
@php($canPlanMarkets = app(\App\Services\Marketplace\MarketplaceAccess::class)->canPlanMarketDates(request(), $maker))
<div class="page-shell" data-maker-section="{{ $tab }}">
    @if($tab === 'home')
        @include('marketplace.partials.maker-home')
    @elseif($tab === 'more')
        @include('marketplace.partials.maker-more')
    @elseif($tab === 'agreements')
        <a class="text-link" href="{{ route('marketplace.public.fees') }}">Selling fees</a>
<section data-mm-pane id="agreements" class="panel"><h2>Your rate agreements</h2><p>Review and accept the terms that apply to your products. Marketplace-funded discounts preserve your agreed earnings. Your ordinary marketplace rate is {{ \App\Services\Marketplace\MarketplaceRates::labels()[$maker->hasRetailFeeBenefit() ? 'retail' : 'standard'] }}.</p>@foreach($agreements as $agreement)@php($accepted=\App\Models\Marketplace\RateAcceptance::where('maker_id',$maker->id)->where('rate_id',$agreement->id)->exists())<details @if(!$accepted) open @endif><summary>{{ $agreement->scope_key }} · {{ $agreement->label() }} · Version {{ $agreement->version }} {{ $accepted ? '· Accepted' : '· Acceptance needed' }}</summary><p class="preserve-lines">{{ $agreement->terms }}</p>@if(!$accepted)<form method="post" action="/maker/{{ $maker->id }}/rates" class="stack">@csrf<input type="hidden" name="rate_id" value="{{ $agreement->id }}"><label class="check"><input type="checkbox" name="accepted" value="1" required>I accept these supplier payment and marketplace fee terms.</label><button class="button compact">Accept agreement</button></form>@endif</details>@endforeach</section>
    @elseif($tab === 'connection')
<section data-mm-pane id="connection" class="panel">
<h2>{{ $maker->tenant_id ? 'Your Everbranch shop' : 'Connect your Everbranch shop' }}</h2>@if($maker->tenant_id)<p>Choose a collection from your website. Shoppers will see its current products, photos and prices here.</p><a class="button secondary" href="{{ rtrim(config('app.url'),'/') }}/marketplace/workspaces/{{ $maker->id }}#shop-collection">Choose or manage a collection</a>@else<p>Already have an Everbranch website? Connect a workspace you manage, then preview a collection in your maker shop.</p><form method="post" action="/maker/{{ $maker->id }}/connect">@csrf<button class="button secondary">Connect an Everbranch workspace</button></form>@endif
@unless($maker->hasRetailFeeBenefit()) @include('marketplace.partials.everbranch-deal') @endunless
</section>
    @elseif($tab === 'products')
        @php($rateService=app(\App\Services\Marketplace\MarketplaceRates::class))
        <section data-mm-pane id="products">
            <div class="mh-options">
                <h1>Your products</h1>
                @if($listings->isNotEmpty())<a class="button" href="#new-product">Add a product +</a>@endif
            </div>
            <nav class="maker-quick" aria-label="Product tools">
                @if(in_array($maker->status, ['approved','pending'], true))
                    <a href="{{ route('marketplace.public.bring', $maker->id) }}">@include('marketplace.partials.maker-glyph', ['glyph'=>'bag']) Bring your shop</a>
                @endif
                @if($maker->status === 'approved')
                    <a href="{{ route('marketplace.public.selected-catalog',$maker->id) }}">Shopify</a>
                @endif
            </nav>
            @if($canPlanMarkets && (int) session('shop_imported') === $maker->id)
                <nav class="maker-quick" aria-label="After import">
                    <a href="{{ route('marketplace.public.maker.market-plan', $maker->id) }}">Choose market dates</a>
                    <a href="/maker/{{ $maker->id }}/delivery">Delivery</a>
                </nav>
            @endif
            @if($listings->isNotEmpty())
                @include('marketplace.partials.management-search', ['searchLabel'=>'your products', 'searchScope'=>'Search covers your loaded products only.', 'searchStatuses'=>['pending'=>'Pending','approved'=>'Approved','paused'=>'Paused']])
            @endif
<div class="dashboard-list">@foreach($listings as $listing)<details class="mm-record" data-mm-row data-mm-status="{{ $listing->status }}" data-mm-detail="product-{{ $listing->id }}" @if($errors->listing->any() && $listing->id === (int) old('listing_id')) open @endif><summary><span class="mm-record-copy"><strong>{{ $listing->title }}</strong>@if(filled($listing->variant_label))<span>{{ $listing->variant_label }}</span>@endif<small>{{ $listing->stock_quantity }} units last confirmed · {{ $listing->published_revision ? 'Published' : 'Not published' }}</small></span><span class="mm-record-meta">${{ number_format($listing->price_cents/100,2) }}<span class="badge">{{ $listing->status }}</span></span></summary><div class="mm-record-body"><article class="panel"><div class="heading-row"><h3>{{ $listing->title }} <span class="badge">{{ $listing->status }}</span></h3><strong>${{ number_format($listing->price_cents/100,2) }}</strong></div>@php($amounts=$rateService->preview($listing))@if($amounts)<p class="earnings">For a single-item order, you receive <strong>${{ number_format($amounts['maker_cents']/100,2) }}</strong> · Total seller fees ${{ number_format($amounts['fee_cents']/100,2) }} · Shipping is separate.</p>@else<p class="earnings">The current fee exceeds this product’s price. Update the price or ask Markets and Makers to revise the rate before this item can sell.</p>@endif<div class="inline-actions"><span class="fine-print">{{ $listing->stock_quantity }} units last confirmed · {{ $listing->published_revision ? 'Published' : 'Not published' }}</span><form action="/maker/{{ $maker->id }}/listings/{{ $listing->id }}/pause" method="post">@csrf<button class="text-button">Pause listing</button></form></div><details id="edit-product-{{ $listing->id }}" @if($errors->listing->any() && $listing->id === (int) old('listing_id')) open @endif><summary>Edit product</summary><div class="section-box">@include('marketplace.partials.listing-form',['editing'=>$listing])</div></details><details><summary>Manage allocated stock</summary>@if($listing->source_variant_id)<p>Stock for this product comes from Everbranch. <a class="text-link" href="{{ rtrim(config('app.url'),'/') }}/marketplace/workspaces/{{ $maker->id }}">Allocate native stock</a></p>@else @php($stockLocations=collect([$listing->shipping_location_gid,...$locations->whereIn('id',$listing->pickup_location_ids ?? [])->pluck('shopify_location_gid')->all()])->filter()->unique())@if(config('marketplace.checkout_provider')==='everbranch')@php($stockLocations=collect(array_filter([$listing->shipping ? 'eb:shipping:'.$listing->maker_id : null,...\App\Models\Marketplace\PickupLocation::whereIn('id',$listing->pickup_location_ids ?? [])->where('active',true)->pluck('id')->map(fn($id)=>'eb:pickup:'.$id)->all()])))@endif@if($stockLocations->isEmpty())<p>The operator will assign this product’s fulfillment location before stock can be allocated.</p>@else<form method="post" action="/maker/{{ $maker->id }}/inventory" class="form-grid section-box">@csrf<input type="hidden" name="listing_id" value="{{ $listing->id }}"><input type="hidden" name="uuid" value="{{ \Illuminate\Support\Str::uuid() }}"><label>Location<select name="location_gid">@foreach($stockLocations as $location)<option value="{{ $location }}">{{ str_starts_with($location,'eb:shipping:') ? 'Shipping stock' : (str_starts_with($location,'eb:pickup:') ? \App\Models\Marketplace\PickupLocation::find((int)substr($location,10))?->name : $location) }}</option>@endforeach</select></label><label>Units to add or withdraw<input type="number" name="quantity" required min="-100000" max="100000" placeholder="10 to add, -2 to withdraw"></label><button class="button compact">Update stock</button></form>@endif @endif</details></article></div></details>@endforeach</div><details id="new-product" class="panel" @if($errors->listing->any() && !old('listing_id')) open @endif><summary>Add a product</summary><div class="section-box">@include('marketplace.partials.listing-form',['editing'=>null])</div></details>
            <nav class="maker-sales-links" aria-label="Selling">
                <a class="text-link" href="?tab=agreements">Review selling terms</a>
                @if($maker->status === 'approved' && Route::has('marketplace.public.maker.wholesale'))
                    <a class="text-link" href="{{ route('marketplace.public.maker.wholesale',$maker->id) }}">Wholesale partnership</a>
                @endif
            </nav>
        </section>
    @elseif($tab === 'orders')
        <section data-mm-pane id="orders">
            <div class="mh-options">
                <h1>{{ request()->integer('pack') > 0 ? 'Pickups to pack' : (request()->boolean('open') ? 'Open orders' : 'Maker orders') }}</h1>
                @if(request()->integer('pack') > 0 || request()->boolean('open'))
                    <a class="button secondary" href="?tab=orders">All orders</a>
                @else
                    <a class="button secondary" href="?tab=orders&amp;open=1">Open orders</a>
                @endif
            </div>
            <nav class="maker-quick" aria-label="Order tools">
                @if($maker->status === 'approved')
                    <a href="{{ route('marketplace.public.pickup.maker', $maker->id) }}">@include('marketplace.partials.maker-glyph', ['glyph'=>'markets']) Market pickup</a>
                    <a href="{{ route('marketplace.public.purchases.requests', $maker->id) }}">Receipt requests</a>
                @endif
                <a href="{{ route('marketplace.public.returns.maker', $maker->id) }}">Returns</a>
            </nav>
<div class="dashboard-list">@forelse($lines as $line)<details class="mm-record" data-mm-status="{{ $line->fulfillment_status }}" data-mm-detail="line-{{ $line->id }}"><summary><span class="mm-record-copy"><strong>{{ $line->order->number }} · {{ $line->title }} {{ $line->order->test_mode ? '· TEST' : '' }}</strong><small>{{ (request()->integer('pack') > 0 || request()->boolean('open')) ? $line->quantity - $line->refunded_quantity : $line->quantity }} units · {{ $line->order->group_key==='shipping' ? 'Shipping' : 'Pickup' }}</small></span><span class="badge">{{ $line->order->review_required ? 'Review hold' : $line->fulfillment_status }}</span></summary><div class="mm-record-body"><article class="panel"><div class="heading-row"><h3>{{ $line->title }}</h3><span class="badge">{{ $line->order->number }} {{ $line->order->test_mode ? '· TEST' : '' }}</span></div><p>Quantity {{ $line->quantity }} · Refunded {{ $line->refunded_quantity }} · {{ $line->fulfillment_status }}</p>@include('marketplace.partials.order-estimate', ['leadTime' => collect($line->order->checkout?->snapshot['lines'] ?? [])->firstWhere('listing_id', $line->listing_id)['lead_time'] ?? null])@include('marketplace.partials.maker-order-earnings', ['line' => $line])@if($line->order->heldForPickupChange() && $line->eventPickup)<p class="help">The market changed. <a class="text-link" href="{{ route('marketplace.public.pickup.maker', $maker->id) }}#arrangements">Review pickup arrangements</a></p>@elseif($line->order->review_required)<p class="help">Markets and Makers is reviewing this order. Please wait before fulfillment.</p>@else @php($customer=$line->order->customer)<p>Customer: {{ $customer['email'] ?? '' }}</p>@if($line->order->group_key === 'shipping')<p>{{ implode(', ',array_filter(\Illuminate\Support\Arr::only($customer['shipping_address'] ?? [],['name','address1','address2','city','provinceCode','zip']))) }}</p>@else @php($pickup=$line->order->pickupDetails())<p>Pickup: {{ $pickup['name'] }}<br>{{ $pickup['instructions'] }}</p>@endif @if($line->fulfillment_status !== 'fulfilled' && $line->quantity > $line->refunded_quantity && ! app(\App\Services\Marketplace\MarketplaceLabels::class)->active($line))<form action="/maker/{{ $maker->id }}/orders/{{ $line->id }}" method="post" class="form-grid">@csrf<input type="hidden" name="uuid" value="{{ \Illuminate\Support\Str::uuid() }}">@if($line->order->group_key === 'shipping')<input type="hidden" name="action" value="shipped"><label>Tracking number<input name="tracking_number" required maxlength="160"></label><label>Tracking URL<input type="url" name="tracking_url" placeholder="https://…"></label><button class="button compact">Confirm shipped</button>@elseif($line->fulfillment_status !== 'ready')<input type="hidden" name="action" value="ready"><button class="button compact">Mark ready for pickup</button>@else<input type="hidden" name="action" value="collected">@if(\App\Models\Marketplace\EventPickupLine::whereKey($line->id)->exists())<label>Collected by<input name="collector_name" maxlength="120" required autocomplete="off"></label>@endif<label>Customer’s pickup code<input name="pickup_code" required maxlength="8" autocomplete="off"></label><button class="button compact">Confirm collected</button>@endif</form>@endif @endif</article></div></details>@empty<p>{{ request()->integer('pack') > 0 ? 'Nothing left to pack for this market.' : 'Your paid orders will appear here.' }}</p>@endforelse</div>{{ $lines->fragment('orders')->links('marketplace.partials.pagination') }}</section>
    @elseif($tab === 'earnings')
        <a class="text-link" href="?tab=agreements">Review selling terms</a>
<section data-mm-pane id="earnings" class="subsection"><h2>Your earnings</h2><div class="panel"><p>Eligible entries awaiting statement review <strong>${{ number_format($balance['eligible'] / 100, 2) }}</strong></p><p>Awaiting fulfillment or financial review <strong>${{ number_format($balance['pending'] / 100, 2) }}</strong></p><p class="help">These balances include live merchandise, shipping credits and refund adjustments. An operator approves the statement, pays through the bank and records the transfer reference below.</p></div><div class="data-table"><table><thead><tr><th>Statement</th><th>Amount</th><th>Status</th><th>Payment reference</th></tr></thead><tbody>@forelse($statements as $statement)<tr><td>{{ $statement->created_at->format('M j, Y') }}</td><td>${{ number_format($statement->amount_cents/100,2) }}</td><td>{{ ucfirst($statement->status) }}</td><td>{{ $statement->bank_reference ?: 'Not paid' }}</td></tr>@empty<tr><td colspan="4">Reviewed supplier statements appear here.</td></tr>@endforelse</tbody></table></div></section>
    @else
        @include('marketplace.partials.maker-business')
    @endif
</div>
@endsection
