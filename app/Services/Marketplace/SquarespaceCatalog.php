<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\SquarespaceStore;
use App\Models\Marketplace\SquarespaceVariant;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** A catalog read never edits a listing or authorizes sales. */
class SquarespaceCatalog
{
    private const PRODUCTS = '/v2/commerce/products';

    private const UNAVAILABLE = 'Squarespace could not confirm the complete catalog. Try again in a moment.';

    public function __construct(private SquarespaceConnection $connection, private ShopImportFile $file) {}

    public function preview(SquarespaceStore $store): array
    {
        [$rows, $skipped] = $this->read($store);
        $this->checkStore($store);

        return [array_values($this->matchListings($store, $rows)), $skipped];
    }

    /** Read the exact physical variant again before using its price or stock. */
    public function current(SquarespaceVariant $binding): ?array
    {
        $store = $binding->store()->where('status', 'connected')->first();
        if (! $store || ! $binding->listing()->where('maker_id', $store->maker_id)->exists()
            || ! $this->identifier($binding->product_id) || ! $this->connection->ready()) {
            return null;
        }
        [$rows] = $this->read($store, $binding->product_id);
        $this->checkStore($store);

        return $rows[$binding->variant_id] ?? null;
    }

    /** Fetch every page before taking locks. Only the server's current catalog can supply draft content. */
    public function import(Maker $maker, Identity $owner, SquarespaceStore $store, ?array $selected): array
    {
        abort_unless((int) $store->maker_id === $maker->id, 403);
        $confirmedAt = now();
        [$rows, $skipped] = $this->read($store);
        if ($selected !== null) {
            if (! $selected || array_diff($selected, array_keys($rows))) {
                $this->fail('One of those options is no longer available. Refresh the catalog and choose again.');
            }
            $rows = array_intersect_key($rows, array_flip($selected));
        }
        if (! $rows) {
            $this->fail('No visible physical options with a positive USD price and tracked stock were available.');
        }

        return DB::transaction(function () use ($maker, $owner, $store, $rows, $skipped, $confirmedAt): array {
            $maker = Maker::lockForUpdate()->findOrFail($maker->id);
            abort_unless(in_array($maker->status, ['pending', 'approved'], true)
                && Identity::where('active', true)->lockForUpdate()->find($owner->id)
                && $maker->memberships()->where('identity_id', $owner->id)->where('role', 'owner')->where('active', true)->lockForUpdate()->first(), 403);
            $this->checkStore($store, lock: true);
            $details = $maker->private_details ?? [];
            $added = 0;
            foreach ($this->matchListings($store, $rows) as $row) {
                // A retry, including a later Import all, cannot change a maker edit, pause or approval.
                if ($row['listing_id'] !== null) {
                    continue;
                }
                $listing = $maker->listings()->create([
                    ...Arr::only($row, ['title', 'variant_label', 'description', 'images', 'price_cents']),
                    'slug' => 'squarespace-'.Str::uuid(), 'category' => $details['bring_category'] ?? 'Locally made',
                    'stock_quantity' => $row['quantity'], 'shipping' => false, 'status' => 'draft',
                ]);
                SquarespaceVariant::create([
                    ...Arr::only($row, ['product_id', 'variant_id', 'sku']),
                    'store_id' => $store->id, 'listing_id' => $listing->id, 'confirmed_at' => $confirmedAt,
                ]);
                if ($row['measures']) {
                    $details['import_measures'][$listing->id] = $row['measures'];
                }
                $added++;
            }
            if ($details !== ($maker->private_details ?? [])) {
                $maker->update(['private_details' => $details]);
            }
            $existing = count($rows) - $added;
            $result = compact('added', 'existing', 'skipped');
            if ($added) {
                Audit::create(['identity_id' => $owner->id, 'subject_id' => $maker->id, 'action' => 'maker.import_confirmed',
                    'details' => ['source' => 'squarespace', 'count' => $added, 'future' => false, ...$result]]);
            }

            return $result;
        }, 3);
    }

