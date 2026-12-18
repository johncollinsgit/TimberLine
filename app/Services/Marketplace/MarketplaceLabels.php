<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\LedgerEntry;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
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
    public const KINDS = ['fedex_label', 'usps_label'];

    public const ADJUSTMENTS = ['fedex_adjustment', 'usps_adjustment'];

    public const DELIVERY_CONFIRMED = 'postage.delivery_confirmed';

    public const HOLDS = ['sending', 'void_pending', 'review'];

    private const RETIRED = ['voided', 'unused'];

    public function __construct(private MarketplaceLabelEvidence $provider) {}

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
            ->where(fn ($q) => $q->whereNull('statement_id')->orWhereIn('statement_id', Statement::select('id')->where('status', '!=', 'paid')))
            ->selectRaw('maker_id, SUM(amount_cents) AS balance')->groupBy('maker_id')->havingRaw('SUM(amount_cents) < 0');
    }

    public function attention(): array
    {
        return ['unresolved' => Operation::whereIn('kind', self::KINDS)->whereIn('status', self::HOLDS)->count(),
            'negative' => $this->negativeBalances()->get()->count()];
    }

    public function blocked(int $makerId): bool
    {
        return $this->negativeBalances()->where('maker_id', $makerId)->first() !== null
            || Operation::whereIn('kind', self::KINDS)->whereIn('status', self::HOLDS)
                ->whereIn('subject_id', OrderLine::select('id')->where('maker_id', $makerId)
                    ->whereHas('order', fn ($q) => $q->where('test_mode', false)))->exists();
    }

    public function active(OrderLine $line): bool
    {
        return $line->order->group_key === 'shipping' && isset($line->order->checkout?->snapshot['carrier'])
            && Operation::whereIn('kind', self::KINDS)->whereNotIn('status', self::RETIRED)
                ->whereIn('subject_id', OrderLine::select('id')->where('order_id', $line->order_id)->where('maker_id', $line->maker_id))->exists();
    }

    public function assertShippable(OrderLine $line, array $data): void
    {
        $this->check(! $this->active($line),
            'Use the shipping page to confirm handoff or void all unused labels first.');
    }

    private function uuid(array $box): string
    {
        $name = strtolower($box['carrier']);

        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'mm-'.$name.':'.$box['account'].':'.$box['shipment_id'])->toString();
    }

    /** The index refers to the frozen parcel list, never posted shipment IDs or addresses. */
    public function boxes(Order $order, int $makerId): Collection
    {
        $boxes = collect($order->checkout?->snapshot['carrier']['parcels'] ?? [])->whereStrict('maker_id', $makerId);
        abort_unless(in_array($order->provider, ['stripe', 'paypal'], true) && $order->group_key === 'shipping' && $boxes->isNotEmpty(), 404);

        $carrier = MarketplaceCarrier::forBox($boxes->first());
        $account = $boxes->first()['account'] ?? $order->checkout->snapshot['carrier']['account'] ?? null;
        $repack = $carrier->operation('repack');
        $requote = $carrier->operation('requote');
        $active = Operation::whereIn('kind', [$requote, $repack])->where('status', 'quoted')
            ->whereIn('subject_id', $order->lines()->where('maker_id', $makerId)->select('id'))->get();
        // A repack supersedes only this maker's plan. The paid receipt is immutable.
        $plan = $active->firstWhere('kind', $repack);
        if ($plan) {
            $boxes = collect($plan->payload['parcels']);
        }
        $quotes = $active->where('kind', $requote)->keyBy(fn ($op) => $op->payload['index']);
        $boxes = $boxes->map(function (array $box, int $index) use ($carrier, $account, $quotes, $plan, $makerId, $requote) {
            $box += ['carrier' => MarketplaceCarrier::FedEx->value, 'account' => $account];
            abort_unless($box['maker_id'] === $makerId && $box['carrier'] === $carrier->value && $box['account'] === $account, 409);
            $quote = $quotes->get($index) ?? $plan;
            if ($quote?->kind === $requote) {
                $box = array_replace($box, $quote->payload['rate']);
            }

            return $box + ['quote' => $quote, 'uuid' => $this->uuid($box)];
        });
        $operations = Operation::whereIn('uuid', $boxes->pluck('uuid'))->get()->keyBy('uuid');

        return $boxes->map(function (array $box, int $index) use ($order, $makerId, $operations) {
            $operation = $operations->get($box['uuid']);
            abort_if($operation && ($operation->kind !== MarketplaceCarrier::forBox($box)->operation('label') || $operation->payload['order'] !== $order->id
                || $operation->payload['maker'] !== $makerId || $operation->payload['index'] !== $index), 409);

            return $box + ['operation' => $operation];
        });
    }

    private function locked(Order $order, int $makerId): array
    {
        // Serialize new costs with statement approval, then lock the order and its lines.
        Setting::whereKey(1)->lockForUpdate()->firstOrFail();
        $order = Order::lockForUpdate()->findOrFail($order->id);
        $lines = $order->lines()->where('maker_id', $makerId)->orderBy('id')->lockForUpdate()->get();
        abort_if($lines->isEmpty(), 404);

        return [$order, $lines, $this->boxes($order, $makerId)];
    }

    public function purchasesEnabled(Order $order, Maker $maker, array $box): bool
    {
        $carrier = MarketplaceCarrier::forBox($box);

        return $carrier->labelsReady($order->test_mode) && $box['account'] === $carrier->account()
            && ($carrier !== MarketplaceCarrier::Usps || MarketplaceCarrier::supportsUsps($maker));
    }

    private function paid(Order $order): void
    {
        $verified = $order->provider === 'paypal' ? app(MarketplacePayPal::class)->reconcile($order->checkout)
            : app(MarketplaceNativeCheckout::class)->reconcile($order->checkout);
        $this->check($verified?->id === $order->id, 'Confirm the original payment before shipping.');
    }

    private function clearForShipping(Order $order, Collection $lines): void
    {
        $this->check($order->status === 'paid' && $order->checkout->status === 'paid' && $order->currency === 'USD'
            && ! app(MarketplaceOrders::class)->financialReviewPending($order)
            && Maker::whereKey($lines->first()->maker_id)->where('status', 'approved')->exists(),
            'Resolve payment, refund and shipping reviews before shipping.');
        $this->check(! $lines->contains(fn ($line) => $line->fulfilled_at), 'This order has already shipped.');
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
        $carrier = MarketplaceCarrier::forBox($boxes->first());
        $this->check($this->purchasesEnabled($order, $lines->first()->maker, $boxes->first())
            && $order->test_mode !== app(\App\Services\ManagedWebsite\WebsiteStripeService::class)->live()
            && ($order->test_mode || ! $this->blocked($maker)),
            'Label purchases are paused. Check the original carrier account and your balance.');
        $this->check(hash_equals($this->repackVersion($lines, $boxes), $version)
            && $lines->contains(fn ($line) => $line->refunded_quantity > 0) && ! $this->contentsMatch($lines, $boxes),
            'The order changed. Refresh before repacking.');
        $this->check(! $this->active($lines->first()), 'Wait for the carrier to confirm every unused label is void before repacking.');
        $first = $boxes->first();
        $this->check($boxes->every(fn ($box) => $box['service'] === $first['service']
            && $box['origin'] === $first['origin'] && $box['return'] === $first['return']),
            'Contact support to review shipments with different services or addresses.');
        $remaining = $lines->filter(fn ($line) => $line->quantity > $line->refunded_quantity);
        $this->check($remaining->isNotEmpty(), 'There are no remaining items to ship.');
        $listings = Listing::with('maker')->where('maker_id', $maker)->whereKey($remaining->pluck('listing_id'))->get()->keyBy('id');
        $this->check($listings->count() === $remaining->count(), 'Confirm the remaining items and packing settings with support.');
        $entries = $remaining->map(fn ($line) => ['listing' => $listings->get($line->listing_id),
            'quantity' => $line->quantity - $line->refunded_quantity])->values()->all();
        $packed = app(MarketplaceShipping::class)->pack($entries, $carrier);
        foreach ($packed as $parcel) {
            $this->check($parcel['origin'] == $first['origin'] && $parcel['return'] == $first['return'],
                'Your shipping address changed. Contact support before replacing the shipment.');
        }

        return [$packed, $order->checkout->snapshot['carrier']['destination'], $first['service']];
    }

    public function repack(Order $order, int $makerId, int $identity, string $version): void
    {
        $before = DB::transaction(function () use ($order, $makerId, $version) {
            [$current, $lines, $boxes] = $this->locked($order, $makerId);

            return $this->repackInputs($current, $lines, $boxes, $version);
        });
        [$packed, $destination, $service] = $before;
        $choices = app(MarketplaceShipping::class)->rate($packed, $destination);
        $parcels = collect($choices)->first(fn ($rates) => count($rates) === count($packed)
            && collect($rates)->every(fn ($rate) => $rate['service'] === $service));
        $this->check((bool) $parcels, 'The original shipping service is unavailable for the new boxes. Contact support.');
        DB::transaction(function () use ($order, $makerId, $identity, $version, $before, $parcels) {
            [$order, $lines, $boxes] = $this->locked($order, $makerId);
            $this->check($before === $this->repackInputs($order, $lines, $boxes, $version),
                'Packing settings changed. Check the order and try again.');
            $original = collect($order->checkout->snapshot['carrier']['parcels'])->pluck('shipment_id');
            $this->check($this->contentsMatch($lines, collect($parcels))
                && $original->merge($boxes->pluck('shipment_id'))->intersect(array_column($parcels, 'shipment_id'))->isEmpty()
                && ! Operation::whereIn('uuid', array_map(fn ($box) => $this->uuid($box), $parcels))->exists(),
                'The carrier returned an existing shipment. No changes were saved.');
            $carrier = MarketplaceCarrier::forBox($boxes->first());
            Operation::whereIn('subject_id', $lines->pluck('id'))->whereIn('kind', [$carrier->operation('requote'), $carrier->operation('repack')])
                ->where('status', 'quoted')->update(['status' => 'superseded']);
            $line = $lines->first(fn ($line) => $line->quantity > $line->refunded_quantity);
            $plan = Operation::create(['uuid' => Uuid::uuid4()->toString(), 'kind' => $carrier->operation('repack'), 'status' => 'quoted',
                'subject_id' => $line->id, 'payload' => compact('identity', 'version', 'parcels')]);
            Audit::create(['identity_id' => $identity, 'action' => 'postage.repacked', 'subject_id' => $plan->id,
                'details' => ['order' => $order->id, 'maker' => $makerId, 'boxes' => count($parcels)]]);
        });
    }

    public function replace(Order $order, int $makerId, int $index, int $identity): void
    {
        $boxes = $this->boxes($order, $makerId);
        $box = $boxes->get($index);
        abort_unless($box, 404);
        $this->available($order, $order->lines()->where('maker_id', $makerId)->get(), $boxes);
        $prior = $box['operation'];
        $expired = ! $prior && $box['quote']?->created_at->addMinutes(15)->isPast();
        $carrier = MarketplaceCarrier::forBox($box);
        $this->check(($prior?->status === 'voided' || $expired)
            && $this->purchasesEnabled($order, Maker::findOrFail($makerId), $box)
            && $order->test_mode !== app(\App\Services\ManagedWebsite\WebsiteStripeService::class)->live()
            && ($order->test_mode || ! $this->blocked($makerId)),
            'Check your carrier connection and wait for confirmation of the void before requesting a replacement.');
        $original = \Illuminate\Support\Arr::only($box, ['maker_id', 'origin', 'return', 'items', 'parcel', 'service', 'carrier', 'account']);
        $choices = app(MarketplaceShipping::class)->rate([$original], $order->checkout->snapshot['carrier']['destination']);
        $choice = collect($choices)->pluck(0)->firstWhere('service', $original['service']);
        $this->check($choice && $choice['shipment_id'] !== $box['shipment_id'],
            'The original service is unavailable. Contact support before changing delivery.');
        $rate = \Illuminate\Support\Arr::only($choice, ['shipment_id', 'rate_id', 'days', 'cents', 'address_hash']);
        DB::transaction(function () use ($order, $makerId, $identity, $index, $box, $rate, $carrier) {
            [$order,$lines,$boxes] = $this->locked($order, $makerId);
            $this->available($order, $lines, $boxes);
            $current = $boxes->get($index);
            $this->check((bool) $current, 'This parcel changed. Refresh before continuing.');
            $this->check($this->purchasesEnabled($order, $lines->first()->maker, $current)
                && $box['uuid'] === $current['uuid'] && $box['operation']?->status === $current['operation']?->status
                && ! $boxes->contains('shipment_id', $rate['shipment_id'])
                && ! Operation::where('uuid', $this->uuid($rate + $current))->exists(),
                'This shipment changed. Refresh this page before requesting a replacement.');
            if ($current['quote']?->kind === $carrier->operation('requote')) {
                $current['quote']->update(['status' => 'superseded']);
            }
            $prior = $box['operation']?->uuid ?? $box['quote']->uuid;
            Operation::create(['uuid' => Uuid::uuid4()->toString(), 'kind' => $carrier->operation('requote'), 'status' => 'quoted',
                'subject_id' => $lines->first(fn ($line) => isset($box['items'][$line->listing_id]))->id, 'payload' => compact('identity', 'prior', 'index', 'rate')]);
        });
    }

    public function buy(Order $order, int $makerId, int $index, int $accepted, int $identity, ?string $quote = null): Operation
    {
        $box = $this->boxes($order, $makerId)->get($index);
        abort_unless($box && $box['cents'] === $accepted, 422);
        $this->check($box['quote']?->uuid === $quote && (! $quote || $box['operation'] || $box['quote']->created_at->addMinutes(15)->isFuture()),
            'Review the current replacement price before buying.');
        if ($box['operation']) {
            return $box['operation'];
        }
        $this->check($this->purchasesEnabled($order, Maker::findOrFail($makerId), $box),
            'Label purchases are paused. You can still review existing shipments.');
        $this->paid($order);
        $this->provider->shipment($order, $box, 'preflight');
        $op = DB::transaction(function () use ($order, $makerId, $index, $identity, $box) {
            [$order,$lines,$boxes] = $this->locked($order, $makerId);
            $this->check(isset($boxes[$index]) && ! $boxes[$index]['operation'] && $box['uuid'] === $boxes[$index]['uuid']
                && $box['quote']?->uuid === $boxes[$index]['quote']?->uuid,
                'This shipment already has a label request. Refresh its status.');
            $this->check(! $box['quote'] || $box['quote']->created_at->addMinutes(15)->isFuture(), 'This quote expired. Check the current rate before buying.');
            $this->available($order, $lines, $boxes);
            $this->check($this->purchasesEnabled($order, $lines->first()->maker, $box)
                && ($order->test_mode || ! $this->blocked($makerId)), 'Check your carrier, balance and pending shipment reviews.');

            return Operation::create(['uuid' => $this->uuid($box), 'kind' => MarketplaceCarrier::forBox($box)->operation('label'), 'subject_id' => $lines->first(fn ($line) => isset($box['items'][$line->listing_id]))->id,
                'status' => 'sending', 'payload' => ['maker' => $makerId, 'order' => $order->id, 'index' => $index,
                    'shipment' => $box['shipment_id'], 'carrier' => $box['carrier'], 'identity' => $identity, 'test' => $order->test_mode]]);
        });

        // A crash or timeout leaves a durable hold. Recovery only GETs this exact shipment.
        return $this->sync($op, 'buy');
    }

    public static function canVoid(Operation $op): bool
    {
        return $op->status === 'purchased' && in_array($op->result['status'], ['unknown', 'pre_transit'], true)
            && ! $op->result['refund']
            && (MarketplaceCarrier::forBox($op->payload) !== MarketplaceCarrier::Usps || $op->created_at->gt(now()->subDays(30)));
    }

    public function requestVoid(Operation $op, int $identity): Operation
    {
        if (in_array($op->status, ['void_pending', 'voided'], true)) {
            return $op;
        }
        $op = $this->refresh($op);
        DB::transaction(function () use ($op, $identity) {
            $op = Operation::lockForUpdate()->findOrFail($op->id);
            $this->check(self::canVoid($op), 'Only an unused label within the carrier refund window can be voided.');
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

    private function sync(Operation $op, string $action): Operation
    {
        abort_unless(in_array($op->kind, self::KINDS, true), 404);
        if (in_array($op->status, self::RETIRED, true)) {
            return $op;
        }
        ['order' => $orderId,'maker' => $makerId,'index' => $index] = $op->payload;
        $order = Order::findOrFail($orderId);
        $box = $this->boxes($order, $makerId)[$index];
        abort_unless($box['operation']?->id === $op->id, 409);
        $evidence = $this->provider->shipment($order, $box, $action);

        return DB::transaction(function () use ($order, $makerId, $op, $evidence, $action) {
            [$order,$lines] = $this->locked($order, $makerId);
            $current = Operation::lockForUpdate()->findOrFail($op->id);
            if ($current->status !== $op->status) {
                return $current;
            }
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

                return $current;
            }
            if (! $current->result) {
                $this->entry($line, 'postage', -$evidence['cents'], $current->uuid);
            }
            $status = match ($evidence['refund']) {
                'refunded' => 'voided',
                'submitted' => 'void_pending',
                'rejected','not_applicable' => $line->fulfilled_at ? 'shipped' : 'purchased',
                default => $current->status === 'sending' ? 'purchased' : $current->status,
            };
            if ($status === 'voided') {
                $this->entry($line, 'postage_void', $evidence['cents'], $current->uuid);
                $carrier = MarketplaceCarrier::forBox($current->payload);
                app(MarketplaceNotifications::class)->postage($line, $current->uuid, $carrier->value.' confirmed the void. Postage was credited back.', $carrier);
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
        $this->check(in_array($op->kind, self::KINDS, true) && in_array($op->status, ['purchased', 'shipped', 'delivered'], true), 'Only active labels can be printed.');
        $order = Order::findOrFail($op->payload['order']);
        $box = $this->boxes($order, $op->payload['maker'])[$op->payload['index']];
        abort_unless($box['operation']?->id === $op->id, 409);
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
        $base = match ($carrier) {
            MarketplaceCarrier::Usps => 'https://tools.usps.com/go/TrackConfirmAction?tLabels=',
            MarketplaceCarrier::FedEx => 'https://www.fedex.com/fedextrack/?trknbr=',
        };

        return ['carrier' => $carrier->value, 'number' => $code, 'status' => $status, 'url' => $base.rawurlencode($code)];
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
        $key = MarketplaceCarrier::forBox($op->payload)->operation('tracking');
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

    private static function trackedKinds(): array
    {
        $kinds = [];
        foreach (MarketplaceCarrier::cases() as $carrier) {
            if ($carrier->configured() && $carrier->config('live_verified')
                && ($carrier !== MarketplaceCarrier::Usps || ! $carrier->testMode())) {
                $kinds[] = $carrier->operation('label');
            }
        }

        return $kinds;
    }

    public static function trackingEnabled(): bool
    {
        return config('marketplace.enabled') && self::trackedKinds() !== [];
    }

    /** Only already handed-off live shipments can be polled. No payment or label write endpoints. */
    public function refreshTracking(int $limit = 20): int
    {
        if (! self::trackingEnabled()) {
            return 0;
        }
        $queue = Operation::whereIn('kind', self::trackedKinds())->where('status', 'shipped')
            ->whereIn('subject_id', OrderLine::select('id')->whereHas('order', fn ($q) => $q->where('test_mode', false))
                ->where('fulfilled_at', '>=', now()->subDays(60)))
            ->where('updated_at', '<=', now()->subMinutes(30))->oldest('updated_at')->orderBy('id')
            ->limit(max(1, min(20, $limit)))->get();
        $count = 0;
        foreach ($queue as $op) {
            // Rotate failures and terminal shipments out of the front of a bounded batch.
            $claimed = Operation::whereKey($op->id)->where('status', 'shipped')->where('updated_at', $op->updated_at)
                ->update(['updated_at' => now()]);
            if (! $claimed || ($op->result['status'] ?? '') === 'delivered') {
                continue;
            }
            try {
                $this->sync($op, 'track');
                $count++;
            } catch (ValidationException|\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface|\Illuminate\Database\Eloquent\ModelNotFoundException) {
                \Illuminate\Support\Facades\Log::warning('Carrier tracking could not be verified.', ['operation_id' => $op->id]);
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
            $this->check($expected === self::handoff($boxes), 'The labels changed. Review each box before handoff.');
            $this->available($order, $lines, $boxes);
            $lines = $lines->filter(fn ($line) => $line->quantity > $line->refunded_quantity);
            $details = $order->fulfillment_details ?? [];
            $carrier = MarketplaceCarrier::forBox($boxes->first());
            $key = $carrier->operation('tracking');
            foreach ($boxes as $box) {
                $op = Operation::lockForUpdate()->findOrFail($box['operation']->id);
                $this->check($op->status === 'purchased', 'Every parcel needs an active label before handoff.');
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
                app(MarketplaceNotifications::class)->pickupOrderNotice($lines->first(), $carrier->operation('shipped'), (string) $lines->first()->id,
                    'Order '.$order->number.' shipped with '.$carrier->value.'. Track your packages in Your orders.');
            }
            app(MarketplaceOrders::class)->releaseEarnings($order);
        });
    }

    /** Release a stale transport hold only with provider confirmation and HQ evidence.
     * A failed purchase is retired permanently, never retried. */
    public function resolve(Operation $op, int $actor, string $evidence): void
    {
        $this->check(in_array($op->kind, self::KINDS, true) && in_array($op->status, ['sending', 'void_pending'], true)
            && $op->updated_at->lt(now()->subMinutes(15)) && strlen(trim($evidence)) >= 10,
            'Allow 15 minutes for the provider to settle and record the provider support reference.');
        $order = Order::findOrFail($op->payload['order']);
        $box = $this->boxes($order, $op->payload['maker'])[$op->payload['index']];
        abort_unless($box['operation']?->id === $op->id, 409);
        $pendingBuy = $op->status === 'sending';
        $response = $this->provider->shipment($order, $box, $pendingBuy ? 'unused' : 'refresh');
        $this->check($pendingBuy || ($response['label'] === $op->result['label'] && $response['tracking'] === $op->result['tracking'] && ! $response['refund']),
            'The provider has an active request. Refresh its status instead.');
        DB::transaction(function () use ($order, $op, $actor, $evidence, $pendingBuy) {
            [$order] = $this->locked($order, $op->payload['maker']);
            $current = Operation::lockForUpdate()->findOrFail($op->id);
            abort_unless($current->status === $op->status, 409);
            $current->update(['status' => $pendingBuy ? 'unused' : 'purchased', 'payload' => [...$current->payload, 'support_reference' => $evidence]]);
            Audit::create(['action' => 'postage.request_absent', 'actor_user_id' => $actor, 'subject_id' => $op->id]);
            app(MarketplaceOrders::class)->releaseEarnings($order);
        });
    }

    public function adjust(Operation $op, int $actor, string $reference, string $evidence, int $delta): void
    {
        $this->check(in_array($op->kind, self::KINDS, true) && $op->result && $delta !== 0 && abs($delta) <= 100000
            && preg_match('/^[A-Z0-9][A-Z0-9._:-]{4,99}$/D', strtoupper($reference)) && strlen(trim($evidence)) >= 10,
            'Provide a carrier adjustment ID, invoice evidence and a nonzero confirmed amount.');
        DB::transaction(function () use ($op, $actor, $reference, $evidence, $delta) {
            [$order,$lines] = $this->locked(Order::findOrFail($op->payload['order']), $op->payload['maker']);
            $line = $lines->firstWhere('id', $op->subject_id);
            $carrier = MarketplaceCarrier::forBox($op->payload);
            $prefix = $carrier === MarketplaceCarrier::Usps ? 'usps:' : '';
            $id = hash('sha256', $prefix.($order->test_mode ? 'test:' : 'live:').strtoupper($reference));
            $this->check(! LedgerEntry::where('source_key', 'postage_adjustment:'.$id)->exists(), 'This adjustment has already been recorded.');
            $this->entry($line, 'postage_adjustment', $delta, $id);
            Operation::create(['uuid' => Uuid::uuid5(Uuid::NAMESPACE_URL, 'mm-adjust:'.$id)->toString(), 'kind' => $carrier->operation('adjustment'),
                'subject_id' => $op->id, 'status' => 'completed', 'actor_user_id' => $actor, 'payload' => compact('reference', 'evidence', 'delta')]);
            Audit::create(['action' => 'postage.adjustment', 'actor_user_id' => $actor, 'subject_id' => $op->id, 'details' => ['reference' => $reference, 'cents' => $delta]]);
            app(MarketplaceNotifications::class)->postage($line, $id, $carrier->value.' postage '.($delta > 0 ? 'credit' : 'charge').' of $'.number_format(abs($delta) / 100, 2).' recorded. Review your shipping balance.', $carrier);
        });
    }
}
