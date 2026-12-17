<x-layouts::app.sidebar :title="$collection?->title ?? 'Create collection'">
<flux:main><div class="eb-catalog mx-auto max-w-6xl space-y-4 pb-10">
    @include('managed-website.catalog.nav')
    @if(session('status'))<p role="status" class="rounded-lg bg-emerald-50 p-3 text-sm text-emerald-900">{{ session('status') }}</p>@endif
    @if($errors->any())<div role="alert" class="rounded-lg bg-rose-50 p-3 text-sm text-rose-900">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    <header class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-bold">{{ $collection?->title ?? 'Create collection' }}</h1>
        @if($canPreview && $collection && $collection->status!=='archived')
            <a class="fb-btn fb-btn-secondary" href="{{ route('managed-website.preview.shop',['tenant'=>$site->tenant->slug,'collection'=>$collection->handle]) }}">Preview collection</a>
        @endif
    </header>
    @php
        $items = $products->map(fn ($item) => [
            'id' => $item->id, 'title' => $item->title, 'status' => $item->status,
            'image' => data_get($item->media, '0'), 'sku' => $item->variants->pluck('sku')->implode(' '),
            'category' => data_get($item->service_details, 'category'), 'vendor' => data_get($item->service_details, 'vendor'),
            'tags' => data_get($item->service_details,'tags'),
        ])->values();
        $form = [
            'filter'=>'',
            'selected'=>array_map('intval',old('product_ids',$collection?->products->pluck('id')->all() ?? [])),
            'items'=>$items, 'limit'=>25, 'moving'=>null,
            'membership'=>old('membership',data_get($collection?->seo,'membership_rule.field','manual')),
            'match'=>old('match',data_get($collection?->seo,'membership_rule.value','')),
        ];
    @endphp
    <form id="collection-editor" method="POST" data-catalog-key="{{ auth()->id() }}.{{ $site->tenant_id }}.collection" data-record="{{ $collection?->id ?? 'new' }}" data-saved="{{ session('catalog_saved') }}"
        action="{{ $collection ? route('managed-website.collections.update',$collection) : route('managed-website.collections.store') }}"
        class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_300px]" x-data="{...{{ Illuminate\Support\Js::from($form) }},
            get choices() {
                return this.items.filter(p=>!this.selected.includes(p.id) && (p.title+' '+p.sku).toLowerCase().includes(this.filter.toLowerCase()))
            },
            get displayed() {
                if(this.membership==='manual') return this.selected.map(id=>this.items.find(p=>p.id===id)).filter(Boolean);
                if(!this.match.trim()) return [];
                return this.items.filter(p=>p.status!=='archived' && (p[this.membership]||'').split(this.membership==='tags'?',':null).some(val=>val.trim().toLowerCase()===this.match.trim().toLowerCase()))
            },
            move(from,to) {
                if(from===null || to<0 || to>=this.selected.length) return;
                this.selected.splice(to,0,this.selected.splice(from,1)[0]); this.moving=null; $dispatch('catalog-change')
            }
        }">
        @csrf @if($collection) @method('PUT') @endif
        <input type="hidden" name="revision" value="{{ old('revision',data_get($collection?->seo,'catalog_revision',0)) }}">
        @include('managed-website.catalog.recovery')
        <div class="min-w-0 space-y-4">
            <section class="space-y-4 rounded-xl border bg-white p-4">
                <label class="block text-sm font-semibold">Title
                    <input name="title" required value="{{ old('title',$collection?->title) }}" maxlength="190" class="mt-1 block w-full rounded-lg border-zinc-300 text-base">
                </label>
                <label class="block text-sm font-semibold">Description
                    <textarea name="description" rows="3" maxlength="8000" class="mt-1 block w-full rounded-lg border-zinc-300">{{ old('description',$collection?->description) }}</textarea>
                </label>
                <details @if($errors->has('handle')) open @endif>
                    <summary class="cursor-pointer text-sm font-semibold">Collection address</summary>
                    <label class="block text-sm">URL handle
                    <input name="handle" oninvalid="this.closest('details').open=true" value="{{ old('handle',$collection?->handle) }}" pattern="[a-z0-9]+(-[a-z0-9]+)*" maxlength="160" class="mt-1 block w-full rounded-lg border-zinc-300">
                    </label>
                </details>
            </section>
            <section class="rounded-xl border bg-white p-4">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-bold">Products <span class="text-zinc-500" x-text="displayed.length"></span></h2>
                    <select name="membership" x-model="membership" aria-label="Collection membership" class="max-w-full rounded-lg border-zinc-300 text-sm">
                        <option value="manual">Choose manually</option>
                        <option value="tags">Match a tag</option>
                        <option value="category">Match a category</option>
                        <option value="vendor">Match a vendor</option>
                    </select>
                </div>
                <label x-show="membership!=='manual'" class="mb-3 block text-sm">Include products matching this value
                    <input name="match" x-model="match" :required="membership!=='manual'" maxlength="190" class="mt-1 w-full rounded-lg border-zinc-300">
                </label>
                <div x-show="membership==='manual' && selected.length>1" class="flex flex-wrap items-center gap-2 text-sm">
                    <span>Drag to reorder or use Move up and Move down.</span>
                    <button type="button" data-catalog-change class="fb-btn fb-btn-secondary" @click="selected=displayed.slice().sort((a,b)=>a.title.localeCompare(b.title)).map(p=>p.id)">Sort A–Z</button>
                </div>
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
                <div x-show="membership==='manual'">
                    <input type="search" x-model="filter" @input="limit=25" placeholder="Find a product by title or SKU" aria-label="Find a product" class="my-3 w-full rounded-lg border-zinc-300">
                    <div class="max-h-80 divide-y overflow-y-auto">
                        <template x-for="item in choices.slice(0,limit)" :key="item.id">
                            <button type="button" data-catalog-change @click="selected.push(item.id)" :disabled="selected.length>=500" class="flex min-h-12 w-full items-center gap-3 py-2 text-left text-sm">
                                <template x-if="item.image"><img :src="item.image" x-on:error="$el.hidden=true" alt="" class="h-10 w-10 rounded-lg object-cover"></template>
                                <span class="grow" x-text="item.title"></span><small x-text="item.status"></small><strong class="text-emerald-800">Add</strong>
                            </button>
                        </template>
                        <p x-show="!choices.length" class="text-sm text-zinc-600">No more matching products.</p>
                        <button x-show="choices.length>limit" type="button" class="fb-btn fb-btn-secondary" @click="limit+=25">Show more</button>
                    </div>
                    <noscript>Enable JavaScript to manage products. @foreach($items as $item){{ $item['title'] }} @endforeach</noscript>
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
            <button disabled :disabled="false" class="fb-btn fb-btn-primary w-full sm:w-auto">{{ $trialCatalog ? 'Save private draft' : 'Save collection' }}</button>
        </div>
    </form>
    <script src="{{ asset('js/website-catalog.js') }}?v=title-2"></script>
</div></flux:main>
</x-layouts::app.sidebar>
