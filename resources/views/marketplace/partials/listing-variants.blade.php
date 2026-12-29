@php
    $siblings = $editing?->variant_family_id ? $variantFamilies->get($editing->variant_family_id, collect())->where('id', '!=', $editing->id) : collect();
    $retryOptions = $restoring && is_array(old('additional_variants')) ? array_slice(old('additional_variants'), 0, 20) : [];
@endphp
<div class="pe-variants" data-variant-editor>
    @foreach($siblings as $sibling)
        <a href="{{ route('marketplace.public.maker.dashboard', ['id'=>$maker->id, 'tab'=>'products', 'detail'=>'product-'.$sibling->id]) }}">
            <span>{{ $sibling->variant_label }}</span>
            <span>{{ '$'.number_format($sibling->price_cents / 100, 2) }}</span>
            @include('marketplace.partials.maker-glyph', ['glyph'=>'next'])
        </a>
    @endforeach
    <div data-variant-rows></div>
    <button class="pe-add-option" type="button" data-add-variant hidden>
        <svg width="22" height="22" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round"><path d="M5 12h14M12 5v14"/></svg>
        Add variant
    </button>
    <small data-variant-help hidden>New variants use these photos and delivery options. Add stock separately after saving.</small>
    <template data-variant-template data-restore="{{ json_encode(array_values($retryOptions)) }}">
        <div class="pe-variant-row">
            <label>Variant<input type="text" maxlength="160" placeholder="e.g. 16 oz" required></label>
            <label>Price ($)<input type="number" min="0.01" max="99999.99" step="0.01" inputmode="decimal" required></label>
            <button type="button" aria-label="Remove variant">
                <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M6 18 18 6"/></svg>
            </button>
        </div>
    </template>
</div>
