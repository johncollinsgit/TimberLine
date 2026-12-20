<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\StockReservation;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Inventory only. Deduct once at checkout, keep the deduction on capture and compensate
 * only released quantities. A local transaction can never undo an external adjustment.
 */
final class ShopifyStudioReservations
{
    public const HOLD = 'shopify_studio_hold';

    public const RELEASE = 'shopify_studio_return';

    public function __construct(private ShopifyLocationStock $source, private ShopifySelectedCatalog $catalog) {}

    /** Local writes only, in the transaction creating the checkout. */
    public function stage(Checkout $checkout, Listing $listing, int $quantity, string $group): void
    {
        $snapshot = $checkout->snapshot;
        $binding = ShopifyLocationStock::binding($listing);
        abort_unless($binding && $this->source->studioGroup($listing, $binding) === $group && $checkout->group_key === $group
            && $checkout->provider === 'stripe' && $checkout->status === 'card_setup' && ($snapshot['manual_card'] ?? false)
            && ($snapshot['merchant']['stripe_platform'] ?? false) && is_bool($snapshot['merchant']['livemode'] ?? null)
            && count($snapshot['lines']) === 1 && $snapshot['lines'][0]['listing_id'] === $listing->id
            && $quantity > 0 && $quantity === $snapshot['lines'][0]['quantity'], 409);
        $uuid = Uuid::uuid5(Uuid::NAMESPACE_URL, 'marketsandmakers:stock:'.$checkout->uuid)->toString();
        Operation::create(['uuid' => $uuid, 'subject_id' => $checkout->id, 'kind' => self::HOLD, 'status' => 'prepared',
            'payload' => ['binding' => $binding->payload, 'listing' => $listing->id, 'live' => $snapshot['merchant']['livemode'],
                'checkout' => $checkout->uuid, 'delta' => -$quantity]]);
        StockReservation::create(['checkout_id' => $checkout->id, 'listing_id' => $listing->id, 'location_key' => 'shopify:'.$uuid, 'quantity' => $quantity]);
    }

    /** Never infer success from a lower count. An unrelated Shopify buyer could have taken it. */
    public function confirm(Checkout $checkout): void
    {
        $hold = Operation::where('kind', self::HOLD)->where('subject_id', $checkout->id)->sole();
        try {
            $this->dispatch($hold);
        } catch (ConnectionException|HttpExceptionInterface|ModelNotFoundException|ValidationException) {
            // A write may already have happened. Its original comparison and key stay in the journal.
        }
        $hold->refresh();
        if ($hold->status !== 'applied') {
            $message = $hold->status === 'declined' ? 'This item is no longer available. Review your bag.'
                : 'We’re checking stock. Your card hasn’t been charged. Return to your bag shortly.';
            throw ValidationException::withMessages(['checkout' => $message])->redirectTo('/cart');
        }
        $checkout->refresh();
        abort_unless($checkout->status === 'card_setup' && $checkout->expires_at->isFuture(), 409);
        $this->assertHeld(StockReservation::where('checkout_id', $checkout->id)->sole());
    }

    private function hold(StockReservation $reservation): Operation
    {
        $hold = Operation::where('uuid', substr($reservation->location_key, 8))->where('kind', self::HOLD)
            ->where('subject_id', $reservation->checkout_id)->lockForUpdate()->firstOrFail();
        abort_unless($hold->payload['listing'] === $reservation->listing_id && -$hold->payload['delta'] >= $reservation->quantity, 409);

        return $hold;
    }

    public function assertHeld(StockReservation $reservation): void
    {
        abort_unless(! $reservation->released_at && $this->hold($reservation)->status === 'applied', 409);
    }

    /** Queue the exact difference in the same locked transaction as cancellation or reduction. */
    public function restore(StockReservation $reservation, int $keep): void
    {
        $hold = $this->hold($reservation);
        abort_unless($keep >= 0 && $keep < $reservation->quantity && ! $reservation->committed_at, 409);
        if ($hold->status === 'prepared') {
            $hold->update(['status' => 'declined']);

            return;
        }
        if ($hold->status === 'declined') {
            return;
        }
        $key = Uuid::uuid5($hold->uuid, 'restore:'.$keep)->toString();
        Operation::firstOrCreate(['uuid' => $key], ['kind' => self::RELEASE, 'subject_id' => $hold->subject_id, 'status' => 'prepared',
            'payload' => [...$hold->payload, 'hold' => $hold->uuid, 'delta' => $reservation->quantity - $keep]]);
    }