    private function checkStore(SquarespaceStore $store, bool $lock = false): void
    {
        $current = SquarespaceStore::whereKey($store->id)->where('maker_id', $store->maker_id)
            ->where('website_id', $store->website_id)->where('revision', $store->revision)->where('status', 'connected');
        if (! $this->connection->ready() || ! ($lock ? $current->lockForUpdate()->first() : $current->exists())) {
            $this->fail('Your Squarespace connection changed. Open your connected shop and try again.');
        }
    }

    private function matchListings(SquarespaceStore $store, array $rows): array
    {
        $bindings = SquarespaceVariant::where('store_id', $store->id)->with('listing:id,maker_id')->get()
            ->keyBy(fn ($binding) => strtolower($binding->variant_id));
        foreach ($rows as &$row) {
            $binding = $bindings->get(strtolower($row['variant_id']));
            if ($binding && ($binding->variant_id !== $row['variant_id'] || $binding->product_id !== $row['product_id']
                || (int) $binding->listing?->maker_id !== (int) $store->maker_id)) {
                $this->fail('An option no longer matches its original listing. Check the connection before importing.');
            }
            $row['listing_id'] = $binding?->listing_id;
        }

        return $rows;
    }

    private function read(SquarespaceStore $store, ?string $productId = null): array
    {
        $rows = $seen = $products = $cursors = [];
        $skipped = 0;
        $cursor = null;
        do {
            $page = $this->page($store, $productId, $cursor);
            foreach ($page['products'] as $product) {
                if (! is_array($product) || ! $this->identifier($product['id'] ?? null) || isset($products[$product['id']])
                    || ($productId !== null && $product['id'] !== $productId)) {
                    $this->fail();
                }
                $products[$product['id']] = true;
                $variants = $product['variants'] ?? [];
                if (! is_array($variants) || ! array_is_list($variants)) {
                    $this->fail();
                }
                if (($product['type'] ?? null) !== 'PHYSICAL' || ($product['isVisible'] ?? null) !== true || ! $variants) {
                    $skipped += max(1, count($variants));

                    continue;
                }
                foreach ($variants as $variant) {
                    if (! is_array($variant) || ! $this->identifier($variant['id'] ?? null) || isset($seen[strtolower($variant['id'])])) {
                        $this->fail();
                    }
                    $seen[strtolower($variant['id'])] = true;
                    if ($row = $this->option($product, $variant)) {
                        $rows[$variant['id']] = $row;
                    } else {
                        $skipped++;
                    }
                }
            }
            if ($productId !== null || ($page['pagination']['hasNextPage'] ?? null) === false) {
                break;
            }
            // Never follow nextPageUrl. The access token belongs only on the fixed Squarespace API origin.
            $cursor = $page['pagination']['nextPageCursor'] ?? null;
            if (($page['pagination']['hasNextPage'] ?? null) !== true || ! is_string($cursor) || trim($cursor) === ''
                || strlen($cursor) > 4096 || isset($cursors[$cursor]) || count($cursors) >= 1000) {
                $this->fail();
            }
            $cursors[$cursor] = true;
        } while (true);

        return [$rows, $skipped];
    }

    private function page(SquarespaceStore $store, ?string $productId, ?string $cursor): array
    {
        try {
            $path = self::PRODUCTS.($productId === null ? '' : '/'.rawurlencode($productId));
            $response = $this->connection->api($store)->get($path, $cursor === null ? [] : ['cursor' => $cursor]);
        } catch (ConnectionException|RequestException|HttpExceptionInterface) {
            $this->fail();
        }
        if ($response->status() === 404 && $productId !== null) {
            return ['products' => []];
        }
        if (in_array($response->status(), [401, 403], true)) {
            $this->fail('Reconnect Squarespace to allow access to your products.');
        }
        $page = $response->ok() ? $response->json() : null;
        if (! is_array($page['products'] ?? null) || ! array_is_list($page['products'])) {
            $this->fail();
        }

        return $page;
    }

