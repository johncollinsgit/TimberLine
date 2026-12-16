<?php

namespace App\Services\ManagedWebsite;

use App\Models\CandleCashBalance;
use App\Models\CandleCashRedemption;
use App\Models\CandleCashTransaction;
use App\Models\MarketingProfile;
use App\Models\TenantMarketingSetting;
use App\Models\TenantSite;
use App\Models\User;
use App\Models\WebsiteCart;
use App\Models\WebsiteOrder;
use App\Models\WebsitePayment;
use App\Services\Marketing\CandleCashAccessGate;
use App\Services\Marketing\CandleCashDailyRedemptionLimit;
use App\Services\Marketing\CandleCashService;
use App\Services\Marketing\CustomerAccountFence;
use App\Services\Marketing\TenantRewardsPolicyService as Policy;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** One wallet reservation per native card payment. No portable promotion code is issued. */
final class WebsiteRewardRedemption
{
    // Same USD floor as WebsiteQuoteOrderService. Never rely on unknown tax or shipping to meet it.
    private const MINIMUM_CARD_CENTS = 50;

    public function __construct(
        private WebsitePurchaseRewards $earnings,
        private WebsiteShopperIdentity $identity,
        private StoreReadiness $launch,
        private CandleCashService $wallet,
    ) {}

    public function settings(TenantSite $site, bool $lock = false): array
    {
        $earn = $this->earnings->settings($site, $lock);
        $saved = $this->launch->settings($site);
        $choice = $saved['store_redemption'] ?? [];
        $terms = $earn['enabled'] && ! empty($earn['terms']['rate_bps']) ? $this->terms($site->tenant_id, $lock) : null;
        $revision = hash('sha256', json_encode([$earn['revision'], $choice['id'] ?? null, $terms], JSON_THROW_ON_ERROR));
        $approval = $saved['native_rewards']['id'] ?? null;
        $enabled = ($choice['enabled'] ?? false) === true && $approval && ($choice['earning_id'] ?? null) === $approval;
        $active = $enabled && $terms && $earn['rollout'] && ! empty($choice['reviewed_by'])
            && $terms == ($choice['terms'] ?? null);

        return compact('revision', 'enabled', 'active', 'terms', 'approval');
    }

    public function choice(TenantSite $site, User $owner, bool $enable, string $revision): array
    {
        $current = $this->settings($site, true);
        if (! hash_equals($current['revision'], $revision) || ($enable && ! $current['terms'])) {
            throw ValidationException::withMessages(['reward_choice' => 'Review your current Store rewards settings before accepting credit.']);
        }

        return ['id' => (string) Str::uuid(), 'enabled' => $enable, 'earning_id' => $current['approval'],
            'terms' => $current['terms'], 'reviewed_by' => $owner->id, 'reviewed_at' => now()->toIso8601String()];
    }

    private function terms(int $tenant, bool $lock): ?array
    {
        $settings = TenantMarketingSetting::query()->forTenantId($tenant)->whereIn('key', [Policy::POLICY_KEY, Policy::PROGRAM_KEY])
            ->when($lock, fn ($query) => $query->lockForUpdate())->get()->pluck('value', 'key');
        $program = $settings->get(Policy::PROGRAM_KEY, []);
        $rules = $settings->get(Policy::POLICY_KEY)['redemption_rules'] ?? [];
        $exclude = $rules['exclusions'] ?? $program['exclusions'] ?? [];
        $reward = $this->wallet->storefrontReward($tenant);
        $increment = $this->wallet->fixedRedemptionAmount($tenant);
        $limit = $this->wallet->maxRedeemablePerOrderAmount($tenant);
        $minimum = $program['minimum_purchase_dollars'] ?? 0;
        $config = $this->wallet->programConfig($tenant);
        // External product or segment restrictions cannot be silently mapped to native products.
        if (! $reward?->is_active || $reward->reward_type !== 'coupon' || ! $this->wallet->isStorefrontReward($reward, $tenant)
            || $this->wallet->rewardValueAmount($reward) !== $increment
            || ! is_numeric($minimum) || $minimum < 0 || $increment < 1 || floor($increment) !== $increment
            || $limit < $increment || ($rules['max_codes_per_order'] ?? 1) < 1
            || ! is_array($exclude) || array_filter(array_intersect_key($exclude, array_flip(['products', 'collections', 'tags', 'bundles', 'limited_releases'])))) {
            return null;
        }

        return ['reward_id' => $reward->id, 'unit' => (int) $increment,
            'minimum_cents' => max((int) round($minimum * 100), (int) ($config['channel_rules']['online_minimum_subtotal_cents'] ?? 0)),
            'partial' => $config['partial_redemption_enabled'],
            'exclude_sale' => (bool) ($exclude['sale_items'] ?? true), 'max_open' => $this->wallet->maxOpenStorefrontCodes($tenant)];
    }

