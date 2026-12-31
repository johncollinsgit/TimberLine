@php
    $shopifyStock = !$operator && ($shopifyStock ?? false);
    $squarespaceStock = $operator ? null : ($squarespaceByListing[$listing->id] ?? null);
    $stockCount = $squarespaceStock ? $squarespaceStock['quantity'] : $listing->stock_quantity;
    $privateDraft = $listing->status === 'draft';
    $source = match (true) {
        $operator => $listing->maker->name,
        $squarespaceStock !== null => 'Squarespace',
        $shopifyStock => 'Marketplace checkout',
        (bool) $listing->source_variant_id => 'Everbranch',
        default => \App\Services\Marketplace\MarketplaceBrand::name(),
    };
    $stockLabel = match (true) {
        $stockCount === null => 'Stock unavailable',
        $privateDraft && !$squarespaceStock => 'Not listed',
        $shopifyStock => 'Shopify stock',
        default => number_format($stockCount).' '.Str::plural('unit', $stockCount),
    };
@endphp
<details class="mm-record" data-mm-row data-mm-status="{{ $listing->status }}" data-mm-detail="product-{{ $listing->id }}"
         data-ms-amount="{{ $listing->price_cents }}" @if($squarespaceStock) data-ms-flag="squarespace" @endif
         @if($shopifyStock) data-ms-flag="shared" @elseif($stockCount !== null) data-ms-count="{{ $stockCount }}" @endif
         id="product-{{ $listing->id }}"
         @if(request('detail') === 'product-'.$listing->id || (!$operator && $errors->listing->any() && $listing->id === (int) old('listing_id'))) open @endif>
    <summary>
        <span class="ms-item">
            @php($coverPhoto = ($privateDraft ? $listing->editorImages() : $listing->images)[0] ?? null)
            @include('marketplace.partials.sales-image', ['photo'=>$coverPhoto ? \App\Services\Marketplace\SquarespaceWebsiteCatalog::thumbnail($coverPhoto, true) : null])
            <span><strong data-ms-name>{{ $listing->title ?: 'Untitled product' }}</strong>
                <small>{{ $source }}{{ !$operator && filled($listing->variant_label) ? ' · '.$listing->variant_label : '' }} · {{ $listing->published_revision ? 'Published' : 'Not published' }}</small>
            </span>
        </span>
        <span><span class="ms-pill">{{ $listing->needsDeliverySetup() ? 'Draft' : ucfirst($listing->status) }}</span></span>
        <span>{{ $stockLabel }}</span>
        <span class="ms-money">{{ $privateDraft && !$listing->price_cents ? 'Add price' : '$'.number_format($listing->price_cents/100,2) }}</span>
    </summary>
    @if($operator)
        @include('marketplace.partials.sales-review')
    @else
        @include('marketplace.partials.sales-edit')
    @endif
</details>
