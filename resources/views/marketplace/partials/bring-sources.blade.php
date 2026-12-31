@php
    $sources = ['website' => 'Use your website'];
    if ($site) $sources['everbranch'] = 'Your Everbranch shop';
    $connected = [];
    foreach ($stores as $connection) $connected['shopify-'.$connection->id] = $connection->payload['domain'];
    $sources = $connected + $sources + ['csv' => 'Upload a product CSV'];
    $preferred = 'shopify-'.request()->integer('store');
    $default = isset($connected[$preferred]) ? $preferred : array_key_first($sources);
    $open = old('source') === 'shopify' && is_scalar(old('store')) ? 'shopify-'.old('store') : old('source', $default);
@endphp
@if(app(\App\Services\Marketplace\SquarespaceConnection::class)->ready() && !request()->attributes->has('studio_maker'))
    @php($squareShop = \App\Models\Marketplace\SquarespaceStore::where('maker_id', $maker->id)->first())
    <section class="bring-square-shop">
        <div>
            <strong>Squarespace</strong>
            <small>{{ $squareShop?->status === 'connected' ? $squareShop->name : 'Import products and keep stock in sync.' }}</small>
        </div>
        @if($squareShop?->status === 'connected')
            <a class="button" href="{{ route('marketplace.public.maker.squarespace.catalog', $maker->id) }}">Choose products</a>
        @else
            <form method="post" action="{{ route('marketplace.public.maker.squarespace.connect', $maker->id) }}">
                @csrf
                <button type="submit" class="button">{{ $squareShop ? 'Reconnect' : 'Connect' }} Squarespace</button>
            </form>
        @endif
    </section>
