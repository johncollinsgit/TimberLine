<?php

namespace App\Services\Marketplace;

use App\Mail\MarketplaceOrderUpdateMail;
use App\Models\Marketplace\Audit;
use App\Models\Marketplace\EventPickupLine;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use App\Models\Marketplace\PickupLocation;
use App\Models\Marketplace\Store;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Ramsey\Uuid\Uuid;
use Throwable;

class OrderUpdateEmails
{
    public const KIND = 'mm_order_email';

    public function enabled(): bool
    {
        return config('marketplace.enabled') && config('marketplace.checkout_provider') === 'everbranch'
            && config('marketplace-mail.order_updates_enabled')
            && filter_var(config('marketplace-mail.order_from_address'), FILTER_VALIDATE_EMAIL);
    }

    public function paid(Order $order): void
    {
        // Reconciliation and later enablement cannot backfill a historical receipt.
        if (! $order->wasRecentlyCreated) {
            return;
        }
        $this->enqueue($order, 'paid', 'paid', null, null, true);
    }

    /** The original provider refund and supplier debit must already be reconciled. */
    public function refund(Order $order, Operation $refund): void
    {
        if (! $this->enabled()) {
            return;
        }
        $data = $refund->payload;
        $result = $refund->result;
        if ($refund->kind !== 'native_refund' || $refund->status !== 'completed'
            || ($result['status'] ?? null) !== 'succeeded' || ($result['currency'] ?? null) !== 'usd'
            || ! is_string($result['id'] ?? null) || ! is_int($data['quantity'] ?? null) || $data['quantity'] < 0
            || ! is_int($result['amount'] ?? null) || $result['amount'] < 1
            || $result['amount'] !== ($data['expected_cents'] ?? null)
            || ! $order->lines()->whereKey($refund->subject_id)->exists()) {
            return;
        }
        if (($data['quantity'] ?? -1) > 0 && ! DB::table('marketplace_ledger_entries')
            ->where('order_line_id', $refund->subject_id)->where('kind', 'refund')
            ->where('source_key', 'native-refund:'.$result['id'].':'.$refund->subject_id)->exists()) {
            return;
        }
        if (($data['quantity'] ?? -1) === 0
            && ($order->fresh()->shipping_refunds[$result['id']]['operation_uuid'] ?? null) !== $refund->uuid) {
            return;
        }
        $this->enqueue($order, 'refunded', 'refund:'.$refund->uuid, [$refund->subject_id], $result['amount'], true,
            [$refund->subject_id => $data['quantity']]);
    }

    public function fulfillment(OrderLine $line, string $action): void
    {
        if (! $this->enabled()) {
            return;
        }
        $line->refresh();
        if (! in_array($action, ['ready', 'collected', 'shipped'], true)
            || ($action === 'ready' ? $line->fulfillment_status !== 'ready'
                : $line->fulfillment_status !== 'fulfilled' || ! $line->fulfilled_at)) {
            return;
        }
        $this->enqueue($line->order, $action, $action.':'.$line->id, [$line->id]);
    }

    public function shipment(Order $order, Collection $lines, string $handoff): void
    {
        if (! $this->enabled()) {
            return;
        }
        $eligible = $lines->filter(fn (OrderLine $line) => $line->order_id === $order->id
            && $line->fulfillment_status === 'fulfilled' && $line->fulfilled_at && filled($line->tracking_number));
        if ($eligible->isNotEmpty() && $eligible->count() === $lines->count()) {
            $this->enqueue($order, 'shipped', 'handoff:'.$handoff, $eligible->pluck('id')->all());
        }
    }

    /** Use the normal scoped outbox. The private order always resolves the latest booth. */
    public function booth(OrderLine $line, string $event): void
    {
        if ($line->eventPickup && EventBooths::collectingAtEvent($line->order, $line, $line->eventPickup)) {
            $this->enqueue($line->order, 'booth', $event, [$line->id]);
        }
    }

