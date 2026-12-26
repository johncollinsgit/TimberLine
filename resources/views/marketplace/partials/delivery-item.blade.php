@php
    $plan = \App\Services\Marketplace\MakerShippingSetup::plan($item, $setup);
    $restoring = old('action')==='variant';
    $selected = $restoring ? (array) old('pickup_ids',[]) : ($item->pickup_location_ids ?? []);
    $levels = $item->levels->pluck('quantity','shopify_location_gid');
    $stock = [];
    $similar = $listings->first(fn($candidate) => $candidate->id !== $item->id && $candidate->title === $item->title && filled($candidate->variant_label) && isset($setup['items'][$candidate->id]));
    if ($item->shipping && (($setup['shipping'] && isset($setup['items'][$item->id])) || $levels->get('eb:shipping:'.$maker->id))) {
        $stock['eb:shipping:'.$maker->id] = 'Shipping';
    }
    foreach ($item->pickup_location_ids ?? [] as $pickupId) {
        $place = $locations->firstWhere('id',$pickupId);
        if ($place || $levels->get('eb:pickup:'.$pickupId)) {
            $stock['eb:pickup:'.$pickupId] = $place?->name ?? 'Previous pickup #'.$pickupId;
        }
    }
@endphp
<form method="post" action="{{ $url }}" class="sheet tight">
    @include('marketplace.partials.delivery-token',['action'=>'variant'])
    <div class="row">
        <div>
            <h2>{{ $item->title }}{{ filled($item->variant_label) ? ' · '.$item->variant_label : '' }}</h2>
            <small>&#36;{{ number_format($item->price_cents/100,2) }} · {{ ucfirst($item->status) }}</small>
        </div>
        <a class="text-link" href="{{ $base }}?detail=product-{{ $item->id }}#edit-product-{{ $item->id }}">Edit product</a>
    </div>
    @if($plan)
        <p>Private plan · {{ ['shipping'=>'Ship', 'pickup'=>'Pickup', 'both'=>'Ship and pickup'][$plan] }}. Confirm the details below before making stock available.</p>
    @endif
    @include('marketplace.partials.delivery-reference',['reference'=>$maker->private_details['import_references'][$item->id] ?? []])
    <label class="inline">Prep (business days)
        <input name="processing_days" type="number" inputmode="numeric" min="0" max="90"
            placeholder="{{ isset($setup['processing_days']) ? 'Shop · '.$setup['processing_days'] : 'Optional' }}" value="{{ $field('processing_days',$setup['processing_days_by_listing'][$item->id] ?? '') }}">
    </label>
    @if($setup['shipping'])
        @if(!$setup['packages'])
            <a class="text-link" href="{{ $url }}?step=boxes">Add a shipping box</a>
        @else
            <label class="choice rule"><input type="checkbox" name="ship" value="1" @checked($restoring ? old('ship') : (!$setup['pickup'] || ($plan ? $plan !== 'pickup' : $item->shipping)))>Ship this option</label>
            <fieldset data-shipment>
                @if(!isset($setup['items'][$item->id]) && array_filter($values))
                    <small>Check the imported weight and size.</small>
                @endif
                @if($similar)
                    <button type="button" class="text-link" data-reuse="{{ json_encode($setup['items'][$similar->id]) }}">Use dimensions and box from {{ $similar->variant_label }}</button>
                @endif
                @include('marketplace.partials.delivery-measures',['sizes'=>$values,'container'=>false])
                <label>Shipping box
                    <select name="package" data-required>
                        <option value="">Choose a box</option>
                        @foreach($setup['packages'] as $key=>$box)
                            <option value="{{ $key }}" @selected($field('package',$values['package'] ?? '')===$key)>{{ $box['name'] }} · {{ $box['length'] }} × {{ $box['width'] }} × {{ $box['height'] }} in</option>
                        @endforeach
                    </select>
                </label>
                <small>Allow room for padding.</small>
                <div class="row">
                    <label class="choice"><input type="checkbox" name="separate" value="1" @checked($restoring ? old('separate') : ($values['separate'] ?? false))>Pack separately</label>
                    <label class="choice"><input type="checkbox" name="fragile" value="1" @checked($restoring ? old('fragile') : ($values['fragile'] ?? false))>Fragile</label>
                </div>
            </fieldset>
        @endif
    @endif
    @if($setup['pickup'])
        <div class="rule compact-group" role="group" aria-label="Pickup locations">
            <div class="row">
                <h3>{{ $studio && $locations->count() > 1 ? 'Pickup locations' : $pickupLabel }}</h3>
                @if($locations->isNotEmpty() && !($studio && $locations->count() === 1))
                    <a class="text-link" href="{{ $base }}/markets/plan">Market dates</a>
                @endif
            </div>
            @forelse($locations as $place)
                <label class="choice"><input type="checkbox" name="pickup_ids[]" value="{{ $place->id }}" @checked(in_array($place->id,$selected))>{{ $place->name }}</label>
            @empty
                <small>Pickup opens after the organizer confirms your spot and the market offers pickup.</small>
                <a class="{{ $setup['shipping'] && $setup['packages'] ? 'secondary-action' : 'button' }}" href="{{ route('marketplace.public.maker.dashboard', ['id' => $maker->id, 'tab' => 'markets', 'pickup_for' => $item->id], false) }}">Find a market</a>
            @endforelse
        </div>
    @endif
    @if(($setup['shipping'] && $setup['packages']) || $locations->isNotEmpty())
        <small>Method changes require a new review.</small>
        <button class="button">Save option</button>
    @endif
