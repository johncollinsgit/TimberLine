<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Operation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

class HostedOrderReceipt
{
    public const ORIGIN = 'query HostedOrderOrigin($id:ID!) { shop { myshopifyDomain } order(id:$id) { id app { id } } }';

    public const ORDER = 'query HostedOrder($id:ID!) { shop { myshopifyDomain } order(id:$id) { id name updatedAt app { id } test taxesIncluded cancelledAt displayFinancialStatus displayFulfillmentStatus customAttributes { key value } subtotalPriceSet { shopMoney { amount currencyCode } } currentSubtotalPriceSet { shopMoney { amount currencyCode } } totalPriceSet { shopMoney { amount currencyCode } } totalRefundedSet { shopMoney { amount currencyCode } } lineItems(first:41) { nodes { quantity currentQuantity variant { id } } pageInfo { hasNextPage } } } }';

    public function reconcile(string $domain, string $gid): void
    {
        $api = app(MarketplaceHostedShopify::class);
        $settings = $api->settings($domain);
        abort_unless(($settings['maker_id'] ?? 0) > 0, 423);
        $data = $api->graph($domain, $settings, self::ORDER, ['id' => $gid]);
        abort_unless(data_get($data, 'shop.myshopifyDomain') === $domain, 409);
        $order = $data['order'] ?? null;
        abort_unless(is_array($order) && $order['id'] === $gid, 503);
        if (data_get($order, 'app.id') !== $settings['app_id']) {
            return;
        }
        $attributes = collect($order['customAttributes'] ?? [])->pluck('value', 'key');
        $references = ChannelPrivacy::orderReferences($gid);
        $bound = Checkout::where('provider', MarketplaceHostedShopify::PROVIDER)->where('group_key', 'shop:'.$settings['maker_id'])->whereIn('provider_order_gid', $references)->first();
        $uuid = $bound?->uuid ?? $attributes['markets_makers_checkout'] ?? null;
        if (! is_string($uuid) || ! Str::isUuid($uuid)) {
            return;
        }
        DB::transaction(function () use ($domain, $gid, $order, $attributes, $settings, $uuid, $references): void {
            $checkout = Checkout::where('provider', MarketplaceHostedShopify::PROVIDER)->where('uuid', $uuid)->lockForUpdate()->first();
            if (! $checkout) {
                return;
            }
            $snap = $checkout->snapshot;
            abort_unless($snap['domain'] === $domain && (int) $snap['maker_id'] === (int) $settings['maker_id']
                && $snap['app_id'] === $settings['app_id'] && $snap['mode'] === $settings['mode']
                && (in_array($checkout->provider_order_gid, $references, true) || hash_equals($snap['nonce'], $attributes['markets_makers_reference'] ?? '')) && $order['test'] === ($snap['mode'] === 'test')
                && (! $checkout->provider_order_gid || in_array($checkout->provider_order_gid, $references, true)), 409, 'Channel order reference needs review.');
            $payment = $order['displayFinancialStatus'];
            if (! in_array($payment, ['PAID', 'REFUNDED', 'PARTIALLY_REFUNDED'], true)) {
                return;
            }
            $key = Uuid::uuid5(Uuid::NAMESPACE_URL, 'marketsandmakers:hosted-order:'.$domain.':'.$gid)->toString();
            $receipt = Operation::firstOrCreate(['uuid' => $key], ['kind' => MarketplaceHostedShopify::FEE, 'subject_id' => $snap['maker_id'], 'status' => 'pending',
                'payload' => ['checkout' => $checkout->uuid, 'terms' => $snap['terms']]]);
            abort_unless($receipt->payload['checkout'] === $checkout->uuid, 409);
            $updated = Carbon::parse($order['updatedAt']);
            if (isset($receipt->result['provider_updated_at']) && $updated->lt(Carbon::parse($receipt->result['provider_updated_at']))) {
                return;
            }
            $money = function (string $field) use ($order): int {
                $value = $order[$field]['shopMoney'] ?? [];
                abort_unless(($value['currencyCode'] ?? '') === 'USD', 409);

                return MarketplaceShopify::cents($value['amount']);
            };
            $subtotal = $payment === 'REFUNDED' ? 0 : $money('currentSubtotalPriceSet');
            $gross = $money('totalPriceSet');
            $refunded = $money('totalRefundedSet');
            $items = data_get($order, 'lineItems.nodes', []);
            $expected = collect($snap['lines'] ?? [$snap])->keyBy('variant');
            $lineMatches = data_get($order, 'lineItems.pageInfo.hasNextPage') === false && count($items) === $expected->count();
            $units = 0;
            $seen = [];
            foreach ($items as $item) {
                $variant = data_get($item, 'variant.id', '');
                $original = $expected->get($variant);
                $current = $item['currentQuantity'] ?? null;
                if (! $original || isset($seen[$variant]) || ($item['quantity'] ?? null) !== $original['quantity']
                    || ! is_int($current) || $current < 0 || $current > $original['quantity']) {
                    $lineMatches = false;

                    continue;
                }
                $seen[$variant] = true;
                $units += $current;
            }
            $units = $payment === 'REFUNDED' ? 0 : $units;
            $originalTotal = $expected->sum(fn ($line) => $line['unit_cents'] * $line['quantity']);
            // Unallocated refunds and tax-inclusive prices require an explicit merchandise allocation before billing.
            $review = ! $lineMatches || $units < 0 || $units > $snap['quantity'] || $order['taxesIncluded'] || ($order['cancelledAt'] && $payment !== 'REFUNDED')
                || $subtotal > $originalTotal || $refunded > $gross
                || ($payment === 'PARTIALLY_REFUNDED' && $money('subtotalPriceSet') - $subtotal !== $refunded);
            $result = ['provider_updated_at' => $updated->toISOString(), 'number' => $order['name'], 'gross_cents' => $gross, 'refund_cents' => $refunded,
                'merchandise_cents' => $subtotal, 'original_merchandise_cents' => $money('subtotalPriceSet'), 'units' => $units,
                'gross_merchandise_cents' => $originalTotal, 'original_units' => $snap['quantity'], 'video_tag_id' => $snap['video_tag_id'] ?? null, 'commission_bps' => $snap['commission_bps'], 'unit_fee' => $snap['unit_fee'],
                'fee_cents' => $review ? null : intdiv($subtotal * $snap['commission_bps'] + 5000, 10000) + $units * $snap['unit_fee'],
                'fulfillment' => $order['displayFulfillmentStatus'], 'payment' => $payment, 'test' => $order['test']];
            $receipt->update(['status' => $review ? 'review' : ($payment === 'REFUNDED' ? 'reversed' : ($order['test'] ? 'test' : 'receivable')), 'result' => $result]);
            if (($snap['commission_shop_gid'] ?? null) && ! $order['test'] && ! $review) {
                $bill = Operation::firstOrCreate(['uuid' => Uuid::uuid5(Uuid::NAMESPACE_URL, 'mm:commission:'.$key)->toString()],
                    ['kind' => 'mm_direct_commission', 'subject_id' => $receipt->id, 'status' => 'pending', 'payload' => ['shop_id' => $snap['commission_shop_gid'], 'app_id' => $snap['app_id'], 'domain' => $domain]]);
                Operation::whereKey($bill->id)->where('status', '!=', 'review')->update(['status' => 'pending']);
            }
            $checkout->update(['status' => $payment === 'REFUNDED' ? 'refunded' : ($payment === 'PARTIALLY_REFUNDED' ? 'partially_refunded' : 'paid'),
                'provider_order_gid' => $references[0], 'paid_at' => $checkout->paid_at ?? now(), 'provider_cart' => ['order_gid' => $gid, 'receipt' => $result]]);
        });
    }
}
