<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\Maker;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Read-only aggregate for the owner dashboard. Never expose an Eloquent model to the client. */
final class NightWatchMetrics
{
    public function __construct(private readonly NightWatchRevenue $revenue) {}

    public function snapshot(int $days = 7, ?CarbonImmutable $asOf = null, bool $ownerGrowth = false): array
    {
        $window = new NightWatchWindow(in_array($days, [1, 7, 30, 90], true) ? $days : 7, $asOf ?? CarbonImmutable::now());
        $territory = new NightWatchTerritory($window);
        $this->activity($window);
        $territory->markets();
        $this->revenue->measure($window, $territory);
        $result = $window->values();
        if ($ownerGrowth) {
            $result['growth'] = [
                'signups' => app(NightWatchSignup::class)->measure($window),
                'milestones' => app(NightWatchMakerGrowth::class)->measure($window),
                'network' => (new NightWatchNetwork($window))->graph(),
            ];
        }

        return $result + $territory->results($result['current']['revenue_cents']) + [
            'attention' => $this->attention(),
            'monthly_estimates' => array_intersect_key(PilotPolicy::current(), ['codex_cents' => true, 'overhead_cents' => true]),
            'makers' => Maker::whereIn('status', ['pending', 'approved'])->latest('created_at')->latest('id')
                ->limit(8)->get(['id', 'name', 'status', 'created_at'])->map(fn ($maker) => [
                    'id' => $maker->id, 'name' => $maker->name, 'status' => $maker->status,
                    'date' => $maker->created_at?->setTimezone($window->to->timezone)->toDateString(),
                ])->all(),
            'topics' => $this->publicTopics($window->days, $window->to),
        ];
    }

    private function activity(NightWatchWindow $window): void
    {
        $this->count($window, 'members', DB::table('marketplace_identities')->where('active', true));
        $this->count($window, 'makers', DB::table('marketplace_makers'));
        // An operator can reapprove a shop. Its first recorded approval is the milestone.
        $approvals = DB::table('marketplace_audits')->where('action', 'maker.approved')
            ->selectRaw('subject_id, min(created_at) as first_at')->groupBy('subject_id');
        $this->count($window, 'approvals', DB::table('marketplace_makers as m')
            ->leftJoinSub($approvals, 'a', 'a.subject_id', '=', 'm.id'), 'coalesce(a.first_at, m.approved_at)');
        $this->count($window, 'markets', DB::table('marketplace_markets')
            ->where('status', 'published')->whereNull('superseded_by_market_id'));
        $this->count($window, 'applications', DB::table('marketplace_maker_applications')
            ->whereNotIn('status', ['draft', 'withdrawn']), 'submitted_at');
        $entries = DB::table('marketplace_community_entries')->where('status', 'published');
        $this->count($window, 'posts', (clone $entries)->whereNull('parent_id'), 'published_at');
        $this->count($window, 'comments', (clone $entries)->whereNotNull('parent_id'), 'published_at');
        $this->count($window, 'circles', DB::table('marketplace_circles'));
        $this->count($window, 'messages', DB::table('marketplace_maker_messages'));
        // Hearts on ordinary posts do not have timestamps. This series covers video likes only.
        $this->count($window, 'likes', DB::table('marketplace_video_likes'));
    }

    /** Group UTC timestamps by hour in SQL. Local midnight can shift during daylight saving. */
    private function count(NightWatchWindow $window, string $key, Builder $query, string $field = 'created_at'): void
    {
        $hour = "substr($field, 1, 13)";
        $rows = $query->where(fn ($q) => $q->whereBetween(DB::raw($field), [$window->priorFrom->utc(), $window->priorTo->utc()])
            ->orWhereBetween(DB::raw($field), [$window->from->utc(), $window->to->utc()]))
            ->selectRaw("$hour as hour_utc, count(*) as events")->groupByRaw($hour)->get();
        foreach ($rows as $row) {
            $window->add(CarbonImmutable::parse($row->hour_utc.':00:00', 'UTC'), [$key => (int) $row->events]);
        }
    }

    private function attention(): array
    {
        $cases = DB::table('marketplace_social_reports')->whereNull('reviewed_at')
            ->select('target_kind', 'target_id', 'target_revision')->distinct();
        $flagged = CommunityEntry::forModeration()->where(fn ($q) => $q
            ->where(fn ($p) => $p->where('status', 'published')->whereNotNull('reported_at'))
            ->orWhere(fn ($p) => $p->where('status', 'pending')->whereNotNull('report_reason')))->count();

        return [
            'pending_makers' => Maker::where('status', 'pending')->count(),
            'reports' => $flagged + DB::query()->fromSub($cases, 'cases')->count()
                + DB::table('marketplace_product_review_reports')->whereNull('resolved_at')->distinct()->count('review_id'),
            'orders' => DB::table('marketplace_orders')->where('test_mode', false)->where('review_required', true)->count(),
            'failures' => DB::table('marketplace_alert_deliveries')->whereIn('state', ['failed', 'unknown'])
                ->where('updated_at', '>=', now()->subDay())->count(),
            'organizers' => DB::table('marketplace_market_organizers')->where('status', 'requested')->count(),
        ];
    }

    public function publicTopics(int $days, ?CarbonImmutable $asOf = null): array
    {
        $window = new NightWatchWindow(in_array($days, [1, 7, 30, 90], true) ? $days : 7, $asOf ?? CarbonImmutable::now());

        // Apply the public audience to both the post and reply count. No private names or excerpts.
        return CommunityEntry::visible()->whereNull('parent_id')->whereNull('reported_at')
            ->whereBetween('published_at', [$window->from->utc(), $window->to->utc()])
            ->select('id', 'body', 'published_at')
            ->withCount(['replies as comments' => fn ($q) => $q->published()->whereNull('reported_at')])
            ->orderByDesc('comments')->latest('published_at')->limit(6)->get()
            ->map(fn ($entry) => ['id' => $entry->id, 'title' => Str::limit(Str::squish((string) $entry->body), 96),
                'comments' => (int) $entry->comments])->all();
    }
}
