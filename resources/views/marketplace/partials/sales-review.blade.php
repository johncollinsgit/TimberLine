<div class="mm-record-body">
<section class="panel">
<div class="heading-row">
<h3>{{ $listing->title }}</h3><span class="badge">{{ $listing->status }} · {{ $listing->published_revision ? 'published' : 'not published' }}</span></div>
@if(session('listing_review_id') === $listing->id)
    @error('approval', 'listingReview')<p class="notice error" role="alert">{{ $message }}</p>@enderror
@endif
<p>{{ $listing->maker->name }} · ${{ number_format($listing->price_cents/100,2) }} · Revision {{ $listing->revision }} · {{ $listing->stock_quantity }} units last confirmed</p>@if($listing->images)<img src="{{ $listing->images[0] }}" alt="{{ $listing->title }}" width="120" height="120" loading="lazy">@endif<p class="preserve-lines">{{ $listing->description }}</p>
@if($listing->needsDeliverySetup())<p>Private draft · The maker still needs to add delivery.</p>@endif
<div class="inline-actions">@foreach(['approve'=>'Approve listing','publish'=>(config('marketplace.checkout_provider')==='everbranch'?'Publish to store':'Publish to Shopify'),'pause'=>'Pause','sync_inventory'=>'Synchronize stock'] as $action=>$label)
@continue($listing->needsDeliverySetup() && in_array($action, ['approve', 'publish'], true))
<form action="/marketplace/operations/listings/{{ $listing->id }}" method="post">
@csrf
<input type="hidden" name="action" value="{{ $action }}">
<input type="hidden" name="uuid" value="{{ \Illuminate\Support\Str::uuid() }}">
<button class="button compact {{ $action==='approve' ? '' : 'secondary' }}">{{ $label }}</button>
</form>@endforeach</div>
@if(config('marketplace.checkout_provider')==='everbranch')@if(app(\App\Services\Marketplace\MarketplaceFedEx::class)->required())
<p>Shipping is calculated by FedEx for each packed box.</p>@else
<form action="/marketplace/operations/listings/{{ $listing->id }}" method="post" class="form-grid section-box">
@csrf
<input type="hidden" name="action" value="location">
<label>Shipping fee for this product ($)
<input name="shipping_fee" type="number" min="0" step="0.01" value="{{ $listing->shipping_fee_cents !== null ? number_format($listing->shipping_fee_cents/100,2,'.','') : '' }}" placeholder="Use the store default"><span class="fine-print">For products from the same maker, the highest selected product fee is charged once per shipment.</span></label>
<button class="button compact secondary">Save shipping rate</button>
</form>@endif @else
<form action="/marketplace/operations/listings/{{ $listing->id }}" method="post" class="form-grid section-box">
@csrf
<input type="hidden" name="action" value="location">
<label>Shipping origin Shopify Location GID
<input name="location_gid" value="{{ $listing->shipping_location_gid }}" placeholder="gid://shopify/Location/123" required></label><div><p class="fine-print">The location is verified against the dedicated store. Configure shipping rates and routing in Shopify.</p>
<button class="button compact secondary">Assign shipping origin</button></div>
</form><p class="mono">Product {{ $listing->shopify_product_gid ?: 'not mapped' }}<br>Variant {{ $listing->shopify_variant_gid ?: 'not mapped' }}</p>@endif
</section></div>
