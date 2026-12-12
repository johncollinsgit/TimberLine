@php
    $sources = ['website' => 'Use your website', 'csv' => 'Upload a product CSV'];
    if ($site) $sources['everbranch'] = 'Your Everbranch shop';
    foreach ($stores as $connection) $sources['shopify-'.$connection->id] = $connection->payload['domain'];
@endphp
<div class="bring-sources">
    @foreach($sources as $source => $heading)
        <section class="panel">
            <h2>{{ $heading }}</h2>
            <form method="post" action="{{ $base }}/preview" enctype="multipart/form-data" class="stack">
                @csrf
                <input type="hidden" name="revision" value="{{ $revision }}">
                <input type="hidden" name="source" value="{{ Str::before($source,'-') }}">
                @if($source === 'website')
                    <p>We’ll look for public product details on one page. A product link works best.</p>
                    <label>{{ $platform === 'Website' ? 'Shop' : $platform }} address<input type="text" name="website" required inputmode="url" autocapitalize="none" autocomplete="url" maxlength="1800" placeholder="yourshop.com/products" value="{{ old('website', $url) }}"></label>
                    <label class="check"><input type="checkbox" name="permission" value="1" required>I manage this shop and can use its content.</label>
                @elseif($source === 'csv')
                    <p>Try your Shopify, Squarespace, Wix, Square, WooCommerce or Etsy product export. Use retail prices in US dollars.</p>
                    <label>Products only · 4 MB or less<input type="file" name="file" accept=".csv,text/csv" required></label>
                    <a class="text-link" href="{{ $base }}/template.csv">Download a blank template</a>
                    <small>Include a title and price for each option. Add a collection, photo URL and SKU when available. Up to 800 options per file.</small>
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
        </section>
    @endforeach
</div>
<div class="bring-line">
    @unless($site)<a class="text-link" href="/maker/{{ $maker->id }}#connection">{{ $maker->tenant_id ? 'Manage Everbranch' : 'Connect Everbranch' }}</a>@endunless
    @if($maker->status === 'approved')<a class="text-link" href="{{ route('marketplace.public.selected-catalog', $maker->id) }}">Manage Shopify connection</a>@endif
</div>
