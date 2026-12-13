@php
    $restoring = old('action')==='variant';
    $selected = $restoring ? (array) old('pickup_ids',[]) : ($item->pickup_location_ids ?? []);
    $levels = $item->levels->pluck('quantity','shopify_location_gid');
    $stock = [];
    $similar = $listings->first(fn($candidate) => $candidate->id !== $item->id && $candidate->title === $item->title && $candidate->variant_label && isset($setup['items'][$candidate->id]));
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
<div class="row">
    <a class="text-link" href="{{ $url }}?step=items">← All options</a>
    <a class="text-link" href="{{ $base }}?detail=product-{{ $item->id }}#edit-product-{{ $item->id }}">Edit product</a>
</div>
<form method="post" action="{{ $url }}" class="sheet">
    @include('marketplace.partials.delivery-token',['action'=>'variant'])
    <div>
        <h2>{{ $item->title }}</h2>
        <p>{{ $item->variant_label ? $item->variant_label.' · ' : '' }}&#36;{{ number_format($item->price_cents/100,2) }} · {{ ucfirst($item->status) }}</p>
    </div>
    @include('marketplace.partials.delivery-reference',['reference'=>$maker->private_details['import_references'][$item->id] ?? []])
    @if($stock && !$item->source_variant_id && $native)
        <a class="text-link stock-link" href="#stock">{{ $item->levels->sum('quantity') }} in stock · Adjust quantity ↓</a>
    @endif
    @if($setup['shipping'])
        @if(!$setup['packages'])
            <a class="text-link" href="{{ $url }}?step=boxes">Add your first box to offer shipping →</a>
        @else
            <label class="choice method"><input type="checkbox" name="ship" value="1" @checked($restoring ? old('ship') : ($item->shipping || !$setup['pickup']))>Ship this option</label>
            <fieldset data-shipment>
                <legend>One unit without the shipping box</legend>
                @if(!isset($setup['items'][$item->id]) && array_filter($values))
                    <p>Imported measurements are a starting point. Check them against the actual item.</p>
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
                <small>Allow room for padding on every side. Check the inside dimensions before choosing a box.</small>
                <label class="choice"><input type="checkbox" name="separate" value="1" @checked($restoring ? old('separate') : ($values['separate'] ?? false))>Pack each unit separately</label>
                <label class="choice"><input type="checkbox" name="fragile" value="1" @checked($restoring ? old('fragile') : ($values['fragile'] ?? false))>Fragile · always pack separately</label>
            </fieldset>
        @endif
    @endif
    @if($setup['pickup'])
        <fieldset>
            <legend>Available pickup locations</legend>
            @forelse($locations as $place)
                <label class="choice"><input type="checkbox" name="pickup_ids[]" value="{{ $place->id }}" @checked(in_array($place->id,$selected))>{{ $place->name }}</label>
            @empty
                <p>No approved pickups are open for orders. Choose market dates and confirm your participation first.</p>
            @endforelse
            <a class="text-link" href="{{ $base }}/markets/plan">Choose market dates</a>
        </fieldset>
    @endif
    @if(($setup['shipping'] && $setup['packages']) || $locations->isNotEmpty())
        <small>Changing delivery methods sends this listing back for review. Withdraw remaining stock before removing a location.</small>
        <button class="button">Save this option</button>
    @endif
</form>
@if($item->source_variant_id)
    <a class="text-link" href="{{ rtrim(config('app.url'),'/') }}/marketplace/workspaces/{{ $maker->id }}">Manage linked stock in Everbranch →</a>
@elseif($native && $stock)
    <form id="stock" method="post" action="{{ $url }}" class="sheet">
        @include('marketplace.partials.delivery-token',['action'=>'stock'])
        <input type="hidden" name="uuid" value="{{ \Illuminate\Support\Str::uuid() }}">
        <h3>Set aside stock</h3>
        <p>Use the quantity to add or withdraw. Stock here is separate from your other stores.</p>
        <label>Stock location
            <select name="location" required>
                @foreach($stock as $key=>$name)
                    <option value="{{ $key }}" @selected($field('location')===$key)>{{ $name }} · {{ $levels->get($key,0) }} available</option>
                @endforeach
            </select>
        </label>
        <label>Units to add or withdraw<input type="number" name="quantity" value="{{ $field('quantity') }}" min="-100000" max="100000" required placeholder="10 to add, -2 to withdraw"></label>
        <label class="choice"><input type="checkbox" name="dedicated" value="1" required>I keep these units off other sales channels.</label>
        <button class="button">Update stock</button>
    </form>
@endif
<div class="row">
    <a class="text-link" href="{{ $url }}?step=items">Choose another option</a>
    <a class="button" href="{{ $url }}?step=review">Review delivery →</a>
</div>
@if($native && !$item->shopify_product_gid && $item->status !== 'paused')
    <details class="sheet">
        <summary>Remove this option from sale</summary>
        <p>Pause just this option. Other options and previous orders stay in place.</p>
        <form method="post" action="{{ $base }}/listings/{{ $item->id }}/pause">
            @csrf
            <button class="remove">Pause {{ $item->variant_label ?: $item->title }}</button>
        </form>
    </details>
@endif
