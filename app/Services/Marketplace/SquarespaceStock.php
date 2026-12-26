<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\SquarespaceStore;
use App\Models\Marketplace\SquarespaceVariant;
use App\Models\Marketplace\StockReservation;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** All approved delivery options draw from the same finite Squarespace variant. */
final class SquarespaceStock
{
    public const INVENTORY = '/1.0/commerce/inventory';

    public const FRESH_MINUTES = 15;

    public function __construct(private SquarespaceConnection $connection) {}

    /** A revoked or disabled binding still owns its stock. */
    public static function binding(Listing $listing): ?SquarespaceVariant
    {
        return SquarespaceVariant::where('listing_id', $listing->id)->first();
    }

    /** A missing count is distinct from zero and must never reopen manual stock allocation. */
    public static function forListings(iterable $listings): array
    {
        $items = collect($listings)->keyBy('id');
        if ($items->isEmpty()) {
            return [];
        }
        $bindings = SquarespaceVariant::whereIntegerInRaw('listing_id', $items->keys())->with('store:id,maker_id,status')->get();
        $stock = [];
        foreach ($bindings as $binding) {
            $listing = $items->get($binding->listing_id);
            $stock[$listing->id] = [
                'quantity' => self::fresh($binding, $listing) ? $listing->stock_quantity : null,
                'sku' => $binding->store?->maker_id === $listing->maker_id ? $binding->sku : null,
            ];
        }

        return $stock;
    }

    /** Null means native stock. Empty means the original remote source is unavailable. */
    public static function levels(Listing $listing): ?array
    {
        $binding = self::binding($listing);
        if (! $binding) {
            return null;
        }
        if (! self::fresh($binding, $listing)) {
            return [];
        }
        $groups = array_map(fn ($id) => 'eb:pickup:'.$id, $listing->pickup_location_ids ?? []);
        if ($listing->shipping) {
            $groups[] = 'eb:shipping:'.$listing->maker_id;
        }

        return array_fill_keys($groups, $listing->stock_quantity);
    }

    public static function enabled(): bool
    {
        return config('marketplace.checkout_provider') === 'everbranch' && app(SquarespaceConnection::class)->ready();
    }

    public static function fresh(SquarespaceVariant $binding, Listing $listing): bool
    {
        return self::enabled()
            && $binding->listing_id === $listing->id && $binding->store?->status === 'connected'
            && $binding->store->maker_id === $listing->maker_id && $binding->confirmed_at?->gt(now()->subMinutes(self::FRESH_MINUTES))
            && ! $binding->confirmed_at->isFuture() && ! $listing->connection_id && ! $listing->source_variant_id
            && ! $listing->shopify_variant_gid && ! $listing->shopify_product_gid;
    }

    public function hasPending(SquarespaceStore $store): bool
    {
        return Operation::whereIn('kind', [SquarespaceReservations::HOLD, SquarespaceReservations::RELEASE])
            ->where('subject_id', $store->id)->whereIn('status', ['prepared', 'sending', 'review'])->lockForUpdate()->first(['id']) !== null
            || StockReservation::where('location_key', 'like', SquarespaceReservations::PREFIX.'%')
                ->whereIn('listing_id', SquarespaceVariant::select('listing_id')->where('store_id', $store->id))
                ->whereNull('committed_at')->whereNull('released_at')->lockForUpdate()->first(['id']) !== null;
    }

    public function recover(): int
    {
        return app(SquarespaceReservations::class)->recover();
    }

    /** Stage the full observation before publishing it. Ignore unselected variants and provider-supplied URLs. */
    public function refresh(SquarespaceStore $store): void
    {
        $bindings = SquarespaceVariant::where('store_id', $store->id)->get()->keyBy('variant_id');
        if ($bindings->isEmpty()) {
            return;
        }
        $started = now()->startOfSecond();
        $quantities = $cursors = $query = [];
        try {
            do {
                $reply = $this->connection->api($store)->get(self::INVENTORY, $query);
                $items = $reply->json('inventory');
                $more = $reply->json('pagination.hasNextPage');
                abort_unless($reply->ok() && is_array($items) && array_is_list($items) && is_bool($more), 502);
                foreach ($items as $item) {
                    $id = $item['variantId'] ?? null;
                    abort_unless(is_string($id) && ! array_key_exists($id, $quantities), 502);
                    if ($bindings->has($id)) {
                        $quantities[$id] = $this->quantity($item);
                    }
                }
                if ($more) {
                    $cursor = $reply->json('pagination.nextPageCursor');
                    abort_unless(is_string($cursor) && $cursor !== '' && ! isset($cursors[$cursor]) && count($cursors) < 500, 502);
                    $cursors[$cursor] = true;
                    $query = compact('cursor');
                }
            } while ($more);
        } catch (ConnectionException|HttpExceptionInterface|ValidationException $error) {
            $this->publish($store, $bindings, [], $started);
            throw $error;
        }
        $this->publish($store, $bindings, $quantities, $started);
    }

    /** A 204 proves a change, but says nothing about intervening sales or the resulting count. */
    public function refreshVariant(SquarespaceVariant $binding): void
    {
        $observed = now()->startOfSecond();
        $quantities = [];
        $store = $binding->store;
        try {
            $reply = $this->connection->api($store)->get(self::INVENTORY.'/'.rawurlencode($binding->variant_id));
            $items = $reply->json('inventory');
            if ($reply->ok() && is_array($items) && count($items) === 1 && ($items[0]['variantId'] ?? null) === $binding->variant_id) {
                $quantities[$binding->variant_id] = $this->quantity($items[0]);
            }
        } catch (ConnectionException|HttpExceptionInterface|ValidationException) {
            // Fail closed for future buyers. Never repeat an acknowledged adjustment to recover a read.
        }
        $this->publish($store, [$binding], $quantities, $observed);
    }

    private function quantity(array $item): ?int
    {
        $quantity = $item['quantity'] ?? null;

        return ($item['isUnlimited'] ?? null) === false && is_int($quantity) && $quantity >= 0 && $quantity <= 2147483647
            ? $quantity : null;
    }

    private function publish(SquarespaceStore $store, iterable $bindings, array $quantities, \DateTimeInterface $observed): void
    {
        DB::transaction(function () use ($store, $bindings, $quantities, $observed) {
            $original = SquarespaceStore::where('maker_id', $store->maker_id)->where('website_id', $store->website_id)
                ->where('revision', $store->revision)->where('status', 'connected')->lockForUpdate()->find($store->id);
            if (! $original) {
                return;
            }
            foreach ($bindings as $variant) {
                $quantity = $quantities[$variant->variant_id] ?? null;
                $current = SquarespaceVariant::where($variant->only('store_id', 'listing_id', 'product_id', 'variant_id'))
                    ->lockForUpdate()->find($variant->id);
                if (! $current || $current->confirmed_at?->gt($observed)) {
                    continue;
                }
                $current->update(['confirmed_at' => $quantity === null ? null : $observed]);
                Listing::whereKey($variant->listing_id)->where('maker_id', $store->maker_id)
                    ->update(['stock_quantity' => $quantity ?? 0, 'synced_at' => $quantity === null ? null : $observed]);
            }
        }, 3);
    }
}
