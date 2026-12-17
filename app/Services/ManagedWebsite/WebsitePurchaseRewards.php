<?php

namespace App\Services\ManagedWebsite;

use App\Models\CandleCashBalance;
use App\Models\CandleCashTransaction;
use App\Models\MarketingProfile;
use App\Models\TenantMarketingSetting;
use App\Models\TenantSite;
use App\Models\User;
use App\Models\WebsiteOrder;
use App\Models\WebsitePayment;
use App\Services\Marketing\CandleCashService;
use App\Services\Marketing\CustomerAccountFence;
use App\Services\Marketing\PurchaseRewardCalculator;
use App\Services\Marketing\TenantRewardsPolicyService as Policy;
use App\Services\Tenancy\TenantModuleAccessResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Native card purchases only. The original payment carries terms and the existing wallet owns all credit. */
final class WebsitePurchaseRewards
{
    private const SOURCE = 'website_purchase';

    public function __construct(private StoreReadiness $launch) {}

    private function eligible(TenantSite $site): bool
    {
        return $this->launch->isStore($site->tenant)
            && app(ManagedWebsiteSelfServicePolicy::class)->eligible($site->tenant)
            && ! app(ConnectedWebsiteService::class)->connected($site)
            && (app(TenantModuleAccessResolver::class)->capability($site->tenant_id, 'rewards.program')['has_access'] ?? false);
    }

    /** Use only explicitly saved tenant settings. No fallback rate or inherited program. */
    private function terms(TenantSite $site, bool $lock): ?array
    {
        $settings = TenantMarketingSetting::query()->forTenantId($site->tenant_id)
            ->whereIn('key', [Policy::POLICY_KEY, Policy::PROGRAM_KEY, Policy::ACCESS_STATE_KEY, Policy::VERSION_META_KEY])
            ->when($lock, fn ($query) => $query->lockForUpdate())->get()->pluck('value', 'key');
        $rules = $settings->get(Policy::POLICY_KEY)['earning_rules'] ?? [];
        $program = $settings->get(Policy::PROGRAM_KEY);
        $access = $settings->get(Policy::ACCESS_STATE_KEY);
        $rate = $rules['purchase_earn_bps'] ?? null;
        $cap = $program['max_wallet_balance_dollars'] ?? null;
        // A Store with no program may set a native rate. Never bypass an unpublished or disabled program.
        if ((! $settings->isEmpty() && (! is_array($program) || ($access['launch_state'] ?? null) !== 'published'
            || ($access['test_mode'] ?? true) !== false || ($rules['enable_order_based_earning'] ?? false) !== true))
            || ($rate !== null && (! is_int($rate) || $rate <= 0 || $rate > 10000))
            || ($cap !== null && (! is_numeric($cap) || $cap <= 0))) {
            return null;
        }

        return [
            'rate_bps' => $rate, 'cap_cents' => $cap === null ? null : (int) round($cap * 100),
            'policy_version' => $settings->get(Policy::VERSION_META_KEY)['current_version'] ?? null,
        ];
    }

    public function settings(TenantSite $site, bool $lock = false): array
    {
        $choice = $this->launch->settings($site)['native_rewards'] ?? [];
        $enabled = ($choice['enabled'] ?? false) === true;
        $eligible = $this->eligible($site);
        $terms = $eligible ? $this->terms($site, $lock) : null;
        $revision = hash('sha256', json_encode([$site->id, $site->tenant_id, $choice['revision'] ?? null, $terms], JSON_THROW_ON_ERROR));
        $custom = $terms && ($terms['rate_bps'] === null || isset($choice['native_rate_bps']));
        if ($terms && isset($choice['native_rate_bps'])) {
            $terms['rate_bps'] = $choice['native_rate_bps'];
        }
        $rollout = (bool) config('managed_website.store_rewards_enabled', false);

        return compact('enabled', 'eligible', 'terms', 'revision', 'rollout', 'custom');
    }