</form>
@if($squarespaceStock = $squarespaceByListing[$item->id] ?? null)
    <div class="sheet">
        <strong>Manage stock in Squarespace</strong>
        <small>{{ $squarespaceStock['quantity'] === null ? 'Stock unavailable' : number_format($squarespaceStock['quantity']).' in stock' }}@if($squarespaceStock['sku'] !== null) · SKU {{ $squarespaceStock['sku'] }}@endif</small>
    </div>
@elseif(isset($shopifyBoundIds[$item->id]))
    <p>Manage stock in Shopify</p>
@elseif($item->source_variant_id)
    <a class="text-link" href="{{ rtrim(config('app.url'),'/') }}/marketplace/workspaces/{{ $maker->id }}">Manage stock in Everbranch</a>
@elseif($native && $stock)
    <details class="sheet" @if(old('action')==='stock' || !$item->stock_quantity) open @endif>
        <summary>Stock · {{ $item->levels->sum('quantity') }} available</summary>
        <form id="stock" method="post" action="{{ $url }}">
            @include('marketplace.partials.delivery-token',['action'=>'stock'])
            <input type="hidden" name="uuid" value="{{ \Illuminate\Support\Str::uuid() }}">
            <label>Stock location
                <select name="location" required>
                    @foreach($stock as $key=>$name)
                        <option value="{{ $key }}" @selected($field('location')===$key)>{{ $name }} · {{ $levels->get($key,0) }} available</option>
                    @endforeach
                </select>
            </label>
            <label>Quantity change<input type="number" name="quantity" value="{{ $field('quantity') }}" min="-100000" max="100000" required placeholder="10 to add, -2 to withdraw"></label>
            <label class="choice"><input type="checkbox" name="dedicated" value="1" required>These units are reserved for this shop.</label>
            <button class="secondary-action">Update stock</button>
        </form>
    </details>
@endif
@if($native && !$item->shopify_product_gid && $item->status !== 'paused')
    <details class="sheet">
        <summary>Pause this option</summary>
        <p>Other options and past orders stay in place.</p>
        <form method="post" action="{{ $base }}/listings/{{ $item->id }}/pause">
            @csrf
            <button class="remove">Pause {{ filled($item->variant_label) ? $item->variant_label : $item->title }}</button>
        </form>
    </details>
@endif