    public function quote(TenantSite $site, WebsiteCart $cart, Session $session): ?array
    {
        if (! config('managed_website.store_rewards_enabled') || ! app(WebsiteStripeService::class)->live()
            || ! ($shopper = $this->identity->verifiedCustomer($session, $site))) {
            return null;
        }

        return DB::transaction(function () use ($site, $cart, $session, $shopper) {
            $identity = $this->identity->checkoutEvidence($session, $site, $shopper, $shopper->email);
            $lines = $cart->items->map(fn ($item) => ['item' => $item, 'variant' => $item->variant])->all();

            return $this->offer($site, $cart, $identity, $lines, false);
        });
    }

    private function offer(TenantSite $site, WebsiteCart $cart, array $identity, array $lines, bool $lock): ?array
    {
        $tenant = $site->tenant_id;
        $profileId = data_get($identity, 'reviewed_identity.profile_id');
        if (! $profileId || $cart->tenant_id !== $tenant || $cart->tenant_site_id !== $site->id || $cart->status !== 'active'
            || ! $lines || count($lines) > 100) {
            return null;
        }
        $settings = $this->settings($site, $lock);
        if (! $settings['active']) {
            return null;
        }
        $terms = $settings['terms'];
        $basis = [];
        $subtotal = 0;
        foreach ($lines as $line) {
            $variant = $line['variant'];
            $quantity = $line['item']->quantity;
            if (! $variant?->is_available || $variant->tenant_id !== $tenant || $variant->product?->tenant_site_id !== $site->id
                || $variant->product->status !== 'active' || $variant->product->product_type !== 'physical'
                || $variant->price_cents <= 0 || $quantity < 1 || $quantity > 20
                || ($terms['exclude_sale'] && $variant->compare_at_price_cents > $variant->price_cents)) {
                return null;
            }
            $subtotal += $variant->price_cents * $quantity;
            $basis[$variant->id] = [$variant->price_cents, $quantity, $variant->product->title];
        }
        ksort($basis);
        $profile = MarketingProfile::query()->forTenantId($tenant)->whereNull('merged_into_profile_id')
            ->when($lock, fn ($query) => $query->lockForUpdate())->find($profileId);
        if (! $profile || $subtotal < $terms['minimum_cents']
            || ! app(CandleCashAccessGate::class)->storefrontRedeemEnabledForProfile($profile)
            || app(CandleCashDailyRedemptionLimit::class)->status($profile, lock: $lock)['reached']
            || $this->wallet->storefrontLimitReached($profile, $terms['max_open'], $lock)) {
            return null;
        }
        $balance = CandleCashBalance::query()->where('marketing_profile_id', $profileId)
            ->when($lock, fn ($query) => $query->lockForUpdate())->first()?->balance ?? 0;
        $units = $this->wallet->availableRedemptionAmount($balance, $tenant, $terms['unit']);
        if ($terms['partial']) {
            $units = min($units, intdiv($subtotal - self::MINIMUM_CARD_CENTS, 100));
        }
        if ($units < 1 || $balance < $units || ! $this->allocate($basis, $subtotal, $units * 100)) {
            return null;
        }
        // A previously submitted form cannot silently reserve again after cancellation restored the same balance.
        $ledgerVersion = CandleCashTransaction::query()->where('marketing_profile_id', $profileId)
            ->when($lock, fn ($query) => $query->lockForUpdate())->latest('id')->value('id');
        $token = hash_hmac('sha256', json_encode([$settings['revision'], $tenant, $site->id, $cart->id,
            $profileId, $identity['reviewed_identity']['link_id'], $basis, $units, $ledgerVersion], JSON_THROW_ON_ERROR), (string) config('app.key'));

        return ['token' => $token, 'amount_cents' => $units * 100, 'net_cents' => $subtotal - $units * 100,
            'reward_id' => $terms['reward_id'], 'profile_id' => $profileId];
    }