    /** Called by the verified owner action under the site and access profile locks. */
    public function choice(TenantSite $site, User $owner, bool $enable, string $revision, ?string $percent): array
    {
        $current = $this->settings($site, true);
        if (! hash_equals($current['revision'], $revision)) {
            throw ValidationException::withMessages(['reward_choice' => 'The rewards settings changed. Review the current rate and try again.']);
        }
        if ($enable && ! $current['terms']) {
            throw ValidationException::withMessages(['reward_choice' => 'Publish your Rewards program with a purchase rate before opting in.']);
        }

        $nativeRate = null;
        if ($enable && $current['custom']) {
            $nativeRate = (int) round((float) $percent * 100);
            if ($nativeRate < 1 || $nativeRate > 10000) {
                throw ValidationException::withMessages(['reward_rate' => 'Enter a Store percentage between 0.01 and 100.']);
            }
            $current['terms']['rate_bps'] = $nativeRate;
        } elseif ($enable && $percent !== null) {
            throw ValidationException::withMessages(['reward_rate' => 'The published Rewards program already sets your rate.']);
        }
        $previous = $this->launch->settings($site)['native_rewards'] ?? [];
        // Editing a rate preserves the opt-in for open checkouts. Turning it off invalidates that authorization.
        $id = $enable && $current['enabled'] ? $previous['id'] : (string) Str::uuid();

        return ['id' => $id, 'revision' => (string) Str::uuid(), 'native_rate_bps' => $nativeRate,
            'enabled' => $enable, 'reviewed_by' => $owner->id,
            'reviewed_at' => now()->toIso8601String(), 'terms_at_review' => $current['terms']];
    }

    /** Only called inside the first checkout transaction, never on a payment retry. */
    public function freeze(TenantSite $site, WebsiteOrder $order, WebsitePayment $payment): void
    {
        $identity = data_get($order->service_request, 'reviewed_identity');
        if (! config('managed_website.store_rewards_enabled') || $payment->provider !== 'stripe'
            || data_get($payment->metadata, 'livemode') !== true || ! is_array($identity) || empty($identity['profile_id'])) {
            return;
        }
        $choice = $this->launch->settings($site)['native_rewards'] ?? [];
        if (($choice['enabled'] ?? false) !== true || empty($choice['id']) || empty($choice['reviewed_by']) || empty($choice['reviewed_at'])) {
            return;
        }
        $terms = $this->settings($site, true)['terms'];
        if (! is_int($terms['rate_bps'] ?? null) || $terms['rate_bps'] < 1 || $terms['rate_bps'] > 10000) {
            return;
        }
        $state = $terms + [
            'version' => 1, 'choice_id' => $choice['id'], 'profile_id' => $identity['profile_id'],
            'rate_source' => isset($choice['native_rate_bps']) ? 'store' : 'program',
            'physical_cents' => $order->lines->where('product_type', 'physical')->sum('line_total_cents'),
            'discount_cents' => $order->discount_cents,
            'tenant_id' => $site->tenant_id, 'site_id' => $site->id, 'order_id' => $order->id, 'payment_id' => $payment->id,
            'status' => 'pending', 'posted_cents' => 0, 'refunded_cents' => 0,
        ];
        $payment->update(['metadata' => $payment->metadata + ['native_rewards' => $state]]);
    }

