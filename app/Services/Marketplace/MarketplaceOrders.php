<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Connection;
use App\Models\Marketplace\LedgerEntry;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use App\Models\Marketplace\OrganizerPickupStatement;
use App\Models\Marketplace\Setting;
use App\Models\Marketplace\Statement;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MarketplaceOrders
{
    public const QUERY = <<<'GRAPHQL'
        query MarketplaceOrder($id: ID!) {
          order(id: $id) {
            id name test email processedAt currencyCode displayFinancialStatus taxesIncluded sourceIdentifier
            customAttributes { key value }
            shippingAddress { name address1 address2 city provinceCode zip countryCodeV2 phone }
            totalPriceSet { shopMoney { amount currencyCode } }
            totalTaxSet { shopMoney { amount currencyCode } }
            shippingLines(first: 100) { nodes { discountedPriceSet { shopMoney { amount } } } pageInfo { hasNextPage } }
            transactions(first: 100) { id status kind gateway amountSet { shopMoney { amount } } }
            lineItems(first: 100) {
              nodes { id title quantity sku variant { id } customAttributes { key value }
                originalUnitPriceSet { shopMoney { amount } }
                discountedTotalSet { shopMoney { amount } }
              }
              pageInfo { hasNextPage }
            }
            fulfillmentOrders(first: 100) {
              nodes { id status assignedLocation { location { id } } deliveryMethod { methodType }
                lineItems(first: 100) { nodes { id remainingQuantity lineItem { id } } pageInfo { hasNextPage } }
              }
              pageInfo { hasNextPage }
            }
            fulfillments(first: 100) {
              id status trackingInfo { number url }
              fulfillmentLineItems(first: 100) { nodes { quantity lineItem { id } } pageInfo { hasNextPage } }
            }
            refunds {
              id note totalRefundedSet { shopMoney { amount } }
              refundLineItems(first: 100) { nodes { quantity lineItem { id } } pageInfo { hasNextPage } }
              refundShippingLines(first: 100) { nodes { subtotalAmountSet { shopMoney { amount } } } pageInfo { hasNextPage } }
              transactions(first: 100) { nodes { status kind amountSet { shopMoney { amount } } } pageInfo { hasNextPage } }
            }
          }
        }
        GRAPHQL;

    public function __construct(private MarketplaceShopify $shopify) {}

    public function read(Connection $connection, string $gid): array
    {
        abort_unless(preg_match('#^gid://shopify/Order/[0-9]+$#', $gid), 422);
        $data = $this->shopify->graph($connection, self::QUERY, ['id' => $gid]);
        abort_unless(is_array($data['order'] ?? null) && ($data['order']['id'] ?? '') === $gid, 422, 'The original merchant could not find this order.');
        $order = $data['order'];
        foreach (['lineItems', 'shippingLines', 'fulfillmentOrders'] as $field) {
            abort_if($order[$field]['pageInfo']['hasNextPage'] ?? true, 422, 'Order reconciliation needs a complete provider response.');
        }
        foreach ($order['fulfillmentOrders']['nodes'] as $fulfillment) {
            abort_if($fulfillment['lineItems']['pageInfo']['hasNextPage'] ?? true, 422);
        }
        foreach ($order['refunds'] as $refund) {
            abort_if($refund['refundLineItems']['pageInfo']['hasNextPage'] ?? true, 422);
            abort_if($refund['transactions']['pageInfo']['hasNextPage'] ?? true, 422);
            abort_if($refund['refundShippingLines']['pageInfo']['hasNextPage'] ?? true, 422);
        }

        return $order;
    }

    public function reconcile(Connection $connection, string $gid): ?Order
    {
        if ($native = Order::where('connection_id', $connection->id)->where('provider_order_gid', $gid)->where('provider', 'shop_pay')->first()) {
            return app(MarketplaceWallet::class)->reconcile($native->checkout);
        }

        return $this->sync($connection, $this->read($connection, $gid));
    }

    public function sync(Connection $connection, array $provider): ?Order
    {
        $uuid = collect($provider['customAttributes'] ?? [])->firstWhere('key', '_mm_checkout')['value'] ?? null;
        $checkout = Checkout::query()->where('uuid', $uuid)->where('connection_id', $connection->id)->first();
        if (! $checkout) {
            return null;
        } // A store order outside this marketplace is never imported.
        if (! in_array($provider['displayFinancialStatus'], ['PAID', 'PARTIALLY_REFUNDED', 'REFUNDED'], true)) {
            return null;
        }
        abort_unless(($provider['currencyCode'] ?? '') === 'USD' && (bool) $provider['test'] === (bool) $connection->test_mode, 422, 'The order currency or payment test mode does not match its merchant binding.');
        $total = MarketplaceShopify::cents($provider['totalPriceSet']['shopMoney']['amount']);
        $received = 0;
        foreach ($provider['transactions'] as $transaction) {
            if ($transaction['status'] === 'SUCCESS' && in_array($transaction['kind'], ['SALE', 'CAPTURE'], true)) {
                $received += MarketplaceShopify::cents($transaction['amountSet']['shopMoney']['amount']);
            }
        }
        abort_unless($received >= $total, 422, 'A successful captured payment has not been verified.');

        return DB::transaction(function () use ($connection, $checkout, $provider, $total): Order {
            Setting::query()->whereKey(1)->lockForUpdate()->firstOrFail();
            $checkout = Checkout::query()->lockForUpdate()->findOrFail($checkout->id);
            abort_unless(! $checkout->provider_order_gid || $checkout->provider_order_gid === $provider['id'], 409, 'A second paid order references an already completed checkout.');
            $expected = collect($checkout->snapshot['lines'])->keyBy('cart_key');
            $actual = collect($provider['lineItems']['nodes']);
            $review = [];
            $seen = [];
            $gross = $discount = 0;
            $mapped = [];
            foreach ($actual as $line) {
                $key = collect($line['customAttributes'])->firstWhere('key', '_mm_line')['value'] ?? '';
                $snapshot = $expected->get($key);
                $unit = MarketplaceShopify::cents($line['originalUnitPriceSet']['shopMoney']['amount']);
                $net = MarketplaceShopify::cents($line['discountedTotalSet']['shopMoney']['amount']);
                if (! $snapshot || isset($seen[$key]) || $snapshot['variant_gid'] !== ($line['variant']['id'] ?? '') || $snapshot['quantity'] !== $line['quantity'] || $snapshot['price_cents'] !== $unit) {
                    $review[] = 'The purchased items differ from the agreed checkout.';

                    continue;
                }
                $seen[$key] = true;
                $gross += $unit * $line['quantity'];
                $lineDiscount = $unit * $line['quantity'] - $net;
                if ($lineDiscount < 0) {
                    $review[] = 'Unexpected item pricing.';
                }
                $discount += $lineDiscount;
                $mapped[] = [$snapshot, $line, max(0, $lineDiscount)];
                $fulfillments = collect($provider['fulfillmentOrders']['nodes'])->filter(fn ($fo) => collect($fo['lineItems']['nodes'])->contains(fn ($item) => $item['lineItem']['id'] === $line['id']));
                if ($fulfillments->isEmpty()) {
                    $review[] = 'Fulfillment routing has not been confirmed.';
                }
                foreach ($fulfillments as $fulfillment) {
                    $method = $fulfillment['deliveryMethod']['methodType'] ?? '';
                    $wanted = $checkout->group_key === 'shipping' ? 'SHIPPING' : 'PICK_UP';
                    if ($method !== $wanted || ($fulfillment['assignedLocation']['location']['id'] ?? '') !== $snapshot['location_gid']) {
                        $review[] = 'Checkout delivery changed; review the maker and pickup or shipping location.';
                    }
                }
            }
            if (count($seen) !== $expected->count()) {
                $review[] = 'Not all checkout items were purchased.';
            }
            $shipping = collect($provider['shippingLines']['nodes'])->sum(fn ($line) => MarketplaceShopify::cents($line['discountedPriceSet']['shopMoney']['amount']));
            $tax = MarketplaceShopify::cents($provider['totalTaxSet']['shopMoney']['amount']);
            if ($provider['taxesIncluded'] || $gross - $discount + $shipping + $tax !== $total) {
                $review[] = 'Reconcile item, shipping, discount, and tax totals.';
            }
            if ($checkout->group_key === 'shipping' && ($provider['shippingAddress']['countryCodeV2'] ?? '') !== 'US') {
                $review[] = 'Shipping is available in the United States only.';
            }
            $margin = $expected->sum(fn ($line) => MarketplaceRates::promotionMargin($line));
            if ($discount > $margin + (int) ($checkout->snapshot['subsidy_limit_cents'] ?? 0)) {
                $review[] = 'The promotion exceeds the approved marketplace subsidy.';
            }
            $email = app(EventPickupOffers::class)->buyerEmail($checkout, strtolower(trim((string) ($provider['email'] ?? ''))));
            $cutoff = $expected->pluck('pickup_terms.cutoff_at')->filter()->map(fn ($value) => \Illuminate\Support\Carbon::parse($value))->min();
            if ($cutoff && empty($checkout->order?->fulfillment_details['pickup']) && (! filled($provider['processedAt'] ?? null) || \Illuminate\Support\Carbon::parse($provider['processedAt'])->gt($cutoff))) {
                $review[] = 'The hosted pickup payment needs review against the event reservation deadline.';
            }
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $review[] = 'The customer contact email is missing.';
            }
            $order = Order::query()->firstOrCreate(['checkout_id' => $checkout->id], [
                'connection_id' => $connection->id, 'provider_order_gid' => $provider['id'], 'number' => $provider['name'], 'identity_id' => null,
                'customer' => ['email' => $email, 'shipping_address' => $provider['shippingAddress']], 'email_hash' => hash('sha256', $email),
                'group_key' => $checkout->group_key, 'merchandise_cents' => $gross, 'discount_cents' => max(0, $discount), 'shipping_cents' => $shipping,
                'tax_cents' => $tax, 'total_cents' => $total, 'test_mode' => $connection->test_mode, 'status' => 'paid',
                'review_required' => $review !== [], 'review_reason' => implode(' ', array_unique($review)),
            ]);
            if ($review !== []) {
                $order->forceFill(['review_required' => true, 'review_reason' => implode(' ', array_unique($review))])->save();
                // Payment remains recorded, but inconsistent line mappings cannot create supplier obligations.
                if (count($mapped) !== $actual->count() || count($seen) !== $expected->count()) {
                    $mapped = [];
                }
            }
            foreach ($mapped as [$snapshot, $line, $lineDiscount]) {
                $local = OrderLine::query()->firstOrCreate(['order_id' => $order->id, 'provider_line_gid' => $line['id']], [
                    'video_tag_id' => $snapshot['video_tag_id'] ?? null, 'maker_id' => $snapshot['maker_id'], 'listing_id' => $snapshot['listing_id'], 'title' => $snapshot['title'], 'quantity' => $snapshot['quantity'],
                    'unit_price_cents' => $snapshot['price_cents'], 'maker_unit_cents' => $snapshot['maker_cents'], 'maker_total_cents' => $snapshot['maker_total_cents'] ?? null, 'rate_id' => $snapshot['rate_id'], 'discount_cents' => $lineDiscount,
                ]);
                app(EventPickupSettlement::class)->register($local, $snapshot);
                LedgerEntry::query()->firstOrCreate(['source_key' => 'sale:'.$local->id], ['maker_id' => $local->maker_id, 'order_line_id' => $local->id, 'kind' => 'merchandise', 'amount_cents' => $local->makerTotalCents()]);
            }
            $checkout->forceFill(['status' => 'paid', 'provider_order_gid' => $provider['id'], 'paid_at' => $checkout->paid_at ?? now()])->save();
            if ($connection->test_mode && $review === []) {
                $settings = app(MarketplaceAccess::class)->settings();
                $settings->forceFill(['readiness' => [...($settings->readiness ?? []), 'test_paid_shop_gid' => $connection->shop_gid, 'test_order_gid' => $provider['id']]])->save();
            }
            if (! $order->shipping_allocated_at && ($checkout->group_key !== 'shipping' || ($shipping > 0 && $order->lines()->distinct()->count('maker_id') === 1))) {
                $credits = [];
                if ($first = $order->lines()->first()) {
                    $credits[$first->id] = $shipping;
                }
                $this->allocateShipping($order, $credits, 0, null);
            }
            $this->syncFulfillment($order, $provider);
            $this->syncRefunds($order, $provider);
            $this->releaseEarnings($order->fresh());

            return $order->fresh();
        });
    }

    public function applyProviderAdjustments(Order $order, array $provider): void
    {
        DB::transaction(function () use ($order, $provider): void {
            Setting::whereKey(1)->lockForUpdate()->firstOrFail();
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            $this->syncFulfillment($order, $provider);
            $this->syncRefunds($order, $provider);
            $this->releaseEarnings($order->fresh());
        });
    }

    public function allocateShipping(Order $order, array $credits, int $subsidy, ?int $actor): void
    {
        DB::transaction(function () use ($order, $credits, $subsidy, $actor): void {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            abort_if($order->shipping_allocated_at, 409, 'Shipping has already been allocated. Use a recorded adjustment to correct it.');
            abort_unless($subsidy >= 0 && ($actor || $subsidy === 0) && array_sum($credits) === $order->shipping_cents + $subsidy, 422, 'Credits must equal collected shipping plus the explicitly approved marketplace subsidy.');
            foreach ($credits as $lineId => $amount) {
                $line = $order->lines()->findOrFail($lineId);
                abort_unless(is_int($amount) && $amount >= 0, 422);
                $line->forceFill(['shipping_credit_cents' => $amount])->save();
                if ($amount) {
                    LedgerEntry::query()->firstOrCreate(['source_key' => 'shipping:'.$line->id], ['maker_id' => $line->maker_id, 'order_line_id' => $line->id, 'kind' => 'shipping', 'amount_cents' => $amount]);
                }
            }
            $order->forceFill(['shipping_allocated_at' => now(), 'shipping_subsidy_cents' => $subsidy])->save();
            Audit::query()->create(['actor_user_id' => $actor, 'action' => 'order.shipping_allocated', 'subject_id' => $order->id, 'details' => ['credits' => $credits, 'subsidy_cents' => $subsidy]]);
            $this->releaseEarnings($order);
        });
    }

    private function syncFulfillment(Order $order, array $provider): void
    {
        foreach ($provider['fulfillments'] as $fulfillment) {
            if ($fulfillment['status'] !== 'SUCCESS') {
                continue;
            }
            abort_if($fulfillment['fulfillmentLineItems']['pageInfo']['hasNextPage'] ?? true, 422);
            foreach ($fulfillment['fulfillmentLineItems']['nodes'] as $item) {
                $line = $order->lines()->where('provider_line_gid', $item['lineItem']['id'])->first();
                if (! $line || $item['quantity'] < $line->quantity - $line->refunded_quantity) {
                    continue;
                }
                $tracking = $fulfillment['trackingInfo'][0] ?? [];
                $line->forceFill(['fulfillment_status' => 'fulfilled', 'fulfilled_at' => $line->fulfilled_at ?? now(), 'tracking_number' => $tracking['number'] ?? null, 'tracking_url' => $tracking['url'] ?? null])->save();
                if ($line->wasChanged('fulfillment_status') && str_starts_with((string) $order->group_key, 'pickup:')) {
                    app(MarketplaceNotifications::class)->pickupMilestone($line, 'collected');
                }
            }
        }
    }

    private function syncRefunds(Order $order, array $provider): void
    {
        foreach ($provider['refunds'] as $refund) {
            $successful = collect($refund['transactions']['nodes'])->filter(fn ($tx) => $tx['kind'] === 'REFUND' && $tx['status'] === 'SUCCESS')->sum(fn ($tx) => MarketplaceShopify::cents($tx['amountSet']['shopMoney']['amount']));
            $this->recoverShopifyRefund($order, $refund, $successful);
            if ($successful < MarketplaceShopify::cents($refund['totalRefundedSet']['shopMoney']['amount']) || $successful === 0) {
                continue;
            }
            foreach ($refund['refundLineItems']['nodes'] as $item) {
                $line = $order->lines()->where('provider_line_gid', $item['lineItem']['id'])->lockForUpdate()->first();
                if (! $line) {
                    continue;
                }
                $key = 'refund:'.Str::afterLast($refund['id'], '/').':'.$line->id;
                if (LedgerEntry::query()->where('source_key', $key)->exists()) {
                    continue;
                }
                abort_unless($item['quantity'] > 0 && $line->quantity >= $item['quantity'] + $line->refunded_quantity, 422);
                $saleEligible = LedgerEntry::query()->where('source_key', 'sale:'.$line->id)->whereNotNull('eligible_at')->exists();
                LedgerEntry::query()->create(['source_key' => $key, 'maker_id' => $line->maker_id, 'order_line_id' => $line->id, 'kind' => 'refund', 'amount_cents' => -$line->makerRefundCents($item['quantity']), 'eligible_at' => ! $order->test_mode && $saleEligible ? now() : null]);
                $line->increment('refunded_quantity', $item['quantity']);
                // Refunds against already reviewed statements must stop an unpaid bank batch.
                $statementIds = LedgerEntry::query()->where('order_line_id', $line->id)->whereNotNull('statement_id')->pluck('statement_id');
                Statement::query()->whereIn('id', $statementIds)->where('status', 'approved')->update(['status' => 'review', 'approved_by' => null, 'approved_at' => null]);
            }
            $shipping = collect($refund['refundShippingLines']['nodes'] ?? [])->sum(fn ($line) => MarketplaceShopify::cents($line['subtotalAmountSet']['shopMoney']['amount']));
            if ($shipping > 0) {
                $refunds = $order->fresh()->shipping_refunds ?? [];
                if (! isset($refunds[$refund['id']])) {
                    $refunds[$refund['id']] = ['amount_cents' => $shipping, 'status' => 'review'];
                    $order->forceFill(['shipping_refunds' => $refunds])->save();
                    $statementIds = LedgerEntry::query()->whereIn('order_line_id', $order->lines()->pluck('id'))->whereNotNull('statement_id')->pluck('statement_id');
                    Statement::query()->whereIn('id', $statementIds)->where('status', 'approved')->update(['status' => 'review', 'approved_by' => null, 'approved_at' => null]);
                }
            }
        }
    }

    private function recoverShopifyRefund(Order $order, array $refund, int $successful): void
    {
        $note = (string) ($refund['note'] ?? '');
        $prefix = 'Markets and Makers refund ';
        $uuid = Str::after($note, $prefix);
        if (! str_starts_with($note, $prefix) || ! Str::isUuid($uuid)) {
            return;
        }
        $operation = Operation::where('uuid', $uuid)->where('kind', 'refund')->where('connection_id', $order->connection_id)
            ->whereIn('status', ['sending', 'unknown', 'completed'])->whereIn('subject_id', $order->lines()->select('id'))->lockForUpdate()->first();
        if (! $operation || $this->shopifyRefundPosted($operation)) {
            return;
        }
        $transactions = collect($refund['transactions']['nodes'])->where('kind', 'REFUND');
        $failed = $transactions->isNotEmpty() && $transactions->every(fn ($tx) => $tx['status'] === 'FAILURE');
        if (! $failed && ($successful === 0 || $successful < MarketplaceShopify::cents($refund['totalRefundedSet']['shopMoney']['amount']))) {
            return;
        }
        $input = $operation->payload['input'];
        $items = $refund['refundLineItems']['nodes'];
        $shipping = collect($refund['refundShippingLines']['nodes'])->sum(fn ($row) => MarketplaceShopify::cents($row['subtotalAmountSet']['shopMoney']['amount']));
        $knownId = data_get($operation->result, 'refundCreate.refund.id');
        $amount = $failed ? $transactions->sum(fn ($tx) => MarketplaceShopify::cents($tx['amountSet']['shopMoney']['amount'])) : $successful;
        abort_unless(($knownId === null || $knownId === $refund['id']) && $input['orderId'] === $order->provider_order_gid
            && count($items) === 1 && $input['refundLineItems'][0]['lineItemId'] === $items[0]['lineItem']['id']
            && $input['refundLineItems'][0]['quantity'] === $items[0]['quantity'] && MarketplaceShopify::cents($input['shipping']['amount']) === $shipping
            && $operation->payload['expected_cents'] === $amount, 409, 'Review the provider refund against its original request.');
        $operation->update(['status' => $failed ? 'rejected' : 'completed', 'result' => ['refundCreate' => ['refund' => ['id' => $refund['id']], 'userErrors' => []]]]);
    }

    // Called only after checking the provider payment, amount and refund status, with the
    // order locked. The receipt itself is the replay marker for a shipping-only refund.
    public function recordShippingOnlyRefund(Order $order, Operation $operation): bool
    {
        abort_unless($operation->status === 'completed' && $operation->payload['quantity'] === 0
            && (($order->provider === 'stripe' && $operation->kind === 'native_refund' && $operation->result['status'] === 'succeeded')
                || ($order->provider === 'paypal' && $operation->kind === 'paypal_refund' && $operation->result['status'] === 'COMPLETED')),
            409, 'Confirm the shipping refund with the original payment provider.');
        $id = $operation->result['id'];
        $shipping = $operation->payload['shipping_cents'];
        $existing = $order->shipping_refunds[$id] ?? null;
        if ($existing !== null) {
            abort_unless(($existing['operation_uuid'] ?? null) === $operation->uuid && $existing['amount_cents'] === $shipping, 409, 'Review the original shipping refund.');

            return false;
        }
        abort_unless($shipping > 0 && $shipping <= $order->remainingShippingCents()
            && $operation->payload['expected_cents'] === $shipping + $order->shippingRefundTaxCents($shipping),
            409, 'The shipping refund exceeds the remaining credit or tax.');
        $receipt = ['amount_cents' => $shipping, 'tax_cents' => $operation->payload['expected_cents'] - $shipping,
            'operation_uuid' => $operation->uuid, 'status' => 'review'];
        $order->update(['shipping_refunds' => [...($order->shipping_refunds ?? []), $id => $receipt]]);
        $statements = LedgerEntry::whereIn('order_line_id', $order->lines()->select('id'))->whereNotNull('statement_id')->pluck('statement_id');
        Statement::whereIn('id', $statements)->where('status', 'approved')->update(['status' => 'review', 'approved_by' => null, 'approved_at' => null]);
        app(OrderUpdateEmails::class)->refund($order, $operation);

        return true;
    }

    public function allocateShippingRefund(Order $order, string $refundGid, array $credits, int $platformCost, int $actor): void
    {
        DB::transaction(function () use ($order, $refundGid, $credits, $platformCost, $actor): void {
            Setting::query()->whereKey(1)->lockForUpdate()->firstOrFail();
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            $refunds = $order->shipping_refunds ?? [];
            $refund = $refunds[$refundGid] ?? null;
            abort_unless($refund && $refund['status'] === 'review' && $platformCost >= 0 && array_sum($credits) + $platformCost === $refund['amount_cents'], 422, 'Allocate the verified refunded shipping between maker reversals and the marketplace expense.');
            foreach ($credits as $lineId => $amount) {
                $line = $order->lines()->findOrFail($lineId);
                $reversed = -(int) LedgerEntry::query()->where('order_line_id', $line->id)->where('kind', 'shipping_refund')->sum('amount_cents');
                abort_unless(is_int($amount) && $amount >= 0 && $amount <= $line->shipping_credit_cents - $reversed, 422, 'The maker reversal exceeds the original remaining shipping credit.');
                if ($amount > 0) {
                    $debit = LedgerEntry::query()->create(['source_key' => 'shiprefund:'.Str::afterLast($refundGid, '/').':'.$line->id, 'maker_id' => $line->maker_id, 'order_line_id' => $line->id, 'kind' => 'shipping_refund', 'amount_cents' => -$amount]);
                    app(MarketplaceRefundRecovery::class)->record($line, $debit, $refundGid);
                }
            }
            $refunds[$refundGid] = [...$refund, 'status' => 'allocated', 'platform_cost_cents' => $platformCost, 'credits' => $credits];
            $order->forceFill(['shipping_refunds' => $refunds])->save();
            Audit::query()->create(['actor_user_id' => $actor, 'action' => 'order.shipping_refund_allocated', 'subject_id' => $order->id, 'details' => ['refund_gid' => $refundGid, 'credits' => $credits, 'platform_cost_cents' => $platformCost]]);
            $this->releaseEarnings($order);
        });
    }

    public function financialReviewPending(Order $order): bool
    {
        if (\App\Models\Marketplace\Operation::where('kind', MarketplaceLabels::KIND)->whereIn('status', MarketplaceLabels::HOLDS)
            ->whereIn('subject_id', $order->lines()->select('id'))->exists()) {
            return true;
        }

        return $this->providerWorkPending($order) || $order->review_required || isset($order->fulfillment_details['stripe_disputes'])
            || ! empty($order->fulfillment_details['unallocated_refunds'])
            || ! $order->shipping_allocated_at || collect($order->shipping_refunds ?? [])->contains(fn ($refund) => $refund['status'] !== 'allocated');
    }

    public function providerWorkPending(Order $order): bool
    {
        if (\App\Models\Marketplace\Operation::where('subject_id', $order->checkout_id)->whereIn('kind', ['wallet_tax_sale', 'wallet_tax_refund', 'paypal_tax_sale', 'paypal_tax_refund'])->whereIn('status', ['prepared', 'sending', 'unknown'])->exists()) {
            return true;
        }
        $lineIds = $order->lines()->pluck('id');
        foreach (\App\Models\Marketplace\Operation::whereIn('subject_id', $lineIds)->whereIn('kind', ['refund', 'native_refund', 'paypal_refund'])->get() as $operation) {
            if (in_array($operation->status, ['prepared', 'sending', 'unknown'], true)) {
                return true;
            }
            if ($operation->kind === 'native_refund' && ($operation->result['status'] ?? null) === 'succeeded'
                && ($order->checkout?->snapshot['manual_card'] ?? false)
                && empty($order->checkout->provider_cart['tax_reversals'][$operation->uuid])) {
                return true;
            }
            if ($operation->kind === 'refund' && $operation->status === 'completed' && ! $this->shopifyRefundPosted($operation)) {
                return true;
            }
            if ($operation->status === 'completed' && ($operation->payload['quantity'] ?? null) === 0) {
                $result = $operation->result;
                if (in_array($result['status'] ?? '', ['failed', 'canceled', 'FAILED', 'CANCELLED'], true)) {
                    continue;
                }
                if (! in_array($result['status'] ?? '', ['succeeded', 'COMPLETED'], true)
                    || ($order->shipping_refunds[$result['id'] ?? '']['operation_uuid'] ?? null) !== $operation->uuid) {
                    return true;
                }

                continue;
            }
            if ($operation->kind === 'native_refund' && $operation->status === 'completed' && ! in_array($operation->result['status'] ?? '', ['failed', 'canceled'], true) && ! LedgerEntry::where('source_key', 'native-refund:'.($operation->result['id'] ?? '').':'.$operation->subject_id)->exists()) {
                return true;
            }
            if ($operation->kind === 'paypal_refund' && $operation->status === 'completed' && ! in_array($operation->result['status'] ?? '', ['FAILED', 'CANCELLED'], true) && ! LedgerEntry::where('source_key', 'paypal-refund:'.($operation->result['id'] ?? '').':'.$operation->subject_id)->exists()) {
                return true;
            }
        }

        return false;
    }

    public function shopifyRefundPosted(Operation $operation): bool
    {
        $refundId = data_get($operation->result, 'refundCreate.refund.id');

        return is_string($refundId) && preg_match('~^gid://shopify/Refund/[1-9][0-9]*$~D', $refundId)
            && LedgerEntry::where('source_key', 'refund:'.Str::afterLast($refundId, '/').':'.$operation->subject_id)->exists();
    }

    public function unassignedEarnings(int $makerId, bool $test = false): array
    {
        $balance = LedgerEntry::forMaker($makerId, $test)->whereNull('statement_id')
            ->selectRaw('SUM(CASE WHEN eligible_at IS NULL THEN amount_cents ELSE 0 END) AS pending, SUM(CASE WHEN eligible_at IS NOT NULL THEN amount_cents ELSE 0 END) AS eligible')
            ->first();

        return ['pending' => (int) $balance->pending, 'eligible' => (int) $balance->eligible];
    }

    public function assertSupplierReady(int $makerId, bool $test = false): void
    {
        app(MarketplaceRefundRecovery::class)->assertReady($makerId, $test);
        $orderIds = OrderLine::query()->where('maker_id', $makerId)->select('order_id');
        foreach (Order::query()->whereIn('id', $orderIds)->where('test_mode', $test)->lazyById() as $order) {
            abort_if($this->financialReviewPending($order), 409, 'Resolve this maker’s order and shipping refund reviews before approving a bank payment.');
        }
    }

    public function releaseEarnings(Order $order): void
    {
        if (str_starts_with((string) $order->group_key, 'pickup:')) {
            foreach ($order->lines()->whereIn('id', \App\Models\Marketplace\EventPickupLine::select('order_line_id'))->get() as $pickupLine) {
                app(EventPickupSettlement::class)->sync($pickupLine);
            }
        }
        if ($order->test_mode && ! $this->sandboxSettlement($order)) {
            return;
        }
        if ($this->financialReviewPending($order)) {
            return;
        }
        foreach ($order->lines()->get() as $line) {
            $entries = LedgerEntry::query()->where('order_line_id', $line->id)->whereNull('eligible_at');
            if ($line->fulfilled_at) {
                $entries->update(['eligible_at' => now()]);
            } elseif ($line->refunded_quantity === $line->quantity) {
                // Cancelled merchandise nets to zero. Unshipped shipping credits
                // remain held, with their reversals, until fulfillment is verified.
                $entries->whereIn('kind', ['merchandise', 'refund', 'postage', 'postage_void', 'cancellation_fee'])->update(['eligible_at' => now()]);
            }
        }
    }

    /** Only the isolated Connect rehearsal can exercise eligibility for a test order. */
    private function sandboxSettlement(Order $order): bool
    {
        if (! app()->environment('local', 'testing') || ! config('marketplace.stripe_platform.automatic_payouts')
            || $order->provider !== 'stripe') {
            return false;
        }
        $platform = app(MarketplaceStripePlatform::class);
        $merchant = $order->checkout?->snapshot['merchant'] ?? [];

        return $platform->enabled() && ! $platform->live() && ($merchant['stripe_platform'] ?? false) === true
            && ($merchant['livemode'] ?? null) === false && ($merchant['account_id'] ?? null) === $platform->accountId();
    }

    public function statement(int $makerId, int $actor): Statement
    {
        return DB::transaction(function () use ($makerId, $actor): Statement {
            // Serialize selections; an entry can belong to exactly one statement.
            Setting::query()->whereKey(1)->lockForUpdate()->firstOrFail();
            $entries = LedgerEntry::liveForMaker($makerId)->whereNull('statement_id')->whereNotNull('eligible_at')->lockForUpdate()->get();
            abort_unless($entries->isNotEmpty(), 422, 'There are no eligible unpaid entries.');
            abort_if(Statement::query()->where('maker_id', $makerId)->where('status', 'approved')->exists(), 409, 'Finish or reopen the approved statement before preparing another.');
            $statement = Statement::query()->where('maker_id', $makerId)->where('status', 'review')->lockForUpdate()->first();
            if ($statement) {
                $statement->forceFill(['amount_cents' => $statement->amount_cents + $entries->sum('amount_cents')])->save();
            } else {
                $statement = Statement::query()->create(['uuid' => (string) Str::uuid(), 'maker_id' => $makerId, 'amount_cents' => $entries->sum('amount_cents'), 'status' => 'review']);
            }
            LedgerEntry::query()->whereIn('id', $entries->modelKeys())->whereNull('statement_id')->update(['statement_id' => $statement->id]);
            app(MarketplaceMakerSettlements::class)->assertManualEligible($statement);
            Audit::query()->create(['actor_user_id' => $actor, 'action' => 'statement.created', 'subject_id' => $statement->id]);

            return $statement;
        });
    }

    public function approveStatement(Statement $statement, int $actor, ?int $expected = null): void
    {
        app(MarketplaceCardDisputes::class)->refreshStatement($statement);
        $changed = DB::transaction(function () use ($statement, $actor, $expected): bool {
            Setting::query()->whereKey(1)->lockForUpdate()->firstOrFail();
            $statement = Statement::query()->lockForUpdate()->findOrFail($statement->id);
            $this->assertSupplierReady($statement->maker_id);
            abort_unless($statement->status === 'review', 422, 'Review the statement before approving.');
            abort_if($expected !== null && $statement->amount_cents !== $expected, 409, 'The statement changed. Review the updated amount before approving.');
            $unassignedAdjustments = LedgerEntry::liveForMaker($statement->maker_id)->whereNull('statement_id')->where('amount_cents', '<', 0)->whereNotNull('eligible_at')->lockForUpdate()->get();
            if ($unassignedAdjustments->isNotEmpty()) {
                LedgerEntry::query()->whereIn('id', $unassignedAdjustments->modelKeys())->update(['statement_id' => $statement->id]);
            }
            $balance = $this->statementBalance($statement);
            if ($balance !== $statement->amount_cents || $unassignedAdjustments->isNotEmpty()) {
                $statement->update(['amount_cents' => $balance]);

                return true;
            }
            abort_unless($balance > 0, 422, 'A positive reviewed balance is required.');
            $statement->forceFill(['status' => 'approved', 'approved_by' => $actor, 'approved_at' => now()])->save();
            Audit::create(['actor_user_id' => $actor, 'action' => 'statement.approved', 'subject_id' => $statement->id, 'details' => ['amount_cents' => $balance]]);

            return false;
        });
        abort_if($changed, 409, 'The ledger changed this statement. Review the updated amount before approving.');
    }

    private function statementBalance(Statement $statement): int
    {
        $entries = $statement->entries()->lockForUpdate()->get(['id', 'amount_cents']);
        $valid = LedgerEntry::liveForMaker($statement->maker_id)->where('statement_id', $statement->id)->whereNotNull('eligible_at')->count();
        abort_unless($entries->isNotEmpty() && $entries->count() === $valid, 409, 'Reconcile statement rows with this maker’s eligible live order lines.');
        app(MarketplaceMakerSettlements::class)->assertManualEligible($statement);

        return (int) $entries->sum('amount_cents');
    }

    /** Both payment desks hold the same marketplace settings lock before checking a transfer. */
    public function assertUnusedTransfer(string $reference): void
    {
        $reference = mb_strtolower(trim($reference));
        $used = Statement::whereIn('status', ['paid', 'transferred', 'payout_failed'])->whereRaw('lower(trim(bank_reference)) = ?', [$reference])->exists();
        // Organizer transfer references are encrypted, including those entered before launch.
        abort_if($used || OrganizerPickupStatement::where('status', 'paid')->select('id', 'payment_reference')
            ->lazyById(100)->contains(fn ($row) => mb_strtolower(trim((string) $row->payment_reference)) === $reference),
            409, 'That bank transfer is already recorded on another statement.');
    }

    public function lockForTransfer(Statement $statement, int $expected): Statement
    {
        Setting::query()->whereKey(1)->lockForUpdate()->firstOrFail();
        $statement = Statement::lockForUpdate()->findOrFail($statement->id);
        $this->assertSupplierReady($statement->maker_id);
        abort_unless($statement->status === 'approved' && $statement->amount_cents === $expected && $expected > 0
            && $this->statementBalance($statement) === $expected && ! LedgerEntry::liveForMaker($statement->maker_id)
                ->whereNull('statement_id')->where('amount_cents', '<', 0)->whereNotNull('eligible_at')->exists(), 409, 'Review the statement and refund adjustments first.');

        return $statement;
    }

    public function recordPayment(Statement $statement, int $actor, string $reference, int $expected): void
    {
        $reference = trim($reference);
        app(MarketplaceCardDisputes::class)->refreshStatement($statement);
        $changed = DB::transaction(function () use ($statement, $actor, $reference, $expected): bool {
            Setting::query()->whereKey(1)->lockForUpdate()->firstOrFail();
            $statement = Statement::query()->lockForUpdate()->findOrFail($statement->id);
            if ($statement->status === 'paid') {
                abort_unless(trim((string) $statement->bank_reference) === $reference && $statement->amount_cents === $expected, 409);

                return false;
            }
            abort_unless($statement->status === 'approved' && $statement->amount_cents === $expected && $expected > 0 && $reference !== '' && mb_strlen($reference) <= 160, 409, 'Review and approve the current statement before recording its bank payment.');
            abort_if(MarketplaceSupplierTransfers::attempt($statement), 409, 'Reconcile the original Stripe transfer first.');
            $this->assertUnusedTransfer($reference);
            $this->assertSupplierReady($statement->maker_id);
            $balance = $this->statementBalance($statement);
            if ($balance !== $statement->amount_cents || LedgerEntry::liveForMaker($statement->maker_id)->whereNull('statement_id')->where('amount_cents', '<', 0)->whereNotNull('eligible_at')->exists()) {
                $statement->update(['status' => 'review', 'amount_cents' => $balance, 'approved_at' => null, 'approved_by' => null]);

                return true;
            }
            $statement->forceFill(['status' => 'paid', 'paid_at' => now(), 'bank_reference' => $reference])->save();
            Audit::query()->create(['actor_user_id' => $actor, 'action' => 'statement.payment_recorded', 'subject_id' => $statement->id, 'details' => ['amount_cents' => $expected, 'bank_reference' => $reference]]);

            return false;
        });
        abort_if($changed, 409, 'The ledger changed. Review the maker statement and any refund adjustments before recording a payment.');
    }
}
