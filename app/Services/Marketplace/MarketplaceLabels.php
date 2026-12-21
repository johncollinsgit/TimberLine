<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\LedgerEntry;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use App\Models\Marketplace\Setting;
use App\Models\Marketplace\Statement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

class MarketplaceLabels
{
    // Payment reconciliation and historical labels share this operation key.
    public const KIND = 'fedex_label';

    public const DELIVERY_CONFIRMED = 'postage.delivery_confirmed';

    public const HOLDS = ['sending', 'void_pending', 'review'];

    private const RETIRED = ['voided', 'unused'];

    public function __construct(private FedExLabelEvidence $provider) {}

    private function check(bool $ok, string $message): void
    {
        if (! $ok) {
            throw ValidationException::withMessages(['shipping' => $message]);
        }
    }

    public function negativeBalances(): Builder
    {
        return LedgerEntry::query()->whereNotNull('eligible_at')
            ->whereIn('order_line_id', OrderLine::select('id')->whereHas('order', fn ($q) => $q->where('test_mode', false)))
            ->where(fn ($q) => $q->whereNull('statement_id')->orWhereIn('statement_id', Statement::select('id')->whereIn('status', ['review', 'approved'])))
            ->selectRaw('maker_id, SUM(amount_cents) AS balance')->groupBy('maker_id')->havingRaw('SUM(amount_cents) < 0');
    }

    public function attention(): array
    {
        return ['unresolved' => Operation::where('kind', self::KIND)->whereIn('status', self::HOLDS)->count(),
            'negative' => $this->negativeBalances()->get()->count()];
    }

    public function blocked(int $makerId): bool
    {
        return $this->negativeBalances()->where('maker_id', $makerId)->first() !== null
            || Operation::where('kind', self::KIND)->whereIn('status', self::HOLDS)
                ->whereIn('subject_id', OrderLine::select('id')->where('maker_id', $makerId)
                    ->whereHas('order', fn ($q) => $q->where('test_mode', false)))->exists();
    }

    public function active(OrderLine $line): bool
    {
        return $line->order->group_key === 'shipping' && isset($line->order->checkout?->snapshot['carrier'])
            && Operation::where('kind', self::KIND)->whereNotIn('status', self::RETIRED)
                ->whereIn('subject_id', OrderLine::select('id')->where('order_id', $line->order_id)->where('maker_id', $line->maker_id))->exists();
    }

    public function assertShippable(OrderLine $line, array $data): void
    {
        $this->check(! $this->active($line),
            'Use the shipping page to confirm handoff or void all unused labels first.');
        if ($line->order->group_key === 'shipping' && isset($line->order->checkout?->snapshot['carrier'])) {
            $this->check($this->cleared($line->order), 'Resolve payment, refund and shipping reviews before shipping.');
        }
    }

    private function owner(int $makerId, int $identity, bool $lock = false): void
    {
        $member = Membership::where('maker_id', $makerId)->where('identity_id', $identity)
            ->where('role', 'owner')->where('active', true)->whereHas('identity', fn ($q) => $q->where('active', true))
            ->when($lock, fn ($q) => $q->lockForUpdate())->first();
        abort_unless($member, 403);
    }

    /** Bind the full reviewed parcel to the captured checkout, not just a box index or price. */
    private function binding(Order $order, array $box = []): string
    {
        return hash('sha256', json_encode([
            $order->checkout_id, $order->checkout->provider_payment_ref, $order->checkout->snapshot['carrier'],
            $order->test_mode, array_diff_key($box, ['operation' => true, 'quote' => true]),
        ], JSON_THROW_ON_ERROR));
    }