    public function delivered(Order $order, Operation $label): void
    {
        if (! $this->enabled()) {
            return;
        }
        if ($label->kind !== MarketplaceLabels::KIND || $label->status !== 'delivered'
            || ($label->result['status'] ?? null) !== 'delivered'
            || ! Audit::where('action', MarketplaceLabels::DELIVERY_CONFIRMED)->where('subject_id', $label->id)->exists()) {
            return;
        }
        $tracking = $label->result['tracking'] ?? null;
        if (! is_string($tracking) || $tracking === '') {
            return;
        }
        $lines = $order->lines->filter(fn (OrderLine $line) => $line->fulfilled_at
            && collect($order->fulfillment_details['fedex_tracking'][$line->id] ?? [])
                ->contains(fn ($package) => ($package['number'] ?? null) === $tracking && ($package['status'] ?? null) === 'delivered'));
        if ($lines->isNotEmpty() && $lines->contains('id', $label->subject_id)) {
            $this->enqueue($order, 'delivered', 'delivery:'.$label->uuid, $lines->pluck('id')->all());
        }
    }

    /** One transactional reminder per order and market date, even for multiple maker booths. */
    public function marketPickup(EventPickupLine $pickup): void
    {
        if (! config('marketplace.market_reminders') || ! $this->enabled() || ! $pickup->line?->order?->identity_id
            || ! $this->pickupCurrent($pickup->line->order, $pickup->line, $pickup)) {
            return;
        }

        $order = $pickup->line->order;
        $rows = $order->lines()->with('eventPickup')->get()->filter(fn (OrderLine $item) => $item->eventPickup?->market_id === $pickup->market_id && EventBooths::collectingAtEvent($order, $item, $item->eventPickup));
        if ($rows->isNotEmpty()) {
            $this->enqueue($order, 'pickup_reminder', 'market-pickup:'.$pickup->market_id, $rows->modelKeys());
        }
    }

    private function pickupCurrent(Order $order, OrderLine $line, EventPickupLine $pickup): bool
    {
        if (! $pickup->reminder_at?->lte(now()) || ! EventBooths::collectingAtEvent($order, $line, $pickup)
            || ! ($market = $pickup->market) || $market->status !== 'published' || $market->superseded_by_market_id
            || ! $market->ends_at?->isFuture() || ! $market->starts_at?->copy()->subDay()->equalTo($pickup->reminder_at)) {
            return false;
        }
        app(MarketNotices::class)->attach($market->newCollection([$market]));

        return ! $market->hasCancellationNotice;
    }

