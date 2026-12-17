<x-layouts::app.sidebar title="Inventory">
<flux:main>
<div class="eb-catalog mx-auto max-w-5xl space-y-4 pb-12">
    @include('managed-website.catalog.nav')
    <header class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-3xl font-bold">Inventory</h1>
        <a class="fb-btn fb-btn-secondary" href="{{ route('managed-website.products.index', ['tenant'=>$site->tenant->slug]) }}">Back to products</a>
    </header>
    @if(session('status'))<p role="status" class="rounded-lg bg-emerald-50 p-3 text-sm text-emerald-900">{{ session('status') }}</p>@endif
    @if($errors->any())<p role="alert" class="rounded-lg bg-rose-50 p-3 text-sm text-rose-900">{{ $errors->first() }}</p>@endif
    <form method="GET" class="eb-inventory-form">
        <input type="hidden" name="tenant" value="{{ $site->tenant->slug }}">
        <label>Search inventory
            <input type="search" name="q" placeholder="Product, option or SKU" value="{{ $filters['q'] ?? '' }}" maxlength="190">
        </label>
        <label>Stock
            <select name="stock">
                @foreach(['all'=>'All tracked options','out'=>'None available','low'=>'1–5 available','reserved'=>'Reserved for checkout'] as $key => $label)
                    <option value="{{ $key }}" @selected(($filters['stock'] ?? 'all') === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <button class="fb-btn fb-btn-secondary">Filter</button>
    </form>
    <section aria-label="Tracked inventory" class="divide-y rounded-xl border bg-white">
        @forelse($variants as $variant)
            @php
                $product = $variant->product;
                $available = max(0, (int) $variant->inventory_quantity - (int) $variant->reserved);
            @endphp
            <article class="p-4" aria-label="{{ $product->title }} {{ $variant->title }}">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="min-w-0">
                        <a class="font-semibold text-emerald-900 underline" href="{{ route('managed-website.products.edit',['tenant'=>$site->tenant->slug,'product'=>$product]) }}">{{ $product->title }}</a>
                        <p class="text-sm">{{ $variant->title }} @if($variant->sku) · {{ $variant->sku }} @endif</p>
                        @if($product->status !== 'active' || !$variant->is_available)
                            <span class="text-xs font-semibold text-amber-900">{{ $product->status === 'draft' ? 'Draft' : 'Unavailable for sale' }}</span>
                        @endif
                    </div>
                    <dl class="flex gap-6 text-sm">
                        <div><dt>On hand</dt><dd class="text-lg font-semibold">{{ number_format($variant->inventory_quantity ?? 0) }}</dd></div>
                        <div><dt>Reserved</dt><dd class="text-lg font-semibold">{{ number_format($variant->reserved) }}</dd></div>
                        <div><dt>Available</dt><dd class="text-lg font-bold {{ $available ? 'text-emerald-900' : 'text-rose-800' }}">{{ number_format($available) }}</dd></div>
                    </dl>
                </div>
                <details class="mt-2">
                    <summary class="cursor-pointer font-semibold text-emerald-900">Adjust stock &amp; view history</summary>
                    <form method="POST" action="{{ route('managed-website.products.inventory.adjust',['tenant'=>$site->tenant->slug]) }}" class="eb-inventory-form mt-3" x-data="{reason:'stock_received',quantity:''}">
                        @csrf
                        <input type="hidden" name="product_id" value="{{ $product->id }}">
                        <input type="hidden" name="variant_id" value="{{ $variant->id }}">
                        <input type="hidden" name="revision" value="{{ data_get($product->service_details, 'catalog_revision', 0) }}">
                        <input type="hidden" name="on_hand" value="{{ (int) $variant->inventory_quantity }}">
                        <label>Action
                            <select name="reason" x-model="reason">
                                <option value="stock_received">Receive stock</option>
                                <option value="stock_count">Set total on hand</option>
                                <option value="damaged">Remove damaged stock</option>
                            </select>
                        </label>
                        <label>Units<input type="number" name="quantity" required inputmode="numeric" min="0" max="1000000" step="1" x-model="quantity"></label>
                        <button class="fb-btn fb-btn-primary" x-text="quantity === '' ? 'Save adjustment' : 'Set on hand to ' + (reason === 'stock_count' ? Number(quantity) : {{ (int) $variant->inventory_quantity }} + Number(quantity) * (reason === 'damaged' ? -1 : 1))">Save adjustment</button>
                    </form>
                    <h3 class="mt-4 text-sm font-semibold">Latest changes</h3>
                    <ul class="text-sm">
                    @forelse($variant->movements as $movement)
                        <li class="flex flex-wrap items-center justify-between gap-2 border-t py-2">
                            <span>{{ str($movement->reason)->headline() }} · <time datetime="{{ $movement->created_at->toIso8601String() }}">{{ $movement->created_at->utc()->format('M j, Y H:i') }} UTC</time></span>
                            <strong>{{ $movement->quantity_delta > 0 ? '+' : '' }}{{ $movement->quantity_delta }}</strong>
                        </li>
                    @empty
                        <li>No changes recorded yet.</li>
                    @endforelse
                    </ul>
                </details>
            </article>
        @empty
            <p class="p-5">{{ filled($filters['q'] ?? '') || ($filters['stock'] ?? 'all') !== 'all' ? 'No options match your filters.' : 'Turn on Track inventory in a product to manage its stock here.' }}</p>
        @endforelse
    </section>
    {{ $variants->links() }}
</div>
</flux:main>
</x-layouts::app.sidebar>
