<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\VendorAccount;
use App\Models\TenantBillingReceipt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MarketPlan
{
    public static function price(int $paid, bool $discount, bool $free): int
    {
        return $free ? 0 : min(40, max(0, $paid)) * ($discount ? 75 : 100);
    }

    public function quote(int $marketId, int $memberId): array
    {
        $enrolled = Operation::where(['kind' => 'event_pilot', 'subject_id' => $marketId])->first();
        $binding = app(BoothInvoices::class)->binding($marketId);
        $tenant = $binding?->payload['tenant_id'] ?? null;
        $key = $tenant ? 'workspace-'.$tenant : 'organizer-'.$memberId;
        $free = ! Operation::where('kind', 'event_pilot')->get()->contains(fn ($op) => $op->payload['key'] === $key || $op->payload['identity_id'] === $memberId);
        $discount = $tenant && TenantBillingReceipt::forTenantId($tenant)->stripePaymentConfirmed(true)
            ->where('billing_period_starts_at', '<=', now())->where('billing_period_ends_at', '>', now())->exists();
        if ($enrolled) {
            ['free' => $free,'discount' => $discount] = $enrolled->payload;
        }
        $paid = VendorAccount::where('market_id', $marketId)->where('status', 'confirmed')->where('fee_cents', '>', 0)
            ->whereColumn('paid_cents', '>=', 'fee_cents')->count();
        $cents = self::price($paid, $discount, $free);
        $cap = self::price(40, $discount, $free);

        return compact('enrolled', 'free', 'discount', 'paid', 'cap', 'cents', 'key');
    }

    public function enroll(int $marketId, Identity $identity, int $maximum): void
    {
        DB::transaction(function () use ($marketId, $identity, $maximum) {
            Identity::lockForUpdate()->findOrFail($identity->id);
            $market = app(MarketApplications::class)->managed($marketId, $identity, true);
            abort_if($market->starts_at->isPast(), 409);
            if ($binding = app(BoothInvoices::class)->binding($marketId)) {
                abort_unless($identity->id === $binding->payload['identity_id'], 403);
                DB::table('tenants')->where('id', $binding->payload['tenant_id'])->lockForUpdate()->firstOrFail();
            }
            $quote = $this->quote($marketId, $identity->id);
            abort_if($quote['enrolled'] || $quote['cap'] !== $maximum, 409, 'The quote has changed. Review it again.');
            Operation::create(['uuid' => (string) Str::uuid(), 'kind' => 'event_pilot', 'subject_id' => $marketId, 'status' => 'enrolled',
                'payload' => ['identity_id' => $identity->id, 'key' => $quote['key'], 'free' => $quote['free'], 'discount' => $quote['discount'], 'cap' => $maximum, 'terms' => 'pilot-1']]);
        });
    }
}