    /** Only durable application facts are snapshotted here. Provider traffic happens in run(). */
    private function enqueue(Order $original, string $kind, string $event, ?array $lineIds = null, ?int $amount = null, bool $notifyMakers = false, array $quantities = []): void
    {
        if (! $this->enabled()) {
            return;
        }
        DB::transaction(function () use ($original, $kind, $event, $lineIds, $amount, $notifyMakers, $quantities): void {
            $order = Order::with('checkout', 'lines.maker')->lockForUpdate()->findOrFail($original->id);
            $store = app(MarketplaceAccess::class)->store();
            if (! $this->scoped($order, $store, $kind, $order->provider) || ($kind !== 'refunded' && $order->review_required)) {
                return;
            }
            $lines = $order->lines->when($lineIds !== null, fn ($items) => $items->whereIn('id', $lineIds));
            if ($lines->isEmpty() || ($lineIds !== null && $lines->count() !== count(array_unique($lineIds)))) {
                return;
            }
            if ($kind === 'paid' && $lines->contains(fn (OrderLine $line) => $line->refunded_quantity > 0
                || $line->fulfilled_at || $line->fulfillment_status !== 'unfulfilled')) {
                return;
            }
            $items = $lines->mapWithKeys(fn (OrderLine $line) => [
                $line->id => OrderEmailItem::snapshot($order, $store, $line, $quantities[$line->id] ?? null),
            ]);
            if ($items->contains(fn (array $item) => ! $item || ($kind !== 'refunded' && ! $item['quantity']))) {
                return;
            }
            $email = strtolower(trim($order->customer['email'] ?? ''));
            $member = $order->identity_id ? Identity::whereKey($order->identity_id)->where('active', true)->where('email', $email)->first() : null;
            if (! filter_var($email, FILTER_VALIDATE_EMAIL) || ! hash_equals($order->email_hash ?? '', hash('sha256', $email))
                || ($order->identity_id && ! $member)) {
                return;
            }
            $marker = Operation::firstOrCreate(['uuid' => Uuid::uuid5(Uuid::NAMESPACE_URL,
                'markets-and-makers:order-email-event:'.$store->id.':'.$order->id.':'.$event)->toString()],
                ['kind' => 'mm_order_email_event', 'subject_id' => $order->id, 'status' => 'queued',
                    'payload' => ['store' => (int) $store->id, 'tenant' => (int) $store->tenant_id, 'event' => $event]]);
            if (! $marker->wasRecentlyCreated) {
                return;
            }
            $this->record($order, $store, $items, $kind, $event, $email, null, $member?->id, $amount);
            if ($notifyMakers) {
                foreach ($lines->groupBy('maker_id') as $makerId => $makerLines) {
                    $makerItems = $items->only($makerLines->pluck('id')->all());
                    foreach (Membership::with('identity')->where('maker_id', $makerId)->where('role', 'owner')->where('active', true)->get() as $owner) {
                        if ($owner->identity?->active && filter_var($owner->identity->email, FILTER_VALIDATE_EMAIL)) {
                            $this->record($order, $store, $makerItems, $kind, $event, $owner->identity->email, $makerId, $owner->identity_id, null);
                        }
                    }
                }
            }
        });
    }

    private function scoped(Order $order, ?Store $store, string $kind, string $provider): bool
    {
        $merchant = $order->checkout?->snapshot['merchant'] ?? [];

        return $store && $store->verified_at && $store->tenant && OrderEmailPayment::matches($order, $store, $kind, $provider)
            && $order->status === 'paid' && ! $order->test_mode && $order->currency === 'USD'
            && $order->checkout->status === 'paid' && $order->checkout->paid_at
            && (int) ($merchant['store_id'] ?? 0) === (int) $store->id
            && (int) ($merchant['tenant_id'] ?? 0) === (int) $store->tenant_id && ($merchant['livemode'] ?? null) === true
            && filter_var('https://'.$store->host, FILTER_VALIDATE_URL) && ! strpbrk($store->host, '/?#@');
    }

    private function record(Order $order, Store $store, Collection $items, string $kind, string $event, string $email, ?int $maker, ?int $identity, ?int $amount): void
    {
        $role = $maker ? 'maker:'.$maker.':'.$identity : 'buyer';
        $uuid = Uuid::uuid5(Uuid::NAMESPACE_URL, 'markets-and-makers:order-email:'.$store->id.':'.$order->id.':'.$event.':'.$role)->toString();
        $payload = [
            'store' => (int) $store->id, 'tenant' => (int) $store->tenant_id, 'host' => $store->host,
            'order' => (int) $order->id, 'number' => $order->number, 'kind' => $kind, 'event' => $event,
            'to' => strtolower(trim($email)), 'maker' => $maker, 'identity' => $identity,
            'from' => config('marketplace-mail.order_from_address'),
            'reply_to' => config('marketplace-mail.order_reply_to') ?: config('marketplace-mail.order_from_address'),
            'mailer' => config('mail.default'), 'transport' => config('mail.mailers.'.config('mail.default').'.transport'),
            'url' => 'https://'.$store->host.($maker
                ? '/maker/'.$maker.'?tab=orders&detail=line-'.$items->first()['id']
                : '/account/orders/'.$order->id.(in_array($kind, ['booth', 'pickup_reminder'], true) ? '#market-pickup-'.$items->first()['id'] : '')),
            'items' => $items->values()->all(),
            'amount_cents' => $kind === 'paid' && ! $maker ? $order->total_cents : $amount,
            'currency' => 'USD', 'occurred_at' => now()->toIso8601String(),
        ];
        if ($kind === 'pickup_reminder') {
            $market = $order->lines->find($items->first()['id'])?->eventPickup?->market;
            if (! $market) {
                return;
            }
            $payload['payment_provider'] = $order->provider;
            $payload['pickup'] = ['market_id' => $market->id, 'name' => $market->name,
                'when' => $market->pickupWindow(), 'address' => $market->address];
        }
        // A checkout is one delivery group. A zero shipping charge can also mean free shipping.
        if ($kind === 'paid' && ($method = $this->deliveryMethod($order))) {
            $payload['delivery'] = $method;
        }
        if (in_array($kind, ['paid', 'ready'], true) && $this->deliveryMethod($order) === 'pickup'
            && ($place = $this->pickupPlace($order, $payload['items']))) {
            $payload['pickup_place'] = $place;
        }
        if ($kind === 'paid' && $maker === null && ($breakdown = $this->breakdown($order, $items))) {
            $payload['breakdown'] = $breakdown;
        }
        Operation::firstOrCreate(['uuid' => $uuid], ['kind' => self::KIND, 'subject_id' => $order->id, 'status' => 'pending', 'payload' => $payload]);
    }

