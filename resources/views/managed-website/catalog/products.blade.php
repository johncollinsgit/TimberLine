<x-layouts::app.sidebar title="Products">
<flux:main><div class="eb-catalog mx-auto max-w-[1440px] space-y-5 pb-12">
    @include('managed-website.catalog.nav')
    @if(session('status'))<p role="status" class="rounded-lg bg-emerald-50 p-4 text-sm text-emerald-900">{{ session('status') }}</p>@endif
    @php($scope = ['tenant' => $site->tenant->slug])
    <header class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-3xl font-bold">Products</h1>
        @if($canEdit)<a class="fb-btn fb-btn-primary" href="{{ route('managed-website.products.create', $scope) }}">Add product</a>@endif
    </header>
    @if($errors->any())<p role="alert" class="rounded-xl bg-rose-50 p-4 text-sm text-rose-900">{{ $errors->first() }}</p>@endif
    @unless($trialCatalog)
    <div class="eb-catalog-tools">
        @if($canEdit && $nativeCatalog)<a class="fb-btn fb-btn-secondary" href="{{ route('managed-website.products.inventory', $scope) }}">Inventory</a>@endif
        <details @if($errors->has('catalog')) open @endif>
            <summary class="fb-btn fb-btn-secondary">More options</summary>
            <div class="flex flex-wrap items-center gap-2">
                <a class="fb-btn fb-btn-secondary" href="{{ route('managed-website.products.export', $scope) }}">Export CSV</a>
                @if($canEdit)<a class="fb-btn fb-btn-secondary" href="{{ route('managed-website.commerce.shipping', $scope) }}">Pickup &amp; shipping</a>@endif
            </div>
            @if($canImport)
            <h2 class="mt-4 font-semibold">Import CSV</h2>
            <p class="my-3 text-sm text-zinc-600">Use title and retail_price, one row per variant. Export first to keep variant IDs and original_quantity for stock checks. Limit 1,000 rows.</p>
            <form action="{{ route('managed-website.products.import', $scope) }}" method="POST" enctype="multipart/form-data" class="flex flex-wrap items-center gap-3"
                x-data="{ready:false,busy:false,note:''}" @submit="if(!ready){$event.preventDefault(); if(busy) return; const body=new FormData($el); busy=true; fetch('{{ route('managed-website.products.import.preview', $scope) }}',{method:'POST',body,headers:{Accept:'application/json'}}).then(async r=>{const d=await r.json(); if(!r.ok) throw new Error(d.message); ready=d.created+d.updated>0; note=d.created+' new, '+d.updated+' updated, '+d.active+' affecting active products. Review before applying.'}).catch(e=>note=e.message || 'Could not preview. Try again.').finally(()=>busy=false)}">
                @csrf
                <input required type="file" :disabled="busy" name="catalog" aria-label="Product CSV" accept=".csv,text/csv" @change="ready=false;note=''" class="max-w-full text-sm">
                <button class="fb-btn fb-btn-secondary" :disabled="busy" x-text="busy?'Checking…':ready?'Apply import':'Preview import'">Preview import</button>
                <span role="status" class="text-sm" x-text="note"></span>
            </form>
            @endif
        </details>
    </div>
    @endunless
    @if(!$trialCatalog && $missingWeightProductCount > 0)
        <div role="status" class="flex items-center justify-between gap-2 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-950">
            <a class="font-semibold underline" href="{{ route('managed-website.products.index', $scope + ['status'=>'all','shipping'=>'missing_weight']) }}">{{ $missingWeightProductCount }} {{ str('product')->plural($missingWeightProductCount) }} {{ $missingWeightProductCount === 1 ? 'needs a shipping weight' : 'need shipping weights' }}.</a>
            @if($canEdit)<a class="fb-btn fb-btn-secondary shrink-0" href="{{ route('managed-website.products.shipping-weights', $scope) }}">Add weights</a>@endif
        </div>
    @endif
    <section class="overflow-hidden rounded-xl border border-zinc-200 bg-white shadow-sm">
        <div class="eb-catalog-tabs flex flex-wrap gap-2 border-b px-4 py-3">@foreach(['active'=>'Active','draft'=>'Draft','archived'=>'Archived','all'=>'All'] as $key=>$label)<a class="rounded-lg px-3 py-2 text-sm {{ $status===$key ? 'bg-zinc-100 font-bold' : 'text-zinc-500' }}" href="{{ route('managed-website.products.index',$scope + ['status'=>$key]) }}">{{ $label }} <span class="ml-1 text-xs text-zinc-500">{{ $key==='all' ? $counts->sum() : ($counts[$key] ?? 0) }}</span></a>@endforeach</div>
        <form method="GET" class="eb-catalog-filters border-b bg-zinc-50/50 p-3">
            <input type="hidden" name="tenant" value="{{ $site->tenant->slug }}">
            <input type="hidden" name="status" value="{{ $status }}">
            <div class="flex items-center gap-2">
                <input aria-label="Search products" name="q" type="search" value="{{ $filters['q'] ?? '' }}" placeholder="Title or SKU" class="w-full rounded-lg border-zinc-300 text-sm">
                <button class="fb-btn fb-btn-secondary">Search</button>
            </div>
            <details @if(!empty($filters['collection']) || ($filters['sort'] ?? 'title') !== 'title' || ($filters['shipping'] ?? '') === 'missing_weight') open @endif>
                <summary class="cursor-pointer text-sm font-semibold">Sort and filter</summary>
                <div class="eb-filter-options">
                    <label class="text-xs font-semibold text-zinc-600">Collection<select name="collection" class="mt-1 block rounded-lg border-zinc-300 text-sm"><option value="">All collections</option>@foreach($collections as $collection)<option value="{{ $collection->id }}" @selected(($filters['collection'] ?? '')==$collection->id)>{{ $collection->title }}</option>@endforeach</select></label><label class="text-xs font-semibold text-zinc-600">Sort<select name="sort" class="mt-1 block rounded-lg border-zinc-300 text-sm">@foreach(['title'=>'Title A–Z','newest'=>'Newest','updated'=>'Recently updated',...(($canSeeSaves ?? false) ? ['saved'=>'Most wishlisted'] : [])] as $key=>$label)<option value="{{ $key }}" @selected(($filters['sort'] ?? 'title')===$key)>{{ $label }}</option>@endforeach</select></label><label class="text-xs font-semibold text-zinc-600">Shipping<select name="shipping" class="mt-1 block rounded-lg border-zinc-300 text-sm"><option value="">All products</option><option value="missing_weight" @selected(($filters['shipping'] ?? '') === 'missing_weight')>Missing weights</option></select></label>
                    <button class="fb-btn fb-btn-secondary">Apply filters</button>
                </div>
            </details>
        </form>
        @php($allowBulk = $canEdit && !$trialCatalog && $nativeCatalog && $products->count())
        @if($allowBulk)
        <form id="catalog-bulk" method="POST" action="{{ route('managed-website.products.bulk', $scope) }}" x-data="{change:'draft'}" class="flex flex-wrap items-center gap-3 border-b p-4 text-sm" onsubmit="return confirm('Apply to all selected products? Active products change on the storefront immediately. Archiving turns off all options.')">
            @csrf
            <label>With selected <select name="change" x-model="change" class="ml-1 rounded-lg border-zinc-300 text-sm">
                <option value="draft">Move to drafts</option><option value="collection">Add to collection</option><option value="price">Set all variant prices</option><option value="archived">Archive</option>
            </select></label>
            <input x-show="change==='price'" :disabled="change!=='price'" required type="number" aria-label="New price for every option" min="0" step=".01" name="new_price" placeholder="Price ($)" class="w-32 rounded-lg border-zinc-300 text-sm">
            <select x-show="change==='collection'" :disabled="change!=='collection'" required aria-label="Collection" name="collection_id" class="rounded-lg border-zinc-300 text-sm">
                <option value="">Choose collection</option>
                @foreach($collections as $group) @unless(data_get($group->seo,'membership_rule'))<option value="{{ $group->id }}">{{ $group->title }}</option>@endunless @endforeach
            </select>
            <button class="fb-btn fb-btn-secondary">Apply</button>
        </form>
        @endif
        <div class="overflow-x-auto"><table class="eb-catalog-table min-w-full text-left text-sm"><thead class="border-b bg-zinc-50 text-xs text-zinc-500"><tr>@if($allowBulk)<th class="pl-4"><label class="flex min-h-11 items-center gap-2"><input data-bulk-all aria-label="Select this page" type="checkbox" onchange="document.querySelectorAll('[data-bulk-product]').forEach(el=>el.checked=this.checked)"><span class="hidden">Select this page</span></label></th>@endif<th class="px-5 py-3">Product</th><th class="px-5 py-3">Status</th><th class="px-5 py-3">Inventory</th><th class="px-5 py-3">Collections</th><th class="px-5 py-3 text-right">Price</th><th class="px-5 py-3"></th></tr></thead><tbody class="divide-y divide-zinc-100">
        @forelse($products as $product)
        <tr class="hover:bg-zinc-50">@if($allowBulk)<td class="pl-4"><input form="catalog-bulk" data-bulk-product type="checkbox" aria-label="Select {{ $product->title }}" name="ids[]" value="{{ $product->id }}" onchange="const all=document.querySelector('[data-bulk-all]'); const checked=document.querySelectorAll('[data-bulk-product]:checked').length; all.checked=checked===document.querySelectorAll('[data-bulk-product]').length; all.indeterminate=checked>0&&!all.checked"><input form="catalog-bulk" type="hidden" name="revision[{{ $product->id }}]" value="{{ data_get($product->service_details,'catalog_revision',0) }}"></td>@endif<td class="px-5 py-4"><a href="{{ $canEdit ? route('managed-website.products.edit',$product) : ($canPreview && $product->status !== 'archived' ? route('managed-website.preview.product',['tenant'=>$site->tenant->slug,'product'=>$product]) : route('managed-website.index')) }}" class="flex items-center gap-4"><div class="flex h-16 w-16 shrink-0 items-center justify-center overflow-hidden rounded-lg border bg-zinc-50 text-xs text-zinc-400">@if(data_get($product->media,'0'))<img src="{{ $product->media[0] }}" alt="{{ $product->title }}" onerror="this.hidden=true;this.parentElement.textContent='No image'" class="h-full w-full object-cover" loading="lazy">@else<span class="text-center text-xs text-zinc-400">No image</span>@endif</div><div><span class="font-semibold text-zinc-900">{{ $product->title }}</span><span class="mt-1 block text-xs text-zinc-500">{{ str($product->product_type)->headline() }} · {{ $product->variants->count() }} {{ str('variant')->plural($product->variants->count()) }}</span>@if(($canSeeSaves ?? false) && $product->product_type === 'physical' && $product->wishlist_count > 0)<span class="mt-1 block text-xs font-medium text-emerald-800">{{ number_format($product->wishlist_count) }} {{ str('wishlist save')->plural($product->wishlist_count) }}</span>@endif@if(!$trialCatalog && $product->product_type === 'physical' && $product->status !== 'archived' && $product->variants->contains(fn ($variant) => $variant->is_available && (int) $variant->shipping_weight_ounces <= 0))<span class="mt-1 block text-xs font-medium text-amber-800">Shipping weight missing</span>@endif</div></a></td><td class="px-5 py-4"><x-ui.status-badge :tone="$product->status==='active'?'success':'neutral'">{{ ucfirst($product->status) }}</x-ui.status-badge></td><td class="px-5 py-4 text-zinc-600">{{ $product->track_inventory ? $product->variants->sum('inventory_quantity').' in stock' : 'Not tracked' }}</td><td class="px-5 py-4 text-zinc-600">{{ $product->collections->pluck('title')->join(', ') ?: '—' }}</td><td class="px-5 py-4 text-right font-medium">${{ number_format(($product->variants->min('price_cents') ?? 0)/100,2) }}@if($product->variants->min('price_cents')!==$product->variants->max('price_cents'))–${{ number_format($product->variants->max('price_cents')/100,2) }}@endif</td><td class="px-5 py-4 text-right">@if($canEdit)<a href="{{ route('managed-website.products.edit',$product) }}" class="font-semibold text-emerald-800">{{ $product->status === 'archived' ? 'Review & restore' : 'Edit' }}</a>@endif</td></tr>
        @empty<tr><td colspan="6" class="p-14 text-center"><h2 class="font-semibold">No products in this view</h2><p class="mt-2 text-sm text-zinc-500">{{ $canEdit ? 'Try another filter or add your first product.' : 'Try another filter.' }}</p></td></tr>@endforelse
        </tbody></table></div>@if($products->hasPages())<div class="border-t p-4">{{ $products->links() }}</div>@endif
    </section>
</div></flux:main>
</x-layouts::app.sidebar>