    private function uuid(Order $order, array $box): string
    {
        $carrier = MarketplaceCarrier::forBox($box);
        $account = $carrier->frozenAccount($order->checkout->snapshot['carrier'], $box);

        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'mm-'.strtolower($carrier->value).':'.$account.':'.$box['shipment_id'])->toString();
    }

    public function readyForLabel(Order $order, array $box): bool
    {
        $carrier = MarketplaceCarrier::forBox($box);

        return $carrier->labelsReady($order->test_mode)
            && $carrier->frozenAccount($order->checkout->snapshot['carrier'], $box) === $carrier->account();
    }

    /** The index refers to the frozen parcel list, never posted shipment IDs or addresses. */
    public function boxes(Order $order, int $makerId): Collection
    {
        $boxes = collect($order->checkout?->snapshot['carrier']['parcels'] ?? [])->whereStrict('maker_id', $makerId);
        abort_unless(in_array($order->provider, ['stripe', 'paypal'], true) && $order->group_key === 'shipping' && $boxes->isNotEmpty(), 404);

        $active = Operation::whereIn('kind', ['fedex_requote', 'fedex_repack'])->where('status', 'quoted')
            ->whereIn('subject_id', $order->lines()->where('maker_id', $makerId)->select('id'))->get();
        // A later capture or a changed parcel list must not inherit a previous replacement by index.
        if ($active->isNotEmpty()) {
            $source = $this->binding($order);
            abort_if($active->contains(fn ($op) => isset($op->payload['source']) && $op->payload['source'] !== $source), 409,
                'The paid order changed. Contact support to review the shipment.');
        }
        // A repack supersedes only this maker's plan. The paid receipt is immutable.
        $plan = $active->firstWhere('kind', 'fedex_repack');
        if ($plan) {
            $boxes = collect($plan->payload['parcels']);
        }
        $quotes = $active->where('kind', 'fedex_requote')->keyBy(fn ($op) => $op->payload['index']);
        $boxes = $boxes->map(function (array $box, int $index) use ($order, $quotes, $plan, $makerId) {
            abort_unless($box['maker_id'] === $makerId, 409);
            $quote = $quotes->get($index) ?? $plan;
            if ($quote?->kind === 'fedex_requote') {
                $box = array_replace($box, $quote->payload['rate']);
            }

            return $box + ['quote' => $quote, 'uuid' => $this->uuid($order, $box)];
        });
        $operations = Operation::whereIn('uuid', $boxes->pluck('uuid'))->get()->keyBy('uuid');

        return $boxes->map(function (array $box, int $index) use ($order, $makerId, $operations) {
            $operation = $operations->get($box['uuid']);
            abort_if($operation && ($operation->kind !== self::KIND || $operation->payload['order'] !== $order->id
                || $operation->payload['maker'] !== $makerId || $operation->payload['index'] !== $index), 409);

            return $box + ['operation' => $operation];
        });
    }

    private function locked(Order $order, int $makerId): array
    {
        // Serialize new costs with statement approval, then lock the order and its lines.
        Setting::whereKey(1)->lockForUpdate()->firstOrFail();
        $checkout = Checkout::lockForUpdate()->findOrFail($order->checkout_id);
        $order = Order::lockForUpdate()->findOrFail($order->id);
        abort_unless($checkout->id === $order->checkout_id, 409);
        $order->setRelation('checkout', $checkout);
        $lines = $order->lines()->where('maker_id', $makerId)->orderBy('id')->lockForUpdate()->get();
        abort_if($lines->isEmpty(), 404);

        return [$order, $lines, $this->boxes($order, $makerId)];
    }

    private function paid(Order $order): void
    {
        $this->check(FedExParcelMap::captured($order), 'Wait for the final captured order before shipping.');
        $verified = $order->provider === 'paypal' ? app(MarketplacePayPal::class)->reconcile($order->checkout)
            : app(MarketplaceNativeCheckout::class)->reconcile($order->checkout);
        $this->check($verified?->id === $order->id && $verified->status === 'paid' && $verified->checkout_id === $order->checkout_id, 'Confirm the original payment before shipping.');
    }

    public function cleared(Order $order): bool
    {
        return FedExParcelMap::captured($order) && ! app(MarketplaceOrders::class)->financialReviewPending($order);
    }

    private function clearForShipping(Order $order, Collection $lines): void
    {
        if ($issue = $this->handoffIssue($order, $lines)) {
            throw ValidationException::withMessages(['shipping' => $issue]);
        }
    }

    public function handoffIssue(Order $order, Collection $lines): ?string
    {
        if (! $this->cleared($order)
            || ! Maker::whereKey($lines->first()->maker_id)->where('status', 'approved')->exists()) {
            return 'Resolve payment, refund and shipping reviews before shipping.';
        }

        return $lines->contains(fn ($line) => $line->fulfilled_at) ? 'This order has already shipped.' : null;
    }

    public function contentsMatch(Collection $lines, Collection $boxes): bool
    {
        $items = [];
        foreach ($boxes as $box) {
            foreach ($box['items'] as $listing => $count) {
                $items[$listing] = ($items[$listing] ?? 0) + $count;
            }
        }
        $remaining = $lines->filter(fn ($line) => $line->quantity > $line->refunded_quantity);

        return $remaining->isNotEmpty() && count($items) === $remaining->count()
            && $remaining->every(fn ($line) => ($items[$line->listing_id] ?? 0) === $line->quantity - $line->refunded_quantity);
    }

    private function available(Order $order, Collection $lines, Collection $boxes): void
    {
        $this->clearForShipping($order, $lines);
        $this->check($this->contentsMatch($lines, $boxes), 'The paid items changed. Repack the remaining items before shipping.');
    }

    public function repackVersion(Collection $lines, Collection $boxes): string
    {
        return hash('sha256', json_encode([
            $lines->sortBy('id')->map(fn ($line) => [$line->id, $line->quantity, $line->refunded_quantity])->values(),
            $boxes->map(fn ($box) => [$box['uuid'], $box['operation']?->status, $box['quote']?->uuid]),
        ], JSON_THROW_ON_ERROR));
    }

    /** Only remaining paid units may change. Never accept customer addresses, rates or quantities from the form. */
    private function repackInputs(Order $order, Collection $lines, Collection $boxes, string $version): array
    {
        $this->clearForShipping($order, $lines);
        $maker = $lines->first()->maker_id;
        $shipping = app(MarketplaceFedEx::class);
        $first = $boxes->first();
        $carrier = MarketplaceCarrier::forBox($first);
        $this->check($this->readyForLabel($order, $first) && $order->test_mode !== $shipping->live()
            && ($order->test_mode || ! $this->blocked($maker)),
            'Label purchases are paused. Check the original carrier account and your balance.');
        $this->check(hash_equals($this->repackVersion($lines, $boxes), $version)
            && $lines->contains(fn ($line) => $line->refunded_quantity > 0) && ! $this->contentsMatch($lines, $boxes),
            'The order changed. Refresh before repacking.');
        $this->check(! $this->active($lines->first()), 'Wait for the carrier to confirm every unused label is void before repacking.');
        $this->check($boxes->every(fn ($box) => $box['service'] === $first['service']
            && $box['origin'] === $first['origin'] && $box['return'] === $first['return']),
            'Contact support to review shipments with different services or addresses.');
        $remaining = $lines->filter(fn ($line) => $line->quantity > $line->refunded_quantity);
        $this->check($remaining->isNotEmpty(), 'There are no remaining items to ship.');
        $listings = Listing::with('maker')->where('maker_id', $maker)->whereKey($remaining->pluck('listing_id'))->get()->keyBy('id');
        $this->check($listings->count() === $remaining->count(), 'Confirm the remaining items and packing settings with support.');
        $entries = $remaining->map(fn ($line) => ['listing' => $listings->get($line->listing_id),
            'quantity' => $line->quantity - $line->refunded_quantity])->values()->all();
        $packed = $shipping->pack($entries, $carrier);
        foreach ($packed as $parcel) {
            $this->check($parcel['origin'] == $first['origin'] && $parcel['return'] == $first['return'],
                'Your shipping address changed. Contact support before replacing the shipment.');
        }

        return [$packed, $order->checkout->snapshot['carrier']['destination'], $first['service']];
    }

    public function repack(Order $order, int $makerId, int $identity, string $version): void
    {
        [$before, $source] = DB::transaction(function () use ($order, $makerId, $identity, $version) {
            [$current, $lines, $boxes] = $this->locked($order, $makerId);
            $this->owner($makerId, $identity, true);

            return [$this->repackInputs($current, $lines, $boxes, $version), $this->binding($current)];
        });
        [$packed, $destination, $service] = $before;
        $choices = app(MarketplaceFedEx::class)->rate($packed, $destination);
        $parcels = collect($choices)->first(fn ($rates) => count($rates) === count($packed)
            && collect($rates)->every(fn ($rate) => $rate['service'] === $service));
        $this->check((bool) $parcels, 'The original shipping service is unavailable for the new boxes. Contact support.');
        DB::transaction(function () use ($order, $makerId, $identity, $version, $before, $parcels, $source) {
            [$order, $lines, $boxes] = $this->locked($order, $makerId);
            $this->owner($makerId, $identity, true);
            $this->check($source === $this->binding($order) && $before === $this->repackInputs($order, $lines, $boxes, $version),
                'Packing settings changed. Check the order and try again.');
            $original = collect($order->checkout->snapshot['carrier']['parcels'])->pluck('shipment_id');
            $this->check($this->contentsMatch($lines, collect($parcels))
                && $original->merge($boxes->pluck('shipment_id'))->intersect(array_column($parcels, 'shipment_id'))->isEmpty()
                && ! Operation::whereIn('uuid', array_map(fn ($box) => $this->uuid($order, $box), $parcels))->exists(),
                'The carrier returned an existing shipment. No changes were saved.');
            Operation::whereIn('subject_id', $lines->pluck('id'))->whereIn('kind', ['fedex_requote', 'fedex_repack'])
                ->where('status', 'quoted')->update(['status' => 'superseded']);
            $line = $lines->first(fn ($line) => $line->quantity > $line->refunded_quantity);
            $plan = Operation::create(['uuid' => Uuid::uuid4()->toString(), 'kind' => 'fedex_repack', 'status' => 'quoted',
                'subject_id' => $line->id, 'payload' => compact('identity', 'version', 'parcels', 'source')]);
            Audit::create(['identity_id' => $identity, 'action' => 'postage.repacked', 'subject_id' => $plan->id,
                'details' => ['order' => $order->id, 'maker' => $makerId, 'boxes' => count($parcels)]]);
        });
    }

    public function replace(Order $order, int $makerId, int $index, int $identity): void
    {
        $this->owner($makerId, $identity);
        $order = $order->fresh(['checkout']);
        $source = $this->binding($order);
        $boxes = $this->boxes($order, $makerId);
        $box = $boxes->get($index);
        abort_unless($box, 404);
        $this->available($order, $order->lines()->where('maker_id', $makerId)->get(), $boxes);
        $prior = $box['operation'];
        $expired = ! $prior && $box['quote']?->created_at->addMinutes(15)->isPast();
        $carrier = $order->checkout->snapshot['carrier'];
        $shipping = app(MarketplaceFedEx::class);
        $this->check((in_array($prior?->status, self::RETIRED, true) || $expired) && $this->readyForLabel($order, $box)
            && $order->test_mode !== $shipping->live() && ($order->test_mode || ! $this->blocked($makerId)),
            'Confirm the original label is void or was never purchased before requesting a replacement.');
        $original = \Illuminate\Support\Arr::only($box, ['maker_id', 'origin', 'return', 'items', 'parcel', 'service', 'carrier', 'account']);
        $choices = $shipping->rate([$original], $carrier['destination']);
        $choice = collect($choices)->pluck(0)->firstWhere('service', $original['service']);
        $this->check($choice && $choice['shipment_id'] !== $box['shipment_id'],
            'The original service is unavailable. Contact support before changing delivery.');
        $rate = \Illuminate\Support\Arr::only($choice, ['shipment_id', 'rate_id', 'days', 'cents', 'address_hash']);
        DB::transaction(function () use ($order, $makerId, $identity, $index, $box, $rate, $source) {
            [$order,$lines,$boxes] = $this->locked($order, $makerId);
            $this->owner($makerId, $identity, true);
            $this->available($order, $lines, $boxes);
            $current = $boxes->get($index);
            $this->check((bool) $current, 'This parcel changed. Refresh before continuing.');
            $this->check($source === $this->binding($order) && $box['uuid'] === $current['uuid'] && $box['operation']?->status === $current['operation']?->status
                && ! in_array($rate['shipment_id'], array_column($order->checkout->snapshot['carrier']['parcels'], 'shipment_id'), true)
                && ! $boxes->contains('shipment_id', $rate['shipment_id'])
                && ! Operation::where('uuid', $this->uuid($order, array_replace($box, $rate)))->exists(),
                'This shipment changed. Refresh this page before requesting a replacement.');
            if ($current['quote']?->kind === 'fedex_requote') {
                $current['quote']->update(['status' => 'superseded']);
            }
            $prior = $box['operation']?->uuid ?? $box['quote']->uuid;
            Operation::create(['uuid' => Uuid::uuid4()->toString(), 'kind' => 'fedex_requote', 'status' => 'quoted',
                'subject_id' => $lines->first(fn ($line) => isset($box['items'][$line->listing_id]))->id, 'payload' => compact('identity', 'prior', 'index', 'rate', 'source')]);
        });
    }

    public function buy(Order $order, int $makerId, int $index, int $accepted, int $identity, ?string $quote = null, ?string $reviewed = null): Operation
    {
        $this->owner($makerId, $identity);
        $order = $order->fresh(['checkout']);
        $boxes = $this->boxes($order, $makerId);
        $box = $boxes->get($index);
        abort_unless($box && $box['cents'] === $accepted, 422);
        abort_if($reviewed !== null && $reviewed !== $box['uuid'], 409);
        $this->check($box['quote']?->uuid === $quote && (! $quote || $box['operation'] || $box['quote']->created_at->addMinutes(15)->isFuture()),
            'Review the current replacement price before buying.');
        if ($box['operation']) {
            return $box['operation'];
        }
        $this->check($this->readyForLabel($order, $box), 'Label purchases are paused. You can still review existing shipments.');
        $this->available($order, $order->lines()->where('maker_id', $makerId)->get(), $boxes);
        $binding = $this->binding($order, $box);
        $this->paid($order);
        $this->provider->shipment($order, $box, 'preflight');
        $op = DB::transaction(function () use ($order, $makerId, $index, $identity, $box, $binding) {
            [$order,$lines,$boxes] = $this->locked($order, $makerId);
            $this->owner($makerId, $identity, true);
            $this->check(isset($boxes[$index]) && ! $boxes[$index]['operation'] && $binding === $this->binding($order, $boxes[$index])
                && $box['quote']?->uuid === $boxes[$index]['quote']?->uuid && $this->readyForLabel($order, $boxes[$index]),
                'This shipment already has a label request. Refresh its status.');
            $this->check(! $box['quote'] || $box['quote']->created_at->addMinutes(15)->isFuture(), 'This quote expired. Check the current rate before buying.');
            $this->available($order, $lines, $boxes);
            $this->check($order->test_mode || ! $this->blocked($makerId), 'Postage is paused until your balance or shipment review is resolved.');

            return Operation::create(['uuid' => $this->uuid($order, $box), 'kind' => self::KIND, 'subject_id' => $lines->first(fn ($line) => isset($box['items'][$line->listing_id]))->id,
                'status' => 'sending', 'payload' => ['maker' => $makerId, 'order' => $order->id, 'index' => $index,
                    'shipment' => $box['shipment_id'], 'carrier' => MarketplaceCarrier::forBox($box)->value,
                    'binding' => $binding, 'identity' => $identity, 'test' => $order->test_mode]]);
        });

        // A crash or timeout leaves a durable hold. Recovery only GETs this exact shipment.
        return $this->sync($op, 'buy');
    }

    public static function canVoid(Operation $op): bool
    {
        $carrier = MarketplaceCarrier::forBox($op->payload);

        return $op->status === 'purchased' && in_array($op->result['status'], ['unknown', 'pre_transit'], true)
            && ! $op->result['refund'] && $op->created_at->gt(now()->subDays($carrier->voidDays()));
    }

    public function requestVoid(Operation $op, int $identity): Operation
    {
        $this->owner($op->payload['maker'], $identity);
        if (in_array($op->status, ['void_pending', 'voided'], true)) {
            return $op;
        }
        $op = $this->refresh($op);
        DB::transaction(function () use ($op, $identity) {
            $this->owner($op->payload['maker'], $identity, true);
            $op = Operation::lockForUpdate()->findOrFail($op->id);
            $this->check(self::canVoid($op), 'Only unused labels within the carrier’s refund window can be voided.');
            $op->update(['status' => 'void_pending']);
            Audit::create(['identity_id' => $identity, 'action' => 'postage.void_requested', 'subject_id' => $op->id]);
        });

        $op->refresh();

        return $op->status === 'void_pending' ? $this->sync($op, 'void') : $op;
    }

    public function refresh(Operation $op): Operation
    {
        return $this->sync($op, 'refresh');
    }

    private function boundBox(Order $order, Operation $op, Collection $boxes): array
    {
        $box = $boxes->get($op->payload['index']);
        abort_unless($box && $box['operation']?->id === $op->id, 409);
        $this->check(! isset($op->payload['binding']) || $op->payload['binding'] === $this->binding($order, $box),
            'The confirmed package changed. Contact support before continuing.');

        return $box;
    }

    private function sync(Operation $op, string $action): Operation
    {
        abort_unless($op->kind === self::KIND, 404);
        if (in_array($op->status, self::RETIRED, true)) {
            return $op;
        }
        ['order' => $orderId,'maker' => $makerId] = $op->payload;
        $order = Order::findOrFail($orderId);
        $box = $this->boundBox($order, $op, $this->boxes($order, $makerId));
        $transport = MarketplaceCarrier::forBox($box);
        try {
            $evidence = $this->provider->shipment($order, $box, $action);
        } catch (ValidationException $e) {
            // Also catch conflicts first seen on recovery after a lost buy response.
            if (isset($e->errors()['shipping_rate'])) {
                Operation::whereKey($op->id)->where('status', 'sending')->update(['status' => 'review']);
            }
            throw $e;
        }

        return DB::transaction(function () use ($order, $makerId, $op, $evidence, $action, $transport) {
            [$order,$lines,$boxes] = $this->locked($order, $makerId);
            $current = Operation::lockForUpdate()->findOrFail($op->id);
            if ($current->status !== $op->status) {
                return $current;
            }
            $this->boundBox($order, $current, $boxes);
            $this->check(! $current->result || ($current->result['tracking'] === $evidence['tracking']
                && $current->result['label'] === $evidence['label'] && $current->result['cents'] === $evidence['cents']
                && (! isset($current->result['tracker']) || $current->result['tracker'] === $evidence['tracker'])), 'The carrier changed the original label. Contact support.');
            $line = $lines->firstWhere('id', $current->subject_id);
            abort_unless($line, 409);
            if ($action === 'track') {
                $this->check($current->status === 'shipped' && $current->result && ! in_array($evidence['refund'], ['submitted', 'refunded'], true),
                    'Review the shipment before updating tracking.');
            }
            // A later manual refresh must never date an old delivery as a new customer event.
            if ($evidence['status'] === 'delivered' && $current->status !== 'delivered'
                && ($current->result['status'] ?? null) !== 'delivered' && ! in_array($evidence['refund'], ['submitted', 'refunded'], true)) {
                Audit::firstOrCreate(['action' => self::DELIVERY_CONFIRMED, 'subject_id' => $current->id]);
            }
            if (in_array($current->status, ['shipped', 'delivered'], true) && ! in_array($evidence['refund'], ['submitted', 'refunded'], true)) {
                $evidence['status'] = $this->recordTracking($order, $lines, $current, $evidence['status']);
                // Tracking is independent of provider billing, fulfillment and settlement.
                $current->update(['result' => $evidence, 'status' => $evidence['status'] === 'delivered' ? 'delivered' : 'shipped']);
                if ($current->status === 'delivered') {
                    app(OrderUpdateEmails::class)->delivered($order->fresh('lines'), $current);
                }

                return $current;
            }
            if (! $current->result) {
                $this->entry($line, 'postage', -$evidence['cents'], $current->uuid);
            }
            $status = match ($evidence['refund']) {
                'refunded' => 'voided',
                'submitted' => 'void_pending',
                'rejected','not_applicable' => $line->fulfilled_at ? 'shipped' : 'purchased',
                default => in_array($current->status, ['sending', 'review'], true) ? 'purchased' : $current->status,
            };
            if ($status === 'voided') {
                $this->entry($line, 'postage_void', $evidence['cents'], $current->uuid);
                app(MarketplaceNotifications::class)->postage($line, $current->uuid, $transport->value.' confirmed the void. Postage was credited back.');
            }
            if ($current->status !== $status) {
                Audit::create(['action' => 'postage.'.$status, 'subject_id' => $current->id, 'details' => ['cents' => $evidence['cents']]]);
            }
            $current->update(['status' => $status, 'result' => $evidence]);
            app(MarketplaceOrders::class)->releaseEarnings($order);

            return $current;
        });
    }

    private function entry(OrderLine $line, string $kind, int $amount, string $id): void
    {
        $eligible = ! $line->order->test_mode && ($line->fulfilled_at || $line->refunded_quantity === $line->quantity || $kind === 'postage_adjustment');
        LedgerEntry::create(['source_key' => $kind.':'.$id, 'order_line_id' => $line->id, 'maker_id' => $line->maker_id,
            'kind' => $kind, 'amount_cents' => $amount, 'eligible_at' => $eligible ? now() : null]);
        if ($eligible && $amount < 0) {
            Statement::where('maker_id', $line->maker_id)->where('status', 'approved')->update(['status' => 'review', 'approved_at' => null, 'approved_by' => null]);
        }
    }

    public function document(Operation $op): string
    {
        // A GET must never post a debit, issue a credit or release held earnings.
        $this->check($op->kind === self::KIND && in_array($op->status, ['purchased', 'shipped', 'delivered'], true), 'Only active shipping labels can be printed.');
        $order = Order::findOrFail($op->payload['order']);
        $boxes = $this->boxes($order, $op->payload['maker']);
        $box = $this->boundBox($order, $op, $boxes);
        $this->check($this->cleared($order) && $this->contentsMatch($order->lines()->where('maker_id', $op->payload['maker'])->get(), $boxes),
            'Check the captured order and remaining quantities before printing.');
        $proof = $this->provider->shipment($order, $box);
        $this->check($proof['label'] === $op->result['label'] && $proof['tracking'] === $op->result['tracking']
            && $proof['cents'] === $op->result['cents'] && (! isset($op->result['tracker']) || $proof['tracker'] === $op->result['tracker'])
            && ! in_array($proof['refund'], ['submitted', 'refunded'], true), 'Refresh the original shipment before printing.');
        $document = $this->provider->document($proof['url']);
        $this->check(in_array($op->fresh()->status, ['purchased', 'shipped', 'delivered'], true), 'This label is no longer active.');

        return $document;
    }

    public static function tracking(string $code, string $status = 'unknown', MarketplaceCarrier $carrier = MarketplaceCarrier::FedEx): array
    {
        return ['number' => $code, 'status' => $status, 'url' => $carrier->trackingUrl($code), 'carrier' => $carrier->value];
    }

    /** Legacy labels without a carrier field are FedEx. A tracking number alone cannot identify a delivery. */
    public static function deliveryMatches(Order $order, OrderLine $line, Operation $label): bool
    {
        $tracking = $label->result['tracking'] ?? null;
        $carrier = $label->payload['carrier'] ?? 'FedEx';

        return $line->order_id === $order->id && ($label->payload['order'] ?? $order->id) === $order->id
            && ($label->payload['maker'] ?? $line->maker_id) === $line->maker_id
            && $label->kind === self::KIND && $label->status === 'delivered' && ($label->result['status'] ?? null) === 'delivered'
            && is_string($tracking) && $tracking !== '' && is_string($carrier) && MarketplaceCarrier::tryFrom($carrier)
            && collect($order->parcelTracking($line->id))->contains(fn ($package) => ($package['number'] ?? null) === $tracking
                && ($package['carrier'] ?? 'FedEx') === $carrier && ($package['status'] ?? null) === 'delivered');
    }

    public static function trackingLabel(?string $status, string $carrier = 'FedEx'): string
    {
        return match ($status) {
            'pre_transit' => 'Handoff reported by maker. Awaiting '.$carrier.' scan.',
            'in_transit' => 'In transit',
            'out_for_delivery' => 'Out for delivery',
            'available_for_pickup' => 'Available for pickup',
            'delivered' => 'Delivered',
            'return_to_sender' => 'Returning to sender',
            'failure','error','cancelled' => 'Delivery issue',
            default => 'Handoff reported by maker',
        };
    }

    private function recordTracking(Order $order, Collection $lines, Operation $op, string $status): string
    {
        $previous = $op->result['status'] ?? 'unknown';
        // Out-of-order reads must not erase delivery proof or undo a physical scan.
        if ($previous === 'delivered' || $status === 'unknown'
            || ($status === 'pre_transit' && ! in_array($previous, ['unknown', 'pre_transit'], true))
            || ($status === 'in_transit' && in_array($previous, ['out_for_delivery', 'available_for_pickup', 'return_to_sender'], true))) {
            return $previous;
        }
        $details = $order->fulfillment_details ?? [];
        $changed = false;
        $key = strtolower(MarketplaceCarrier::forBox($op->payload)->value).'_tracking';
        foreach ($lines as $line) {
            foreach ($details[$key][$line->id] ?? [] as $index => $package) {
                if ($package['number'] === $op->result['tracking'] && ($package['status'] ?? null) !== $status) {
                    $details[$key][$line->id][$index]['status'] = $status;
                    $changed = true;
                }
            }
        }
        if ($changed) {
            $order->update(['fulfillment_details' => $details]);
        }

        return $status;
    }

    public static function trackingEnabled(): bool
    {
        return config('marketplace.enabled') && (MarketplaceCarrier::FedEx->configured(true) || MarketplaceCarrier::Usps->configured(true));
    }

    /** Only already handed-off live shipments can be polled. No payment or label write endpoints. */
    public function refreshTracking(int $limit = 20): int
    {
        if (! self::trackingEnabled()) {
            return 0;
        }
        $queue = Operation::where('kind', self::KIND)->where('status', 'shipped')
            ->whereIn('subject_id', OrderLine::select('id')->whereHas('order', fn ($q) => $q->where('test_mode', false))
                ->where('fulfilled_at', '>=', now()->subDays(60)))
            ->where('updated_at', '<=', now()->subMinutes(30))->oldest('updated_at')->orderBy('id')
            ->limit(max(1, min(20, $limit)))->get();
        $count = 0;
        foreach ($queue as $op) {
            // Rotate failures and terminal shipments out of the front of a bounded batch.
            $claimed = Operation::whereKey($op->id)->where('status', 'shipped')->where('updated_at', $op->updated_at)
                ->update(['updated_at' => now()]);
            if (! $claimed || ($op->result['status'] ?? '') === 'delivered' || ! MarketplaceCarrier::forBox($op->payload)->configured(true)) {
                continue;
            }
            try {
                $this->sync($op, 'track');
                $count++;
            } catch (ValidationException|\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface|\Illuminate\Database\Eloquent\ModelNotFoundException) {
                \Illuminate\Support\Facades\Log::warning('Shipment tracking could not be verified.', ['operation_id' => $op->id]);
            }
        }

        return $count;
    }

    public static function handoff(Collection $boxes): string
    {
        return hash('sha256', $boxes->pluck('uuid')->implode('|'));
    }

    public function dispatch(Order $order, int $makerId, int $identity, ?string $handoff = null): void
    {
        $this->owner($makerId, $identity);
        $order = $order->fresh(['checkout']);
        $boxes = $this->boxes($order, $makerId);
        if ($boxes->every(fn ($box) => in_array($box['operation']?->status, ['shipped', 'delivered'], true))) {
            return;
        }
        $this->check(($handoff === null && ! $boxes->pluck('quote')->filter()->count()) || $handoff === self::handoff($boxes), 'The labels changed. Review each box before handoff.');
        $expected = self::handoff($boxes);
        $this->paid($order);
        foreach ($boxes as $box) {
            $this->check($box['operation'] && $this->refresh($box['operation'])->status === 'purchased', 'Every parcel needs an active label before handoff.');
        }
        DB::transaction(function () use ($order, $makerId, $identity, $expected) {
            [$order,$lines,$boxes] = $this->locked($order, $makerId);
            $this->owner($makerId, $identity, true);
            $this->check($expected === self::handoff($boxes), 'The labels changed. Review each box before handoff.');
            $this->available($order, $lines, $boxes);
            $lines = $lines->filter(fn ($line) => $line->quantity > $line->refunded_quantity);
            $details = $order->fulfillment_details ?? [];
            $carrier = MarketplaceCarrier::forBox($boxes->first());
            $key = strtolower($carrier->value).'_tracking';
            foreach ($boxes as $box) {
                $op = Operation::lockForUpdate()->findOrFail($box['operation']->id);
                $this->check($op->status === 'purchased' && $carrier === MarketplaceCarrier::forBox($box)
                    && (! isset($op->payload['binding']) || $op->payload['binding'] === $this->binding($order, $box)),
                    'Every parcel needs an active label before handoff.');
                foreach ($lines as $line) {
                    if (isset($box['items'][$line->listing_id])) {
                        $details[$key][$line->id][] = self::tracking($op->result['tracking'], $op->result['status'], $carrier);
                    }
                }
                $op->update(['status' => $op->result['status'] === 'delivered' ? 'delivered' : 'shipped']);
                Audit::create(['identity_id' => $identity, 'action' => 'postage.shipped', 'subject_id' => $op->id]);
            }
            foreach ($lines as $line) {
                $first = $details[$key][$line->id][0];
                $line->update(['fulfillment_status' => 'fulfilled', 'fulfilled_at' => now(), 'tracking_number' => $first['number'], 'tracking_url' => $first['url']]);
            }
            $order->update(['fulfillment_details' => $details]);
            if (! $order->test_mode) {
                app(MarketplaceNotifications::class)->pickupOrderNotice($lines->first(), strtolower($carrier->value).'_shipped', (string) $lines->first()->id,
                    'Order '.$order->number.' shipped with '.$carrier->value.'. Track your packages in Your orders.');
            }
            app(MarketplaceOrders::class)->releaseEarnings($order);
            app(OrderUpdateEmails::class)->shipment($order->fresh(), $lines, $expected);
        });
    }

    /** Release a stale transport hold only with provider confirmation and HQ evidence.
     * A failed purchase is retired permanently, never retried. */
    public function resolve(Operation $op, int $actor, string $evidence): void
    {
        $this->check($op->kind === self::KIND && in_array($op->status, ['sending', 'void_pending'], true)
            && $op->updated_at->lt(now()->subMinutes(15)) && strlen(trim($evidence)) >= 10,
            'Allow 15 minutes for the provider to settle and record the provider support reference.');
        $order = Order::findOrFail($op->payload['order']);
        $box = $this->boundBox($order, $op, $this->boxes($order, $op->payload['maker']));
        $pendingBuy = $op->status === 'sending';
        $response = $this->provider->shipment($order, $box, $pendingBuy ? 'unused' : 'refresh');
        $this->check($pendingBuy || ($response['label'] === $op->result['label'] && $response['tracking'] === $op->result['tracking'] && ! $response['refund']),
            'The provider has an active request. Refresh its status instead.');
        DB::transaction(function () use ($order, $op, $actor, $evidence, $pendingBuy) {
            [$order, , $boxes] = $this->locked($order, $op->payload['maker']);
            $current = Operation::lockForUpdate()->findOrFail($op->id);
            abort_unless($current->status === $op->status, 409);
            $this->boundBox($order, $current, $boxes);
            $current->update(['status' => $pendingBuy ? 'unused' : 'purchased', 'payload' => [...$current->payload, 'support_reference' => $evidence]]);
            Audit::create(['action' => 'postage.request_absent', 'actor_user_id' => $actor, 'subject_id' => $op->id]);
            app(MarketplaceOrders::class)->releaseEarnings($order);
        });
    }

    public function adjust(Operation $op, int $actor, string $reference, string $evidence, int $delta): void
    {
        $reference = strtoupper(trim($reference));
        $this->check($op->kind === self::KIND && $op->result && $delta !== 0 && abs($delta) <= 100000
            && preg_match('/^[A-Z0-9][A-Z0-9._:-]{4,99}$/D', $reference) && strlen(trim($evidence)) >= 10,
            'Provide a carrier adjustment ID, invoice evidence and a nonzero confirmed amount.');
        DB::transaction(function () use ($op, $actor, $reference, $evidence, $delta) {
            [$order,$lines] = $this->locked(Order::findOrFail($op->payload['order']), $op->payload['maker']);
            $line = $lines->firstWhere('id', $op->subject_id);
            $current = Operation::where('kind', self::KIND)->lockForUpdate()->findOrFail($op->id);
            $this->check($line && $current->subject_id === $line->id && $current->result && $current->uuid === $op->uuid
                && $current->payload['order'] === $line->order_id && $current->payload['maker'] === $line->maker_id,
                'Confirm the original carrier invoice and shipment.');
            $carrier = MarketplaceCarrier::forBox($current->payload);
            $prefix = $carrier === MarketplaceCarrier::Usps ? 'USPS:' : '';
            $id = hash('sha256', ($order->test_mode ? 'test:' : 'live:').$prefix.$reference);
            $this->check(! LedgerEntry::where('source_key', 'postage_adjustment:'.$id)->exists(), 'This adjustment has already been recorded.');
            $this->entry($line, 'postage_adjustment', $delta, $id);
            Operation::create(['uuid' => Uuid::uuid5(Uuid::NAMESPACE_URL, 'mm-adjust:'.$id)->toString(), 'kind' => 'fedex_adjustment',
                'subject_id' => $op->id, 'status' => 'completed', 'actor_user_id' => $actor,
                'payload' => compact('reference', 'evidence', 'delta') + ['carrier' => $carrier->value]]);
            Audit::create(['action' => 'postage.adjustment', 'actor_user_id' => $actor, 'subject_id' => $op->id, 'details' => ['reference' => $reference, 'cents' => $delta]]);
            app(MarketplaceNotifications::class)->postage($line, $id, $carrier->value.' postage '.($delta > 0 ? 'credit' : 'charge').' of $'.number_format(abs($delta) / 100, 2).' recorded. Review your shipping balance.');
        });
    }
}
