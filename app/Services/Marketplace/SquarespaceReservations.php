<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\SquarespaceStore;
use App\Models\Marketplace\SquarespaceVariant;
use App\Models\Marketplace\StockReservation;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** Decrement before payment. A capture retains that deduction and never creates a second order. */
final class SquarespaceReservations
{
    public const PREFIX = 'squarespace:';

    public const HOLD = 'squarespace_stock_hold';

    public const RELEASE = 'squarespace_stock_return';

    public function __construct(private SquarespaceConnection $connection, private SquarespaceCatalog $catalog, private SquarespaceStock $stock) {}

    /** Local transaction only. Serialize with disconnect and pin the exact site, option and commercial terms. */
    public function stage(Checkout $checkout, Listing $listing, int $quantity, string $group): void
    {
        $snapshot = $checkout->snapshot;
        $line = collect($snapshot['lines'])->firstWhere('listing_id', $listing->id);
        $binding = SquarespaceVariant::where('listing_id', $listing->id)->findOrFail($snapshot['squarespace_stock'][$listing->id]);
        $store = SquarespaceStore::where('maker_id', $listing->maker_id)->lockForUpdate()->findOrFail($binding->store_id);
        $binding->setRelation('store', $store);
        $live = $snapshot['merchant']['livemode'] ?? null;
        abort_unless($checkout->group_key === $group && $checkout->provider === 'stripe' && $checkout->status === 'card_setup'
            && ($snapshot['manual_card'] ?? false) && ($snapshot['merchant']['stripe_platform'] ?? false) && ! isset($snapshot['shopify_stock'])
            && config('marketplace.stripe_platform.manual_cards') && $live === config('marketplace.stripe_platform.live')
            && is_bool($live) && ($live ? app()->isProduction() : app()->environment('local', 'testing'))
            && $line && ! isset($line['external_store']) && $line['maker_id'] === $listing->maker_id
            && $line['quantity'] === $quantity && $quantity > 0 && $quantity <= 99 && $line['revision'] === $listing->revision
            && $line['price_cents'] === $listing->price_cents && $listing->status === 'approved'
            && ! ShopifyLocationStock::binding($listing) && ! $listing->levels()->exists()
            && SquarespaceStock::fresh($binding, $listing) && $listing->stock_quantity >= $quantity,
            422, 'This item’s stock is unavailable. Check your bag and try again.');

        $key = Uuid::uuid5(Uuid::NAMESPACE_URL, 'marketsandmakers:squarespace:'.$checkout->uuid.':'.$listing->id)->toString();
        Operation::create(['uuid' => $key, 'kind' => self::HOLD, 'subject_id' => $store->id, 'status' => 'prepared',
            'payload' => ['checkout' => $checkout->id, 'uuid' => $checkout->uuid, 'group' => $group, 'live' => $live,
                'site' => $store->website_id, 'maker' => $listing->maker_id, 'tenant' => $listing->maker->tenant_id,
                'binding' => $binding->id, 'listing' => $listing->id, 'product' => $binding->product_id,
                'variant' => $binding->variant_id, 'revision' => $listing->revision, 'price' => $listing->price_cents, 'delta' => -$quantity]]);
        StockReservation::create(['checkout_id' => $checkout->id, 'listing_id' => $listing->id, 'quantity' => $quantity, 'location_key' => self::PREFIX.$key]);
    }

    public function confirm(Checkout $checkout): void
    {
        foreach ($checkout->snapshot['squarespace_stock'] as $listing => $binding) {
            try {
                $row = StockReservation::where('checkout_id', $checkout->id)->where('listing_id', $listing)->sole();
                $operation = $this->hold($row);
                abort_unless($operation->payload['binding'] === $binding && ! $row->released_at && ! $row->committed_at, 409);
                $this->dispatch($operation);
                $this->assertHeld($row->fresh());
            } catch (ConnectionException|HttpExceptionInterface|ModelNotFoundException|ValidationException) {
                $message = $checkout->fresh()->status === 'cancelled'
                    ? 'An item is no longer available. Review your bag.'
                    : 'We’re checking stock. Your card hasn’t been charged. Return to your bag shortly.';
                throw ValidationException::withMessages(['checkout' => $message])->redirectTo('/cart');
            }
        }
        $checkout->refresh();
        abort_unless($checkout->status === 'card_setup' && $checkout->expires_at->isFuture(), 409);
    }