    /** Called inside the locked cart transaction. Nothing from the browser decides the amount. */
    public function reserve(TenantSite $site, WebsiteCart $cart, WebsiteOrder $order, array $identity, array $lines, string $quote): array
    {
        $offer = $this->offer($site, $cart, $identity, $lines, true);
        if (! $offer || ! hash_equals($offer['token'], $quote) || $order->subtotal_cents !== $offer['net_cents'] + $offer['amount_cents']) {
            throw ValidationException::withMessages(['reward_quote' => 'Your reward offer changed. Verify your account email and review the cart again.']);
        }
        $profile = MarketingProfile::query()->forTenantId($site->tenant_id)->lockForUpdate()->findOrFail($offer['profile_id']);
        $units = intdiv($offer['amount_cents'], 100);
        $context = ['tenant_id' => $site->tenant_id, 'site_id' => $site->id, 'order_id' => $order->id,
            'customer_id' => $order->website_customer_id, 'amount_cents' => $offer['amount_cents']];
        $reservation = CandleCashRedemption::query()->create([
            'marketing_profile_id' => $profile->id, 'reward_id' => $offer['reward_id'], 'platform' => 'native_store',
            'candle_cash_spent' => $units, 'status' => 'reserved', 'issued_at' => now(),
            'redemption_code' => 'native_'.Str::uuid(), 'redemption_context' => $context,
        ]);
        $debit = $this->wallet->addRewardAmountIdempotent($profile, -$units, 'website_redemption',
            'reserve:'.$reservation->id, 'redeem', 'Reserved for Store checkout');
        abort_if($debit['already_awarded'] || $debit['balance'] < 0, 409);

        return $context + ['reservation_id' => $reservation->id, 'debit_id' => $debit['transaction_id'],
            'profile_id' => $profile->id, 'status' => 'reserved'];
    }

    public function discountedLines(WebsiteOrder $order): array
    {
        $basis = $order->lines->sortBy('website_product_variant_id')
            ->map(fn ($line) => [$line->unit_price_cents, $line->quantity, $line->title])->all();
        $lines = $this->allocate($basis, $order->subtotal_cents, $order->discount_cents);
        if (! $lines) {
            throw ValidationException::withMessages(['reward_quote' => 'This cart cannot be split into paid items with credit. Continue without credit or adjust the cart.']);
        }

        return $lines;
    }

    /** Allocate net cents proportionally. Split a quantity when an even per-unit price would lose cents. */
    private function allocate(array $basis, int $gross, int $discount): ?array
    {
        $net = $gross - $discount;
        if ($net < self::MINIMUM_CARD_CENTS || $net >= $gross || $gross > intdiv(PHP_INT_MAX, $net)) {
            return null;
        }
        $through = $applied = 0;
        $lines = [];
        foreach ($basis as [$price, $quantity, $title]) {
            $through += $price * $quantity;
            if ($through > $gross || $quantity < 1) {
                return null;
            }
            $target = intdiv($through * $net, $gross);
            $base = intdiv($target - $applied, $quantity);
            $extra = ($target - $applied) % $quantity;
            $lines[] = [$title, $base, $quantity - $extra];
            if ($extra) {
                $lines[] = [$title, $base + 1, $extra];
            }
            if ($base < 1 || count($lines) > 100) {
                return null;
            }
            $applied = $target;
        }

        return $applied === $net ? $lines : null;
    }

    public function mayResume(TenantSite $site, WebsitePayment $payment, ?Session $session): bool
    {
        $hold = data_get($payment->metadata, 'native_redemption');

        return ! $hold || ($session && $this->identity->verifiedCustomer($session, $site)?->id === $hold['customer_id']
            && $hold['tenant_id'] === $site->tenant_id && $hold['site_id'] === $site->id);
    }

    public function assertShopper(TenantSite $site, WebsitePayment $payment, ?Session $session): void
    {
        abort_unless($this->mayResume($site, $payment, $session), 403);
    }

