@php
    $shopifyStock = !$operator && ($shopifyStock ?? false);
    $privateDraft = $listing->status === 'draft';
    $source = $operator ? $listing->maker->name : ($shopifyStock ? 'Marketplace checkout' : ($listing->source_variant_id ? 'Everbranch' : \App\Services\Marketplace\MarketplaceBrand::name()));
@endphp
<details class="mm-record" data-mm-row data-mm-status="{{ $listing->status }}" data-mm-detail="product-{{ $listing->id }}"
         data-ms-amount="{{ $listing->price_cents }}" @if($shopifyStock) data-ms-flag="shared" @else data-ms-count="{{ $listing->stock_quantity }}" @endif
         id="product-{{ $listing->id }}"
         @if(request('detail') === 'product-'.$listing->id || (!$operator && $errors->listing->any() && $listing->id === (int) old('listing_id'))) open @endif>
    <summary>
        <span class="ms-item">
            @include('marketplace.partials.sales-image', ['photo'=>($privateDraft ? $listing->editorImages() : $listing->images)[0] ?? null])
            <span><strong data-ms-name>{{ $listing->title ?: 'Untitled product' }}</strong>
                <small>{{ $source }}{{ !$operator && $listing->variant_label ? ' · '.$listing->variant_label : '' }} · {{ $listing->published_revision ? 'Published' : 'Not published' }}</small>
            </span>
        </span>
        <span><span class="ms-pill">{{ $listing->needsDeliverySetup() ? 'Draft' : ucfirst($listing->status) }}</span></span>
        <span>{{ $privateDraft ? 'Not listed' : ($shopifyStock ? 'Shopify stock' : number_format($listing->stock_quantity).' '.Str::plural('unit', $listing->stock_quantity)) }}</span>
        <span class="ms-money">{{ $privateDraft && !$listing->price_cents ? 'Add price' : '$'.number_format($listing->price_cents/100,2) }}</span>
    </summary>
    @if($operator)
        @include('marketplace.partials.sales-review')
    @else
        @include('marketplace.partials.sales-edit')
    @endif
</details>
