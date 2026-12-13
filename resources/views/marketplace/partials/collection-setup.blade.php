<section class="panel stack" id="shop-collection" aria-labelledby="collection-heading">
    <h2 id="collection-heading">Share a collection</h2>
    <p>Choose a collection from {{ $tenant->name }}. Its public products, photos and prices stay up to date in your maker shop.</p>
    <a class="text-link" href="{{ route('marketplace.public.bring', $maker->id) }}">Choose individual products or variants by photo</a>
    @if($collections->isNotEmpty())
        <form class="form-grid" method="get" action="{{ route('marketplace.workspace.catalog', $maker->id) }}#shop-collection">
            <label>Website collection
                <select name="collection" required>
                    <option value="">Choose a collection</option>
                    @foreach($collections as $option)
                        <option value="{{ $option->id }}" @selected($previewCollection?->id === $option->id)>{{ $option->title }}</option>
                    @endforeach
                </select>
            </label>
            <button class="button secondary">Preview collection</button>
        </form>
    @else
        <p>{{ $sourceSite ? 'Add an active collection to your Everbranch website to get started.' : 'Publish your native Everbranch website to share a collection here.' }}</p>
        <a class="text-link" href="{{ route($sourceSite ? 'managed-website.collections.index' : 'managed-website.index', ['tenant' => $tenant->slug]) }}">{{ $sourceSite ? 'Manage website collections' : 'Open website setup' }}</a>
    @endif
    @if($previewCollection)
        <h3>{{ $previewCollection->title }}</h3>
        <p>{{ trans_choice('{0} No public products in this collection yet.|{1} One public product.|[2,*] :count public products.', $previewProducts->total(), ['count' => $previewProducts->total()]) }}</p>
        @include('marketplace.partials.everbranch-products', ['products' => $previewProducts->getCollection()->take(3)])
        @if($previewCollection->id !== ($selection['collection_id'] ?? null))
            <form method="post" action="{{ route('marketplace.workspace.collection.share', $maker->id) }}">@csrf
                <input type="hidden" name="collection_id" value="{{ $previewCollection->id }}">
                <p>Sharing the entire collection includes future additions and replaces your current selection. To leave products out, use Bring your shop.</p>
                <button class="button">Share this collection</button>
            </form>
        @endif
    @endif
    @if($selection)
        <p role="status">@if(isset($selection['scope']))You chose {{ count($selection['scope']['include']) }} options in Bring your shop. {{ $selection['scope']['future'] ? 'Future additions are included.' : 'New options stay private.' }}@elseif(! $selectedCollection)Your saved collection is currently unavailable.@elseif($maker->status === 'approved')Sharing <strong>{{ $selectedCollection->title }}</strong> in your maker shop.@else<strong>{{ $selectedCollection->title }}</strong> will appear once your maker page is approved.@endif</p>
        <div class="creator-links">
            @if($maker->status === 'approved' && $selectedCollection)
                <a class="text-link" href="{{ route('managed-website.products.index', ['tenant' => $tenant->slug]) }}">Edit products in Everbranch</a>
                <a class="button" href="{{ route('marketplace.public.maker', ['slug' => $maker->slug, 'section' => 'products']) }}#everbranch-collection">View my shop</a>
            @endif
            <form method="post" action="{{ route('marketplace.workspace.collection.remove', $maker->id) }}">@csrf @method('DELETE')
                <button class="button secondary">Stop sharing collection</button>
            </form>
        </div>
    @endif
</section>
