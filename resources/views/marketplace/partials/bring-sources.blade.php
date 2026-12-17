@php
    $sources = ['website' => 'Use your website', 'csv' => 'Upload a product CSV'];
    if ($site) $sources['everbranch'] = 'Your Everbranch shop';
    $connected = [];
    foreach ($stores as $connection) $connected['shopify-'.$connection->id] = $connection->payload['domain'];
    $sources = $connected + $sources;
    $preferred = 'shopify-'.request()->integer('store');
    $default = isset($connected[$preferred]) ? $preferred : array_key_first($sources);
    $open = old('source') === 'shopify' && is_scalar(old('store')) ? 'shopify-'.old('store') : old('source', $default);
@endphp
<div class="bring-sources">
    @foreach($sources as $source => $heading)
        <details class="panel" @if($open === $source) open @endif>
            <summary>{{ $heading }}</summary>
            <form method="post" action="{{ $base }}/preview" enctype="multipart/form-data" class="stack">
                @csrf
                <input type="hidden" name="revision" value="{{ $revision }}">
                <input type="hidden" name="source" value="{{ Str::before($source,'-') }}">
                @if($source === 'website')
                    <p>Paste a product or collection link. We’ll check that page for items priced in USD.</p>
                    <label>{{ $platform === 'Website' ? 'Shop' : $platform }} address<input type="text" name="website" required inputmode="url" autocapitalize="none" autocomplete="url" maxlength="1800" placeholder="yourshop.com/products" value="{{ is_string(old('website', $url)) ? old('website', $url) : $url }}"></label>
                    <label class="check"><input type="checkbox" name="permission" value="1" required>I manage this shop and can use its content.</label>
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
                    <a class="text-link" href="{{ $base }}/template.csv">Download a blank template</a>
                    <small>Include a title and price for each option. Keep Variant Grams from Shopify, or add Weight (oz), Length (in), Width (in) and Height (in) per option. You can review each measurement before shipping. Up to 800 options per file.</small>
                    <label class="check"><input type="checkbox" name="permission" value="1" required>I can use this catalog. It contains no customer or order details.</label>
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
                @if($draft)<label class="check"><input type="checkbox" name="replace" value="1" required>Replace my saved preview with this one.</label>@endif
                <button class="button {{ $source === 'website' ? '' : 'secondary' }}">{{ $source === 'website' ? 'Preview this page' : 'Browse products' }}</button>
            </form>
        </details>
    @endforeach
</div>
<div class="bring-line">
    @unless($site)<a class="text-link" href="/maker/{{ $maker->id }}?tab=connection">{{ $maker->tenant_id ? 'Manage Everbranch' : 'Connect Everbranch' }}</a>@endunless
    @if($maker->status === 'approved')<a class="text-link" href="{{ route('marketplace.public.selected-catalog', $maker->id) }}">Manage Shopify connection</a>@endif
</div>
