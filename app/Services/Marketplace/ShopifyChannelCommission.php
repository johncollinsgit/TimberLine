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
    public const METER = 'markets_makers_commission_cent';

    public const SUBSCRIPTION = 'query ChannelBilling($app:ID!,$shop:ID!){ activeSubscription(appId:$app,shopId:$shop) { shop { id myshopifyDomain } trialEndsAt currentBillingCycle { startTime endTime } items { handle discount { percentage amount } price { __typename active currency ... on TieredPrice { tiers { upTo amount amountPerUnit } } } } } }';

    public function ready(string $domain, array $settings): bool
    {
        return $this->activeCycle($domain, $settings) !== null;
    }

    private function activeCycle(string $domain, array $settings): ?array
    {
        $partner = config('evergrove_channel.partner_id');
        $token = config('evergrove_channel.partner_token');
        if (! config('evergrove_channel.paid_enabled') || ! ctype_digit((string) $partner) || ! $token || empty($settings['shop_gid'])) {
            return null;
        }
        $response = Http::withoutRedirecting()->timeout(5)->withHeaders(['X-Shopify-Access-Token' => $token])
            ->post('https://partners.shopify.com/'.$partner.'/api/'.config('marketplace.api_version').'/graphql.json', [
                'query' => self::SUBSCRIPTION, 'variables' => ['app' => $settings['app_id'], 'shop' => $settings['shop_gid']],
            ]);
        $plan = $response->json('data.activeSubscription');
        if (! $response->successful() || $response->json('errors') || data_get($plan, 'shop.id') !== $settings['shop_gid']
            || data_get($plan, 'shop.myshopifyDomain') !== $domain || (filled($plan['trialEndsAt'] ?? null) && now()->lt($plan['trialEndsAt']))
            || ! filled(data_get($plan, 'currentBillingCycle.endTime')) || now()->gte($plan['currentBillingCycle']['endTime'])) {
            return null;
        }
        $meter = collect($plan['items'])->firstWhere('handle', self::METER);
        $tiers = data_get($meter, 'price.tiers', []);

        $valid = data_get($meter, 'price.active') === true && data_get($meter, 'price.currency') === 'USD'
            && data_get($meter, 'discount') === null && count($tiers) === 1 && $tiers[0]['upTo'] === null
            && (float) $tiers[0]['amount'] === 0.0 && (float) $tiers[0]['amountPerUnit'] === 0.01;

        return $valid ? $plan['currentBillingCycle'] : null;
    }

    private function correctionInCycle(Operation $notice, array $event): bool
    {
        $original = $notice->result['original_usage_at'] ?? null;
        $domain = $notice->payload['domain'] ?? null;
        $app = $notice->payload['app_id'] ?? null;
        if (! $original || ! $domain || ! $app) {
            return false;
        }
        $cycle = $this->activeCycle($domain, ['app_id' => $app, 'shop_gid' => $event['shop_id']]);
        if (empty($cycle['startTime'])) {
            return false;
        }
        $start = Carbon::parse($cycle['startTime']);
        $end = Carbon::parse($cycle['endTime']);

        return Carbon::parse($original)->gte($start) && Carbon::parse($original)->lt($end)
            && Carbon::parse($event['timestamp'])->gte($start) && Carbon::parse($event['timestamp'])->lt($end);
    }

    public function reconcile(int $noticeId): void
    {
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
        // A negative event in a later cycle must not offset unrelated new usage.
        if ($event['attributes']['value'] < 0 && ! $this->correctionInCycle(Operation::findOrFail($noticeId), $event)) {
            DB::transaction(function () use ($noticeId, $event) {
                $notice = Operation::lockForUpdate()->findOrFail($noticeId);
                $result = $notice->result;
                if (($result['pending']['idempotency_key'] ?? null) !== $event['idempotency_key']) {
                    return;
                }
                unset($result['pending']);
                $notice->update(['status' => 'review', 'result' => [...$result, 'held_correction' => $event]]);
            });

            return;
        }
        $auth = Http::withoutRedirecting()->timeout(10)->post('https://api.shopify.com/auth/access_token', [
            'client_id' => config('evergrove_channel.client_id'), 'client_secret' => config('evergrove_channel.client_secret'), 'grant_type' => 'client_credentials',
        ])->throw()->json('access_token');
        throw_unless(is_string($auth) && $auth !== '', RuntimeException::class, 'Shopify App Events authentication failed.');
        $response = Http::withoutRedirecting()->withToken($auth)->timeout(10)->post('https://api.shopify.com/app/unstable/events', $event);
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
