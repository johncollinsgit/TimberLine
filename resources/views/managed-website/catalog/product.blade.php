<x-layouts::app.sidebar :title="$product?->title ?? 'Add product'">
<flux:main><div class="eb-product-form mx-auto max-w-[1320px] space-y-3 pb-8">
    @if($site->exists) @include('managed-website.catalog.nav') @endif
    @if(session('status'))<p role="status" class="rounded-lg bg-emerald-50 p-4 text-sm text-emerald-900">{{ session('status') }}</p>@endif
    @if($errors->any())<div role="alert" class="rounded-lg bg-rose-50 p-4 text-sm text-rose-900">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    <header class="flex flex-wrap items-center justify-between gap-3"><div><h1 class="mt-2 text-3xl font-bold">{{ $product?->title ?? 'Add product' }}</h1></div>
        <div class="flex flex-wrap items-center gap-3">
            @if($product && !session('catalog_saved') && $canPreview && $product->status !== 'archived')
                <a class="fb-btn fb-btn-secondary" href="{{ route('managed-website.preview.product', ['tenant'=>$site->tenant->slug,'product'=>$product]) }}">Preview product</a>
            @endif
</div></header>
    @unless($site->exists)
        <p class="text-sm text-emerald-950">Only the title is required for a private draft.</p>
    @endunless
    @if($product && session('catalog_saved') && $canPreview && $product->status !== 'archived')
        <div class="eb-product-saved">
            <a class="fb-btn fb-btn-primary" href="{{ route('managed-website.preview.shop', ['tenant' => $site->tenant->slug]) }}">Preview store</a>
            <a href="{{ route('managed-website.index', ['tenant' => $site->tenant->slug]) }}">Edit website</a>
        </div>
    @endif
    @php
    $variants=old('variants', $product ? $product->variants->map(fn($v)=>['id'=>$v->id,'title'=>$v->title,'sku'=>$v->sku ?? '', 'price'=>number_format($v->price_cents/100,2,'.',''),'compare_at_price'=>$v->compare_at_price_cents===null?'':number_format($v->compare_at_price_cents/100,2,'.',''),'wholesale_price'=>$v->wholesale_price_cents===null?'':number_format($v->wholesale_price_cents/100,2,'.',''),'inventory_quantity'=>$v->inventory_quantity ?? 0,'is_available'=>$v->is_available?'1':'0','shipping_weight'=>$v->shipping_weight_ounces ?? '', 'shipping_weight_unit'=>'oz','shipping_length_inches'=>$v->shipping_length_inches ?? '', 'shipping_width_inches'=>$v->shipping_width_inches ?? '', 'shipping_height_inches'=>$v->shipping_height_inches ?? '', 'shipping_mode'=>data_get($v->options,'shipping_mode','parcel'),'shipping_separately'=>(bool) data_get($v->options,'shipping_separately',false)])->all() : [['id'=>null,'title'=>'Default','sku'=>'','price'=>'0.00','compare_at_price'=>'','wholesale_price'=>'','inventory_quantity'=>0,'is_available'=>'1','shipping_weight'=>'','shipping_weight_unit'=>'oz','shipping_length_inches'=>'','shipping_width_inches'=>'','shipping_height_inches'=>'','shipping_mode'=>'parcel','shipping_separately'=>false]]);
    if(old('variants_json') && is_string(old('variants_json'))) {
        $recovered = json_decode(old('variants_json'), true);
        if(is_array($recovered) && array_is_list($recovered) && count($recovered) <= 100) $variants = $recovered;
    }
    @endphp
    <form id="product-editor" data-catalog-key="{{ auth()->id() }}.{{ $site->tenant_id }}.product" data-record="{{ $product?->id ?? 'new' }}" data-saved="{{ session('catalog_saved') }}" method="POST" enctype="multipart/form-data" action="{{ $product ? route('managed-website.products.update',$product) : route('managed-website.products.store') }}" x-data="{track:{{ old('track_inventory',$product?->track_inventory) ? 'true' : 'false' }}, sizes:'', finishes:'', sharedPrice:'', sharedStock:'', notice:'', expanded:{{ $product || count($variants)>1 ? 'true':'false' }}, productType:{{ Illuminate\Support\Js::from(old('product_type',$product?->product_type ?? 'physical')) }}, variants:{{ Illuminate\Support\Js::from($variants) }}, title:{{ Illuminate\Support\Js::from(old('title',$product?->title ?? '')) }}, handle:{{ Illuminate\Support\Js::from(old('handle',$product?->handle ?? '')) }}, isNew:{{ $product?'false':'true' }} }" class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_310px]">
        @csrf @if($product) @method('PUT') @endif
        @include('managed-website.catalog.recovery')
        <input type="hidden" name="variants_json">
        <input type="hidden" name="catalog_form" value="1"><input type="hidden" name="revision" value="{{ old('revision',data_get($product?->service_details,'catalog_revision',0)) }}">
        <div class="min-w-0 space-y-4">
            <section class="space-y-5 rounded-xl border bg-white p-4 shadow-sm"><label class="block text-sm font-semibold">Title<input required name="title" x-model="title" @input="if(isNew) handle=$event.target.value.toLowerCase().replace(/[^a-z0-9]+/g,'-').slice(0,160).replace(/^-|-$/g,'')" maxlength="190" class="mt-2 block w-full rounded-lg border-zinc-300 text-base" value="{{ old('title',$product?->title) }}"></label><label class="block text-sm font-semibold">Description<textarea name="description" rows="2" maxlength="8000" class="mt-2 block w-full rounded-lg border-zinc-300 text-sm leading-6">{{ old('description',$product?->description) }}</textarea></label></section>
            @php
                $productPhotos = collect(old('retained_media', $product?->media ?? []))->map(fn ($url) => [
                    'url' => $url,
                    'alt' => old('image_alt', data_get($product?->service_details, 'image_alt', '')),
                ])->values()->all();
            @endphp
            <section class="rounded-xl border bg-white p-4 shadow-sm">
                <h2 class="font-bold">Photos</h2><div data-catalog-drop class="mt-3 rounded-xl border border-dashed border-emerald-300 p-4">
                @if(!$site->exists)
                    <label class="block text-sm font-semibold">Drop photos or choose files
                        <input name="images[]" type="file" multiple accept="image/jpeg,image/png,image/webp,image/avif" class="mt-3 block max-w-full text-sm" @change="$refs.gallery.replaceChildren(); Array.from($el.files).slice(0,12).forEach(f=>{const i=document.createElement('img'); i.className='h-20 w-20 rounded-lg object-cover'; i.alt=f.name; i.src=URL.createObjectURL(f); i.onload=()=>URL.revokeObjectURL(i.src); $refs.gallery.appendChild(i)})">
                    </label>
                    <div x-ref="gallery" class="mt-3 flex flex-wrap gap-2"></div>
                    <p class="mt-2 text-xs text-zinc-600">The first photo is your cover.</p>
                @else
                <p class="mb-4 mt-1 text-xs text-zinc-600">Drop photos or choose Upload.</p>
                <x-website-photo-field :value="$productPhotos" :multiple="true" name="retained_media[]" alt-name="image_alt" :photo-library="$photoLibrary ?? []" :related-photos="$relatedPhotos ?? []" />
                @endif
                </div>
                @unless($trialCatalog)
                <details class="mt-4"><summary class="cursor-pointer text-sm text-emerald-800">Advanced image links</summary><label class="mt-2 block text-sm">Additional image URLs<textarea name="image_urls" rows="3" placeholder="One https:// image URL per line" class="mt-2 w-full rounded-lg border-zinc-300 text-sm">{{ old('image_urls') }}</textarea></label></details>
                @endunless
            </section>
            <section class="rounded-xl border bg-white p-4 shadow-sm"><div class="flex flex-wrap items-center justify-between gap-3"><div><h2 class="font-bold">Pricing & variants</h2></div><button type="button" class="fb-btn fb-btn-secondary" data-catalog-change @click="expanded=true; variants.push({id:null,title:'',sku:'',price:'0.00',compare_at_price:'',wholesale_price:'',inventory_quantity:0,is_available:'1',shipping_weight:'',shipping_weight_unit:'oz',shipping_length_inches:'',shipping_width_inches:'',shipping_height_inches:'',shipping_mode:'parcel',shipping_separately:false})" :disabled="variants.length>=100">Add variant</button></div>
                <details class="mt-4 border-y py-3 text-sm">
                    <summary class="cursor-pointer font-semibold text-emerald-800">Create combinations or edit all options</summary>
                    <div class="mt-4 grid gap-3 sm:grid-cols-2">
                        <label>Sizes or styles<input type="text" x-model="sizes" placeholder="Small, Medium, Large" class="mt-1 block w-full rounded-lg border-zinc-300 text-sm"></label>
                        <label>Colors or finishes<input type="text" x-model="finishes" placeholder="Cream, Navy" class="mt-1 block w-full rounded-lg border-zinc-300 text-sm"></label>
                    </div>
                    <p class="my-3 text-xs text-zinc-600">Separate choices with commas. New combinations use the first option’s price and measurements with zero stock. Up to 100 options.</p>
                    <button type="button" data-catalog-change class="fb-btn fb-btn-secondary" @click="window.addCatalogOptions($data)">Generate options</button>
                    <div class="mt-4 flex flex-wrap items-end gap-3">
                        <label>Price for all<input type="number" min="0" step=".01" x-model="sharedPrice" class="mt-1 block w-32 rounded-lg border-zinc-300 text-sm"></label>
                        <label x-show="track">Stock per option<input type="number" min="0" x-model="sharedStock" class="mt-1 block w-32 rounded-lg border-zinc-300 text-sm"></label>
                        <button type="button" data-catalog-change class="fb-btn fb-btn-secondary" @click="if((sharedPrice!=='' || (track && sharedStock!=='')) && confirm('Replace these values for all options?')){variants.forEach(v=>{ if(sharedPrice!=='') v.price=sharedPrice; if(track && sharedStock!=='') v.inventory_quantity=sharedStock });notice='Applied to '+variants.length+' options. Save to confirm.'}">Apply to all</button>
                    </div>
                    <p role="status" x-text="notice" class="mt-2 text-sm text-emerald-900"></p>
                </details>
                <label class="mt-5 flex items-center gap-2 text-sm"><input name="track_inventory" type="hidden" value="0"><input name="track_inventory" x-model="track" type="checkbox" value="1" @checked(old('track_inventory',$product?->track_inventory))> Track inventory</label>
                <button type="button" class="mt-3 text-sm font-semibold text-emerald-800" x-show="!expanded" @click="expanded=true">Show option name, SKU and other prices</button>
                <div class="mt-5 space-y-4"><template x-for="(variant,index) in variants" :key="index"><fieldset class="rounded-lg border bg-zinc-50/50 p-4"><legend class="px-2 text-sm font-semibold" x-text="variant.title || 'New variant'"></legend><input type="hidden" :name="'variants['+index+'][id]'" :value="variant.id || ''"><div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    <label x-show="expanded" class="text-xs font-semibold">Variant name<input required :name="'variants['+index+'][title]'" x-model="variant.title" class="mt-1 block w-full rounded-md border-zinc-300 text-sm" placeholder="e.g. Natural / Large"></label>
                    <label x-show="expanded" class="text-xs font-semibold">SKU<input :name="'variants['+index+'][sku]'" x-model="variant.sku" class="mt-1 block w-full rounded-md border-zinc-300 text-sm"></label>
                    <label x-show="expanded" class="text-xs font-semibold">Availability<select :name="'variants['+index+'][is_available]'" x-model="variant.is_available" class="mt-1 block w-full rounded-md border-zinc-300 text-sm"><option value="1">Available</option><option value="0">Unavailable</option></select></label>
                    <label class="text-xs font-semibold">Price ($)<input required type="number" min="0" step="0.01" :name="'variants['+index+'][price]'" x-model="variant.price" class="mt-1 block w-full rounded-md border-zinc-300 text-sm"></label>
                    <label x-show="expanded" class="text-xs font-semibold">Compare-at price ($)<input type="number" min="0" step="0.01" :name="'variants['+index+'][compare_at_price]'" x-model="variant.compare_at_price" class="mt-1 block w-full rounded-md border-zinc-300 text-sm"></label>
                    <label x-show="expanded" class="text-xs font-semibold">Wholesale price ($)<input type="number" min="0" step="0.01" :name="'variants['+index+'][wholesale_price]'" x-model="variant.wholesale_price" class="mt-1 block w-full rounded-md border-zinc-300 text-sm"></label>
                    <label x-show="track" class="text-xs font-semibold">Quantity in stock<input type="number" min="0" :name="'variants['+index+'][inventory_quantity]'" x-model="variant.inventory_quantity" class="mt-1 block w-full rounded-md border-zinc-300 text-sm"></label>
                    <details x-show="productType === 'physical'" class="sm:col-span-2 xl:col-span-3"><summary class="mb-3 cursor-pointer text-sm font-semibold text-emerald-800">Shipping weight and package size</summary><div class="grid gap-3 sm:grid-cols-2"><label class="text-xs font-semibold">Shipping weight per item<input type="number" min="0.0001" step="any" inputmode="decimal" :name="'variants['+index+'][shipping_weight]'" x-model="variant.shipping_weight" class="mt-1 block w-full rounded-md border-zinc-300 text-sm"></label><label class="text-xs font-semibold">Weight unit<select :name="'variants['+index+'][shipping_weight_unit]'" x-model="variant.shipping_weight_unit" class="mt-1 block w-full rounded-md border-zinc-300 text-sm"><option value="oz">Ounces</option><option value="lb">Pounds</option><option value="g">Grams</option></select></label></div><label class="mt-3 block text-xs font-semibold">Delivery type<select :name="'variants['+index+'][shipping_mode]'" x-model="variant.shipping_mode" class="mt-1 block w-full rounded-md border-zinc-300 text-sm"><option value="parcel">Parcel shipping</option><option value="ltl">Freight · arrange with customer</option></select></label><p class="mt-2 text-xs text-zinc-500">Include the item's retail packaging. Weights are saved in whole ounces, rounded up.</p><div class="mt-4 grid gap-3 sm:grid-cols-3">@foreach(['length' => 'Length', 'width' => 'Width', 'height' => 'Height'] as $axis => $label)<label class="text-xs font-semibold">{{ $label }} per item (in)<input type="number" min="1" max="1000" step="1" :name="'variants['+index+'][shipping_{{ $axis }}_inches]'" x-model="variant.shipping_{{ $axis }}_inches" class="mt-1 block w-full rounded-md border-zinc-300 text-sm"></label>@endforeach</div><p class="mt-2 text-xs text-zinc-500">Measure the item with its protective packaging. If dimensions are missing, shipping needs a merchant-tested package capacity for this variant.</p><label class="mt-3 flex items-center gap-2 text-xs font-semibold"><input type="hidden" :name="'variants['+index+'][shipping_separately]'" value="0"><input type="checkbox" :name="'variants['+index+'][shipping_separately]'" x-model="variant.shipping_separately" value="1"> Must ship on its own</label><p x-show="variant.is_available == 1 &amp;&amp; !(Number(variant.shipping_weight) > 0)" role="status" class="mt-2 rounded-lg bg-amber-50 p-3 text-sm text-amber-900">Shipping weight missing. Add a weight before this variant can ship. You can still save the product.</p></details>
                </div><button type="button" x-show="!variant.id && variants.length>1" data-catalog-change @click="variants.splice(index,1)" class="mt-3 text-xs text-rose-700">Remove new variant</button></fieldset></template></div>
            </section>
            <details class="rounded-xl border bg-white p-4 shadow-sm"><summary class="font-bold">Product details</summary><label class="block text-sm font-semibold">Features<textarea name="details" rows="4" class="mt-2 block w-full rounded-lg border-zinc-300 text-sm" placeholder="One feature or detail per line">{{ old('details',data_get($product?->service_details,'details')) }}</textarea></label></details>
            <details class="space-y-4 rounded-xl border bg-white p-4 shadow-sm"><summary class="cursor-pointer font-bold">Search listing and address</summary><label class="block text-sm font-semibold">URL handle<input name="handle" x-model="handle" @input="isNew=false" maxlength="160" pattern="[a-z0-9]+(-[a-z0-9]+)*" class="mt-2 block w-full rounded-lg border-zinc-300 text-sm"></label><label class="block text-sm font-semibold">Search title<input name="seo_title" value="{{ old('seo_title',data_get($product?->seo,'title')) }}" maxlength="190" class="mt-2 block w-full rounded-lg border-zinc-300 text-sm"></label><label class="block text-sm font-semibold">Search description<textarea name="seo_description" maxlength="320" rows="3" class="mt-2 block w-full rounded-lg border-zinc-300 text-sm">{{ old('seo_description',data_get($product?->seo,'description')) }}</textarea></label></details>
        </div>
        <aside class="min-w-0 space-y-4">
            @if($trialCatalog || !$site->exists)
                <input type="hidden" name="status" value="draft">
            @else
            <section class="space-y-4 rounded-xl border bg-white p-5 shadow-sm"><label class="block text-sm font-semibold">Status<select name="status" class="mt-2 block w-full rounded-lg border-zinc-300 text-sm">@foreach(['draft'=>'Draft','active'=>'Active','archived'=>'Archived'] as $key=>$label)<option value="{{ $key }}" @selected(old('status',$product?->status ?? 'draft')===$key)>{{ $label }}</option>@endforeach</select></label><p class="text-xs leading-5 text-zinc-500">Active products appear in your catalog. Draft and archived products stay off the storefront. Saving an active product updates it without publishing website pages.</p>
                @if($product?->status==='archived')<p class="text-sm text-amber-800">Choose Draft to restore. Mark options available before activating again.</p>@endif
            </section>
            @endif
            <details class="space-y-4 rounded-xl border bg-white p-4 shadow-sm" @if($errors->hasAny(['product_type','category','vendor','tags'])) open @endif><summary class="font-bold">Organization</summary><label class="block text-sm font-semibold">Sell as<select name="product_type" x-model="productType" class="mt-2 block w-full rounded-lg border-zinc-300 text-sm">@foreach(['physical'=>'Physical product','service'=>'Fixed-price service','quote'=>'Quote request'] as $key=>$label)<option value="{{ $key }}" @selected(old('product_type',$product?->product_type ?? 'physical')===$key)>{{ $label }}</option>@endforeach</select></label>
            @foreach(['category'=>'Category','vendor'=>'Vendor','tags'=>'Tags'] as $key=>$label)<label class="block text-sm font-semibold">{{ $label }}<input name="{{ $key }}" value="{{ old($key,data_get($product?->service_details,$key)) }}" class="mt-2 block w-full rounded-lg border-zinc-300 text-sm"></label>@endforeach
            </details>
            <section class="rounded-xl border bg-white p-5 shadow-sm"><div class="flex items-center justify-between"><h2 class="font-bold">Collections</h2>@if($site->exists)<a href="{{ route('managed-website.collections.index') }}" class="text-xs text-emerald-800">Manage</a>@endif</div><div class="mt-4 space-y-3">@forelse($collections as $collection)<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="collection_ids[]" @disabled(data_get($collection->seo,'membership_rule')) value="{{ $collection->id }}" @checked(in_array($collection->id,old('collection_ids',$product?->collections->pluck('id')->all() ?? [])))>{{ $collection->title }}<span class="text-xs text-zinc-400">{{ data_get($collection->seo,'membership_rule') ? 'Automatic' : ($collection->status==='active'?'':$collection->status) }}</span></label>@empty<p class="text-sm text-zinc-500">Create a collection to organize related products.</p>@endforelse</div></section>
        </aside>
        <footer class="sticky bottom-0 flex justify-end border-t bg-white py-3 lg:col-span-2"><button class="fb-btn fb-btn-primary w-full sm:w-auto">{{ $trialCatalog || !$site->exists ? 'Save private draft' : 'Save product' }}</button></footer>
    </form>
    <script src="{{ asset('js/website-catalog.js') }}"></script>
    @if($product)
        <form method="POST" action="{{ route('managed-website.products.duplicate',$product) }}">@csrf <button class="fb-btn fb-btn-secondary">Duplicate as draft</button></form>
    @endif
    @if(!$trialCatalog && $product && $product->status!=='archived')<form method="POST" action="{{ route('managed-website.products.destroy',$product) }}">@csrf @method('DELETE')<button onclick="return confirm('Archive this product and turn off every option? Previous orders are retained.')" class="text-sm font-semibold text-rose-700">Archive product</button></form>@endif
</div></flux:main>
</x-layouts::app.sidebar>
