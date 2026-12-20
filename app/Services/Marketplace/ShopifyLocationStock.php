<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\InventoryAllocation;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\StockReservation;
use App\Models\TenantSite;
use App\Models\User;
use App\Models\WebsiteCatalogSourceMapping;
use App\Models\WebsiteProductVariant;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** A reviewed Shopify location owns this offer. No stock is copied or reserved locally. */
final class ShopifyLocationStock
{
    private const KIND = 'shopify_location_stock';

    public function __construct(private ShopifySelectedCatalog $catalog) {}

    private function key(string $domain, string $variant): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'marketsandmakers/location-stock/'.$domain.'/'.$variant)->toString();
    }

    public static function binding(Listing $listing): ?Operation
    {
        return Operation::where('kind', self::KIND)->where('status', 'bound')
            ->where(function ($query) use ($listing) {
                $query->where('subject_id', $listing->id);
                if ($listing->source_variant_id) {
                    $query->orWhereIn('subject_id', Listing::select('id')->where('source_variant_id', $listing->source_variant_id));
                }
            })->first();
    }

    /**
     * @param  iterable<Listing>  $listings
     * @return array<int, true> Requested listings only, including mirrors of a bound source option.
     */
    public static function boundIds(iterable $listings): array
    {
        $ids = $mirrors = [];
        foreach ($listings as $listing) {
            if (! $listing->id) {
                continue;
            }
            $ids[(int) $listing->id] = true;
            if ($listing->source_variant_id) {
                $mirrors[$listing->source_variant_id][(int) $listing->id] = true;
            }
        }
        if (! $ids) {
            return [];
        }

        $matches = Operation::query()->leftJoin('marketplace_listings as stock_listing', 'stock_listing.id', '=', 'marketplace_operations.subject_id')
            ->where('marketplace_operations.kind', self::KIND)->where('marketplace_operations.status', 'bound')
            ->where(fn ($query) => $query->whereIntegerInRaw('subject_id', array_keys($ids))
                ->orWhereIntegerInRaw('stock_listing.source_variant_id', array_keys($mirrors)))
            ->toBase()->get(['subject_id', 'stock_listing.source_variant_id']);
        $bound = [];
        foreach ($matches as $match) {
            if (isset($ids[$match->subject_id])) {
                $bound[(int) $match->subject_id] = true;
            }
            if ($match->source_variant_id) {
                $bound += $mirrors[$match->source_variant_id] ?? [];
            }
        }

        return $bound;
    }

    public static function guardNative(Listing $listing, bool $studio = false): void
    {
        if ($operation = self::binding($listing)) {
            abort_unless($studio && app(self::class)->studioGroup($listing, $operation),
                422, 'This option uses Shopify stock. Complete the inventory handoff before selling it here.');
        }
    }

    /** A stock binding by itself never authorizes sales or a second checkout channel. */
    public function studioGroup(Listing $listing, Operation $operation): ?string
    {
        $binding = $operation->payload;
        $maker = $listing->maker;
        if (! $maker || $operation->kind !== self::KIND || $operation->status !== 'bound' || (int) $operation->subject_id !== $listing->id
            || $binding['maker'] !== $maker->id || $binding['tenant'] !== (int) $maker->tenant_id
            || $binding['source'] !== (int) $listing->source_variant_id || $listing->shipping || $listing->stock_quantity
            || $listing->shopify_variant_gid || $listing->connection_id || config('marketplace.checkout_provider') !== 'everbranch'
            || $operation->uuid !== $this->key($binding['domain'], $binding['variant'])) {
            return null;
        }
        $pickup = app(StudioPickup::class)->stockPickup($maker, $listing->id, $binding);
        $pair = $maker->id.':'.$listing->id;
        if (! $pickup || config('marketplace.shopify_stock_pilot') !== $pair.':'.$pickup
            || ! in_array($pair, MarketplacePilotParticipants::entries('pilot_maker_listings', 2), true)
            || array_map('intval', $listing->pickup_location_ids ?? []) !== [$pickup]
            || ! app(MarketplaceMarkets::class)->pickupAvailable($maker, $pickup, $listing->id)
            || Market::where('pickup_location_id', $pickup)->exists()
            || $listing->levels()->where('quantity', '!=', 0)->exists()
            || InventoryAllocation::where('listing_id', $listing->id)->exists()
            || Listing::where('source_variant_id', $listing->source_variant_id)->whereKeyNot($listing->id)->exists()) {
            return null;
        }

        return 'pickup:'.$pickup;
    }

    /** Read the bound location again before each write. Returns must use the original installation. */
    public function adjustmentSource(Listing $listing, array $binding, bool $live, bool $restoring = false): array
    {
        abort_unless(config('marketplace.api_version') === '2026-10' && ($live ? app()->isProduction() : app()->environment('local', 'testing'))
            && self::binding($listing)?->payload === $binding && (int) $listing->source_variant_id === $binding['source'], 409);
        $data = $this->read($listing->maker, $listing, $binding['location'], adjustment: true, original: $restoring ? $binding : null);
        abort_unless($data['binding'] === $binding && $data['development'] === ! $live
            && $data['granted'] && preg_match('~^gid://shopify/AppInstallation/[1-9][0-9]*$~D', (string) $data['installation']),
            409, 'Check the approved Shopify location and inventory permissions.');

        return $data;
    }

    /** Null is ordinary native inventory. An unavailable bound option has no purchasable units. */
    public function studioLevels(Listing $listing): ?array
    {
        $operation = self::binding($listing);
        if (! $operation) {
            return null;
        }
        $group = $this->studioGroup($listing, $operation);
        if (! $group) {
            return [];
        }
        try {
            $data = $this->adjustmentSource($listing, $operation->payload, (bool) config('marketplace.stripe_platform.live'));

            return ['eb:'.$group => $listing->price_cents === $data['price'] ? $data['quantity'] : 0];
        } catch (ConnectionException|HttpExceptionInterface|ValidationException) {
            return [];
        }
    }

    public static function pilotListingId(Maker $maker): ?int
    {
        $key = config('marketplace.shopify_stock_pilot');
        if (! is_string($key) || ! preg_match('/^([1-9][0-9]*):([1-9][0-9]*):[1-9][0-9]*$/D', $key, $parts)
            || $parts[1] !== (string) $maker->id) {
            return null;
        }

        return (int) $parts[2];
    }

    /** Never send a pilot item to the maker's hosted payment page, even if the native route is closed. */
    public function studioListing(Maker $maker, array $item): ?Listing
    {
        $listing = self::pilotListingId($maker);
        if (! $listing || ($item['maker_slug'] ?? null) !== $maker->slug || $item['purchase_mode'] !== 'checkout') {
            return null;
        }
        $operation = Operation::where('kind', self::KIND)->where('status', 'bound')->where('subject_id', $listing)->first();

        return $operation && $operation->payload['url'] === $item['product_url'] ? $maker->listings()->find($listing) : null;
    }

    /** Operator preview is read-only. Binding never publishes an item or accepts seller terms. */
    public function review(User $actor, string $makerSlug, string $listingSlug, string $locationId, string $action): array
    {
        abort_unless(in_array($action, ['preview', 'bind', 'release'], true) && preg_match('/^[1-9][0-9]{0,19}$/D', $locationId), 422);

        return DB::transaction(function () use ($actor, $makerSlug, $listingSlug, $locationId, $action) {
            $maker = Maker::where('slug', $makerSlug)->where('status', 'approved')->lockForUpdate()->firstOrFail();
            abort_unless($maker->tenant_id, 422, 'Link the maker to its workspace first.');
            app(MarketplaceAccess::class)->assertWorkspaceManager($actor, $maker->tenant_id);
            $listing = $maker->listings()->where('slug', $listingSlug)->lockForUpdate()->firstOrFail();
            abort_unless($listing->status === 'pending' && $listing->source_variant_id && ! $listing->shopify_variant_gid
                && ! $listing->stock_quantity && ! $listing->levels()->where('quantity', '!=', 0)->exists()
                && ! InventoryAllocation::where('listing_id', $listing->id)->exists()
                && ! StockReservation::where('listing_id', $listing->id)->exists()
                && ! Listing::where('source_variant_id', $listing->source_variant_id)->whereKeyNot($listing->id)->exists(),
                409, 'Use a single unallocated, pending draft linked to the source option.');

            $result = $this->read($maker, $listing, 'gid://shopify/Location/'.$locationId, $action === 'release');
            $binding = $result['binding'];
            $key = $this->key($binding['domain'], $binding['variant']);
            $operation = Operation::where('uuid', $key)->lockForUpdate()->first();
            abort_if($operation && ($operation->kind !== self::KIND || (int) $operation->subject_id !== $listing->id || $operation->payload !== $binding),
                409, 'The approved store, location or source option changed.');
            abort_if(Operation::where('kind', self::KIND)->where('subject_id', $listing->id)->where('uuid', '!=', $key)->exists(),
                409, 'This draft already has another inventory source.');
            if ($action === 'preview') {
                return $result + ['status' => $operation?->status ?? 'preview'];
            }

            if ($action === 'release') {
                abort_unless($operation?->status === 'bound' && $result['native_empty']
                    && ! ChannelVariant::where('shop_domain', $binding['domain'])->where('variant_id', $binding['variant'])->where('visible', true)->exists()
                    && ! Checkout::where('provider', MarketplaceHostedShopify::PROVIDER)->where('group_key', 'shop:'.$maker->id)
                        ->whereNull('paid_at')->whereIn('status', ['ready', 'creating'])->where('expires_at', '>', now())->exists(),
                    409, 'Stop sharing, close open store checkouts and clear the old mirror count before handoff.');
                $operation->update(['status' => 'retired']);
            } elseif ($operation) {
                abort_unless($operation->status === 'bound', 409, 'This Shopify offer was retired.');

                return $result + ['status' => 'bound'];
            } else {
                $operation = Operation::create(['uuid' => $key, 'kind' => self::KIND, 'status' => 'bound', 'subject_id' => $listing->id,
                    'actor_user_id' => $actor->id, 'payload' => $binding]);
            }
            Audit::create(['actor_user_id' => $actor->id, 'action' => 'shopify_stock.'.$action, 'subject_id' => $listing->id,
                'details' => ['operation' => $operation->id, 'maker' => $maker->id]]);

            return $result + ['status' => $operation->status];
        });
    }

    private function read(Maker $maker, Listing $listing, string $location, bool $release = false, bool $adjustment = false, ?array $original = null): array
    {
        $store = $this->catalog->store($maker);
        $domain = $store->shop_domain;
        abort_unless($domain === ($original['domain'] ?? MarketplaceHostedShopify::shopPayDomain($maker->slug))
            && (int) $listing->maker_id === $maker->id, 409, 'Check the reviewed retail store and maker.');
        $source = WebsiteProductVariant::forTenantId($maker->tenant_id)->with('product')->find($listing->source_variant_id);
        $product = $source?->product;
        abort_unless($product && $product->tenant_id === (int) $maker->tenant_id && $product->product_type === 'physical'
            && TenantSite::forTenantId($maker->tenant_id)->whereKey($product->tenant_site_id)->exists(), 409);
        $mapping = WebsiteCatalogSourceMapping::forTenantId($maker->tenant_id)->where('tenant_site_id', $product->tenant_site_id)
            ->where('provider', 'shopify')->where('source_shop', $domain);
        $variants = (clone $mapping)->where('source_type', 'variant')->where('website_product_variant_id', $source->id)->pluck('source_gid');
        $products = (clone $mapping)->where('source_type', 'product')->where('website_product_id', $product->id)->pluck('source_gid');
        abort_unless($variants->count() === 1 && $products->count() === 1
            && preg_match('~^gid://shopify/ProductVariant/([1-9][0-9]{0,19})$~D', $variants->first(), $match)
            && preg_match('~^gid://shopify/Product/([1-9][0-9]{0,19})$~D', $products->first(), $parent), 409, 'Check both catalog source mappings.');
        $variant = $match[1];
        if (! $original) {
            abort_unless($release || app(StudioPickup::class)->matchesStock($maker, $listing->id, $location, $variants->first()),
                409, 'Verify the Shopify option and location for this studio.');
            $item = app(EditorialShopCatalog::class)->reviewedFor($maker)->first(fn ($item) => $item['purchase_mode'] === 'checkout'
                && $item['product_url'] === $item['source_url'].'?variant='.$variant);
            abort_unless($item, 409, 'The reviewed shop option is missing.');
        }
        $data = $this->catalog->locationStock($store, $variants->first(), $location);
        $node = $data['productVariant'] ?? [];
        $inventory = $node['inventoryItem'] ?? [];
        $shop = data_get($data, 'shop.id');
        abort_unless(($node['id'] ?? null) === $variants->first() && data_get($node, 'product.id') === $products->first()
            && preg_match('~^gid://shopify/Shop/[1-9][0-9]*$~D', (string) $shop)
            && preg_match('~^gid://shopify/InventoryItem/([1-9][0-9]*)$~D', $inventory['id'] ?? '', $inventoryId), 409, 'Shopify returned a different option.');
        $binding = ['maker' => $maker->id, 'tenant' => $store->tenant_id, 'store' => $store->id, 'site' => $product->tenant_site_id,
            'source' => $source->id, 'domain' => $domain, 'shop' => $shop, 'variant' => $variant, 'product' => $parent[1],
            'inventory' => $inventoryId[1], 'location' => $location, 'url' => $original['url'] ?? $item['product_url']];
        if ($release) {
            abort_unless(data_get($node, 'product.status') === 'ARCHIVED', 409, 'Archive this product in Shopify before a handoff.');

            return ['binding' => $binding, 'quantity' => 0, 'native_empty' => $source->inventory_quantity === 0];
        }

        $level = $inventory['inventoryLevel'] ?? [];
        $counts = $level['quantities'] ?? [];
        abort_unless(($inventory['tracked'] ?? null) === true
            && data_get($level, 'location.id') === $location && data_get($level, 'location.isActive') === true
            && is_array($counts) && count($counts) === 1
            && data_get($counts, '0.name') === 'available' && is_int(data_get($counts, '0.quantity')),
            409, 'Verify inventory tracking and the original stock location.');
        // A changed price or removal from sale cannot prevent a return to the same tracked item.
        $price = null;
        $quantity = 0;
        if (! $original) {
            $online = $node['sellableOnlineQuantity'] ?? null;
            $price = MarketplaceShopify::cents($node['price'] ?? null);
            abort_unless(data_get($node, 'product.status') === 'ACTIVE' && data_get($node, 'product.onlineStoreUrl') === $item['source_url']
                && $price === $item['price_cents'] && ($inventory['requiresShipping'] ?? null) === true
                && ($node['inventoryPolicy'] ?? null) === 'DENY' && is_bool($node['availableForSale'] ?? null)
                && data_get($level, 'location.fulfillsOnlineOrders') === true && is_int($online),
                409, 'Verify the published option, price, tracking, oversell policy and online stock location.');
            $quantity = $node['availableForSale'] ? max(0, min($online, $counts[0]['quantity'])) : 0;
        }
        if ($adjustment) {
            return compact('binding', 'quantity', 'price', 'store') + [
                'expected' => $counts[0]['quantity'],
                'installation' => data_get($data, 'currentAppInstallation.id'),
                'development' => data_get($data, 'shop.plan.partnerDevelopment'),
                'granted' => in_array('write_inventory', array_column(data_get($data, 'currentAppInstallation.accessScopes') ?? [], 'handle'), true),
            ];
        }

        return compact('binding', 'quantity', 'price');
    }

    /** Null is an unbound option. An unreadable bound source never falls back to a snapshot. */
    private function current(Maker $maker, string $domain, string $variant, ?ChannelVariant $row = null): ?array
    {
        $operation = Operation::where('uuid', $this->key($domain, $variant))->where('kind', self::KIND)->first();
        if (! $operation) {
            return null;
        }
        $unknown = ['quantity' => null];
        $binding = $operation->payload;
        if ($operation->status !== 'bound' || $binding['maker'] !== $maker->id || $binding['tenant'] !== (int) $maker->tenant_id
            || ($row && ((int) $row->maker_id !== $maker->id || (string) $row->product_id !== $binding['product']
                || ($row->shopify_store_id && (int) $row->shopify_store_id !== $binding['store'])
                || ($row->inventory_item_id && (string) $row->inventory_item_id !== $binding['inventory'])))) {
            return $unknown;
        }
        try {
            $listing = $maker->listings()->find($operation->subject_id);
            if (! $listing || (int) $listing->source_variant_id !== $binding['source']) {
                return $unknown;
            }
            // One observation per product detail GET. Cart additions, payment attempts and retries always reread.
            $cache = request()->attributes;
            $reuse = request()->isMethod('GET') && request()->routeIs('marketplace.public.shop.good');
            $key = 'mm_location_stock_'.$operation->uuid;
            $result = $reuse && $cache->has($key) ? $cache->get($key) : $this->read($maker, $listing, $binding['location']);
            if ($reuse) {
                $cache->set($key, $result);
            }
            if ($result['binding'] !== $binding || ($row && $result['price'] !== ($row->snapshot['price_cents'] ?? null))) {
                return $unknown;
            }

            return ['quantity' => $result['quantity']];
        } catch (ConnectionException|HttpExceptionInterface|ValidationException) {
            return $unknown;
        }
    }

    /** Limit live reads to the reviewed options on this page. Counts stay in the private maker view. */
    public function quantities(Maker $maker, Collection $options): array
    {
        $domain = MarketplaceHostedShopify::shopPayDomain($maker->slug);
        if (! $domain || $options->isEmpty()) {
            return [];
        }
        $keys = $options->mapWithKeys(fn ($id) => [$this->key($domain, (string) $id) => (string) $id]);
        $quantities = [];
        foreach (Operation::where('kind', self::KIND)->whereIn('uuid', $keys->keys())->pluck('uuid') as $key) {
            $id = $keys[$key];
            $quantities[$id] = $this->current($maker, $domain, $id)['quantity'] ?? null;
        }

        return $quantities;
    }

    /** A retired channel can hand this card only to its original, newly stocked native draft. */
    public function permitsNative(Maker $maker, array $item, Listing $listing): bool
    {
        $domain = MarketplaceHostedShopify::shopPayDomain($maker->slug);
        $key = $domain && preg_match('~^'.preg_quote($item['source_url'], '~').'\?variant=([1-9][0-9]*)$~D', $item['product_url'], $match)
            ? $this->key($domain, $match[1]) : null;
        $sources = Operation::where('kind', self::KIND)
            ->where(fn ($query) => $query->where('subject_id', $listing->id)->orWhere('uuid', $key))->limit(2)->get();
        if ($sources->isEmpty()) {
            return true;
        }
        $source = $sources->first();
        $binding = $source->payload;

        return $sources->count() === 1 && $source->uuid === $key && $source->status === 'retired'
            && (int) $source->subject_id === $listing->id && $binding['source'] === (int) $listing->source_variant_id
            && $binding['maker'] === $maker->id && $binding['tenant'] === (int) $maker->tenant_id && $binding['url'] === $item['product_url']
            && config('marketplace.checkout_provider') === 'everbranch' && $listing->price_cents === $item['price_cents']
            && $listing->levels()->where('quantity', '>', 0)->exists()
            && InventoryAllocation::where('listing_id', $listing->id)->where('source_variant_id', $listing->source_variant_id)
                ->where('quantity', '>', 0)->whereNotNull('applied_at')->exists();
    }

    public function editorialStatus(Maker $maker, array $item): ?string
    {
        // Only the approved native route supersedes Shopify. Retired Shopify rows stay closed.
        if (isset($item['native_listing_slug'], $item['checkout_url'])
            && $item['checkout_url'] === route('marketplace.public.product', $item['native_listing_slug'])) {
            return null;
        }
        $domain = MarketplaceHostedShopify::shopPayDomain($maker->slug);
        if (! $domain || ! preg_match('~^'.preg_quote($item['source_url'], '~').'\?variant=([1-9][0-9]*)$~D', $item['product_url'], $match)) {
            return null;
        }
        $source = $this->current($maker, $domain, $match[1]);

        return $source === null ? null : match ($source['quantity']) {
            null => 'unknown',
            0 => 'sold_out',
            default => 'available',
        };
    }

    public function allows(ChannelVariant $row, int $quantity): bool
    {
        $operation = Operation::where('uuid', $this->key($row->shop_domain, (string) $row->variant_id))->where('kind', self::KIND)->first();
        if ($operation && (self::pilotListingId($row->maker) === (int) $operation->subject_id
            || Listing::whereKey($operation->subject_id)->where('status', 'approved')->exists())) {
            return false;
        }
        $source = $this->current($row->maker, $row->shop_domain, (string) $row->variant_id, $row);

        return $source === null || ($source['quantity'] ?? 0) >= $quantity;
    }
}