@endif
<div class="bring-sources">
    @if(!$draft && !$errors->has('website') && !isset($connected[$preferred]))
        <div class="bring-single">
            <img src="/images/marketplace/pottery-workbench.webp" alt="">
            <div>
                <h2>One product</h2>
                <a class="button" href="{{ route('marketplace.public.maker.dashboard', ['id'=>$maker->id,'tab'=>'products']) }}#new-product">
                    <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 6.5h4l2-3h6l2 3h4a1 1 0 0 1 1 1V20H2V7.5a1 1 0 0 1 1-1Z"/><circle cx="12" cy="13" r="4"/></svg>
                    Add a product
                </a>
            </div>
        </div>
    @endif
    @foreach($sources as $source => $heading)
        <details @class(['panel','bring-csv'=>$source === 'csv']) @if($open === $source) open @endif>
            <summary>{{ $heading }}</summary>
            <form method="post" action="{{ $base }}/preview" enctype="multipart/form-data" class="stack">
                @csrf
                <input type="hidden" name="revision" value="{{ $sourceRevision }}">
                <input type="hidden" name="source" value="{{ Str::before($source,'-') }}">
                @if($source === 'website')
                    <p>Paste a public page to preview product photos and USD prices. Choose what to copy once. Stock won’t sync.</p>
                    <label>{{ $platform === 'Website' ? 'Product or collection link' : $platform.' address' }}<input type="text" name="website" required inputmode="url" autocapitalize="none" autocomplete="url" maxlength="1800" placeholder="yourshop.com/products" value="{{ is_string(old('website', $url)) ? old('website', $url) : $url }}" @if($errors->has('website')) aria-invalid="true" @endif></label>
                    @if(!empty($reviewedCopy))
                        <details>
                            <summary>Suggested descriptions ({{ count($reviewedCopy) }})</summary>
                            @foreach($reviewedCopy as $edit)
                                <label class="form-choice">
                                    <input type="checkbox" name="reviewed[]" value="{{ $edit['key'] }}" @checked(in_array($edit['key'], (array)old('reviewed', []), true))>
                                    <span><strong>{{ $edit['title'] }}</strong><br>{{ $edit['description'] }}</span>
                                </label>
                            @endforeach
                        </details>
                    @endif
                    <label class="form-choice"><input type="checkbox" name="permission" value="1" required><span>I manage this shop and can use its content.</span></label>
                @elseif($source === 'csv')
                    <p>Use a Shopify, Squarespace, Wix, Square, WooCommerce or Etsy export with USD retail prices.</p>
                    <details class="bring-manage">
                        <summary>How do I get my product file?</summary>
                        <dl>
                            <dt><strong>Shopify</strong></dt><dd>Export products from your store admin. Keep the handle, variant prices, options and image links.</dd>
                            <dt><strong>Wix</strong></dt><dd>Export the store’s product list. Keep product and variant rows together, including the handle ID.</dd>
                            <dt><strong>Squarespace</strong></dt><dd>Export your store inventory. Keep the product ID, price, options and hosted image URLs.</dd>
                            <dt><strong>WooCommerce</strong></dt><dd>Export products with variations. Include the name, regular price, attributes and images.</dd>
                            <dt><strong>Square</strong></dt><dd>Export the item library as a CSV. Keep item name, variation name, price and category.</dd>
                            <dt><strong>Etsy</strong></dt><dd>Download your listings CSV. Include the title, price, description and first image. Add one row per option if needed.</dd>
                        </dl>
                        <p>If your file has different headings, copy the product details into the blank template. Keep order records and customer details out of the file.</p>
                    </details>
                    <label>Products only · 4 MB or less<input type="file" name="file" accept=".csv,text/csv" required></label>
                    <a class="button secondary" href="{{ $base }}/template.csv">Download a blank template</a>
                    <small>Include a title and price for each option. Keep Variant Grams from Shopify, or add Weight (oz), Length (in), Width (in) and Height (in) per option. You can review each measurement before shipping. Up to 800 options per file.</small>
                    <label class="form-choice"><input type="checkbox" name="permission" value="1" required><span>I can use this catalog.<small>The file contains products only, with no customer or order details.</small></span></label>
                @elseif($source === 'everbranch')
                    <p>Choose from your published site. Photos, prices and availability follow the original products.</p>
                    <label>What would you like to browse?
                        <select name="collection"><option value="0">Entire shop</option>
                            @foreach($collections as $collection)<option value="{{ $collection->id }}">{{ $collection->title }}</option>@endforeach
                        </select>
                    </label>
                @else
                    <p>Choose from the current products published to Markets &amp; Makers in your Shopify admin.</p>
                    <input type="hidden" name="store" value="{{ Str::after($source, '-') }}">
                @endif
                @if($draft || $staleShopify)<label class="form-choice"><input type="checkbox" name="replace" value="1" required><span>Replace my saved preview</span></label>@endif
                <button class="button {{ $open === $source && ($source !== 'website' || $errors->has('website')) ? '' : 'secondary' }}">{{ $source === 'website' ? 'Preview this page' : 'Browse products' }}</button>
            </form>
            @if($source === 'website' && $errors->has('website'))
                <a class="button secondary" href="{{ route('marketplace.public.maker.dashboard', ['id'=>$maker->id,'tab'=>'products']) }}#new-product">Add a product by hand</a>
            @endif
        </details>
    @endforeach
</div>
<div class="bring-connections">
    @if($stores->isEmpty() && app(\App\Services\Marketplace\EvergroveChannelInstallation::class)->canStartInstall())<a class="button secondary" href="{{ route('marketplace.public.channel.setup', $maker->id) }}" aria-label="Connect Shopify">@include('marketplace.partials.shopify-label', ['verb' => 'Connect'])</a>@endif
    @unless($site)<a class="button secondary" href="/maker/{{ $maker->id }}?tab=connection">{{ $maker->tenant_id ? 'Manage Everbranch' : 'Connect Everbranch' }}</a>@endunless
    @if($maker->status === 'approved')<a class="button secondary" href="{{ route('marketplace.public.selected-catalog', $maker->id) }}">Manage Shopify connection</a>@endif
    @unless($draft)
        <a class="button secondary" href="/maker/{{ $maker->id }}/delivery">Set up delivery</a>
        <a class="button secondary" href="{{ route('marketplace.public.maker.market-plan', $maker->id) }}">Choose market dates</a>
        <a class="button secondary" href="{{ route('marketplace.public.maker.profile.edit', $maker->id) }}">Edit your maker page</a>
    @endunless
</div>
