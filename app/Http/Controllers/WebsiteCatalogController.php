<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\OpensWebsiteSection;
use App\Models\Marketplace\Maker;
use App\Models\Tenant;
use App\Models\TenantSite;
use App\Models\TenantSiteMedia;
use App\Models\WebsiteCollection;
use App\Models\WebsiteProduct;
use App\Models\WebsiteProductVariant;
use App\Services\ManagedWebsite\ConnectedWebsiteService;
use App\Services\ManagedWebsite\ManagedWebsiteSelfServicePolicy;
use App\Services\ManagedWebsite\ManagedWebsiteService;
use App\Services\ManagedWebsite\WebsiteCatalogInventory;
use App\Services\ManagedWebsite\WebsiteCatalogRules;
use App\Services\ManagedWebsite\WebsiteCatalogService;
use App\Services\ManagedWebsite\WebsiteCollectionPicker;
use App\Services\ManagedWebsite\WebsiteMediaUrls;
use App\Services\ManagedWebsite\WebsitePilotService;
use App\Services\ManagedWebsite\WebsiteShippingReadinessService;
use App\Services\ManagedWebsite\WebsiteStarterCatalog;
use App\Services\ManagedWebsite\WebsiteWishlist;
use App\Services\Shipping\ModernForestryVessel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class WebsiteCatalogController extends Controller
{
    use OpensWebsiteSection;

    private function catalogContext(TenantSite $site): array
    {
        $websites = app(ManagedWebsiteService::class);
        $trial = app(ManagedWebsiteSelfServicePolicy::class)->unpaidTrial($site->tenant);
        $native = ! $site->exists || ! app(ConnectedWebsiteService::class)->connected($site);

        return [
            'site' => $site, 'trialCatalog' => $trial, 'nativeCatalog' => $native,
            'canEdit' => $websites->editorEnabledFor($site->tenant),
            'canPreview' => $native && $site->exists && $websites->draftViewingEnabledFor($site->tenant),
            'canImport' => $site->exists && ! $trial && $native && app(\App\Services\ManagedWebsite\WebsiteCommerceService::class)->enabledFor($site->tenant),
        ];
    }

    private function site(Request $request): TenantSite
    {
        $tenant = $request->attributes->get('current_tenant');
        abort_unless($tenant instanceof Tenant, 403);

        return TenantSite::query()->forTenant($tenant)->firstOrFail();
    }

    private function product(TenantSite $site, WebsiteProduct $product): WebsiteProduct
    {
        abort_unless($product->tenant_id === $site->tenant_id && $product->tenant_site_id === $site->id, 404);

        return $product->load('variants', 'collections');
    }

    public function index(Request $request)
    {
        $site = $this->websiteSection($request, 'Products');
        if ($site instanceof RedirectResponse) {
            return $site;
        }
        $wishlist = app(WebsiteWishlist::class);
        $canSeeSaves = $wishlist->enabled($site);
        $sorts = $canSeeSaves ? ['title', 'newest', 'updated', 'saved'] : ['title', 'newest', 'updated'];
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:190'], 'status' => ['nullable', Rule::in(['active', 'draft', 'archived', 'all'])], 'collection' => ['nullable', 'integer'], 'sort' => ['nullable', Rule::in($sorts)], 'shipping' => ['nullable', Rule::in(['missing_weight'])]]);
        $query = WebsiteProduct::query()->forTenantId($site->tenant_id)->where('tenant_site_id', $site->id)->with('variants', 'collections');
        if ($canSeeSaves) {
            $query->select('website_products.*')->selectSub($wishlist->countForCatalog($site), 'wishlist_count');
        }
        $status = $filters['status'] ?? 'all';
        if ($status !== 'all') {
            $query->where('status', $status);
        }
        if (filled($filters['q'] ?? null)) {
            $like = '%'.addcslashes($filters['q'], '%_\\').'%';
            $query->where(fn ($q) => $q->where('title', 'like', $like)->orWhere('handle', 'like', $like)->orWhereHas('variants', fn ($v) => $v->where('sku', 'like', $like)));
        }
        if (! empty($filters['collection'])) {
            $query->whereHas('collections', fn ($q) => $q->where('website_collections.id', $filters['collection'])->where('website_collections.tenant_id', $site->tenant_id));
        }
        $shipping = app(WebsiteShippingReadinessService::class);
        if (($filters['shipping'] ?? '') === 'missing_weight') {
            $query->whereIn('id', $shipping->missingWeights($site)->select('website_product_id'));
        }
        match ($filters['sort'] ?? 'title') {
            'saved' => $query->orderByDesc('wishlist_count')->orderBy('title'),
            'newest' => $query->latest('id'),
            'updated' => $query->latest('updated_at'),
            default => $query->orderBy('title')
        };
        $counts = WebsiteProduct::query()->forTenantId($site->tenant_id)->where('tenant_site_id', $site->id)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('managed-website.catalog.products', ['canSeeSaves' => $canSeeSaves, 'site' => $site, 'products' => $query->paginate(30)->withQueryString(), 'filters' => $filters, 'status' => $status, 'counts' => $counts, 'collections' => $this->collectionsFor($site), 'canEdit' => app(ManagedWebsiteService::class)->editorEnabledFor($site->tenant), 'missingWeightProductCount' => $shipping->missingWeights($site)->distinct()->count('website_product_id')] + $this->catalogContext($site));
    }

    public function inventory(Request $request, WebsiteCatalogInventory $inventory)
    {
        $site = $this->site($request);
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:190'], 'stock' => ['nullable', 'in:all,out,low,reserved']]);
        $variants = $inventory->page($site, $request->user(), $filters);

        return view('managed-website.catalog.inventory', compact('site', 'filters', 'variants') + $this->catalogContext($site));
    }

    public function adjustInventory(Request $request, WebsiteCatalogInventory $inventory): RedirectResponse
    {
        $input = $request->validate([
            'product_id' => ['required', 'integer', 'min:1'], 'variant_id' => ['required', 'integer', 'min:1'],
            'revision' => ['required', 'integer', 'min:0'], 'on_hand' => ['required', 'integer', 'min:0'],
            'reason' => ['required', 'in:stock_received,damaged,stock_count'],
            'quantity' => ['required', 'integer', 'min:0', 'max:1000000'],
        ]);

        return back()->with('status', $inventory->adjust($this->site($request), $request->user(), $input));
    }

    public function shippingWeights(Request $request, WebsiteCatalogService $catalog, WebsiteShippingReadinessService $shipping, ModernForestryVessel $vessels)
    {
        $site = $this->site($request);
        $catalog->assertEditor($site, $request->user());
        $filters = $request->validate(['show' => ['nullable', Rule::in(['missing', 'all'])], 'q' => ['nullable', 'string', 'max:190']]);
        $query = WebsiteProductVariant::query()->forTenantId($site->tenant_id)->where('is_available', true)
            ->whereHas('product', fn ($query) => $query->forTenantId($site->tenant_id)->where('tenant_site_id', $site->id)
                ->where('product_type', 'physical')->where('status', '!=', 'archived'))->with('product');
        if (($filters['show'] ?? 'missing') === 'missing') {
            $query->where(fn ($query) => $query->whereNull('shipping_weight_ounces')->orWhere('shipping_weight_ounces', '<=', 0));
        }
        if (filled($filters['q'] ?? null)) {
            $like = '%'.addcslashes($filters['q'], '%_\\').'%';
            $query->where(fn ($query) => $query->where('sku', 'like', $like)->orWhere('title', 'like', $like)
                ->orWhereHas('product', fn ($query) => $query->where('title', 'like', $like)));
        }

        $variants = $query->orderBy('website_product_id')->orderBy('id')->paginate(30)->withQueryString();

        return view('managed-website.catalog.shipping-weights', [
            'site' => $site, 'variants' => $variants, 'vesselSpec' => $vessels->reference($site->tenant),
            'vesselVariantIds' => $vessels->nativeVariantIds($site->tenant, $site->id, $variants->pluck('id')->all()),
            'filters' => $filters, 'missingWeightCount' => $shipping->missingWeights($site)->count(),
        ]);
    }

    public function saveShippingWeights(Request $request, WebsiteCatalogService $catalog)
    {
        $site = $this->site($request);
        $count = $catalog->saveShippingWeights($site, $request->all(), $request->user());

        return redirect()->route('managed-website.products.shipping-weights', ['show' => $request->input('show') === 'all' ? 'all' : 'missing'])
            ->with('status', $count === 0 ? 'No shipping weights changed.' : 'Shipping weights saved for '.$count.' '.str('variant')->plural($count).'.');
    }

    private function collectionsFor(TenantSite $site)
    {
        return WebsiteCollection::query()->forTenantId($site->tenant_id)->where('tenant_site_id', $site->id)->orderBy('title')->get();
    }

    private function photoFields(TenantSite $site): array
    {
        return [
            'relatedPhotos' => app(WebsiteStarterCatalog::class)->photos($site->tenant),
            'photoLibrary' => $site->media()->latest()->get()->map(fn (TenantSiteMedia $media): array => [
                'id' => $media->id, 'name' => $media->file_name, 'alt_text' => $media->alt_text,
                'url' => route('managed-website.media.show', ['media' => $media], false),
                'catalog_url' => route('managed-website.catalog.media', ['media' => $media], false),
            ])->all(),
        ];
    }

    public function create(Request $request, WebsiteCatalogService $catalog)
    {
        $tenant = $request->attributes->get('current_tenant');
        abort_unless($tenant instanceof Tenant, 403);
        $site = TenantSite::query()->forTenant($tenant)->first();
        if (! $site) {
            // A GET must never create a store. The first successful draft POST
            // creates both the website and the product in one transaction.
            abort_unless(app(ManagedWebsiteSelfServicePolicy::class)->registered($tenant), 404);
            $site = (new TenantSite(['tenant_id' => $tenant->id]))->setRelation('tenant', $tenant);
            $catalog->assertEditor($site, $request->user());

            return view('managed-website.catalog.product', $this->catalogContext($site) + ['product' => null, 'collections' => collect()]);
        }
        $catalog->assertEditor($site, $request->user());

        return view('managed-website.catalog.product', ['site' => $site, 'product' => null, 'collections' => $this->collectionsFor($site)] + $this->catalogContext($site) + $this->photoFields($site));
    }

    public function edit(Request $request, WebsiteProduct $product, WebsiteCatalogService $catalog)
    {
        $site = $this->site($request);
        $catalog->assertEditor($site, $request->user());

        return view('managed-website.catalog.product', ['site' => $site, 'product' => $this->product($site, $product), 'collections' => $this->collectionsFor($site)] + $this->catalogContext($site) + $this->photoFields($site));
    }

    public function store(Request $request, WebsiteCatalogService $catalog)
    {
        $tenant = $request->attributes->get('current_tenant');
        abort_unless($tenant instanceof Tenant, 403);
        if (TenantSite::query()->forTenant($tenant)->exists()) {
            return $this->save($request, $catalog, null);
        }
        abort_unless(app(ManagedWebsiteSelfServicePolicy::class)->registered($tenant), 404);
        $request->validate(['title' => ['required', 'string', 'max:190'], 'status' => ['sometimes', 'in:draft']]);

        return DB::transaction(function () use ($request, $catalog, $tenant) {
            Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $websites = app(ManagedWebsiteService::class);
            if (! TenantSite::query()->forTenant($tenant)->lockForUpdate()->exists()) {
                $site = $websites->createSite($tenant, $request->user());
                $key = app(WebsiteStarterCatalog::class)->recommendedKey($tenant);
                $websites->applyTheme($site, $key, $request->user());
                app(WebsitePilotService::class)->saveSetup($tenant, $site, [
                    'theme_key' => $key, 'contact_name' => $tenant->name,
                ], $request->user());
            }

            return $this->save($request, $catalog, null);
        });
    }

    public function update(Request $request, WebsiteProduct $product, WebsiteCatalogService $catalog)
    {
        return $this->save($request, $catalog, $product);
    }

    private function save(Request $request, WebsiteCatalogService $catalog, ?WebsiteProduct $product)
    {
        $site = $this->site($request);
        $catalog->assertEditor($site, $request->user());
        if ($product) {
            $this->product($site, $product);
        }
        $request->validate(['title' => ['required', 'string', 'max:190'], 'handle' => ['nullable', 'string', 'max:160'],
            'variants_json' => ['nullable', 'json', 'max:200000'], 'images' => ['nullable', 'array', 'max:12'], 'images.*' => WebsiteCatalogRules::photoRules(10240), 'image_urls' => ['nullable', 'string', 'max:25000'], 'retained_media' => ['nullable', 'array', 'max:12'], 'retained_media.*' => ['string', 'max:2048']], WebsiteCatalogRules::ADDRESS_MESSAGES);
        $data = $request->except(['images', '_token', '_method']);
        if ($request->filled('variants_json')) {
            $rows = json_decode($data['variants_json'], true);
            abort_unless(is_array($rows) && array_is_list($rows), 422);
            $data['variants'] = array_map(function ($row) {
                abort_unless(is_array($row), 422);

                return array_map(fn ($value) => $value === '' ? null : $value, $row);
            }, $rows);
        }
        $data['handle'] = $data['handle'] ?? $product?->handle ?? (rtrim(substr(Str::slug($data['title']), 0, 160), '-') ?: 'product-'.Str::lower(Str::random(8)));
        if (! $product) {
            $data += ['status' => 'draft', 'product_type' => 'physical',
                'variants' => [['title' => 'Default', 'price' => '0', 'is_available' => true]]];
        }
        $data['track_inventory'] = $request->boolean('track_inventory');
        $data['collection_ids'] = $request->input('collection_ids', []);
        $data['media'] = array_merge($request->input('retained_media', []), array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $request->input('image_urls', ''))))));
        if (! $request->hasAny(['catalog_form', 'variants', 'variants_json'])) {
            $data['media'] = filled($request->input('image_url')) ? [$request->input('image_url')] : ($data['media'] ?: ($product?->media ?? []));
            $data['collection_ids'] = $product?->collections->pluck('id')->all() ?? [];
            $data['variants'] = [['id' => $product?->variants->first()?->id, 'title' => $data['variant_title'] ?? 'Default', 'sku' => $data['sku'] ?? null, 'price' => $data['price'] ?? '0', 'wholesale_price' => $data['wholesale_price'] ?? null, 'compare_at_price' => $data['compare_at_price'] ?? null, 'inventory_quantity' => $data['inventory_quantity'] ?? 0, 'is_available' => $request->boolean('is_available', true)]];
        }
        $stored = [];
        try {
            $saved = DB::transaction(function () use ($request, $site, $catalog, $product, &$data, &$stored) {
                TenantSite::query()->forTenantId($site->tenant_id)->whereKey($site->id)->lockForUpdate()->firstOrFail();
                foreach ($request->file('images', []) as $file) {
                    app(ManagedWebsiteService::class)->assertTrialMediaCapacity($site, $file->getSize());
                    $path = 'tenant-site-media/'.$site->tenant_id.'/'.Str::uuid().'.'.$file->extension();
                    throw_unless(Storage::disk('local')->put($path, file_get_contents($file->getRealPath())), \RuntimeException::class, 'The product image could not be stored.');
                    $stored[] = $path;
                    $media = TenantSiteMedia::query()->create(['tenant_id' => $site->tenant_id, 'tenant_site_id' => $site->id, 'uploaded_by_user_id' => $request->user()->id, 'storage_disk' => 'local', 'storage_path' => $path, 'file_name' => basename($file->getClientOriginalName()), 'mime_type' => $file->getMimeType(), 'file_size' => $file->getSize(), 'checksum' => hash_file('sha256', $file->getRealPath()), 'kind' => 'image', 'source' => 'upload']);
                    $data['media'][] = route('managed-website.catalog.media', $media, false);
                }

                return $catalog->saveProduct($site, $product, $data, $request->user());
            });
        } catch (\Throwable $error) {
            foreach ($stored as $path) {
                Storage::disk('local')->delete($path);
            }
            throw $error;
        }

        return redirect()->route('managed-website.products.edit', ['product' => $saved, 'tenant' => $site->tenant->slug])
            ->with('catalog_saved', $product?->id ?? 'new')
            ->with('status', $saved->status === 'draft' ? 'Draft saved. Only your team can see it.' : 'Product saved.');
    }

    public function duplicate(Request $request, WebsiteProduct $product, WebsiteCatalogService $catalog)
    {
        $site = $this->site($request);
        $catalog->assertEditor($site, $request->user());
        $source = $this->product($site, $product);
        $data = $catalog->editorValues($source);
        $data['title'] = mb_substr($source->title, 0, 183).' (copy)';
        $data['handle'] = rtrim(substr($source->handle, 0, 145), '-').'-'.Str::lower(Str::random(8));
        $data['status'] = 'draft';
        foreach ($data['variants'] as &$row) {
            unset($row['id']);
            $row['sku'] = null;
            $row['inventory_quantity'] = 0;
        }
        unset($row);
        $copy = $catalog->saveProduct($site, null, $data, $request->user());

        return redirect()->route('managed-website.products.edit', ['product' => $copy, 'tenant' => $site->tenant->slug])
            ->with('status', 'Draft copy saved. Review stock and SKUs before activating.');
    }

    public function previewImport(Request $request, WebsiteCatalogService $catalog, \App\Services\ManagedWebsite\WebsiteProductCsvService $csv)
    {
        $site = $this->site($request);
        $catalog->assertEditor($site, $request->user());
        abort_unless($this->catalogContext($site)['canImport'], 423);
        $input = $request->validate(['catalog' => ['required', 'file', 'mimes:csv,txt', 'max:10240']]);

        return response()->json($csv->import($site, $input['catalog'], true))->header('Cache-Control', 'private, no-store');
    }

    public function bulk(Request $request, WebsiteCatalogService $catalog)
    {
        $site = $this->site($request);
        $catalog->assertEditor($site, $request->user());
        abort_if(app(ManagedWebsiteSelfServicePolicy::class)->unpaidTrial($site->tenant), 423);
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:30'], 'ids.*' => ['integer', 'distinct'],
            'revision' => ['required', 'array'], 'revision.*' => ['integer', 'min:0'],
            'change' => ['required', 'in:draft,archived,price,collection'],
            'new_price' => ['nullable', 'required_if:change,price', 'numeric', 'min:0', 'max:1000000', 'decimal:0,2'],
            'collection_id' => ['nullable', 'required_if:change,collection', 'integer'],
        ]);
        DB::transaction(function () use ($request, $catalog, $site, $data) {
            TenantSite::query()->forTenantId($site->tenant_id)->whereKey($site->id)->lockForUpdate()->firstOrFail();
            $products = WebsiteProduct::query()->forTenantId($site->tenant_id)->where('tenant_site_id', $site->id)
                ->whereKey($data['ids'])->orderBy('id')->lockForUpdate()->with(['variants', 'collections'])->get();
            abort_unless(count($data['ids']) === $products->count(), 404);
            if ($data['change'] === 'collection') {
                $group = WebsiteCollection::query()->forTenantId($site->tenant_id)->where('tenant_site_id', $site->id)
                    ->whereNull('seo->membership_rule')->whereKey($data['collection_id'])->firstOrFail();
            }
            foreach ($products as $product) {
                $changes = $catalog->editorValues($product);
                $changes['revision'] = $data['revision'][$product->id] ?? -1;
                if ($data['change'] === 'price') {
                    foreach ($changes['variants'] as $i => $variant) {
                        $changes['variants'][$i]['price'] = $data['new_price'];
                    }
                } elseif ($data['change'] === 'collection') {
                    $changes['collection_ids'] = array_values(array_unique([...$changes['collection_ids'], $group->id]));
                } else {
                    $changes['status'] = $data['change'];
                }
                $catalog->saveProduct($site, $product, $changes, $request->user());
            }
        });

        return back()->with('status', 'Updated '.count($data['ids']).' selected products.');
    }

    public function archive(Request $request, WebsiteProduct $product, WebsiteCatalogService $catalog)
    {
        $site = $this->site($request);
        $catalog->assertEditor($site, $request->user());
        $this->product($site, $product);
        abort_unless(app(ManagedWebsiteService::class)->publishingEnabled(), 423);
        DB::transaction(function () use ($site, $product, $request) {
            $product = WebsiteProduct::query()->forTenantId($site->tenant_id)->lockForUpdate()->findOrFail($product->id);
            $before = $product->toArray();
            $details = $product->service_details ?? [];
            $details['catalog_revision'] = (int) ($details['catalog_revision'] ?? 0) + 1;
            $product->update(['status' => 'archived', 'service_details' => $details]);
            $product->variants()->update(['is_available' => false]);
            app(ManagedWebsiteService::class)->recordEvent($site, null, $request->user(), 'catalog.product_archived', ['product_id' => $product->id, 'before' => $before]);
        });

        return redirect()->route('managed-website.products.index', ['status' => 'archived'])->with('status', 'Product archived. Order history is preserved.');
    }

    public function collections(Request $request)
    {
        $site = $this->websiteSection($request, 'Collections');
        if ($site instanceof RedirectResponse) {
            return $site;
        }
        $q = $request->validate(['q' => ['nullable', 'string', 'max:190']])['q'] ?? '';
        $collections = WebsiteCollection::query()->forTenantId($site->tenant_id)->where('tenant_site_id', $site->id)->withCount('products')
            ->when($q, fn ($query) => $query->where('title', 'like', '%'.addcslashes($q, '%_\\').'%'))->orderBy('title')->paginate(30)->withQueryString();

        $marketplaceMakers = null;
        $user = $request->user();
        if (config('marketplace.enabled') && filled(config('marketplace.host')) && $user?->is_active && $user->email_verified_at
            && $user->tenants()->whereKey($site->tenant_id)->wherePivot('membership_active', true)->wherePivotIn('role', ['owner', 'tenant_owner', 'admin'])->exists()) {
            $marketplaceMakers = Maker::where('tenant_id', $site->tenant_id)->whereIn('status', ['pending', 'approved'])->orderBy('name')->get(['id', 'name']);
        }

        return view('managed-website.catalog.collections', compact('site', 'collections', 'q', 'marketplaceMakers') + $this->catalogContext($site));
    }

    public function createCollection(Request $request, WebsiteCatalogService $catalog)
    {
        return $this->collectionEditor($request, $catalog, null);
    }

    public function editCollection(Request $request, WebsiteCollection $collection, WebsiteCatalogService $catalog)
    {
        return $this->collectionEditor($request, $catalog, $collection);
    }

    private function collectionEditor(Request $request, WebsiteCatalogService $catalog, ?WebsiteCollection $collection)
    {
        $site = $this->site($request);
        $catalog->assertEditor($site, $request->user());
        if ($collection) {
            abort_unless($collection->tenant_id === $site->tenant_id && $collection->tenant_site_id === $site->id, 404);
        }
        $picker = app(WebsiteCollectionPicker::class);
        if ($request->expectsJson() && $request->query('picker') === '1') {
            return response()->json($picker->page($site, $request->query()))->header('Cache-Control', 'private, no-store');
        }

        $saved = $collection?->products()->wherePivot('tenant_id', $site->tenant_id)->where('tenant_site_id', $site->id)
            ->limit(501)->pluck('website_products.id')->all() ?? [];
        $manualLimitExceeded = count($saved) > 500;
        $selected = $picker->selected($site, (array) old('product_ids', $manualLimitExceeded || old('manual_selection') ? [] : $saved));
        $choices = $picker->page($site);

        return view('managed-website.catalog.collection', compact('site', 'collection', 'selected', 'choices', 'manualLimitExceeded') + $this->catalogContext($site) + $this->photoFields($site));
    }

    public function storeCollection(Request $request, WebsiteCatalogService $catalog)
    {
        return $this->saveCollection($request, $catalog, null);
    }

    public function updateCollection(Request $request, WebsiteCollection $collection, WebsiteCatalogService $catalog)
    {
        return $this->saveCollection($request, $catalog, $collection);
    }

    private function saveCollection(Request $request, WebsiteCatalogService $catalog, ?WebsiteCollection $collection)
    {
        $site = $this->site($request);
        $catalog->assertEditor($site, $request->user());
        if ($collection) {
            abort_unless($collection->tenant_id === $site->tenant_id && $collection->tenant_site_id === $site->id, 404);
        }
        $request->validate(['title' => ['required', 'string', 'max:190']]);
        if (! $collection && ! $request->filled('handle')) {
            $request->merge(['handle' => rtrim(substr(Str::slug($request->input('title')), 0, 160), '-') ?: 'collection-'.Str::lower(Str::random(8))]);
        }
        $request->mergeIfMissing(['status' => 'draft', 'membership' => 'manual']);
        $data = $request->validate([
            'membership' => ['required', 'in:manual,category,vendor,tags'],
            'match' => ['nullable', 'required_unless:membership,manual', 'string', 'max:190'],
            'title' => ['required', 'string', 'max:190'], 'handle' => ['required', 'string', 'max:160', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('website_collections', 'handle')->where('tenant_site_id', $site->id)->ignore($collection?->id)], 'description' => ['nullable', 'string', 'max:8000'], 'status' => ['required', Rule::in(['draft', 'active', 'archived'])], 'image_url' => ['nullable', 'string', 'max:2048'], 'product_ids' => ['nullable', 'array', 'max:500'], 'product_ids.*' => ['integer', 'distinct', Rule::exists('website_products', 'id')->where('tenant_id', $site->tenant_id)->where('tenant_site_id', $site->id)], 'revision' => ['nullable', 'integer', 'min:0']], WebsiteCatalogRules::ADDRESS_MESSAGES);
        $photoDetails = $request->validate(['image_alt' => ['nullable', 'string', 'max:500']]);
        if (array_key_exists('image_url', $data)) {
            $data['image_url'] = app(WebsiteMediaUrls::class)->validatedImage($site, (string) ($data['image_url'] ?? ''), 'image_url');
        }
        $data['image_alt'] = strip_tags(trim((string) ($photoDetails['image_alt'] ?? data_get($collection?->seo, 'image_alt', ''))));
        if (($collection?->status === 'active') || $data['status'] === 'active') {
            abort_unless(app(ManagedWebsiteService::class)->publishingEnabled(), 423);
        }
        $saved = DB::transaction(function () use ($site, $collection, $data, $request) {
            TenantSite::query()->whereKey($site->id)->lockForUpdate()->firstOrFail();
            if ($collection) {
                $collection = WebsiteCollection::query()->forTenantId($site->tenant_id)->lockForUpdate()->findOrFail($collection->id);
                abort_unless((int) ($data['revision'] ?? -1) === (int) data_get($collection->seo, 'catalog_revision', 0), 409, 'This collection changed. Reload before saving.');
            }
            $before = $collection?->load('products')->toArray();
            $collection ??= new WebsiteCollection(['tenant_id' => $site->tenant_id, 'tenant_site_id' => $site->id]);
            $rules = app(WebsiteCatalogRules::class);
            $rules->checkTrial($site, $request->user(), $collection, $data['status'], [$data['image_url'] ?? null]);
            $seo = $collection->seo ?? [];
            $seo['handle_history'] = $rules->aliases($site, $collection, $data['handle']);
            unset($seo['membership_rule']);
            if ($data['membership'] !== 'manual') {
                $rule = ['field' => $data['membership'], 'value' => trim($data['match'])];
                $seo['membership_rule'] = $rule;
                $data['product_ids'] = WebsiteProduct::query()->forTenantId($site->tenant_id)->where('tenant_site_id', $site->id)
                    ->orderBy('title')->cursor()->filter(fn ($item) => $rules->matches($item, $rule))->pluck('id')->all();
            }
            $collection->fill(collect($data)->only(['title', 'handle', 'description', 'status', 'image_url'])->all());
            $collection->seo = array_merge($seo, ['catalog_revision' => (int) data_get($collection->seo, 'catalog_revision', 0) + 1, 'image_alt' => $data['image_alt']]);
            $collection->save();
            $previousIds = $collection->products()->pluck('website_products.id')->all();
            $nextIds = $data['product_ids'] ?? [];
            foreach (array_merge(array_diff($previousIds, $nextIds), array_diff($nextIds, $previousIds)) as $id) {
                $member = WebsiteProduct::query()->forTenantId($site->tenant_id)->where('tenant_site_id', $site->id)->lockForUpdate()->findOrFail($id);
                $member->update(['service_details' => array_merge($member->service_details ?? [], ['catalog_revision' => (int) data_get($member->service_details, 'catalog_revision', 0) + 1])]);
            }
            $collection->products()->sync(collect($data['product_ids'] ?? [])->mapWithKeys(fn ($id, $position) => [$id => ['tenant_id' => $site->tenant_id, 'position' => $position]])->all());
            app(ManagedWebsiteService::class)->recordEvent($site, null, $request->user(), 'catalog.collection_saved', ['collection_id' => $collection->id, 'before' => $before, 'after' => $collection->fresh('products')->toArray()]);

            return $collection;
        });

        return redirect()->route('managed-website.collections.edit', ['collection' => $saved, 'tenant' => $site->tenant->slug])
            ->with('catalog_saved', $collection?->id ?? 'new')->with('status', 'Collection saved.');
    }

    public function media(Request $request, TenantSiteMedia $media, ManagedWebsiteService $websites)
    {
        $site = TenantSite::query()->forTenantId($media->tenant_id)->findOrFail($media->tenant_site_id);
        $member = $request->getHost() === config('tenancy.domains.canonical.landlord_host')
            && $request->user()?->is_active && $websites->draftViewingEnabledFor($site->tenant) && $request->user()->tenants()->whereKey($site->tenant_id)->wherePivot('membership_active', true)->wherePivotIn('role', ['admin', 'owner', 'tenant_owner', 'manager', 'marketing_manager'])->exists();
        $tenant = $request->attributes->get('current_tenant') ?? $request->attributes->get('host_tenant');
        $references = app(\App\Services\ManagedWebsite\WebsiteMediaUrls::class)->catalogReferences($site, $media);
        $public = $tenant instanceof \App\Models\Tenant && (int) $tenant->id === (int) $site->tenant_id
            && $references !== []
            && (in_array((int) $site->tenant_id, (array) config('managed_website.editor_tenant_ids', []), true)
                || app(\App\Services\ManagedWebsite\ManagedWebsiteSelfServicePolicy::class)->registered($site->tenant))
            && $site->public_enabled && $site->status === 'published' && $websites->publicRenderingEnabled()
            && $websites->publicHostAllowed($site, $request->getHost())
            && app(\App\Services\ManagedWebsite\ManagedWebsiteSelfServicePolicy::class)->publicAccessAllowed($site->tenant)
            && app(\App\Services\Tenancy\TenantModuleAccessResolver::class)->canAccess($site->tenant_id, 'managed_website')
            && (WebsiteProduct::query()->forTenantId($site->tenant_id)->where('tenant_site_id', $site->id)->where('status', 'active')
                ->where(function ($query) use ($references): void {
                    foreach ($references as $url) {
                        $query->orWhereJsonContains('media', $url);
                    }
                })->exists()
                || WebsiteCollection::query()->forTenantId($site->tenant_id)->where('tenant_site_id', $site->id)->where('status', 'active')->whereIn('image_url', $references)->exists());
        abort_unless($member || $public, 404);
        abort_unless(Storage::disk($media->storage_disk)->exists($media->storage_path), 404);

        return Storage::disk($media->storage_disk)->response($media->storage_path, $media->file_name, ['Content-Type' => $media->mime_type, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }
}