    /** First awards require a complete provider refund readback. Confirmed refunds can only reduce prior awards. */
    public function reconcile(WebsitePayment $payment, bool $reversalOnly = false): void
    {
        if (! data_get($payment->metadata, 'native_rewards.version')) {
            return;
        }
        $reversalOnly = $reversalOnly || ! config('managed_website.store_rewards_enabled');
        DB::transaction(function () use ($payment, $reversalOnly): void {
            $tenant = $payment->tenant_id;
            $site = TenantSite::query()->forTenantId($tenant)->lockForUpdate()->findOrFail(data_get($payment->metadata, 'native_rewards.site_id'));
            $order = WebsiteOrder::query()->forTenantId($tenant)->where('tenant_site_id', $site->id)->where('source', 'native')
                ->lockForUpdate()->findOrFail($payment->website_order_id);
            $payment = WebsitePayment::query()->forTenantId($tenant)->where('website_order_id', $order->id)
                ->lockForUpdate()->findOrFail($payment->id);
            $meta = $payment->metadata;
            $state = $meta['native_rewards'] ?? [];
            if (($state['version'] ?? null) !== 1 || ($state['tenant_id'] ?? null) !== $tenant || $state['site_id'] !== $site->id
                || $state['order_id'] !== $order->id || $state['payment_id'] !== $payment->id
                || $payment->provider !== 'stripe' || ($meta['checkout_version'] ?? null) !== 1
                || ($meta['livemode'] ?? null) !== true || ($meta['paid_confirmed'] ?? null) !== true
                || ($meta['inventory_committed'] ?? null) !== true || ! $order->paid_at || $order->cancelled_at
                || ! in_array($order->payment_status, ['paid', 'partially_refunded', 'refunded'], true)
                || $order->payment_status !== $payment->status || $order->currency !== 'usd' || $payment->currency !== 'usd'
                || ! $payment->provider_payment_intent_id || ! $payment->provider_session_id) {
                return;
            }
            // A charge dispute or incomplete refund list pauses new credit. Continue reversing prior awards.
            $reversalOnly = $reversalOnly || $payment->hasUnresolvedChargeReview($order->refunded_cents);
            if ($reversalOnly && (! isset($state['award_transaction_id']) || $state['posted_cents'] <= 0
                || $order->refunded_cents <= $state['refunded_cents'])) {
                return;
            }
            if (in_array($state['status'], ['balance_review', 'identity_review', 'ledger_review', 'not_eligible'], true)
                || ($state['status'] !== 'pending' && $state['refunded_cents'] === $order->refunded_cents)) {
                return;
            }
            if (! isset($state['award_cents']) && collect($meta['refunds'] ?? [])->contains(
                fn ($refund) => ! in_array($refund['status'] ?? null, ['succeeded', 'failed', 'canceled'], true)
            )) {
                return;
            }
            app(CustomerAccountFence::class)->lock($tenant);
            $state['status'] = $this->apply($site, $order, $payment, $state, $reversalOnly);
            $state['refunded_cents'] = $order->refunded_cents;
            $meta['native_rewards'] = $state;
            $payment->update(['metadata' => $meta]);
        }, 3);
    }