    private function deliveryMethod(Order $order): ?string
    {
        $group = (string) $order->group_key;
        if ($group !== $order->checkout?->group_key) {
            return null;
        }

        return $group === 'shipping' ? 'shipping' : (preg_match('/^pickup:[1-9][0-9]*$/D', $group) ? 'pickup' : null);
    }

    /** Show only an agreed public venue. Codes, private notes and changing booth assignments stay in the order. */
    private function pickupPlace(Order $order, array $items): ?array
    {
        if (! empty($order->fulfillment_details['pickup']) || $this->deliveryMethod($order) !== 'pickup') {
            return null;
        }
        $id = (int) substr($order->group_key, 7);
        $location = PickupLocation::where('active', true)->find($id);
        $lines = $order->lines()->whereKey(array_column($items, 'id'))->with('eventPickup.market')->get();
        if (! $location || $lines->isEmpty() || $lines->count() !== count($items)) {
            return null;
        }

        $market = null;
        foreach ($lines as $line) {
            $event = $line->eventPickup;
            if (! $event) {
                continue;
            }
            $date = $event->market;
            if (! $date || ! EventBooths::collectingAtEvent($order, $line, $event)
                || $date->status !== 'published' || $date->superseded_by_market_id || ! $date->ends_at?->isFuture()
                || $date->pickup_location_id !== $id || ($market && $market->id !== $date->id)
                || ($event->terms['market_id'] ?? null) !== $date->id || ($event->terms['market'] ?? null) !== $date->name
                || ($event->terms['address'] ?? null) !== $date->address || ($event->terms['timezone'] ?? null) !== $date->timezone
                || ($event->terms['starts_at'] ?? null) !== $date->starts_at?->toIso8601String()
                || ($event->terms['ends_at'] ?? null) !== $date->ends_at->toIso8601String()) {
                return null;
            }
            $market = $date;
        }
        if ($market) {
            if ($lines->contains(fn (OrderLine $line) => ! $line->eventPickup)) {
                return null;
            }
            app(MarketNotices::class)->attach($market->newCollection([$market]));

            return $market->hasCancellationNotice ? null : ['name' => $market->name,
                'when' => $market->pickupWindow(), 'address' => $market->address];
        }

        $saved = $order->checkout->snapshot['pickup'] ?? [];
        if (($saved['id'] ?? null) !== $id || ($saved['name'] ?? null) !== $location->name
            || ($saved['address'] ?? null) !== $location->address || blank($location->name) || blank($location->address)) {
            return null;
        }

        return ['name' => $location->name, 'address' => $location->address];
    }

