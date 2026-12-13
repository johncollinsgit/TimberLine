<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\LocalCampaign;
use App\Models\Marketplace\Market;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

class MarketMondays
{
    public const AREAS = ['ALL' => 'All three states', 'SC' => 'South Carolina', 'NC' => 'North Carolina', 'GA' => 'Georgia'];

    public const ZONE = 'America/New_York';

    public function state(Market $market): ?string
    {
        $state = strtoupper(trim((string) data_get($market->pickupLocation?->tax_address, 'state')));
        if ($state !== '') {
            return $state !== 'ALL' && isset(self::AREAS[$state]) ? $state : null;
        }
        if (! preg_match('/(?:^|[,\s])(SC|NC|GA|South Carolina|North Carolina|Georgia)(?:\s+\d{5}(?:-\d{4})?)?(?:[,\s]+(?:USA?|United States))?\s*$/iD', $market->address, $matches)) {
            return null;
        }

        return match (strtoupper($matches[1])) {
            'SOUTH CAROLINA', 'SC' => 'SC',
            'NORTH CAROLINA', 'NC' => 'NC',
            default => 'GA',
        };
    }

    public function edition(string $area, bool $sponsors): array
    {
        $until = now(self::ZONE)->addDays(7)->startOfDay()->utc();
        $events = Market::with('pickupLocation')->where('status', 'published')->whereNull('superseded_by_market_id')
            ->where('ends_at', '>', now())->where('starts_at', '<', $until)->orderBy('starts_at')->orderBy('id')->get()
            ->filter(function (Market $market) use ($area) {
                $state = $this->state($market);

                return $state && ($area === 'ALL' || $area === $state);
            });
        $features = LocalCampaign::active()->whereIn('market_id', $events->modelKeys())
            ->whereIn('kind', $sponsors ? ['editorial', 'sponsored', 'perk'] : ['editorial'])
            ->orderByDesc('starts_at')->orderByDesc('id')->get();
        $reserved = DB::table('marketplace_perk_claims')->whereIn('campaign_id', $features->where('kind', 'perk')->modelKeys())
            ->groupBy('campaign_id')->selectRaw('campaign_id, sum(cost_cents) as reserved')->pluck('reserved', 'campaign_id');
        $features = $features->filter(fn ($item) => $item->kind !== 'perk' || ($item->cost_cents > 0 && $item->threshold > 0
            && filled($item->reference_hash) && $item->funded_cents >= $item->cost_cents + ($reserved[$item->id] ?? 0)));
        $byId = $events->keyBy('id');
        foreach ($features as $feature) {
            $feature->setRelation('market', $byId->get($feature->market_id));
        }

        return ['markets' => $events, 'features' => $features, 'area' => $area];
    }

    public function deliveryEnabled(): bool
    {
        return config('marketplace.enabled') && config('marketplace.monday_delivery')
            && config('marketplace_alerts.email_enabled') && filled(config('services.sendgrid.api_key'))
            && filled(config('marketplace_alerts.from')) && app(MarketplaceAccess::class)->publicHost((string) config('marketplace.host'));
    }

    public function summary(): array
    {
        $activity = DB::table('marketplace_alert_deliveries')->where('channel', 'email')
            ->where('delivery_key', 'mondays-'.now(self::ZONE)->startOfWeek()->toDateString())
            ->groupBy('state')->selectRaw('state, count(*) as total')->pluck('total', 'state');
        $evidence = DB::table('marketplace_ad_reports as r')->join('marketplace_ad_requests as a', 'a.id', '=', 'r.request_id')
            ->where('a.placement', 'mondays')->selectRaw('count(*) as reports,
                case when count(impressions) = count(*) then sum(impressions) end as impressions,
                case when count(clicks) = count(*) then sum(clicks) end as clicks,
                case when count(spend_cents) = count(*) then sum(spend_cents) end as spend_cents')->first();

        return [
            'enabled' => $this->deliveryEnabled(),
            'campaigns' => LocalCampaign::active()->selectRaw('kind, count(*) as total')->groupBy('kind')->pluck('total', 'kind'),
            'claims' => DB::table('marketplace_perk_claims')->count(),
            'redeemed' => DB::table('marketplace_perk_claims')->whereNotNull('redeemed_at')->count(),
            'activity' => $activity, 'evidence' => $evidence,
        ];
    }

    public function deliver(MarketplaceEventAlerts $alerts): void
    {
        $local = now(self::ZONE);
        if (! $local->isMonday() || $local->hour < 8 || $local->hour >= 18 || ! $this->deliveryEnabled()) {
            return;
        }
        $week = $local->toDateString();
        $recipients = DB::table('marketplace_market_preferences as p')->join('marketplace_identities as i', 'i.id', '=', 'p.identity_id')
            ->whereNotNull('p.mondays_at')->where('p.mondays_at', '<=', now())->where('i.active', true)
            ->whereIn('p.area', array_keys(self::AREAS))
            ->whereNotIn('p.identity_id', DB::table('marketplace_alert_deliveries')->where('delivery_key', 'mondays-'.$week)->select('identity_id'));
        $recipients->select('p.identity_id')->chunkById(50, function ($rows) use ($recipients, $week, $alerts) {
            $editions = [];
            foreach ($rows as $row) {
                // Resolve consent again per recipient, even after the batch has started.
                $member = (clone $recipients)->where('p.identity_id', $row->identity_id)->select('i.email', 'p.area', 'p.sponsors_at')->first();
                if (! $member || ! filter_var($member->email, FILTER_VALIDATE_EMAIL)) {
                    continue;
                }
                $sponsors = $member->sponsors_at !== null && $member->sponsors_at <= now()->toDateTimeString();
                $edition = $editions[$member->area.(int) $sponsors] ??= $this->edition($member->area, $sponsors);
                if ($edition['markets']->isEmpty()) {
                    continue;
                }
                $unsubscribe = URL::signedRoute('marketplace.public.mondays.unsubscribe', ['member' => $row->identity_id]);
                $data = [...$edition, 'unsubscribe' => $unsubscribe];
                $alerts->mondayRoundup($row->identity_id, $week, $member->email,
                    view('emails.market-mondays-text', $data)->render(), view('emails.market-mondays', $data)->render());
            }
        }, 'p.identity_id', 'identity_id');
    }
}