    private function hold(StockReservation $row): Operation
    {
        $hold = Operation::where('kind', self::HOLD)->where('uuid', substr($row->location_key, strlen(self::PREFIX)))
            ->lockForUpdate()->firstOrFail();
        abort_unless($row->location_key === self::PREFIX.$hold->uuid && $hold->payload['checkout'] === $row->checkout_id
            && $hold->payload['listing'] === $row->listing_id && -$hold->payload['delta'] >= $row->quantity, 409);

        return $hold;
    }

    public function assertHeld(StockReservation $row): void
    {
        abort_unless(! $row->released_at && $this->hold($row)->status === 'applied', 409);
    }

    /** The checkout lock protects the monotonically decreasing retained quantity. */
    public function restore(StockReservation $row, int $keep): void
    {
        abort_unless(! $row->released_at && ! $row->committed_at && $keep >= 0 && $keep < $row->quantity, 409);
        $hold = $this->hold($row);
        if ($hold->status === 'prepared') {
            $hold->update(['status' => 'declined']);
        } elseif ($hold->status !== 'declined') {
            $this->queueReturn($hold, 'release:'.$keep, $row->quantity - $keep);
        }
    }

    /** Paid stock is eligible only after the existing refund and physical inspection checks. */
    public function inspectedReturn(StockReservation $row, int $quantity): void
    {
        $this->assertHeld($row);
        abort_unless($row->committed_at && $quantity > 0 && $quantity <= $row->quantity, 409);
        $this->queueReturn($this->hold($row), 'inspected', $quantity);
    }

    private function queueReturn(Operation $hold, string $reason, int $quantity): void
    {
        Operation::firstOrCreate(['uuid' => Uuid::uuid5($hold->uuid, $reason)->toString()], [
            'kind' => self::RELEASE, 'subject_id' => $hold->subject_id, 'status' => 'prepared',
            'payload' => [...$hold->payload, 'hold' => $hold->uuid, 'delta' => $quantity],
        ]);
    }

    /** A worker can retry an interrupted request or restore units. It cannot initiate a hold. */
    public function recover(): int
    {
        $errors = 0;
        $operations = Operation::whereIn('kind', [self::HOLD, self::RELEASE])
            ->where(fn ($q) => $q->where('status', 'sending')
                ->orWhere(fn ($q) => $q->where('kind', self::RELEASE)->where('status', 'prepared')))
            ->oldest('updated_at')->orderBy('id')->limit(50)->get();
        foreach ($operations as $operation) {
            try {
                $this->dispatch($operation);
            } catch (ConnectionException|HttpExceptionInterface|ModelNotFoundException|ValidationException) {
                $operation->touch();
                $errors++;
            }
        }

        return $errors + Operation::whereIn('kind', [self::HOLD, self::RELEASE])->where('status', 'review')->count();
    }

