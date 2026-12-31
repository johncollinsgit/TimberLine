<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Operation;
use App\Services\Marketplace\NightWatchAccess;
use App\Services\Marketplace\NightWatchAlerts;
use App\Services\Marketplace\NightWatchDot;
use App\Services\Marketplace\NightWatchMetrics;
use App\Services\Marketplace\NightWatchTraffic;
use App\Services\Marketplace\SignupAttribution;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Ramsey\Uuid\Uuid;

final class NightWatchController extends Controller
{
    public function __construct(private NightWatchAccess $access, private NightWatchMetrics $metrics, private NightWatchDot $dot) {}

    private function owner(Request $request): int
    {
        abort_unless($this->access->allows($request->user()), 403);

        return (int) $request->user()->id;
    }

    private function snapshot(Request $request): array
    {
        $days = (int) ($request->validate(['days' => 'sometimes|integer|in:1,7,30,90'])['days'] ?? 30);

        return Cache::remember('mm:watch:'.$this->owner($request).':growth:'.$days, 45, function () use ($days) {
            $snapshot = $this->metrics->snapshot($days, ownerGrowth: true);
            $snapshot['signups'] = app(SignupAttribution::class)->report($days, CarbonImmutable::parse($snapshot['generated_at']));
            unset($snapshot['topics']);

            return $snapshot;
        });
    }

    private function data(Request $request): array
    {
        $owner = $this->owner($request);
        $report = $this->snapshot($request);
        $report['topics'] = $this->metrics->publicTopics($report['days']);
        $report['traffic'] = app(NightWatchTraffic::class)->report($report['days']);
        $flagged = \App\Models\Marketplace\CommunityEntry::forModeration()->where('status', 'pending')->whereNotNull('report_reason')->count();
        $report['attention']['flagged'] = $flagged;
        $report['attention']['reported'] = max(0, $report['attention']['reports'] - $flagged);
        $report['urgent'] = array_values(app(NightWatchAlerts::class)->urgentCases());
        $report['dot'] = $this->dot->overview($report);
        $counter = 'watch:ai:'.now(config('marketplace.timezone'))->toDateString();
        $report['usage'] = ['calls' => min((int) config('marketplace_watch.limit'), (int) Cache::get($counter, 0)),
            'failed' => (int) Cache::get($counter.':failed', 0)];
        $report['goals'] = Operation::where('kind', 'mm_watch_mission')->where('actor_user_id', $owner)
            ->where('status', 'active')->get()->map(fn ($row) => $row->payload)->all();
        $report['drafts'] = Operation::where('kind', 'mm_watch_invitation')->where('actor_user_id', $owner)
            ->where('status', 'approved_draft')->latest('id')->limit(10)->get()->map(fn ($row) => $row->payload)->all();
        $report['recipients'] = Maker::where('status', 'approved')->orderBy('name')->limit(500)
            ->get(['id', 'name', 'city'])->toArray();
        $report['checks'] = [
            'Market email' => \App\Services\Marketplace\ReminderChannels::enabled('day_before_email'),
            'Event texts' => \App\Services\Marketplace\ReminderChannels::enabled('day_before_sms'),
            'Market Monday' => \App\Services\Marketplace\ReminderChannels::enabled('maker_digest'),
            'Owner email' => config('marketplace_watch.daily'),
            'Urgent texts' => app(NightWatchAlerts::class)->textsReady(),
        ];
        $report['deliveries'] = \Illuminate\Support\Facades\DB::table('marketplace_alert_deliveries')
            ->whereIn('state', ['failed', 'unknown', 'pending'])->where('updated_at', '>=', now()->subDay())
            ->latest('updated_at')->limit(8)->get(['channel', 'state', 'updated_at'])->all();
        foreach ($report['areas'] as &$area) {
            foreach ($area['dates'] as &$date) {
                $date['url'] = route('marketplace.public.markets.show', $date['slug']);
            }
        }
        foreach ($report['makers'] as &$maker) {
            $maker['url'] = route('marketplace.operator.maker.detail', $maker['id']);
        }
        foreach ($report['topics'] as &$topic) {
            $topic['url'] = route('marketplace.public.community.show', $topic['id']);
        }

        return $report;
    }

    public function show(Request $request)
    {
        $data = $this->data($request);

        $launchQueue = app(\App\Services\Marketplace\MakerLaunchGuide::class)->attention();

        return response()->view('marketplace.night-watch', compact('data', 'launchQueue'))->withHeaders([
            'Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer', 'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    public function activity(Request $request)
    {
        return response()->json($this->data($request))->header('Cache-Control', 'private, no-store');
    }

    private function town(Request $request): string
    {
        $name = $request->validate(['town' => 'required|string|max:110'])['town'];
        abort_unless(collect($this->snapshot($request)['areas'])->contains(fn ($area) => $name === $area['name'].', '.$area['state']), 409);

        return $name;
    }

    public function mission(Request $request)
    {
        $owner = $this->owner($request);
        $data = $request->validate(['town' => 'required|string|max:110', 'goal' => 'required|integer|min:0|max:999']);
        $town = $data['town'];
        $goal = (int) $data['goal'];
        $uuid = Uuid::uuid5(Uuid::NAMESPACE_URL, 'mm:mission:'.$owner.':'.$town)->toString();
        $key = ['kind' => 'mm_watch_mission', 'actor_user_id' => $owner, 'uuid' => $uuid];
        if ($goal) {
            $this->town($request);
            $existing = Operation::where($key)->where('status', 'active')->first();
            $deadline = $existing?->payload['deadline'] ?? now(config('marketplace.timezone'))->addDays(30)->toDateString();
            if ($deadline < now(config('marketplace.timezone'))->toDateString()) {
                $deadline = now(config('marketplace.timezone'))->addDays(30)->toDateString();
            }
            Operation::updateOrCreate($key, ['subject_id' => $owner, 'status' => 'active', 'payload' => compact('town', 'goal', 'deadline')]);
        } else {
            Operation::where($key)->update(['status' => 'archived']);
        }

        return response()->json(['saved' => true])->header('Cache-Control', 'private, no-store');
    }

    public function ask(Request $request)
    {
        $this->owner($request);
        $data = $request->validate(['question' => 'required|string|max:300']);

        return response()->json($this->dot->ask($this->snapshot($request), $data['question']))->header('Cache-Control', 'private, no-store');
    }

    public function draft(Request $request)
    {
        $owner = $this->owner($request);
        $data = $request->validate(['maker' => 'required|integer|min:1', 'body' => 'nullable|string|max:800', 'token' => 'nullable|uuid']);
        $maker = Maker::where('status', 'approved')->findOrFail($data['maker']);
        $town = $this->town($request);
        if (isset($data['token'])) {
            abort_unless(filled($data['body'] ?? null), 422);
            $this->dot->approve($owner, $maker, $town, $data['body'], $data['token']);

            return response()->json(['saved' => true])->header('Cache-Control', 'private, no-store');
        }

        return response()->json($this->dot->proposal($owner, $maker, $town, $data['body'] ?? null))->header('Cache-Control', 'private, no-store');
    }
}
