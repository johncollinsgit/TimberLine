<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\LocalAd;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class MonthlyAdPilot
{
    public const CAMPAIGN = 'monthly_ad_sandbox_campaign';

    public const PERIOD = 'monthly_ad_sandbox_period';

    public const DELIVERY = 'monthly_ad_sandbox_delivery';

    public function __construct(private MonthlyAdPayments $payments, private MonthlyAdReports $reports) {}

    public static function enabled(): bool
    {
        return config('marketplace.enabled') && (self::sandbox() || self::live());
    }

    public static function sandbox(): bool
    {
        return app()->environment('local', 'testing') && config('marketplace_monthly_ads.sandbox')
            && ! config('marketplace.stripe_platform.live');
    }

    private static function live(): bool
    {
        return app()->environment('production') && config('marketplace.stripe_platform.live')
            && config('marketplace.stripe_platform.enabled');
    }

    public static function price(): int
    {
        return (int) config('marketplace_monthly_ads.'.(self::sandbox() ? 'monthly_cents' : 'live_price'));
    }

    public static function terms(): string
    {
        return self::sandbox() ? 'sandbox-v1' : (string) config('marketplace_monthly_ads.live_terms');
    }

    public static function enrolling(int $makerId): bool
    {
        return self::enabled() && self::price() >= 50 && self::price() <= 100000 && (self::sandbox() || (
            config('marketplace_monthly_ads.live_enrollment')
            && in_array($makerId, config('marketplace_monthly_ads.live_makers', []), true)
            && config('marketplace_monthly_ads.live_tax_treatment') === 'reviewed-no-tax'
            && self::terms() !== '' && ! in_array(config('mail.default'), [null, 'array', 'log'], true)
        ));
    }

    public static function available(int $makerId): bool
    {
        return self::enabled() && (self::sandbox() || self::enrolling($makerId) || Operation::where('kind', self::CAMPAIGN)
            ->where('subject_id', $makerId)->exists());
    }

    public static function today(): string
    {
        return now(config('marketplace.timezone'))->toDateString();
    }

    public function owned(Maker $maker, Identity $owner): bool
    {
        return $owner->active && Membership::where('maker_id', $maker->id)->where('identity_id', $owner->id)
            ->where('role', 'owner')->where('active', true)->exists();
    }

    public function campaign(Maker $maker, Identity $owner): ?Operation
    {
        abort_unless(self::enabled() && $this->owned($maker, $owner), 404);
        $plan = Operation::where('kind', self::CAMPAIGN)->where('subject_id', $maker->id)
            ->whereNotIn('status', ['canceled'])->latest('id')->first();
        abort_if($plan && $plan->payload['owner_id'] !== $owner->id, 403);

        return $plan;
    }

    public function sources(Maker $maker, Identity $owner)
    {
        return LocalAd::with('listing.maker')->where('marketplace_local_ads.maker_id', $maker->id)->where('marketplace_local_ads.status', 'approved')
            ->where('marketplace_local_ads.approved_by', $owner->id)->where('marketplace_local_ads.ends_on', '<', self::today())
            ->whereHas('listing', fn ($query) => $query->publiclyVisible()->where('maker_id', $maker->id))
            ->join('marketplace_ad_requests as source_request', 'source_request.id', '=', 'marketplace_local_ads.request_id')
            ->whereIn('source_request.placement', array_keys(MarketplaceAdvertising::LOCAL_DESTINATIONS))
            ->where('source_request.status', 'reviewing')->where('source_request.maker_id', $maker->id)
            ->orderByDesc('marketplace_local_ads.approved_at')
            ->select('marketplace_local_ads.*', 'source_request.placement')->get()
            ->filter(fn (LocalAd $ad) => $ad->listing && MarketplaceAdvertising::monthlyProductAvailable($ad->listing));
    }

    public function draft(Maker $maker, Identity $owner, array $selection): Operation
    {
        abort_unless($maker->status === 'approved' && self::enrolling($maker->id) && $this->owned($maker, $owner), 404);
        $cents = self::price();
        abort_unless($selection['budget_cents'] >= $cents, 422, 'Choose a budget that covers the monthly price.');
        $source = $this->sources($maker, $owner)->firstWhere('request_id', $selection['creative']);
        abort_unless($source && ($selection['placement'] === null || $source->placement === $selection['placement']), 422, 'Choose a reviewed spotlight for this placement.');

        return DB::transaction(function () use ($maker, $owner, $source, $selection, $cents): Operation {
            Maker::whereKey($maker->id)->lockForUpdate()->firstOrFail();
            $current = $this->campaign($maker, $owner);
            abort_if($current && $current->status !== 'draft', 409, 'Manage your current campaign before starting another one.');
            $payload = [
                'owner_id' => $owner->id, 'source' => $source->request_id, 'revision' => $source->revision, 'listing_id' => $source->listing_id,
                'placement' => $source->placement, 'headline' => $source->headline, 'copy' => $source->copy, 'photo' => $source->photo_url,
                'reviewer_id' => $source->reviewer_id, 'metric' => $selection['metric'], 'goal' => $selection['goal'],
                'budget_cents' => $selection['budget_cents'], 'cents' => $cents, 'terms' => self::terms(), 'livemode' => self::live(),
            ];
            if ($current) {
                $current->update(['payload' => $payload]);

                return $current;
            }

            return Operation::create(['uuid' => (string) Str::uuid(), 'connection_id' => 0, 'kind' => self::CAMPAIGN,
                'subject_id' => $maker->id, 'status' => 'draft', 'payload' => $payload]);
        }, 3);
    }

    public function checkout(Operation $campaign, string $revision, string $url): string
    {
        $platform = app(MarketplaceStripePlatform::class);
        abort_unless($platform->enabled() && $platform->paymentVerified() && $platform->webhookSecret(), 423, 'Check the marketplace payment connection.');

        return Cache::lock('monthly-ad:'.$campaign->uuid, 180)->block(5, function () use ($campaign, $revision, $url): string {
            $campaign->refresh();
            abort_unless(in_array($campaign->status, ['draft', 'checkout'], true)
                && self::enrolling($campaign->subject_id)
                && ($campaign->status === 'checkout' || ($campaign->payload['cents'] === self::price() && ($campaign->payload['terms'] ?? null) === self::terms()))
                && $revision === $this->quoteVersion($campaign), 409, 'Review the current monthly price and creative.');
            $period = $this->period($campaign, 'checkout');
            abort_if(! ($period->result['session_id'] ?? null) && $period->created_at->lt(now()->subHours(22)), 409,
                'An earlier checkout must be reconciled before trying again.');
            $checkout = $this->payments->checkout($period, $url);
            $period->update(['result' => ['session_id' => $checkout['session_id']]]);

            return $checkout['url'];
        });
    }

    public function quoteVersion(Operation $campaign): string
    {
        return hash('sha256', $campaign->uuid.'|'.json_encode($campaign->payload, JSON_THROW_ON_ERROR));
    }

    private function period(Operation $campaign, string $status): Operation
    {
        return DB::transaction(function () use ($campaign, $status): Operation {
            app(MarketplaceAccess::class)->settings();
            Setting::whereKey(1)->lockForUpdate()->firstOrFail();
            $campaign = Operation::lockForUpdate()->findOrFail($campaign->id);
            $pending = Operation::where('kind', self::PERIOD)->where('subject_id', $campaign->id)->where('status', $status)->first();
            $starts = self::today();
            $following = CarbonImmutable::parse($starts, config('marketplace.timezone'))->startOfMonth()->addMonth();
            $previous = $status === 'renewal' ? Operation::where('kind', self::PERIOD)->find($campaign->result['period'] ?? 0) : null;
            $anchor = $previous?->payload['anchor'] ?? (int) substr($starts, 8, 2);
            $through = $following->day(min($anchor, $following->daysInMonth))->subDay()->toDateString();
            $data = $pending?->payload ?? ['maker_id' => $campaign->subject_id, 'placement' => $campaign->payload['placement'],
                'starts' => $starts, 'through' => $through, 'anchor' => $anchor, 'metric' => $campaign->payload['metric'], 'goal' => $campaign->payload['goal'],
                'cents' => $campaign->payload['cents'], 'binding' => $this->payments->binding(),
                'integration_suffix' => Str::password(8, numbers: false, symbols: false)];
            abort_unless($this->eligible($campaign, $data, $pending?->id), 409, 'This placement or product is no longer available.');
            if ($pending) {
                return $pending;
            }
            $period = Operation::create(['uuid' => (string) Str::uuid(), 'connection_id' => 0, 'kind' => self::PERIOD,
                'subject_id' => $campaign->id, 'status' => $status, 'payload' => $data]);
            if ($status === 'checkout') {
                $campaign->update(['status' => 'checkout']);
                Audit::create(['identity_id' => $campaign->payload['owner_id'], 'action' => 'monthly_ad.terms_accepted',
                    'subject_id' => $campaign->subject_id, 'details' => ['period' => $period->uuid, 'cents' => $data['cents'],
                        'budget_cents' => $campaign->payload['budget_cents'], 'terms' => $campaign->payload['terms'], 'quote' => $this->quoteVersion($campaign)]]);
            }

            return $period;
        }, 3);
    }

    private function eligible(Operation $campaign, array $dates, ?int $reservedPeriod = null): bool
    {
        $data = $campaign->payload;
        $owner = Identity::find($data['owner_id']);
        $maker = Maker::find($campaign->subject_id);
        if (! $owner || ! $maker || ! self::enrolling($maker->id) || $maker->status !== 'approved' || ! $this->owned($maker, $owner)) {
            return false;
        }
        $source = LocalAd::where('revision', $data['revision'])->where('status', 'approved')->find($data['source']);
        $listing = Listing::publiclyVisible()->where('maker_id', $maker->id)->find($data['listing_id']);
        $sourceApproved = DB::table('marketplace_ad_requests')->where('id', $data['source'])->where('maker_id', $maker->id)
            ->where('status', 'reviewing')->where('placement', $data['placement'])->exists();
        if (! $source || ! $sourceApproved || (int) $source->approved_by !== $owner->id || ! $listing
            || ! MarketplaceAdvertising::monthlyProductAvailable($listing)
            || ($data['photo'] && ! in_array($data['photo'], $listing->images ?? [], true))) {
            return false;
        }
        $placement = $data['placement'];
        $occupied = LocalAd::where('status', 'approved')->where('starts_on', '<=', $dates['through'])->where('ends_on', '>=', $dates['starts'])
            ->whereIn('request_id', DB::table('marketplace_ad_requests')->where('status', 'reviewing')->where('placement', $placement)->select('id'))->exists();
        if ($occupied) {
            return false;
        }
        foreach (Operation::where('kind', self::PERIOD)->whereIn('status', ['checkout', 'renewal', 'review'])->lazyById() as $other) {
            $term = $other->payload;
            if ($other->id !== $reservedPeriod && $term['placement'] === $placement && $term['through'] >= $dates['starts'] && $term['starts'] <= $dates['through']) {
                return false;
            }
        }

        return true;
    }

    public function event(array $event): bool
    {
        if (! self::enabled() || ($event['livemode'] ?? null) !== self::live()
            || ! in_array($event['type'] ?? null, ['checkout.session.completed', 'checkout.session.async_payment_succeeded', 'checkout.session.expired'], true)) {
            return false;
        }
        $session = $event['data']['object'] ?? [];
        $uuid = $session['metadata']['marketplace_monthly_ad'] ?? null;
        if (! is_string($uuid) || ! Str::isUuid($uuid)) {
            return false;
        }
        $period = Operation::where('kind', self::PERIOD)->where('uuid', $uuid)->first();
        if (! $period) {
            return false;
        }
        $campaign = Operation::where('kind', self::CAMPAIGN)->findOrFail($period->subject_id);
        Cache::lock('monthly-ad:'.$campaign->uuid, 180)->block(5, function () use ($campaign, $period, $event, $session): void {
            $period->refresh();
            if ($period->status !== 'checkout') {
                return;
            }
            abort_unless(($session['id'] ?? null) === ($period->result['session_id'] ?? null)
                && ($event['account'] ?? null) === $period->payload['binding']['account_id']
                && $event['livemode'] === $period->payload['binding']['livemode'], 409);
            if ($event['type'] === 'checkout.session.expired') {
                DB::transaction(function () use ($period, $campaign): void {
                    $period->update(['status' => 'expired']);
                    $campaign->update(['status' => 'draft']);
                });

                return;
            }
            if (($session['payment_status'] ?? null) === 'paid') {
                $this->activate($campaign, $period, $this->payments->verifyCheckout($period, $session['id']));
            }
        });

        return true;
    }

    private function activate(Operation $campaign, Operation $period, array $receipt): void
    {
        DB::transaction(function () use ($campaign, $period, $receipt): void {
            Setting::whereKey(1)->lockForUpdate()->firstOrFail();
            $campaign = Operation::lockForUpdate()->findOrFail($campaign->id);
            $period = Operation::lockForUpdate()->findOrFail($period->id);
            if ($period->status === 'paid') {
                return;
            }
            $plan = $campaign->payload;
            $term = $period->payload;
            $paid = ($period->result ?? []) + $receipt;
            if (! $this->eligible($campaign, $term, $period->id) || ! in_array($campaign->status, ['checkout', 'active'], true)) {
                $period->update(['status' => 'refund_pending', 'result' => $paid]);
                $campaign->update(['status' => 'review']);

                return;
            }
            $id = DB::table('marketplace_ad_requests')->insertGetId([
                'maker_id' => $campaign->subject_id, 'placement' => $plan['placement'], 'title' => $plan['headline'],
                'brief' => $plan['copy'], 'status' => 'reviewing', 'budget_cents' => $plan['budget_cents'],
                'desired_start' => $term['starts'], 'created_at' => now(), 'updated_at' => now(),
            ]);
            LocalAd::create(['request_id' => $id, 'maker_id' => $campaign->subject_id, 'listing_id' => $plan['listing_id'],
                'revision' => (string) Str::uuid(), 'status' => 'approved', 'headline' => $plan['headline'], 'copy' => $plan['copy'],
                'photo_url' => $plan['photo'], 'starts_on' => $term['starts'], 'ends_on' => $term['through'],
                'reviewer_id' => $plan['reviewer_id'], 'approved_by' => $plan['owner_id'], 'approved_at' => now()]);
            Operation::create(['uuid' => (string) Str::uuid(), 'connection_id' => 0, 'kind' => self::DELIVERY,
                'subject_id' => $id, 'status' => 'paid', 'payload' => ['period_id' => $period->id]]);
            $period->update(['status' => 'paid', 'result' => $paid + ['ad_request_id' => $id]]);
            $campaign->update(['status' => 'active', 'result' => [...($campaign->result ?? []), 'period' => $period->id]]);
        }, 3);
    }

    public function stop(Operation $campaign, bool $cancel): void
    {
        Cache::lock('monthly-ad:'.$campaign->uuid, 180)->block(5, function () use ($campaign, $cancel): void {
            $campaign->refresh();
            if ($campaign->status === 'checkout') {
                $checkout = Operation::where('kind', self::PERIOD)->where('subject_id', $campaign->id)
                    ->where('status', 'checkout')->firstOrFail();
                abort_unless($cancel && $this->payments->closeCheckout($checkout), 409,
                    'Stripe is confirming your checkout. Try again when its status updates.');
                DB::transaction(function () use ($checkout, $campaign): void {
                    $checkout->update(['status' => 'expired']);
                    $campaign->update(['status' => 'canceled']);
                });

                return;
            }
            DB::transaction(function () use ($campaign, $cancel): void {
                $plan = Operation::lockForUpdate()->findOrFail($campaign->id);
                abort_if($plan->status === 'review', 409, 'We are reconciling the last payment.');
                abort_unless($cancel || $plan->status === 'active', 409, 'Only a running ad can be paused.');
                $period = Operation::find($plan->result['period'] ?? 0);
                if ($period?->result['ad_request_id'] ?? null) {
                    LocalAd::whereKey($period->result['ad_request_id'])->update(['status' => 'withdrawn']);
                    if ($cancel && $period->payload['through'] >= self::today()) {
                        $period->update(['result' => [...$period->result, 'stopped_on' => self::today()]]);
                    }
                }
                $plan->update(['status' => $cancel ? 'canceled' : 'paused']);
            }, 3);
        });
    }

    public function resume(Operation $campaign): void
    {
        Cache::lock('monthly-ad:'.$campaign->uuid, 180)->block(5, function () use ($campaign): void {
            DB::transaction(function () use ($campaign): void {
                Setting::whereKey(1)->lockForUpdate()->firstOrFail();
                $plan = Operation::lockForUpdate()->findOrFail($campaign->id);
                $period = Operation::where('kind', self::PERIOD)->find($plan->result['period'] ?? 0);
                abort_unless($plan->status === 'paused' && $period?->status === 'paid'
                    && $period->payload['through'] >= self::today() && ($plan->payload['terms'] ?? null) === self::terms(),
                    409, 'This paid month has ended or the terms changed. Cancel this plan to start a new one.');
                $ad = LocalAd::where('status', 'withdrawn')->find($period->result['ad_request_id']);
                abort_unless($ad && $this->eligible($plan, [...$period->payload, 'starts' => self::today()], $period->id),
                    409, 'This product or placement is unavailable. Try again when it is available.');
                $ad->update(['status' => 'approved']);
                $plan->update(['status' => 'active']);
                Audit::create(['identity_id' => $plan->payload['owner_id'], 'action' => 'monthly_ad.renewal_resumed',
                    'subject_id' => $plan->subject_id, 'details' => ['period' => $period->uuid, 'terms' => self::terms()]]);
            }, 3);
        });
    }

    public function reportEmail(Operation $campaign, bool $enabled): void
    {
        Cache::lock('monthly-ad:'.$campaign->uuid, 180)->block(5, function () use ($campaign, $enabled): void {
            $campaign->refresh();
            $campaign->update(['result' => [...($campaign->result ?? []), 'report_email' => $enabled]]);
        });
    }

    public function nextGoal(Operation $campaign, array $selection): void
    {
        Cache::lock('monthly-ad:'.$campaign->uuid, 180)->block(5, function () use ($campaign, $selection): void {
            $campaign->refresh();
            abort_unless(in_array($campaign->status, ['active', 'paused'], true), 409, 'This plan can no longer be edited.');
            abort_if(Operation::where('kind', self::PERIOD)->where('subject_id', $campaign->id)->where('status', 'renewal')->exists(),
                409, 'Stripe is confirming the renewal. Try editing your goal again after it finishes.');
            abort_unless($selection['budget_cents'] >= $campaign->payload['cents'], 422, 'Choose a budget that covers the monthly price.');
            $campaign->update(['payload' => [...$campaign->payload, ...$selection]]);
        });
    }

    public function tick(): array
    {
        $tally = ['reports' => 0, 'renewals' => 0];
        if (! self::enabled() || ! app(MarketplaceStripePlatform::class)->enabled()) {
            return $tally;
        }
        foreach (Operation::where('kind', self::PERIOD)->where('status', 'refund_pending')->lazyById() as $period) {
            $this->refundUndelivered($period);
        }
        foreach (Operation::where('kind', self::PERIOD)->where('status', 'paid')->lazyById() as $period) {
            if (($period->result['stopped_on'] ?? $period->payload['through']) >= self::today() || ! empty($period->result['report_closed'])) {
                continue;
            }
            try {
                $credit = $this->payments->credit($period);
                $period->update(['result' => [...$period->result, 'credit_cents' => $credit]]);
                $tally['reports'] += (int) $this->reports->deliver($period);
                $period->update(['result' => [...$period->result, 'report_closed' => true]]);
            } catch (Throwable $error) {
                report($error);
            }
        }
        foreach (Operation::where('kind', self::CAMPAIGN)->where('status', 'active')->lazyById() as $campaign) {
            $tally['renewals'] += (int) (Cache::lock('monthly-ad:'.$campaign->uuid, 180)
                ->get(fn () => $this->renew($campaign)) ?? false);
        }

        return $tally;
    }

    private function refundUndelivered(Operation $period): void
    {
        $campaign = Operation::where('kind', self::CAMPAIGN)->findOrFail($period->subject_id);
        Cache::lock('monthly-ad:'.$campaign->uuid, 180)->get(function () use ($campaign, $period): void {
            try {
                $period->refresh();
                if ($period->status === 'refund_pending' && $this->payments->refundUndelivered($period)) {
                    DB::transaction(function () use ($campaign, $period): void {
                        $period->update(['status' => 'refunded', 'result' => [...$period->result, 'credit_cents' => $period->result['paid_cents']]]);
                        $campaign->update(['status' => 'refunded']);
                    }, 3);
                }
            } catch (Throwable $error) {
                report($error);
            }
        });
    }

    private function renew(Operation $campaign): bool
    {
        $campaign->refresh();
        $previous = Operation::where('kind', self::PERIOD)->find($campaign->result['period'] ?? 0);
        if ($campaign->status !== 'active' || ! $previous || $previous->payload['through'] >= self::today()
            || empty($previous->result['report_closed'])) {
            return false;
        }
        $attempt = Operation::where('kind', self::PERIOD)->where('subject_id', $campaign->id)->where('status', 'renewal')->first();
        if ($attempt && $attempt->created_at->lt(now()->subHours(22))) {
            $campaign->update(['status' => 'review']);

            return false;
        }
        try {
            if (($campaign->payload['terms'] ?? null) !== self::terms()) {
                // A price or policy revision must never silently change the signed terms.
                $attempt?->update(['status' => 'review']);
                $campaign->update(['status' => $attempt ? 'review' : 'paused']);

                return false;
            }
            $attempt = $this->period($campaign, 'renewal');
            $receipt = $this->payments->renew($attempt, $previous->result,
                fn () => $campaign->fresh()->status === 'active' && $this->eligible($campaign->fresh(), $attempt->payload, $attempt->id));
            if (! $receipt) {
                $attempt->update(['status' => 'void']);
                $campaign->update(['status' => 'paused']);

                return false;
            }
            $this->activate($campaign, $attempt, $receipt);

            return $attempt->fresh()->status === 'paid';
        } catch (HttpExceptionInterface $error) {
            if ($error->getStatusCode() === 402) {
                $attempt?->update(['status' => 'declined']);
                $campaign->update(['status' => 'payment_required']);
            } elseif ($error->getStatusCode() === 409) {
                $attempt?->update(['status' => 'review']);
                $campaign->update(['status' => $attempt ? 'review' : 'paused']);
            }

            return false;
        } catch (Throwable $error) {
            report($error);

            return false;
        }
    }
}
