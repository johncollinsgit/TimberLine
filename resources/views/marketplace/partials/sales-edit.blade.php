@php($firstReview = $listing->status === 'pending' && !$listing->published_revision)
@php($needsDelivery = $listing->needsDeliverySetup())
<div class="mm-record-body">
<article @class(['panel', 'listing-first-review' => $firstReview])>
@if($privateDraft)
    <p role="status">Private draft</p>
    <p class="fine-print">Only your shop can see this draft.</p>
@else
@if($firstReview)
    <div class="listing-review-product">
        @include('marketplace.partials.sales-image', ['photo' => $listing->images[0] ?? null])
        <div><h3>{{ $listing->title }}</h3><p role="status">{{ $needsDelivery ? 'Private draft' : 'In review · Hidden from the shop' }}</p></div>
        <strong>${{ number_format($listing->price_cents / 100, 2) }}</strong>
    </div>
    <details class="listing-fees"><summary>Selling fees</summary>
@else
    <div class="heading-row">
        <h3>{{ $listing->title }} <span class="badge">{{ $listing->status }}</span></h3><strong>${{ number_format($listing->price_cents / 100, 2) }}</strong>
    </div>
@endif
@php($amounts=$rateService->preview($listing))@if($amounts)<p class="earnings">For a single-item order, you receive <strong>${{ number_format($amounts['maker_cents']/100,2) }}</strong> · Total seller fees ${{ number_format($amounts['fee_cents']/100,2) }} · Shipping is separate.</p>@else<p class="earnings">The current fee exceeds this product’s price. Update the price or ask Markets and Makers to revise the rate before this item can sell.</p>@endif
@if($firstReview)</details>@endif
<div class="inline-actions">
@if(!$firstReview)<span class="fine-print">@unless($shopifyStock || $squarespaceStock){{ $listing->stock_quantity }} units last confirmed · @endunless{{ $listing->published_revision ? 'Published' : 'Not published' }}</span>@endif
<form action="/maker/{{ $maker->id }}/listings/{{ $listing->id }}/pause" method="post">
@csrf
<button @class(['button secondary compact' => $firstReview && !$needsDelivery, 'text-button' => !$firstReview || $needsDelivery])>Pause listing</button>
</form></div>
@endif
@if($needsDelivery && in_array($maker->status, ['pending', 'approved'], true))
    <a href="#listing-delivery-{{ $listing->id }}" class="button compact listing-delivery-link" data-listing-delivery-link>Add pickup or shipping</a>
@endif
<details id="edit-product-{{ $listing->id }}" @if(($privateDraft && request('detail') === 'product-'.$listing->id) || ($errors->listing->any() && $listing->id === (int) old('listing_id'))) open @endif><summary>{{ $privateDraft ? 'Edit draft' : 'Edit product' }}</summary>
<div class="section-box">
@include('marketplace.partials.listing-form',['editing'=>$listing])</div></details>
<div class="listing-preview-action">
    <a class="button secondary compact" href="{{ route('marketplace.public.maker.product-preview', [$maker->id, $listing->id]) }}">Preview product</a>
</div>
@if($squarespaceStock)
    <p>Manage stock in Squarespace.@if($canPlanMarkets && $squarespaceStock['sku'] !== null) SKU {{ $squarespaceStock['sku'] }}.@endif
        @if($canPlanMarkets && !$privateDraft)
            <a class="text-link" href="{{ route('marketplace.public.maker.delivery', ['id'=>$maker->id,'step'=>'items','listing'=>$listing->id]) }}">Pickup &amp; shipping</a>
        @endif
    </p>
@elseif(!$privateDraft && $shopifyStock)
<p>Manage stock in Shopify.@if($canPlanMarkets) <a class="text-link" href="{{ route('marketplace.public.maker.delivery', ['id'=>$maker->id,'step'=>'items','listing'=>$listing->id]) }}">Pickup &amp; shipping</a>@endif</p>
@elseif(!$privateDraft)
<details @unless($firstReview)open @endunless><summary>{{ $firstReview ? 'Manage stock' : 'Manage allocated stock' }}</summary>@if($listing->source_variant_id)
<p>Stock for this product comes from Everbranch. <a class="text-link" href="{{ rtrim(config('app.url'),'/') }}/marketplace/workspaces/{{ $maker->id }}">Allocate native stock</a></p>
@else
<p>Markets &amp; Makers manages this product’s inventory. Changes apply to the selected location.</p>
@php($stockLocations=collect([$listing->shipping_location_gid,...$locations->whereIn('id',$listing->pickup_location_ids ?? [])->pluck('shopify_location_gid')->all()])->filter()->unique())@if(config('marketplace.checkout_provider')==='everbranch')
@php($stockLocations=collect(array_filter([$listing->shipping ? 'eb:shipping:'.$listing->maker_id : null,...\App\Models\Marketplace\PickupLocation::whereIn('id',$listing->pickup_location_ids ?? [])->where('active',true)->pluck('id')->map(fn($id)=>'eb:pickup:'.$id)->all()])))@endif@if($stockLocations->isEmpty())
<p>The operator will assign this product’s fulfillment location before stock can be allocated.</p>@else
<form method="post" action="/maker/{{ $maker->id }}/inventory" class="form-grid section-box">
@csrf
<input type="hidden" name="listing_id" value="{{ $listing->id }}">
<input type="hidden" name="uuid" value="{{ \Illuminate\Support\Str::uuid() }}">
<label>Location<select name="location_gid">@foreach($stockLocations as $location)<option value="{{ $location }}">{{ str_starts_with($location,'eb:shipping:') ? 'Shipping stock' : (str_starts_with($location,'eb:pickup:') ? \App\Models\Marketplace\PickupLocation::find((int)substr($location,10))?->name : $location) }} · {{ $listing->levels->firstWhere('shopify_location_gid', $location)?->quantity ?? 0 }} units</option>@endforeach</select></label>
<label>Units to add or withdraw
<input type="number" name="quantity" required min="-100000" max="100000" placeholder="10 to add, -2 to withdraw"></label>
<button class="button compact">Update stock</button>
</form>@endif @endif</details>
@endif
</article></div>
