<x-layouts::app.sidebar :title="$collection?->title ?? 'Create collection'">
<flux:main><div class="eb-catalog mx-auto max-w-6xl space-y-4 pb-10">
    @include('managed-website.catalog.nav')
    @if(session('status'))<p role="status" class="rounded-lg bg-emerald-50 p-3 text-sm text-emerald-900">{{ session('status') }}</p>@endif
    @foreach(collect($errors->getMessages())->except('handle')->flatten() as $error)
        <p role="alert" class="rounded-lg bg-rose-50 p-3 text-sm text-rose-900">{{ $error }}</p>
    @endforeach
    <header class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-bold">{{ $collection?->title ?? 'Create collection' }}</h1>
        @if($canPreview && $collection && $collection->status!=='archived')
            <a class="fb-btn fb-btn-secondary" href="{{ route('managed-website.preview.shop',['tenant'=>$site->tenant->slug,'collection'=>$collection->handle]) }}">Preview collection</a>
        @endif
    </header>
    @php
        $form = [
            'picked' => $selected,
            'choices' => $choices,
            'searchUrl' => route('managed-website.collections.create', ['tenant' => $site->tenant_id, 'picker' => 1], false),
            'membership'=>old('membership',data_get($collection?->seo,'membership_rule.field','manual')),
            'match'=>old('match',data_get($collection?->seo,'membership_rule.value','')),
        ];
    @endphp
    <form id="collection-editor" method="POST" data-catalog-key="{{ auth()->id() }}.{{ $site->tenant_id }}.collection" data-record="{{ $collection?->id ?? 'new' }}" data-saved="{{ session('catalog_saved') }}"
        action="{{ $collection ? route('managed-website.collections.update',$collection) : route('managed-website.collections.store') }}"
        class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_300px]" x-data="createCollectionPicker({{ Illuminate\Support\Js::from($form) }})">
        @csrf @if($collection) @method('PUT') @endif
        <input type="hidden" name="revision" value="{{ old('revision',data_get($collection?->seo,'catalog_revision',0)) }}">
        @include('managed-website.catalog.recovery')
        <div class="min-w-0 space-y-4">
            <section class="space-y-4 rounded-xl border bg-white p-4">
                <label class="block text-sm font-semibold">Title
                    <input name="title" required value="{{ old('title',$collection?->title) }}" maxlength="190" class="mt-1 block w-full rounded-lg border-zinc-300 text-base">
                </label>
                @include('managed-website.catalog.address', ['label' => 'Collection', 'record' => $collection, 'path' => '/shop?collection='])
                <label class="block text-sm font-semibold">Description
                    <textarea name="description" rows="3" maxlength="8000" class="mt-1 block w-full rounded-lg border-zinc-300">{{ old('description',$collection?->description) }}</textarea>
                </label>
            </section>
            <section class="rounded-xl border bg-white p-4">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-bold">Products <span class="text-zinc-500" x-text="membership==='manual' ? selected.length : (pending || failed ? '' : total)"></span></h2>
                    <select name="membership" x-model="membership" aria-label="Collection membership" class="max-w-full rounded-lg border-zinc-300 text-sm">
                        <option value="manual" @disabled($manualLimitExceeded)>Choose manually</option>
                        <option value="tags">Match a tag</option>
                        <option value="category">Match a category</option>
                        <option value="vendor">Match a vendor</option>
                    </select>
                </div>
                @if($manualLimitExceeded)
                    <p class="mb-3 text-sm text-amber-900">Manual selection supports up to 500 products. Narrow the collection first.</p>
                @endif
                <label x-show="membership!=='manual'" class="mb-3 block text-sm">Include products matching this value
                    <input name="match" x-model="match" :required="membership!=='manual'" maxlength="190" class="mt-1 w-full rounded-lg border-zinc-300">
                </label>
                <div x-show="membership==='manual' && selected.length>1" class="flex flex-wrap items-center gap-2 text-sm">
                    <span>Drag to reorder or use Move up and Move down.</span>
                    <button type="button" data-catalog-change class="fb-btn fb-btn-secondary" @click="selected=displayed.slice().sort((a,b)=>a.title.localeCompare(b.title)).map(p=>p.id)">Sort A–Z</button>
                </div>
                <input type="hidden" name="manual_selection" value="1" :disabled="membership!=='manual'">
                <div class="max-h-80 overflow-y-auto">
                <template x-for="(item,i) in displayed" :key="item.id">
                    <div class="flex flex-wrap items-center gap-2 border-b py-2 text-sm" :draggable="membership==='manual'"
                        @dragstart="moving=i" @dragover.prevent @drop.prevent="move(moving,i)" @dragend="moving=null">
                        <input type="hidden" name="product_ids[]" :value="item.id" :disabled="membership!=='manual'">
                        <span class="grow font-medium" x-text="item.title"></span><small x-text="item.status"></small>
                        <div class="flex gap-1" x-show="membership==='manual'">
                            <button type="button" class="min-h-11 rounded-lg px-2 text-emerald-800 disabled:opacity-40" @click="move(i,i-1)" :disabled="i===0">Move up</button>
                            <button type="button" class="min-h-11 rounded-lg px-2 text-emerald-800 disabled:opacity-40" @click="move(i,i+1)" :disabled="i===selected.length-1">Move down</button>
                            <button type="button" data-catalog-change class="min-h-11 rounded-lg px-2 text-rose-700" @click="selected.splice(i,1)">Remove</button>
                        </div>
                    </div>
                </template>
                </div>
                <div x-show="membership==='manual'">
                    <input type="search" x-model="filter" maxlength="190" @keydown.enter.prevent="load(1)" placeholder="Find a product by title or SKU" aria-label="Find a product" class="my-3 w-full rounded-lg border-zinc-300">
                    <p x-show="selected.length>=500" class="mb-2 text-sm text-amber-900">500 products selected. Remove one before adding another.</p>
                    <div x-ref="results" class="max-h-80 divide-y overflow-y-auto">
                        <template x-for="item in choices" :key="item.id">
                            <button type="button" data-catalog-change @click="add(item)" :disabled="selected.length>=500" class="flex min-h-12 w-full items-center gap-3 py-2 text-left text-sm">
                                <template x-if="item.image"><img :src="item.image" x-on:error="$el.hidden=true" alt="" class="h-10 w-10 rounded-lg object-cover"></template>
                                <span class="grow" x-text="item.title"></span><small x-text="item.status"></small><strong class="text-emerald-800">Add</strong>
                            </button>
                        </template>
                        <p x-show="!pending && !failed && !choices.length && items.length" class="text-sm text-zinc-600">All products on this page are selected.</p>
                    </div>
                    <noscript>Enable JavaScript to manage products. @foreach($selected as $item){{ $item['title'] }} @endforeach</noscript>
                </div>
                <div role="status" class="text-sm text-zinc-600">
                    <p x-show="pending">Finding products…</p>
                    <p x-show="!pending && !failed && !total && (membership==='manual' || match)">No matching products.</p>
                    <p x-show="failed">Couldn't load products. <button type="button" class="min-h-11 font-semibold text-emerald-800" @click="load(page)">Try again</button></p>
                </div>
                <div x-show="!pending && !failed && pages>1" class="mt-2 flex flex-wrap items-center justify-between gap-2 text-sm">
                    <button type="button" class="min-h-11 px-2 font-semibold text-emerald-800 disabled:opacity-40" :disabled="page<=1" @click="load(page-1)">Previous</button>
                    <span x-text="page + ' / ' + pages"></span>
                    <button type="button" class="min-h-11 px-2 font-semibold text-emerald-800 disabled:opacity-40" :disabled="page>=pages" @click="load(page+1)">Next</button>
                </div>
            </section>
        </div>
        <aside class="min-w-0 space-y-4">
            @if($trialCatalog)
                <input type="hidden" name="status" value="draft">
            @else
                <section class="rounded-xl border bg-white p-4">
                    <label class="block text-sm font-semibold">Status<select name="status" class="mt-1 block w-full rounded-lg border-zinc-300">
                        @foreach(['draft','active','archived'] as $status)<option value="{{ $status }}" @selected(old('status',$collection?->status ?? 'draft')===$status)>{{ ucfirst($status) }}</option>@endforeach
                    </select></label>
                    <p class="mt-2 text-sm text-zinc-600">Only active products in active collections appear in your shop.</p>
                </section>
            @endif
            <section data-catalog-drop class="rounded-xl border bg-white p-4">
                <h2 class="mb-3 font-bold">Collection photo</h2>
                @php($collectionPhotos = [['url' => old('image_url', $collection?->image_url ?? ''), 'alt' => old('image_alt', data_get($collection?->seo, 'image_alt', ''))]])
                <x-website-photo-field :value="$collectionPhotos" label="Collection image" :photo-library="$photoLibrary ?? []" :related-photos="$relatedPhotos ?? []" />
            </section>
        </aside>
        <div class="sticky bottom-0 flex flex-wrap justify-end gap-3 border-t bg-white py-3 lg:col-span-2">
            <button disabled :disabled="membership === 'manual' && {{ $manualLimitExceeded ? 'true' : 'false' }}" class="fb-btn fb-btn-primary w-full sm:w-auto">{{ $trialCatalog ? 'Save private draft' : 'Save collection' }}</button>
        </div>
    </form>
    <script src="{{ asset('js/website-catalog.js') }}?v=picker-2"></script>
</div></flux:main>
</x-layouts::app.sidebar>