    /** Never infer a tax or delivery charge from a difference in totals. */
    private function breakdown(Order $order, Collection $items): ?array
    {
        $shipping = $order->shipping_cents;
        $tax = $order->tax_cents;
        if (! is_int($shipping) || ! is_int($tax) || $shipping < 0 || $tax < 0 || $shipping + $tax === 0
            || $items->contains(fn (array $item) => ! is_int($item['line_total_cents']))) {
            return null;
        }
        $subtotal = $items->sum('line_total_cents');
        if ($order->lines->sum('discount_cents') !== $order->discount_cents
            || $subtotal !== $order->merchandise_cents - $order->discount_cents
            || $subtotal + $shipping + $tax !== $order->total_cents) {
            return null;
        }

        return ['subtotal_cents' => $subtotal, 'shipping_cents' => $shipping, 'tax_cents' => $tax];
    }

    /** A claimed or uncertain attempt is never automatically resent. */
    public function run(int $limit = 50): int
    {
        if (! $this->enabled()) {
            return 0;
        }
        $evidence = app(MarketplaceOrderDeliveryEvidence::class);
        $sent = 0;
        $ids = Operation::where('kind', self::KIND)->where('status', 'pending')->oldest('id')
            ->limit(max(1, min(100, $limit)))->pluck('id');
        foreach ($ids as $id) {
            $claim = DB::transaction(function () use ($id, $evidence): ?array {
                $op = Operation::lockForUpdate()->findOrFail($id);
                if ($op->kind !== self::KIND || $op->status !== 'pending') {
                    return null;
                }
                $p = $op->payload;
                $order = Order::with('checkout')->find($op->subject_id);
                $store = app(MarketplaceAccess::class)->store();
                if (! $order || ! $this->scoped($order, $store, $p['kind'], $p['payment_provider'] ?? 'stripe') || ($order->review_required && $p['kind'] !== 'refunded')
                    || $p['store'] !== (int) $store->id || $p['tenant'] !== (int) $store->tenant_id || $p['host'] !== $store->host
                    || $p['order'] !== (int) $order->id || $p['from'] !== config('marketplace-mail.order_from_address')
                    || $p['reply_to'] !== (config('marketplace-mail.order_reply_to') ?: config('marketplace-mail.order_from_address'))
                    || ! filter_var($p['reply_to'], FILTER_VALIDATE_EMAIL) || $p['mailer'] !== config('mail.default')
                    || $p['transport'] !== config('mail.mailers.'.$p['mailer'].'.transport')
                    || ! $this->recipientCurrent($order, $p)
                    || $evidence->suppressed($p)
                    || in_array($p['transport'], ['log', 'failover', 'roundrobin'], true)
                    || (! app()->environment('testing') && $p['transport'] === 'array')) {
                    $op->update(['status' => 'held', 'result' => ['reason' => 'delivery_configuration_or_scope_changed']]);

                    return null;
                }
                if ($p['kind'] === 'ready') {
                    // A refund or handoff can finish while the notice waits for the next dispatch.
                    $item = $p['items'][0] ?? [];
                    $line = $order->lines()->with('eventPickup')->lockForUpdate()->find($item['id'] ?? null);
                    if (! $line || $p['maker'] || count($p['items']) !== 1 || $line->fulfilled_at || $line->eventPickup?->collected_at
                        || ! $order->canShowPickupCode($line) || ($item['quantity'] ?? null) !== $line->quantity - $line->refunded_quantity) {
                        $finished = $line && ($line->fulfilled_at || $line->eventPickup?->collected_at || $line->refunded_quantity === $line->quantity);
                        $op->update(['status' => $finished ? 'superseded' : 'held', 'result' => ['reason' => 'pickup_changed_before_dispatch']]);

                        return null;
                    }
                }
                // Keep the receipt when directions change while queued. Link to current details instead.
                if (isset($p['pickup_place']) && $p['pickup_place'] !== $this->pickupPlace($order, $p['items'])) {
                    unset($p['pickup_place']);
                }
                $op->update(['status' => 'sending', 'result' => ['claimed_at' => now()->toIso8601String(),
                    'mailer' => config('mail.default'), 'attempt' => $evidence->attempt($op)]]);

                return [$op, $p];
            });
            if (! $claim) {
                continue;
            }
            [$claimed, $receipt] = $claim;
            try {
                $message = Mail::to($receipt['to'])->send(new MarketplaceOrderUpdateMail($claimed->uuid,
                    $receipt, $claimed->result['attempt']['reference']));
                $sent += $this->transportResult($claimed, $message?->getMessageId(), $message !== null) ? 1 : 0;
            } catch (Throwable) {
                $sent += $this->transportResult($claimed, null, false) ? 1 : 0;
            }
        }

        return $sent;
    }