    private function identifier(mixed $id): bool
    {
        return is_string($id) && preg_match('/^[A-Za-z0-9_-]{1,160}$/D', $id);
    }

    private function option(array $product, array $variant): ?array
    {
        $stock = $variant['stock'] ?? [];
        $pricing = $variant['pricing'] ?? [];
        $onSale = $pricing['onSale'] ?? false;
        $money = $pricing[$onSale ? 'salePrice' : 'basePrice'] ?? [];
        $value = $money['value'] ?? null;
        $attributes = $variant['attributes'] ?? [];
        if (($stock['unlimited'] ?? null) !== false || ! is_int($stock['quantity'] ?? null) || $stock['quantity'] < 0
            || $stock['quantity'] > 2147483647 || ! is_bool($onSale) || ($money['currency'] ?? null) !== 'USD'
            || ! is_numeric($value) || ! preg_match('/^\d{1,5}(?:\.\d{1,2})?$/D', (string) $value)
            || ! is_string($product['name'] ?? null) || ! is_array($attributes) || array_filter($attributes, 'is_string') !== $attributes) {
            return null;
        }
        // JSON object order can vary between the list and single-product endpoints.
        $ordered = [];
        $names = $product['variantAttributes'] ?? [];
        if (is_array($names)) {
            foreach ($names as $name) {
                if (is_string($name) && isset($attributes[$name])) {
                    $ordered[$name] = $attributes[$name];
                }
            }
        }
        ksort($attributes);
        $sku = ShopImportFile::reference(null, null, $variant['sku'] ?? null, null)['sku'] ?? null;
        $description = is_string($product['description'] ?? null) ? $product['description'] : '';
        $item = $this->file->item($product['name'], implode(' · ', $ordered + $attributes), (string) $value, '',
            preg_replace('~<(?:br\s*/?|/p|/li)>~i', "\n", $description), '', $sku ?? '');
        if (! $item) {
            return null;
        }
        $images = $this->images($product, $variant);

        return [
            'product_id' => $product['id'], 'variant_id' => $variant['id'], 'sku' => $sku,
            'title' => $item['title'], 'variant_label' => $item['option'] === '' ? null : $item['option'],
            'description' => $item['description'], 'price_cents' => $item['price'], 'quantity' => $stock['quantity'],
            'image' => $images[0] ?? null, 'images' => $images, 'measures' => $this->measures($variant),
        ];
    }

    private function images(array $product, array $variant): array
    {
        $gallery = is_array($product['images'] ?? null) ? $product['images'] : [];
        $images = [];
        foreach ([$variant['image'] ?? null, ...$gallery] as $image) {
            $url = $image['url'] ?? null;
            if (is_string($url) && ($url = ShopImportWebsite::url($url, true)) && ! in_array($url, $images, true)) {
                $images[] = $url;
            }
            if (count($images) === 6) {
                break;
            }
        }

        return $images;
    }

    private function measures(array $variant): array
    {
        $measurements = $variant['shippingMeasurements'] ?? [];
        $weight = $measurements['weight'] ?? [];
        $dimensions = $measurements['dimensions'] ?? [];
        $values = ['weight' => MakerShippingSetup::ounces($weight['value'] ?? null, $weight['unit'] ?? null)];
        $scale = match ($dimensions['unit'] ?? null) {
            'CENTIMETER' => 2.54, 'INCH' => 1, default => null,
        };
        foreach (['length', 'width', 'height'] as $axis) {
            if ($scale && is_numeric($dimensions[$axis] ?? null)) {
                $inches = $dimensions[$axis] / $scale;
                if ($inches >= 0.01 && $inches <= 108) {
                    $values[$axis] = round($inches, 3);
                }
            }
        }

        return array_filter($values);
    }

    private function fail(string $message = self::UNAVAILABLE): never
    {
        throw ValidationException::withMessages(['squarespace' => $message]);
    }
}
