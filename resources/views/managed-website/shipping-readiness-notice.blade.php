@if($requiresFreight ?? false)
    <p class="cart-error" role="status">These items need freight. Contact the store to arrange shipping.</p>
@elseif(($missingShippingWeights ?? collect())->isNotEmpty())
    <p class="cart-error" role="status">Shipping unavailable for {{ $missingShippingWeights->map(fn ($item) => $item->variant->product->title)->unique()->join(', ', ' and ') }}.</p>
@endif