    private function dispatch(Operation $operation): void
    {
        // RefreshDatabase adds one outer transaction in isolated tests.
        abort_if(DB::transactionLevel() > (app()->runningUnitTests() ? 1 : 0), 409);
        $ran = Cache::lock('mm-squarespace-stock:'.$operation->uuid, 90)->get(function () use ($operation) {
            $operation->refresh();
            if (! in_array($operation->status, ['prepared', 'sending'], true)) {
                return true;
            }
            $payload = $operation->payload;
            $returning = $operation->kind === self::RELEASE;
            // Squarespace guarantees 48 hours from the first success. Leave a margin for network delays.
            if ($operation->status === 'sending' && ($operation->result['sent_at'] ?? 0) <= now()->subHours(47)->timestamp) {
                $operation->update(['status' => 'review']);

                return true;
            }
            if ($returning) {
                $hold = Operation::where('kind', self::HOLD)->where('uuid', $payload['hold'])->where('subject_id', $operation->subject_id)->firstOrFail();
                if ($hold->status === 'declined') {
                    $operation->update(['status' => 'skipped']);

                    return true;
                }
                abort_unless($hold->status === 'applied' && $payload === [...$hold->payload, 'hold' => $hold->uuid, 'delta' => $payload['delta']]
                    && $payload['delta'] > 0 && $payload['delta'] <= -$hold->payload['delta'], 409);
            }
            $binding = SquarespaceVariant::with(['store', 'listing.maker'])->findOrFail($payload['binding']);
            $store = $binding->store;
            $listing = $binding->listing;
            abort_unless($store && $listing && $store->id === $operation->subject_id && $store->website_id === $payload['site']
                && $store->maker_id === $payload['maker'] && $listing->maker_id === $store->maker_id
                && $listing->maker && $listing->maker->tenant_id === $payload['tenant'] && $listing->id === $payload['listing']
                && $binding->product_id === $payload['product'] && $binding->variant_id === $payload['variant']
                && ($payload['live'] ? app()->isProduction() : app()->environment('local', 'testing')), 409);

            $cancelledReplay = ! $returning && $operation->status === 'sending'
                && StockReservation::where('checkout_id', $payload['checkout'])->where('location_key', self::PREFIX.$operation->uuid)
                    ->whereNotNull('released_at')->exists();
            if (! $returning && ! $cancelledReplay) {
                // A previous attempt may already hold the last unit. Its other terms must still match.
                $current = $this->catalog->current($binding);
                if (! $current || $current['price_cents'] !== $payload['price'] || $current['sku'] !== $binding->sku
                    || $current['variant_label'] !== $listing->variant_label || ($operation->status === 'prepared' && $current['quantity'] < -$payload['delta'])) {
                    abort_if($operation->status === 'sending', 409);
                    $this->decline($operation);

                    return true;
                }
            }
            $client = $this->connection->api($store);
            $request = $this->claim($operation, $binding, $cancelledReplay);
            if (! $request) {
                return true;
            }
            $reply = $client->withHeaders(['Idempotency-Key' => $operation->uuid])
                ->post(SquarespaceStock::INVENTORY.'/adjustments', $request);
            if (! $returning && $reply->status() === 409 && $reply->json('type') === 'CONFLICT'
                && in_array($reply->json('subtype'), ['INSUFFICIENT_STOCK', 'STOCK_NOT_TRACKED'], true)) {
                $this->decline($operation);
            } else {
                // A conflict with an in-flight request or a lower count is never proof of a deduction.
                abort_unless($reply->status() === 204, 502);
                $operation->update(['status' => 'applied']);
            }
            $this->stock->refreshVariant($binding);

            return true;
        });
        abort_unless($ran, 409);
    }

    /** Persist the exact body and key before HTTP, in a separate committed transaction. */
    private function claim(Operation $operation, SquarespaceVariant $binding, bool $cancelledReplay): ?array
    {
        return DB::transaction(function () use ($operation, $binding, $cancelledReplay) {
            $payload = $operation->payload;
            $checkout = Checkout::lockForUpdate()->findOrFail($payload['checkout']);
            $operation->refresh();
            abort_unless($checkout->uuid === $payload['uuid'] && $checkout->group_key === $payload['group']
                && ($checkout->snapshot['squarespace_stock'][$payload['listing']] ?? null) === $binding->id, 409);
            if (! in_array($operation->status, ['prepared', 'sending'], true)) {
                return null;
            }
            if ($operation->kind === self::HOLD && ! $cancelledReplay) {
                $listing = Listing::lockForUpdate()->findOrFail($payload['listing']);
                $binding->refresh();
                if ($checkout->status !== 'card_setup' || ! $checkout->expires_at->isFuture()
                    || ! config('marketplace.stripe_platform.manual_cards') || config('marketplace.stripe_platform.live') !== $payload['live']
                    || ! SquarespaceStock::fresh($binding, $listing) || $listing->status !== 'approved'
                    || $listing->maker->status !== 'approved' || $listing->revision !== $payload['revision']
                    || $listing->price_cents !== $payload['price'] || $listing->maker_id !== $payload['maker']) {
                    abort_if($operation->status === 'sending', 409);
                    $this->decline($operation);

                    return null;
                }
            }
            if ($operation->status === 'sending') {
                return $operation->result['request'];
            }
            $action = $operation->kind === self::HOLD ? 'decrementOperations' : 'incrementOperations';
            $request = [$action => [['variantId' => $payload['variant'], 'quantity' => abs($payload['delta'])]]];
            $operation->update(['status' => 'sending', 'result' => ['request' => $request, 'sent_at' => now()->timestamp]]);

            return $request;
        });
    }

    /** Cancel the whole unpaid bag, including earlier successful holds and native reservations. */
    private function decline(Operation $operation): void
    {
        DB::transaction(function () use ($operation) {
            $checkout = Checkout::lockForUpdate()->findOrFail($operation->payload['checkout']);
            $operation->update(['status' => 'declined']);
            if ($checkout->status === 'card_setup' && ! $checkout->provider_payment_ref && ! isset($checkout->provider_cart['quote'])) {
                app(MarketplaceStock::class)->settle($checkout, false);
                $checkout->update(['status' => 'cancelled', 'failure_code' => 'squarespace_stock_unavailable']);
            }
        });
    }
}