    /** Workers may replay an interrupted attempt or return stock. Never initiate a new checkout. */
    public function recover(): int
    {
        $errors = 0;
        $pending = Operation::whereIn('kind', [self::HOLD, self::RELEASE])
            ->where(fn ($q) => $q->where('status', 'sending')->orWhere(fn ($release) => $release->where('kind', self::RELEASE)->where('status', 'prepared')))
            ->oldest('updated_at')->orderBy('id')->limit(50)->get();
        foreach ($pending as $operation) {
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
        // RefreshDatabase wraps SQLite tests in a single outer transaction.
        abort_if(DB::transactionLevel() > (app()->runningUnitTests() ? 1 : 0), 409);
        Cache::lock('mm-studio-stock:'.$operation->uuid, 45)->get(function () use ($operation) {
            $operation->refresh();
            if (! in_array($operation->status, ['prepared', 'sending'], true)) {
                return;
            }
            $payload = $operation->payload;
            $returning = $operation->kind === self::RELEASE;
            $prior = $operation->result;
            if ($prior && $prior['sent_at'] <= now()->subHour()->timestamp) {
                $operation->update(['status' => 'review']);

                return;
            }
            if ($returning) {
                $original = Operation::where('kind', self::HOLD)->where('uuid', $payload['hold'])->where('subject_id', $operation->subject_id)->firstOrFail();
                if ($original->status === 'declined') {
                    $operation->update(['status' => 'skipped']);

                    return;
                }
                abort_unless($original->status === 'applied' && $original->payload['binding'] === $payload['binding'], 409);
            }
            $listing = Listing::findOrFail($payload['listing']);
            // Replaying a lost hold after its cancellation can only settle the pending return.
            // A still-open checkout must pass every current offer check.
            $cancelledReplay = $operation->status === 'sending' && ! $returning
                && StockReservation::where('checkout_id', $operation->subject_id)->where('location_key', 'shopify:'.$operation->uuid)
                    ->whereNotNull('released_at')->exists();
            $data = $this->source->adjustmentSource($listing, $payload['binding'], $payload['live'], restoring: $returning || $cancelledReplay);
            if ($returning) {
                abort_unless($original->result['installation'] === $data['installation'], 409);
            }
            $request = $this->claim($operation, $data);
            if (! $request) {
                return;
            }
            $reply = $this->catalog->adjustLocation($data['store'], $request);
            $change = $request['input']['changes'][0];
            $group = $reply['inventoryAdjustmentGroup'] ?? null;
            if (! $group && data_get($reply, 'userErrors.0.code') === 'CHANGE_FROM_QUANTITY_STALE') {
                if ($returning) {
                    // This exact request did not write. Re-read the location and compare again on the next pass.
                    $attempt = ($operation->result['attempt'] ?? 0) + 1;
                    $operation->update(['status' => $attempt >= 3 ? 'review' : 'prepared', 'result' => [...$operation->result, 'attempt' => $attempt]]);
                } else {
                    $this->decline($operation);
                }

                return;
            }
            $changes = collect($group['changes'] ?? [])->whereStrict('name', 'available');
            $receipt = $changes->first();
            // Shopify can return a null quantityAfterChange on the first successful write.
            // The matched adjustment proves the change. A later stock read can include other sales.
            abort_unless(($reply['userErrors'] ?? null) === [] && ($group['referenceDocumentUri'] ?? null) === $request['input']['referenceDocumentUri']
                && $changes->count() === 1 && ($receipt['delta'] ?? null) === $change['delta']
                && data_get($receipt, 'item.id') === $change['inventoryItemId'] && data_get($receipt, 'location.id') === $change['locationId']
                && array_key_exists('quantityAfterChange', $receipt)
                && ($receipt['quantityAfterChange'] === null || $receipt['quantityAfterChange'] === $change['changeFromQuantity'] + $change['delta']), 409);
            $operation->update(['status' => 'applied', 'result' => [...$operation->result, 'receipt' => $receipt]]);
        });
    }

    /** Save the exact request before network I/O. Only retry the same operation against the same installation. */
    private function claim(Operation $operation, array $data): ?array
    {
        return DB::transaction(function () use ($operation, $data) {
            $checkout = Checkout::lockForUpdate()->findOrFail($operation->subject_id);
            $operation->refresh();
            $payload = $operation->payload;
            abort_unless($checkout->uuid === $payload['checkout'] && ($checkout->snapshot['shopify_stock'] ?? false), 409);
            $result = $operation->result;
            if ($operation->status === 'sending') {
                abort_unless($result['installation'] === $data['installation'], 409);

                return $result['request'];
            }
            if ($operation->status !== 'prepared') {
                return null;
            }
            $binding = $payload['binding'];
            if ($operation->kind === self::HOLD) {
                $listing = Listing::lockForUpdate()->findOrFail($payload['listing']);
                $source = ShopifyLocationStock::binding($listing);
                if ($checkout->status !== 'card_setup' || ! $checkout->expires_at->isFuture() || $listing->status !== 'approved'
                    || $listing->price_cents !== $data['price'] || $data['quantity'] < -$payload['delta']
                    || $listing->revision !== $checkout->snapshot['lines'][0]['revision']
                    || $source?->payload !== $binding || $this->source->studioGroup($listing, $source) !== $checkout->group_key) {
                    $this->decline($operation);

                    return null;
                }
            }
            $attempt = $result['attempt'] ?? 0;
            $key = $attempt ? Uuid::uuid5($operation->uuid, 'retry:'.$attempt)->toString() : $operation->uuid;
            $request = ['key' => $key, 'input' => ['name' => 'available', 'reason' => 'correction',
                'referenceDocumentUri' => 'gid://markets-and-makers/StudioStock/'.$operation->uuid,
                'changes' => [['inventoryItemId' => 'gid://shopify/InventoryItem/'.$binding['inventory'], 'locationId' => $binding['location'],
                    'changeFromQuantity' => $data['expected'], 'delta' => $payload['delta']]]]];
            $operation->update(['status' => 'sending', 'result' => ['request' => $request, 'attempt' => $attempt,
                'installation' => $data['installation'], 'sent_at' => now()->timestamp]]);

            return $request;
        });
    }

    /** Only a definitive refusal before any card request can close the checkout here. */
    private function decline(Operation $operation): void
    {
        DB::transaction(function () use ($operation) {
            $checkout = Checkout::lockForUpdate()->findOrFail($operation->subject_id);
            $operation->update(['status' => 'declined']);
            if ($checkout->status === 'card_setup' && ! $checkout->provider_payment_ref && ! isset($checkout->provider_cart['quote'])) {
                StockReservation::where('checkout_id', $checkout->id)->whereNull('committed_at')->update(['released_at' => now()]);
                $checkout->update(['status' => 'cancelled', 'failure_code' => 'studio_stock_unavailable']);
            }
        });
    }
}
