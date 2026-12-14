<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Operation;
use App\Models\TenantBillingReceipt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MarketPlan
{
    /** Legacy pilot-1 quotes only. */
    public static function price(int $paid, bool $discount, bool $free): int
    {
        return $free ? 0 : min(40, max(0, $paid)) * ($discount ? 75 : 100);
    }

    private function offer(int $marketId, int $memberId, ?array $policy = null): array
    {
        $policy ??= PilotPolicy::current();
        $invoices = app(BoothInvoices::class);
        $binding = $invoices->binding($marketId);
        $tenant = $binding?->payload['tenant_id'] ?? null;
        $key = $tenant ? 'workspace-'.$tenant : 'organizer-'.$memberId;
        $free = $policy['first_event_free'] && ! Operation::where('kind', 'event_pilot')->cursor()
            ->contains(fn ($op) => $op->payload['key'] === $key || $op->payload['identity_id'] === $memberId);
        $discount = $tenant && $invoices->authorizedBinding($marketId, $binding->payload)
            && TenantBillingReceipt::forTenantId($tenant)->stripePaymentConfirmed(true)
                ->where('billing_period_starts_at', '<=', now())->where('billing_period_ends_at', '>', now())->exists();

        return [
            'terms' => 'pilot-2', 'version' => $policy['version'], 'identity_id' => $memberId,
            'key' => $key, 'free' => $free, 'discount' => $discount,
            'bps' => $policy[$discount ? 'booth_retail_bps' : 'booth_bps'],
            'offline_cents' => $policy[$discount ? 'offline_retail_cents' : 'offline_cents'],
            'cap' => $free ? 0 : $policy[$discount ? 'booth_retail_cap_cents' : 'booth_cap_cents'],
            'payer' => $policy['booth_payer'],
        ];
    }

    private static function fingerprint(int $marketId, array $terms): string
    {
        return hash('sha256', json_encode([$marketId, $terms], JSON_THROW_ON_ERROR));
    }

    public function quote(int $marketId, int $memberId): array
    {
        $enrolled = Operation::where(['kind' => 'event_pilot', 'subject_id' => $marketId, 'status' => 'enrolled'])->first();
        $terms = $enrolled?->payload ?? $this->offer($marketId, $memberId);
        $estimate = BoothFees::estimate($terms, BoothFees::paidBooths()->where('market_id', $marketId)->get());
        $fingerprint = self::fingerprint($marketId, $terms);

        return compact('enrolled', 'fingerprint') + $terms + $estimate;
    }

    public function enroll(int $marketId, Identity $identity, int $maximum, string $fingerprint, string $payer): void
    {
        DB::transaction(function () use ($marketId, $identity, $maximum, $fingerprint, $payer) {
            Identity::where('active', true)->lockForUpdate()->findOrFail($identity->id);
            $market = app(MarketApplications::class)->managed($marketId, $identity, true);
            abort_if($market->starts_at->isPast(), 409);
            if ($binding = app(BoothInvoices::class)->binding($marketId)) {
                abort_unless($identity->id === $binding->payload['identity_id'], 403);
                DB::table('tenants')->where('id', $binding->payload['tenant_id'])->lockForUpdate()->firstOrFail();
            }
            abort_unless(isset(BoothFees::PAYERS[$payer]), 422);
            // Re-read the latest version under the same lock used by HQ publishing.
            $settings = app(MarketplaceAccess::class)->settings();
            $settings->newQuery()->lockForUpdate()->findOrFail($settings->id);
            $policy = (PilotPolicy::history()->lockForUpdate()->first()?->payload ?? []) + PilotPolicy::defaults();
            $terms = $this->offer($marketId, $identity->id, $policy);
            abort_if(Operation::where(['kind' => 'event_pilot', 'subject_id' => $marketId])->exists()
                || $terms['cap'] !== $maximum || ! hash_equals(self::fingerprint($marketId, $terms), $fingerprint),
                409, 'The quote has changed. Review it again.');
            $entry = Operation::create(['uuid' => (string) Str::uuid(), 'kind' => 'event_pilot', 'subject_id' => $marketId, 'status' => 'enrolled',
                'payload' => ['payer' => $payer] + $terms]);
            Audit::create(['action' => 'market.pilot_enrolled', 'identity_id' => $identity->id, 'subject_id' => $entry->id]);
        }, 3);
    }

    /** Called under the organizer closeout's market lock. Drawer totals never include booking credits. */
    public function close(Market $market, Identity $identity, string $day): void
    {
        if ($day !== $market->ends_at->copy()->setTimezone($market->timezone)->toDateString()) {
            return;
        }
        $plan = Operation::where(['kind' => 'event_pilot', 'subject_id' => $market->id, 'status' => 'enrolled'])->lockForUpdate()->first();
        if (! $plan || ($plan->payload['terms'] ?? null) !== 'pilot-2') {
            return;
        }
        $estimate = BoothFees::estimate($plan->payload, BoothFees::paidBooths()->where('market_id', $market->id)->lockForUpdate()->get());
        $prior = Operation::where(['kind' => 'booth_fee_closeout', 'subject_id' => $market->id, 'status' => 'estimated'])->lockForUpdate()->first();
        if ($prior && $prior->result === $estimate) {
            return;
        }
        $prior?->update(['status' => 'revised']);
        $entry = Operation::create(['uuid' => (string) Str::uuid(), 'kind' => 'booth_fee_closeout', 'subject_id' => $market->id, 'status' => 'estimated',
            'payload' => ['plan_id' => $plan->id, 'day' => $day, 'replaces' => $prior?->id, 'currency' => 'USD'], 'result' => $estimate]);
        Audit::create(['action' => 'market.booking_estimated', 'identity_id' => $identity->id, 'subject_id' => $entry->id]);
        BoothFeeSandbox::queueCredits($entry);
    }
}
