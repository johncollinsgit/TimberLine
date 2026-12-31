@php($firstReview = $listing->status === 'pending' && !$listing->published_revision)
@php($needsDelivery = $listing->needsDeliverySetup())
<div class="mm-record-body product-workspace">
<article class="pe-sheet">
    <div class="pe-toolbar">
        <div class="pe-status">
            <span>{{ $privateDraft || $needsDelivery ? 'Private draft' : ($firstReview ? 'In review · Hidden from the shop' : ucfirst($listing->status)) }}</span>
            @if($privateDraft)
                <small>Only your shop can see this draft.</small>
            @elseif(!$firstReview && !$shopifyStock && !$squarespaceStock)
                <small>{{ $stockLabel }} · {{ $listing->published_revision ? 'Published' : 'Not published' }}</small>
            @endif
        </div>
        @if($needsDelivery && in_array($maker->status, ['pending', 'approved'], true))
            <a href="#listing-delivery-{{ $listing->id }}" class="listing-delivery-link" data-listing-delivery-link>Add pickup or shipping</a>
        @endif
        <a class="pe-preview" href="{{ route('marketplace.public.maker.product-preview', [$maker->id, $listing->id]) }}">
            <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
            Preview product
        </a>
    </div>
    <details class="pe-edit" id="edit-product-{{ $listing->id }}" open>
        <summary>{{ $privateDraft ? 'Edit draft' : 'Edit product' }}</summary>
        @include('marketplace.partials.listing-form', ['editing' => $listing])
    </details>
    <div class="pe-operations">
        @unless($privateDraft)
            <form action="/maker/{{ $maker->id }}/listings/{{ $listing->id }}/pause" method="post" class="pe-pause">
                @csrf
                <button type="submit">Pause listing</button>
            </form>
        @endunless
@if($squarespaceStock)
    <p>Manage stock in Squarespace.@if($canPlanMarkets && $squarespaceStock['sku'] !== null) SKU {{ $squarespaceStock['sku'] }}.@endif
        @if($canPlanMarkets && !$privateDraft)
            <a class="text-link" href="{{ route('marketplace.public.maker.delivery', ['id'=>$maker->id,'step'=>'items','listing'=>$listing->id]) }}">Pickup &amp; shipping</a>
        @endif
    </p>
@elseif(!$privateDraft && $shopifyStock)
<p>Manage stock in Shopify.@if($canPlanMarkets) <a class="text-link" href="{{ route('marketplace.public.maker.delivery', ['id'=>$maker->id,'step'=>'items','listing'=>$listing->id]) }}">Pickup &amp; shipping</a>@endif</p>
@elseif(!$privateDraft)
<details class="pe-stock" @unless($firstReview)open @endunless><summary>{{ $firstReview ? 'Manage stock' : 'Manage allocated stock' }} @include('marketplace.partials.listing-chevron')</summary>@if($listing->source_variant_id)
<p>Stock for this product comes from Everbranch. <a class="text-link" href="{{ rtrim(config('app.url'),'/') }}/marketplace/workspaces/{{ $maker->id }}">Allocate native stock</a></p>
@else

@php($stockLocations=collect([$listing->shipping_location_gid,...$locations->whereIn('id',$listing->pickup_location_ids ?? [])->pluck('shopify_location_gid')->all()])->filter()->unique())@if(config('marketplace.checkout_provider')==='everbranch')
@php($stockLocations=collect(array_filter([$listing->shipping ? 'eb:shipping:'.$listing->maker_id : null,...\App\Models\Marketplace\PickupLocation::whereIn('id',$listing->pickup_location_ids ?? [])->where('active',true)->pluck('id')->map(fn($id)=>'eb:pickup:'.$id)->all()])))@endif@if($stockLocations->isEmpty())
@if($canPlanMarkets && config('marketplace.checkout_provider')==='everbranch')
    @php($deliverySetup = \App\Services\Marketplace\MakerShippingSetup::forMaker($maker))
    <a class="text-link" href="{{ route('marketplace.public.maker.delivery', ['id'=>$maker->id] + ($deliverySetup['pickup'] || $deliverySetup['shipping'] ? ['step'=>'items','listing'=>$listing->id] : [])) }}">Set up pickup or shipping</a>
@else
    <p>Stock needs a pickup or shipping location.</p>
@endif
@else
<form method="post" action="/maker/{{ $maker->id }}/inventory" class="form-grid section-box pe-stock-form">
@csrf
<input type="hidden" name="listing_id" value="{{ $listing->id }}">
<input type="hidden" name="uuid" value="{{ \Illuminate\Support\Str::uuid() }}">
<label>Location<select name="location_gid">@foreach($stockLocations as $location)<option value="{{ $location }}">{{ str_starts_with($location,'eb:shipping:') ? 'Shipping stock' : (str_starts_with($location,'eb:pickup:') ? \App\Models\Marketplace\PickupLocation::find((int)substr($location,10))?->name : $location) }} · {{ $listing->levels->firstWhere('shopify_location_gid', $location)?->quantity ?? 0 }} units</option>@endforeach</select></label>
<label>Adjust stock
<input type="number" name="quantity" required min="-100000" max="100000" placeholder="10 to add, -2 to withdraw"></label>
<button class="button compact">Update stock</button>
</form>@endif @endif</details>
@endif
</div>
</article></div>