    private function transportResult(Operation $claimed, ?string $messageId, bool $accepted): bool
    {
        return DB::transaction(function () use ($claimed, $messageId, $accepted): bool {
            $current = Operation::lockForUpdate()->findOrFail($claimed->id);
            $result = $current->result ?? [];
            if (($result['attempt']['token'] ?? null) !== $claimed->result['attempt']['token']) {
                return false;
            }
            // A signed callback can beat the SMTP acknowledgment or resolve a lost response.
            $status = in_array($current->status, ['held', 'suppressed'], true) ? $current->status
                : (($accepted || isset($result['delivery'])) ? 'sent' : 'unknown');
            $update = $accepted ? ['accepted_at' => now()->toIso8601String(), 'message_id' => $messageId]
                : ['transport_outcome' => 'unknown'];
            $current->update(['status' => $status, 'result' => [...$result, ...$update]]);

            return $status === 'sent';
        });
    }

    private function recipientCurrent(Order $order, array $payload): bool
    {
        if (isset($payload['delivery']) && $payload['delivery'] !== $this->deliveryMethod($order)) {
            return false;
        }
        if ($payload['kind'] === 'pickup_reminder') {
            if (! config('marketplace.market_reminders') || $payload['maker'] || ! $order->identity_id || empty($payload['items'])) {
                return false;
            }
            $lines = $order->lines()->with('eventPickup.market')->get();
            foreach ($payload['items'] as $item) {
                $line = $lines->find($item['id']);
                $pickup = $line?->eventPickup;
                if (! $pickup || $pickup->market_id !== $payload['pickup']['market_id']
                    || $line->quantity - $line->refunded_quantity !== $item['quantity']
                    || ! $this->pickupCurrent($order, $line, $pickup)
                    || $pickup->market->pickupWindow() !== $payload['pickup']['when']
                    || $pickup->market->address !== $payload['pickup']['address']) {
                    return false;
                }
            }
        }
        if ($payload['kind'] === 'booth') {
            $line = $order->lines()->with('eventPickup')->find($payload['items'][0]['id'] ?? null);
            if ($payload['maker'] || ! $line?->eventPickup || ! EventBooths::collectingAtEvent($order, $line, $line->eventPickup)
                || ! app(EventBooths::class)->current($line->eventPickup->market_id, $line->maker_id)) {
                return false;
            }
        }
        if ($payload['maker']) {
            $lineIds = array_column($payload['items'], 'id');
            if (! $lineIds || $order->lines()->where('maker_id', $payload['maker'])->whereKey($lineIds)->count() !== count($payload['items'])) {
                return false;
            }
            if ($payload['kind'] === 'paid' && $order->lines()->where('maker_id', $payload['maker'])
                ->where(fn ($q) => $q->where('refunded_quantity', '>', 0)->orWhereNotNull('fulfilled_at')
                    ->orWhere('fulfillment_status', '!=', 'unfulfilled'))->exists()) {
                return false;
            }

            return Membership::where('maker_id', $payload['maker'])->where('identity_id', $payload['identity'])
                ->where('active', true)->where('role', 'owner')->whereHas('identity', fn ($q) => $q->where('active', true)->where('email', $payload['to']))
                ->exists();
        }
        $email = strtolower(trim($order->customer['email'] ?? ''));

        return $payload['to'] === $email && hash_equals($order->email_hash ?? '', hash('sha256', $email))
            && ($payload['identity'] === null ? $order->identity_id === null
                : $payload['identity'] === (int) $order->identity_id && Identity::whereKey($payload['identity'])->where('active', true)->where('email', $email)->exists());
    }
}
