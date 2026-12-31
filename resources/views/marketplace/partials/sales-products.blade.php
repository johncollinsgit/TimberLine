<section data-mm-pane id="products" class="ms-directory ms-products">
    @php
        $selection = $canPlanMarkets && !request()->attributes->has('studio_maker')
            ? app(\App\Services\Marketplace\ShopIntake::class)->draft($maker) : null;
        $savedOptions = ($selection?->payload['type'] ?? '') === 'website'
            ? collect($selection->payload['items'])->whereInStrict('key', $selection->result['selected'] ?? []) : collect();
        $savedProducts = $savedOptions->unique('product');
        $savedCount = $savedProducts->count();
        $justImported = $canPlanMarkets && (int) session('shop_imported') === $maker->id;
    @endphp
    <div class="ms-title">
        <h1>Products</h1>
        <div class="ms-actions">
            @if($canPlanMarkets && \App\Services\Marketplace\MakerFeatures::available($maker))
                <a class="ms-action" href="{{ route('marketplace.public.maker.videos', $maker->id) }}#features">Featured products</a>
            @endif
            @if(in_array($maker->status, ['approved','pending'], true))
                @if(!$savedCount)<a class="ms-action" href="{{ route('marketplace.public.bring', $maker->id) }}">Import products</a>@endif
                @if($canPlanMarkets && app(\App\Services\Marketplace\SquarespaceConnection::class)->ready() && \App\Models\Marketplace\SquarespaceStore::where('maker_id', $maker->id)->where('status', 'connected')->exists())
                    <a class="ms-action" href="{{ route('marketplace.public.maker.squarespace.catalog', $maker->id) }}">Squarespace</a>
                @endif
            @endif
            @if($maker->status === 'approved')
                <a class="ms-action" href="{{ route('marketplace.public.selected-catalog',$maker->id) }}">Manage Shopify</a>
            @endif
            <a @class(['ms-action', 'ms-primary' => !$justImported]) href="#new-product">Add a product</a>
            @if($justImported)
                <a class="ms-action ms-primary" href="{{ route('marketplace.public.maker.guide', $maker->id) }}">Review launch</a>
            @endif
        </div>
    </div>
    @if($savedCount)
        <section class="panel stack" aria-label="Saved website selection">
            <div class="ms-actions">
                @foreach($savedProducts->take(3) as $picked)
                    @include('marketplace.partials.sales-image', ['photo'=>$selection->payload['galleries'][$picked['product']][0] ?? $picked['photo'] ?? null])
                @endforeach
                <strong>{{ $savedOptions->count() }} {{ Str::plural('option', $savedOptions->count()) }} saved</strong>
            </div>
            <div class="ms-actions">
                <a class="button" href="{{ route('marketplace.public.bring', ['id'=>$maker->id, 'review'=>1]) }}">Review {{ $savedCount }} {{ Str::plural('product', $savedCount) }}</a>
                <a class="button secondary" href="{{ route('marketplace.public.bring', $maker->id) }}">Edit selection</a>
            </div>
        </section>
    @endif
    @if($justImported)
        <nav class="ms-actions" aria-label="After import">
            <a class="ms-link" href="{{ route('marketplace.public.maker.market-plan', $maker->id) }}">Choose market dates</a>
            <a class="ms-link" href="/maker/{{ $maker->id }}/delivery">Delivery</a>
        </nav>
    @endif
    @if(!$savedCount || $listings->isNotEmpty() || $sharedProducts->isNotEmpty())
    <div class="ms-sheet" @if($listings->isEmpty() && $sharedProducts->isEmpty()) data-empty-shop @endif>
        @php
            $sources = [];
            $statuses = ['draft'=>'Drafts', 'approved'=>'Approved', 'pending'=>'Pending', 'paused'=>'Paused'];
            if (!empty($squarespaceByListing)) $sources['squarespace'] = 'Squarespace';
            if (!$sources || $sharedProducts->isNotEmpty() || !empty($shopifyBoundIds)) $sources['shared'] = 'Shopify';
            if (!empty($squarespaceByListing)) {
                $statuses = array_intersect_key($statuses, $listings->keyBy('status')->all());
            }
        @endphp
        @include('marketplace.partials.sales-toolbar', [
            'label'=>'products', 'views'=> $sources + $statuses,
            'sorts'=>['name-asc'=>'A–Z','name-desc'=>'Z–A','amount-asc'=>'Lowest price','amount-desc'=>'Highest price','count-asc'=>'Lowest stock','count-desc'=>'Highest stock'],
            'columns'=>['Product', 'Status', 'Inventory', 'Price'],
        ])
        <div class="dashboard-list">
            @foreach($sharedProducts as $card)
                @php
                    $product = $card['selected'];
                    $options = $card['variants'];
                    $prices = $options->pluck('snapshot.price_cents');
                    $total = $card['total'];
                @endphp
                <details class="mm-record" data-mm-row data-mm-status="shared" data-mm-detail="store-{{ $product->id }}" data-ms-amount="{{ $prices->min() }}" @if($total !== null) data-ms-count="{{ $total }}" @endif>
                    <summary>
                        <span class="ms-item">
                            @include('marketplace.partials.sales-image', ['photo'=>$product->snapshot['photo'] ?? null])
                            <span><strong data-ms-name>{{ $product->title }}</strong><small>Shopify checkout · {{ $options->count() }} {{ Str::plural('variant', $options->count()) }}</small></span>
                        </span>
                        <span><span class="ms-pill">Shared</span></span>
                        <span>{{ $total === null ? 'See variants' : number_format($total).' '.Str::plural('unit', $total) }}</span>
                        <span class="ms-money">{{ $prices->min() !== $prices->max() ? 'From ' : '' }}${{ number_format($prices->min()/100, 2) }}</span>
                    </summary>
                    <div class="mm-record-body">
                        <div class="ms-title">
                            <h3>Shopify variants</h3>
                            <a class="ms-link" href="{{ route('marketplace.public.selected-catalog', $maker->id) }}">Manage selection</a>
                        </div>
                        <p>Shopify inventory · Updated {{ $card['checked']->timezone('America/New_York')->format('M j, g:i a T') }}.</p>
                        @if($total === null)<p>Some variants have no tracked count.</p>@endif
                        @foreach($options as $option)
                            @php($quantity = $card['quantities'][$option->id])
                            <div class="ms-option">
                                @include('marketplace.partials.sales-image', ['photo'=>$option->snapshot['photo'] ?? $product->snapshot['photo'] ?? null])
                                <span><a class="ms-link" href="{{ route('marketplace.public.selected-catalog.visit',$option->id) }}">{{ ($option->snapshot['option'] ?? 'Default Title') === 'Default Title' ? $product->title : $option->snapshot['option'] }}</a>
                                    <small>{{ $quantity === null ? 'Count unavailable' : number_format($quantity).' '.Str::plural('unit', $quantity) }} · {{ ($option->snapshot['available'] ?? false) ? 'Available' : 'Sold out' }}</small></span>
                                <strong>${{ number_format(($option->snapshot['price_cents'] ?? 0)/100,2) }}</strong>
                            </div>
                        @endforeach
                    </div>
                </details>
            @endforeach
            @foreach($listings as $listing)
                @include('marketplace.partials.sales-listing', ['operator'=>false, 'shopifyStock'=>isset($shopifyBoundIds[$listing->id])])
            @endforeach
            @if($listings->isEmpty() && $sharedProducts->isEmpty())
                <div class="ms-message"><strong>No products yet</strong><p>Add a listing or bring products from your shop.</p></div>
            @endif
        </div>
        <footer><span data-mm-count role="status"></span>@if($sharedProducts->isNotEmpty())<span>Up to 200 shared products updated in the last hour.</span>@endif</footer>
    </div>
    @endif
    <details id="new-product" class="panel" @if(request()->boolean('new') || ($errors->listing->any() && !old('listing_id'))) open @endif>
        <summary>Add a product @include('marketplace.partials.listing-chevron')</summary>
        <div class="section-box">@include('marketplace.partials.listing-form',['editing'=>null])</div>
    </details>
    <nav class="ms-actions" aria-label="Selling">
        <a class="ms-link" href="?tab=agreements">Review selling terms</a>
        @if($maker->status === 'approved' && Route::has('marketplace.public.maker.wholesale'))
            <a class="ms-link" href="{{ route('marketplace.public.maker.wholesale',$maker->id) }}">Wholesale partnership</a>
        @endif
    </nav>
</section>
