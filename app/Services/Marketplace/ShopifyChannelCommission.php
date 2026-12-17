<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Operation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class ShopifyChannelCommission
{
    public const PLAN = 'markets-makers';

    public const METER = 'markets_makers_commission_cent';

    public const SUBSCRIPTION = 'query ChannelBilling($app:ID!,$shop:ID!){ activeSubscription(appId:$app,shopId:$shop) { app { id } billingPeriod shop { id myshopifyDomain } trialEndsAt currentBillingCycle { startTime endTime } items { handle discount { percentage amount } price { __typename active currency ... on FlatRatePrice { amount } ... on TieredPrice { tiers { upTo amount amountPerUnit } } } } } }';

    public function ready(string $domain, array $settings): bool
    {
        return $this->activeCycle($domain, $settings) !== null;
    }

    private function activeCycle(string $domain, array $settings): ?array
    {
        $partner = config('evergrove_channel.partner_id');
        $token = config('evergrove_channel.partner_token');
        if (! config('evergrove_channel.paid_enabled') || ! ctype_digit((string) $partner) || ! $token || empty($settings['shop_gid'])
            || ($settings['app_id'] ?? null) !== 'gid://shopify/App/'.config('evergrove_channel.app_id')) {
            return null;
        }
        $response = Http::withoutRedirecting()->timeout(5)->withHeaders(['X-Shopify-Access-Token' => $token])
            ->post('https://partners.shopify.com/'.$partner.'/api/'.config('marketplace.api_version').'/graphql.json', [
                'query' => self::SUBSCRIPTION, 'variables' => ['app' => $settings['app_id'], 'shop' => $settings['shop_gid']],
            ]);
        $plan = $response->json('data.activeSubscription');
        if (! $response->successful() || $response->json('errors') || ! is_array($plan)
            || data_get($plan, 'app.id') !== $settings['app_id'] || data_get($plan, 'shop.id') !== $settings['shop_gid']
            || data_get($plan, 'shop.myshopifyDomain') !== $domain || ($plan['billingPeriod'] ?? null) !== 'EVERY_30_DAYS'
            || ! array_key_exists('trialEndsAt', $plan) || ! is_array($plan['items'] ?? null) || count($plan['items']) !== 2) {
            return null;
        }
        $now = now();
        $start = $this->timestamp(data_get($plan, 'currentBillingCycle.startTime'));
        $end = $this->timestamp(data_get($plan, 'currentBillingCycle.endTime'));
        $trial = $this->timestamp($plan['trialEndsAt']);
        if (! $start || ! $end || $now->lt($start) || $now->gte($end)
            || ($plan['trialEndsAt'] !== null && (! $trial || $now->lt($trial)))) {
            return null;
        }

        // A development subscription can have the right handles but zero effective prices.
        $prices = [];
        foreach ($plan['items'] as $item) {
            $price = $item['price'] ?? null;
            if (! is_string($item['handle'] ?? null) || ! array_key_exists('discount', $item) || $item['discount'] !== null
                || ($price['active'] ?? null) !== true || ($price['currency'] ?? null) !== 'USD') {
                return null;
            }
            $prices[$item['handle']] = $price;
        }
        $base = $prices[self::PLAN] ?? [];
        $meter = $prices[self::METER] ?? [];
        $tiers = $meter['tiers'] ?? [];
        if (($base['__typename'] ?? null) !== 'FlatRatePrice' || ! $this->exactPrice($base['amount'] ?? null, '0')
            || ($meter['__typename'] ?? null) !== 'TieredPrice' || ! is_array($tiers) || count($tiers) !== 1
            || ! is_array($tiers[0] ?? null) || ! array_key_exists('upTo', $tiers[0]) || $tiers[0]['upTo'] !== null
            || ! $this->exactPrice($tiers[0]['amount'] ?? null, '0') || ! $this->exactPrice($tiers[0]['amountPerUnit'] ?? null, '0.01')) {
            return null;
        }

        return $plan['currentBillingCycle'];
    }

    private function timestamp(mixed $value): ?Carbon
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/D', $value)) {
            return null;
        }

        try {
            $time = Carbon::parse($value);

            return $time->format('Y-m-d\TH:i:s') === substr($value, 0, 19) ? $time : null;
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    private function exactPrice(mixed $amount, string $expected): bool
    {
        // Shopify Decimal scalars are strings. Avoid accepting null, garbage or rounding to a cent.
        if (! is_string($amount) || ! preg_match('/^\d+(?:\.\d+)?$/D', $amount)) {
            return false;
        }

        return (str_contains($amount, '.') ? rtrim(rtrim($amount, '0'), '.') : $amount) === $expected;
    }

    private function eventInCycle(Operation $notice, array $event): bool
    {
        $domain = $notice->payload['domain'] ?? null;
        $app = $notice->payload['app_id'] ?? null;
        $shop = $notice->payload['shop_id'] ?? null;
        $at = $this->timestamp($event['timestamp'] ?? null);
        if (! $domain || ! $shop || $shop !== ($event['shop_id'] ?? null)
            || ! $at || $at->isFuture() || ($event['event_handle'] ?? null) !== self::METER) {
            return false;
        }
        $cycle = $this->activeCycle($domain, ['app_id' => $app, 'shop_gid' => $shop]);
        if (! $cycle) {
            return false;
        }
        $start = Carbon::parse($cycle['startTime']);
        $end = Carbon::parse($cycle['endTime']);
        if ($at->lt($start) || $at->gte($end)) {
            return false;
        }
        if ($event['attributes']['value'] > 0) {
            return true;
        }

        // A correction must also match the cycle of the original charge.
        $original = $this->timestamp($notice->result['original_usage_at'] ?? null);

        return $original && $original->gte($start) && $original->lt($end);
    }

    public function reconcile(int $noticeId): void
    {
        if (! config('evergrove_channel.paid_enabled')) {
            return;
        }
        // Persist the exact delta before delivery. A retry must reuse its timestamp and idempotency key.
        $event = DB::transaction(function () use ($noticeId) {
            $notice = Operation::where('kind', 'mm_direct_commission')->lockForUpdate()->findOrFail($noticeId);
            if ($notice->status === 'review') {
                return null;
            }
            $result = $notice->result ?? [];
            if (! empty($result['pending'])) {
                return $result['pending'];
            }
            $receipt = Operation::where('kind', MarketplaceHostedShopify::FEE)->findOrFail($notice->subject_id);
            if (! in_array($receipt->status, ['receivable', 'reversed'], true) || ($receipt->result['test'] ?? true) || ! is_int($receipt->result['fee_cents'] ?? null)) {
                return null;
            }
            $target = $receipt->result['fee_cents'];
            $delta = $target - ($result['submitted_cents'] ?? 0);
            if ($delta === 0) {
                $notice->update(['status' => 'submitted']);

                return null;
            }
            $pending = ['shop_id' => $notice->payload['shop_id'], 'event_handle' => self::METER, 'timestamp' => $receipt->result['provider_updated_at'],
                'idempotency_key' => (string) Str::uuid(), 'attributes' => ['value' => $delta]];
            $notice->update(['result' => [...$result, 'pending' => $pending]]);

            return $pending;
        });
        if (! $event) {
            return;
        }
        // A checkout's proof can expire before a worker runs or retries delivery.
        if (! $this->eventInCycle(Operation::findOrFail($noticeId), $event)) {
            DB::transaction(function () use ($noticeId, $event) {
                $notice = Operation::lockForUpdate()->findOrFail($noticeId);
                $result = $notice->result;
                if (($result['pending']['idempotency_key'] ?? null) !== $event['idempotency_key']) {
                    return;
                }
                unset($result['pending']);
                $reason = $event['attributes']['value'] < 0 ? 'held_correction' : 'held_usage';
                $notice->update(['status' => 'review', 'result' => [...$result, $reason => $event]]);
            });

            return;
        }
        $auth = Http::withoutRedirecting()->timeout(10)->post('https://api.shopify.com/auth/access_token', [
            'client_id' => config('evergrove_channel.client_id'), 'client_secret' => config('evergrove_channel.client_secret'), 'grant_type' => 'client_credentials',
        ])->throw()->json('access_token');
        throw_unless(is_string($auth) && $auth !== '', RuntimeException::class, 'Shopify App Events authentication failed.');
        $response = Http::withoutRedirecting()->withToken($auth)->timeout(10)->post('https://api.shopify.com/app/'.config('marketplace.api_version').'/events', $event);
        $response->throw();
        abort_unless($response->status() === 202, 502, 'Shopify did not acknowledge the commission event.');
        DB::transaction(function () use ($noticeId, $event): void {
            $notice = Operation::lockForUpdate()->findOrFail($noticeId);
            $result = $notice->result;
            if (($result['pending']['idempotency_key'] ?? null) !== $event['idempotency_key']) {
                return;
            }
            unset($result['pending']);
            if ($event['attributes']['value'] > 0 && empty($result['submitted_cents'])) {
                $result['original_usage_at'] = $event['timestamp'];
            }
            $notice->update(['status' => 'pending', 'result' => [...$result, 'submitted_cents' => ($result['submitted_cents'] ?? 0) + $event['attributes']['value'], 'reversed_cents' => ($result['reversed_cents'] ?? 0) + max(0, -$event['attributes']['value']), 'last_event' => $event['idempotency_key']]]);
        });
    }
}
