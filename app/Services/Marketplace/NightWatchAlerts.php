<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\Identity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class NightWatchAlerts
{
    public function __construct(
        private NightWatchAccess $access,
        private MarketplaceEventAlerts $delivery,
        private NightWatchMetrics $metrics,
    ) {}

    public function recipient(): ?Identity
    {
        $owner = User::find((int) config('marketplace_watch.owner_id'));
        if (! $this->access->allows($owner)) {
            return null;
        }

        return Identity::where('active', true)->where('email', $owner->email)
            ->find((int) config('marketplace_watch.member_id'));
    }

    public function textsReady(): bool
    {
        $phone = (string) config('marketplace.support_alert_to');

        return config('marketplace_watch.urgent') && app(MarketplaceAlertTransport::class)->smsConfigured()
            && $phone !== config('marketplace.support_phone') && preg_match('/^\+[1-9]\d{7,14}$/D', $phone)
            && hash_equals((string) config('marketplace_watch.phone_sha256'), hash('sha256', $phone))
            && ! app(MarketplaceSupportSms::class)->staffStopped($phone);
    }

    /** Return case links and categories only, never the text submitted by a member. */
    public function urgentCases(): array
    {
        $since = now()->subDay();
        $started = config('marketplace_watch.alerts_since');
        if ($started) {
            $since = $since->max(CarbonImmutable::parse($started));
        }
        $flags = ['Possible payment scam', 'Possible direct threat', 'Request for a password or verification code'];
        $reported = function ($q, $column) {
            foreach (['safety', 'fraud'] as $topic) {
                $label = CommunityReports::TOPICS[$topic];
                $q->orWhere($column, $label)->orWhere($column, 'like', $label.' · %');
            }
        };
        $cases = [];
        $entries = CommunityEntry::forModeration()->where(function ($q) use ($flags, $reported, $since) {
            $q->where(fn ($q) => $q->where('status', 'pending')->where('updated_at', '>=', $since)->whereIn('report_reason', $flags))
                ->orWhere(fn ($q) => $q->where('status', 'published')->where('reported_at', '>=', $since)
                    ->where(fn ($q) => $reported($q, 'report_reason')));
        })->oldest('id')->limit(40)->get(['id', 'status', 'reported_at', 'created_at']);
        foreach ($entries as $item) {
            $cases['post-'.$item->id.'-'.($item->reported_at ?? $item->created_at)->timestamp] = ['label' => 'Safety review', 'url' => route('marketplace.operator.community', [
                'case' => $item->id, 'filter' => $item->status === 'pending' ? 'pending' : 'reported',
            ])];
        }
        $reports = DB::table('marketplace_social_reports')->whereNull('reviewed_at')
            ->where(fn ($q) => $reported($q, 'reason'))
            ->selectRaw('min(id) as episode')->groupBy('target_kind', 'target_id', 'target_revision')
            ->havingRaw('min(created_at) >= ?', [$since])->limit(40)->get();
        foreach ($reports as $case) {
            $cases['social-'.$case->episode] = [
                'label' => 'Safety review', 'url' => route('marketplace.operator.community', ['filter' => 'reported']),
            ];
        }
        $failures = Checkout::where('status', 'unknown')->whereIn('failure_code', ['cart_not_confirmed', 'checkout_not_confirmed', 'stripe_session_review'])
            ->where('updated_at', '>=', now()->subMinutes(15)->max($since))->count();
        if ($failures >= 3) {
            $cases['checkout-'.now(config('marketplace.timezone'))->toDateString()] = [
                'label' => 'Multiple checkouts need review', 'url' => route('marketplace.operator.hq.watch'),
            ];
        }

        return $cases;
    }

    /** Keep excess applications in the audit log for the next available SMS slot. */
    private function applicationTexts(int $member, string $phone, int $slots): void
    {
        $start = config('marketplace_watch.applications_since');
        if (! $start || $slots <= 0) {
            return;
        }
        $since = CarbonImmutable::parse($start)->utc();
        if ($activation = config('marketplace_watch.alerts_since')) {
            $since = $since->max(CarbonImmutable::parse($activation))->utc();
        }
        $destinations = [
            'maker.applied' => ['New maker application', 'maker.detail', []],
            'seller_launch.submit' => ['Shop setup submitted', 'sellers', []],
            'tr.claim_requested' => ['New shop claim', 'tr.claims', []],
            'market.organizer_requested' => ['New organizer application', 'index', ['tab' => 'markets']],
            'market.date_requested' => ['New market proposal', 'markets.date-requests', []],
            'market.application_submit' => ['New vendor application', 'hq.watch', []],
        ];
        $tests = config('marketplace_watch.test_maker_ids', []);
        $key = DB::getDriverName() === 'sqlite' ? "'watch-join-' || a.id" : "concat('watch-join-', a.id)";
        $pending = DB::table('marketplace_audits as a')
            ->where('a.created_at', '>=', $since)->whereNotNull('a.identity_id')->whereNotNull('a.subject_id')
            ->whereIn('a.action', array_keys($destinations))
            ->where(function ($q) use ($tests) {
                $q->whereIn('a.action', ['market.organizer_requested', 'market.date_requested'])
                    ->orWhere(fn ($q) => $q->whereIn('a.action', ['maker.applied', 'seller_launch.submit', 'tr.claim_requested'])
                        ->whereNotIn('a.subject_id', $tests))
                    ->orWhere(fn ($q) => $q->where('a.action', 'market.application_submit')
                        ->where('a.details->status', 'submitted')->whereNotIn('a.details->maker_id', $tests));
            })
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('marketplace_alert_deliveries as d')
                ->where('d.identity_id', $member)->whereRaw("d.delivery_key = $key"))
            ->oldest('a.id')->limit($slots)->get(['a.id', 'a.action', 'a.subject_id']);
        foreach ($pending as $event) {
            [$label, $route, $params] = $destinations[$event->action];
            if ($event->action === 'maker.applied') {
                $params = ['id' => $event->subject_id];
            }
            $link = route('marketplace.operator.'.$route, $params);
            $this->delivery->ownerText($member, 'watch-join-'.$event->id, $phone, MarketplaceMailBrand::name().' HQ: '.$label.'. '.$link.' Reply STOP to unsubscribe.');
        }
    }

    public function sweep(bool $test = false): void
    {
        if (! config('marketplace.enabled') || ! ($member = $this->recipient())) {
            return;
        }
        $now = CarbonImmutable::now(config('marketplace.timezone'));
        $phone = (string) config('marketplace.support_alert_to');
        $link = route('marketplace.operator.hq.watch');
        $prefix = $test ? 'watch-test-' : 'watch-';
        if ($this->textsReady()) {
            $cases = $test ? ['sample' => ['label' => 'Test only. No action needed', 'url' => $link]] : $this->urgentCases();
            $sent = DB::table('marketplace_alert_deliveries')->where('identity_id', $member->id)
                ->where('delivery_key', 'like', 'watch-%')->where('channel', 'sms')->where('created_at', '>=', now()->subHour())->count();
            foreach ($cases as $id => $entry) {
                $key = $prefix.$id;
                if (! $test && $sent >= 5) {
                    break;
                }
                if (DB::table('marketplace_alert_deliveries')->where(['identity_id' => $member->id, 'delivery_key' => $key])->exists()) {
                    continue;
                }
                $this->delivery->ownerText($member->id, $key, $phone, MarketplaceMailBrand::name().' HQ: '.$entry['label'].'. '.$entry['url'].' Reply STOP to unsubscribe.');
                $sent++;
            }
            if (! $test) {
                // Handle safety cases first and reserve the last hourly slot for emergencies.
                $this->applicationTexts($member->id, $phone, 4 - $sent);
            }
        }

        if (! config('marketplace_watch.daily') || (! $test && ($now->hour < 8 || $now->hour >= 12))) {
            return;
        }
        $key = $prefix.'daily-'.($test ? 'sample' : $now->toDateString());
        if (DB::table('marketplace_alert_deliveries')->where(['identity_id' => $member->id, 'delivery_key' => $key])->exists()) {
            return;
        }
        $summary = $this->metrics->snapshot(1, $now->subDay()->endOfDay());
        $current = $summary['current'];
        $previous = $summary['previous'];
        $queues = $summary['attention'];
        $lines = [];
        foreach (['makers' => 'Maker applications', 'approvals' => 'Approvals', 'orders' => 'Orders', 'posts' => 'Posts', 'messages' => 'Messages'] as $field => $label) {
            $lines[$label] = $current[$field].' vs '.$previous[$field];
        }
        $lines['Platform revenue'] = '$'.number_format($current['revenue_cents'] / 100, 2).' vs $'.number_format($previous['revenue_cents'] / 100, 2);
        if ($current['missing_fees'] || $previous['missing_fees'] || $current['held'] || $previous['held']) {
            $lines['Revenue status'] = 'Incomplete fee data';
        }
        $lines['Reports open now'] = (string) $queues['reports'];
        $lines['Delivery issues'] = (string) $queues['failures'];
        $date = $now->subDay()->format('D, M j');
        $subject = ($test ? '[Test] ' : '').'Night Watch · '.$date;
        $plain = $subject."\nYesterday vs the day before\n\n";
        foreach ($lines as $label => $value) {
            $plain .= $label.': '.$value."\n";
        }
        $html = view('emails.marketplace-watch', compact('date', 'test', 'lines', 'link'))->render();
        $this->delivery->memberEmail($member->id, $key, $member->email, $subject, $plain."\n".$link, $html);
    }
}