    /** Only provider-confirmed transitions, under the order and payment locks. Recovery survives rollout pauses. */
    public function settle(WebsiteOrder $order, WebsitePayment $payment, string $action): bool
    {
        $metadata = $payment->metadata;
        $hold = $metadata['native_redemption'] ?? null;
        if (! $hold) {
            return true;
        }
        if (($action === 'capture' && $hold['status'] === 'redeemed') || ($action === 'release' && $hold['status'] === 'released')
            || ($action === 'refund' && $hold['status'] === 'restored')) {
            return true;
        }
        $tenant = $order->tenant_id;
        app(CustomerAccountFence::class)->lock($tenant);
        $profile = MarketingProfile::query()->forTenantId($tenant)->whereNull('merged_into_profile_id')
            ->lockForUpdate()->find($hold['profile_id']);
        $row = CandleCashRedemption::query()->where('marketing_profile_id', $hold['profile_id'])
            ->where('platform', 'native_store')->lockForUpdate()->find($hold['reservation_id']);
        $debit = CandleCashTransaction::query()->where('marketing_profile_id', $hold['profile_id'])
            ->where('source', 'website_redemption')->where('source_id', 'reserve:'.$hold['reservation_id'])
            ->where('type', 'redeem')->lockForUpdate()->find($hold['debit_id']);
        $expected = ['tenant_id' => $tenant, 'site_id' => $order->tenant_site_id, 'order_id' => $order->id,
            'customer_id' => $order->website_customer_id, 'amount_cents' => $order->discount_cents];
        $needed = $action === 'refund' ? 'redeemed' : 'reserved';
        $paid = ($metadata['paid_confirmed'] ?? false) === true;
        $verifiedRefund = $paid && $order->total_cents === $payment->amount_cents
            && $payment->amount_cents === ($metadata['paid_total_cents'] ?? null)
            && $order->refunded_cents === collect($metadata['refunds'] ?? [])->where('status', 'succeeded')->unique('provider_id')->sum('amount_cents');
        if (! $profile || ! $row || ! $debit || $order->source !== 'native' || $payment->website_order_id !== $order->id
            || $payment->tenant_id !== $tenant || $payment->provider !== 'stripe'
            || ($metadata['checkout_version'] ?? null) !== 1 || ($metadata['livemode'] ?? null) !== true
            || data_get($metadata, 'native_rewards.profile_id') !== $profile->id
            || data_get($metadata, 'native_rewards.discount_cents') !== $order->discount_cents
            || ($action === 'refund' ? ! $verifiedRefund : $paid)
            || $row->status !== $needed || $row->redemption_context != $expected || array_diff_assoc($expected, $hold)
            || data_get($order->service_request, 'reviewed_identity.profile_id') !== $profile->id
            || $row->candle_cash_spent * 100 !== $order->discount_cents || (float) $debit->candle_cash_delta !== -(float) $row->candle_cash_spent) {
            $hold['status'] = 'review';
        } elseif ($action === 'capture') {
            $row->update(['status' => 'redeemed', 'redeemed_at' => now(), 'redeemed_channel' => 'native_store',
                'external_order_source' => 'website_order', 'external_order_id' => (string) $order->id]);
            // The buyer already received the discount. Block fulfillment if identity changed, and allow
            // a verified full reversal to restore only the originally debited wallet.
            $hold['status'] = $this->identity->matchesOrder($order, $order->service_request['reviewed_identity']) ? 'redeemed' : 'review';
        } elseif ($action === 'refund' && $order->refunded_cents !== $order->total_cents) {
            $hold['status'] = 'partial_review';
        } elseif ($action === 'release' || $action === 'refund') {
            $restored = $this->wallet->addRewardAmountIdempotent($profile, $row->candle_cash_spent, 'website_redemption',
                'restore:'.$row->id, 'adjustment', 'Restored Store checkout credit');
            $hold['restore_id'] = $restored['transaction_id'];
            $hold['status'] = $action === 'release' ? 'released' : 'restored';
            $row->update(['status' => $hold['status'] === 'released' ? 'released' : 'refunded', 'canceled_at' => now(),
                'redemption_context' => $expected + ['restoration_transaction_id' => $restored['transaction_id']]]);
        }
        $metadata['native_redemption'] = $hold;
        $payment->update(['metadata' => $metadata]);

        return $hold['status'] !== 'review';
    }
}
