<?php

namespace App\Console\Commands;

use App\Models\TenantAccessProfile;
use App\Models\TenantSitePublishEvent;
use App\Models\TenantSupportTicket;
use App\Models\User;
use App\Services\Billing\SelfServicePurchaseEligibility;
use App\Services\Onboarding\SelfServiceTrialService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/** Operator-only aggregates. Never export customer data or event payloads. */
class StoreTrialReport extends Command
{
    protected $signature = 'store:trial-report {--days=30 : Account creation window, 1 to 365 days}';

    protected $description = 'Measure Store signup, first product saves and verified activation from recorded events';

    public function handle(SelfServiceTrialService $trials, SelfServicePurchaseEligibility $billing): int
    {
        $days = filter_var($this->option('days'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 365]]);
        if (! $days) {
            $this->error('Choose a window of 1 to 365 days.');

            return self::INVALID;
        }

        $now = CarbonImmutable::now();
        $cohort = User::query()->whereIn('requested_via', ['self_service_registration', 'google'])
            ->where('onboarding_guide_answers->store_start', true)
            ->whereBetween('created_at', [$now->subDays($days), $now]);
        $accounts = (clone $cohort)->count();
        $unverified = (clone $cohort)->whereNull('email_verified_at')->count();
        $profiles = TenantAccessProfile::query()->where('metadata->self_service_registration', true)
            ->where('metadata->self_service_offer', 'store')
            ->whereIn('metadata->self_service_owner_id', $cohort->select('id'));
        $started = $converted = $current = $fast = $tickets = $invalid = 0;
        $seconds = [];
        foreach ($profiles->lazyById(200) as $profile) {
            $tenant = (int) $profile->tenant_id;
            $trial = $trials->status($tenant);
            if (! $trial['registered_trial']) {
                continue;
            }
            $start = data_get($profile->metadata, 'self_service_trial.started_at');
            if ($trial['state'] === 'invalid' || ! $start) {
                $invalid++;

                continue;
            }
            $start = CarbonImmutable::parse($start)->utc();
            $started++;
            $current += (int) $billing->paidForTenant($tenant);
            $converted += (int) $billing->hasVerifiedPurchase($tenant);
            $tickets += TenantSupportTicket::withoutGlobalScopes()->where('tenant_id', $tenant)
                ->whereBetween('created_at', [$start, $now])->count();
            $first = TenantSitePublishEvent::withoutGlobalScopes()->where('tenant_id', $tenant)
                ->where('actor_user_id', $profile->metadata['self_service_owner_id'])
                ->where('event_type', 'catalog.product_saved')
                ->whereBetween('created_at', [$start, $now])->min('created_at');
            if ($first) {
                $elapsed = (int) $start->diffInSeconds(CarbonImmutable::parse($first, 'UTC'));
                $seconds[] = $elapsed;
                $fast += (int) ($elapsed < 180);
            }
        }

        $this->table(['Store accounts in the last '.$days.' days', 'Count or value'], [
            ['Created accounts', $accounts],
            ['Awaiting email verification', $unverified],
            ['Started trials', $started],
            ['Excluded incomplete trial records', $invalid],
            ['Owners who saved a product', count($seconds)],
            ['Median seconds from trial start to first save', collect($seconds)->median() ?? 'No data'],
            ['First saves under 3 minutes', $fast],
            ['Trials with a verified purchase', $converted],
            ['Verified conversion to date', $started ? round(100 * $converted / $started, 1).'%' : 'No data'],
            ['Currently paid', $current],
            ['Support tickets since trial start', $tickets],
        ]);

        return self::SUCCESS;
    }
}