    /** The order, payment and customer account fence are locked by reconcile. */
    private function apply(TenantSite $site, WebsiteOrder $order, WebsitePayment $payment, array &$state, bool $reversalOnly): string
    {
        $tenant = $site->tenant_id;
        $identity = (array) data_get($order->service_request, 'reviewed_identity');
        $choice = $this->launch->settings($site)['native_rewards'] ?? [];
        if (! isset($state['award_cents']) && (($choice['enabled'] ?? false) !== true || ($choice['id'] ?? null) !== $state['choice_id']
            || ! $this->eligible($site))) {
            return 'not_eligible';
        }
        if (($identity['profile_id'] ?? null) !== $state['profile_id']
            || ! app(WebsiteShopperIdentity::class)->matchesOrder($order, $identity)) {
            return 'identity_review';
        }
        $profile = MarketingProfile::query()->forTenantId($tenant)->lockForUpdate()->findOrFail($state['profile_id']);
        $metadata = $payment->metadata;
        $refund = $order->refunded_cents;
        $confirmed = collect($metadata['refunds'] ?? [])->where('status', 'succeeded')->unique('provider_id')->sum('amount_cents');
        $lines = $order->lines()->forTenantId($tenant)->lockForUpdate()->get();
        if ($refund !== $confirmed || $refund < $state['refunded_cents'] || $refund > $order->total_cents
            || $order->total_cents !== $payment->amount_cents || $order->total_cents !== $metadata['paid_total_cents']
            || $order->shipping_cents !== $metadata['paid_shipping_cents'] || $order->tax_cents !== $metadata['paid_tax_cents']
            || $lines->sum('line_total_cents') !== $order->subtotal_cents
            || $order->total_cents !== $order->subtotal_cents - $order->discount_cents + $order->shipping_cents + $order->tax_cents) {
            return 'ledger_review';
        }
        $physical = $lines->where('product_type', 'physical')->sum('line_total_cents');
        if ($physical !== $state['physical_cents'] || $order->discount_cents !== $state['discount_cents']) {
            return 'ledger_review';
        }
        if ($physical === 0) {
            return 'not_eligible';
        }
        $remaining = $this->remainingMerchandise($order, $physical);
        if ($remaining === null) {
            return 'allocation_review';
        }
        $target = PurchaseRewardCalculator::percentageMinor($remaining, $state['rate_bps']);
        $key = hash('sha256', implode(':', [$tenant, $order->id, $payment->id]));
        $entries = CandleCashTransaction::query()->where('marketing_profile_id', $profile->id)->where('source', self::SOURCE)
            ->where('source_id', 'like', $key.':%')->lockForUpdate()->get();
        $posted = (int) round($entries->sum('candle_cash_delta') * 100);
        if ($posted !== $state['posted_cents'] || ($entries->isNotEmpty() && ! isset($state['award_cents']))) {
            return 'ledger_review';
        }
        $balance = CandleCashBalance::query()->where('marketing_profile_id', $profile->id)->lockForUpdate()->first();
        // Legacy balances have three decimal places. Only whole cents may be credited or reversed.
        $thousandths = (int) round(($balance?->balance ?? 0) * 1000);
        $available = intdiv(max(0, $thousandths), 10);
        $state['award_cents'] ??= $state['cap_cents'] === null ? $target
            : min($target, intdiv(max(0, $state['cap_cents'] * 10 - $thousandths), 10));
        $target = min($target, $state['award_cents']);
        $delta = $target - $posted;
        if ($reversalOnly && $delta > 0) {
            return 'ledger_review';
        }
        if ($delta < 0 && ($available < -$delta || CandleCashTransaction::query()->where('marketing_profile_id', $profile->id)
            ->where('id', '>', $state['award_transaction_id'])->where('type', 'redeem')->lockForUpdate()->exists())) {
            // A later deposit cannot silently pay for a previously spent award.
            return 'balance_review';
        }
        if ($delta !== 0) {
            $result = app(CandleCashService::class)->addRewardAmountIdempotent($profile, $delta / 100, self::SOURCE,
                $key.':'.$refund, $delta > 0 ? 'earn' : 'adjustment',
                $delta > 0 ? 'Verified Store merchandise purchase' : 'Verified Store merchandise refund');
            if ($result['already_awarded']) {
                return 'ledger_review';
            }
            if ($delta > 0) {
                $state['award_transaction_id'] = $result['transaction_id'];
            }
            $state['posted_cents'] = $target;
        }

        return $refund === $order->total_cents ? 'refunded' : ($target === 0 ? 'no_credit' : 'applied');
    }

    /** A partial aggregate cannot attribute tax, shipping or services to merchandise. */
    public function remainingMerchandise(WebsiteOrder $order, int $physical): ?int
    {
        if ($order->refunded_cents === $order->total_cents) {
            return 0;
        }
        if ($order->discount_cents && $physical !== $order->subtotal_cents) {
            return null;
        }
        $eligible = $physical - $order->discount_cents;
        if ($eligible < 0 || ($order->refunded_cents > 0 && $order->total_cents !== $eligible)) {
            return null;
        }

        return $eligible - $order->refunded_cents;
    }
}
