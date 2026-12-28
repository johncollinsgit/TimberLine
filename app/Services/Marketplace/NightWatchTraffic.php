<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Operation;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpFoundation\Response;

final class NightWatchTraffic
{
    private const KIND = 'mm_watch_day';

    public function observe(Request $request, Response $response): void
    {
        $bag = $request->attributes->get('marketplace_bag_added') === true;
        if (! $bag && (! $request->isMethod('GET') || $response->getStatusCode() !== 200
            || ! str_contains((string) $response->headers->get('Content-Type'), 'text/html'))) {
            return;
        }
        if (! $request->routeIs('marketplace.public.*') || $request->routeIs('marketplace.public.studio.*')
            || $request->user() || ($request->session()->has('marketplace_identity')
                && (int) $request->session()->get('marketplace_identity') === (int) config('marketplace_watch.member_id'))
            || $request->hasAny(['preview', 'test', 'fixture']) || $request->attributes->has('studio_maker')
            || $request->header('Sec-GPC') === '1' || $request->header('DNT') === '1'
            || str_contains(strtolower($request->header('Sec-Purpose', '').$request->header('Purpose', '')), 'prefetch')
            || ! $request->userAgent() || preg_match('/bot|crawler|spider|slurp|headless|preview|lighthouse|facebookexternalhit|curl|monitor|probe|wget/i', $request->userAgent())) {
            return;
        }

        // Only a short-lived keyed fingerprint goes in cache. No IP, page, user or raw session ID.
        $now = CarbonImmutable::now(config('marketplace.timezone'));
        $id = substr(hash_hmac('sha256', 'watch/'.$request->session()->getId(), config('app.key')), 0, 32);
        $slot = 'mm:watch:'.intdiv($now->timestamp, 60);
        Cache::lock($slot.':lock', 2)->get(function () use ($id, $now, $slot) {
            $map = Cache::get($slot, []);
            $map[$id] = $now->timestamp;
            Cache::put($slot, $map, 370);
        });
        $date = $now->toDateString();
        $new = Cache::add('mm:watch:seen:'.$date.':'.$id, true, $now->addDay()->startOfDay());
        if ($new || $bag) {
            $this->save($now, function ($row) use ($new, $bag) {
                $row['visits'] += (int) $new;
                $row['bags'] += (int) $bag;

                return $row;
            });
        }
    }

    public function active(): int
    {
        $minute = intdiv(now()->timestamp, 60);
        $slots = array_map(fn ($n) => 'mm:watch:'.$n, range($minute, $minute - 5));
        $recent = [];
        $after = now()->timestamp - 300;
        foreach (Cache::many($slots) as $slot) {
            foreach ($slot ?? [] as $key => $seen) {
                if ($seen > $after) {
                    $recent[$key] = true;
                }
            }
        }

        return count($recent);
    }

    private function save(CarbonImmutable $when, callable $change): void
    {
        $date = $when->toDateString();
        $uuid = Uuid::uuid5(Uuid::NAMESPACE_URL, self::KIND.':'.$date)->toString();
        Operation::firstOrCreate(['uuid' => $uuid, 'kind' => self::KIND], [
            'subject_id' => (int) $when->format('Ymd'), 'status' => 'recorded',
            'payload' => ['visits' => 0, 'bags' => 0, 'minutes' => []],
        ]);
        DB::transaction(function () use ($uuid, $change) {
            $day = Operation::where('uuid', $uuid)->where('kind', self::KIND)->lockForUpdate()->firstOrFail();
            $day->update(['payload' => $change($day->payload)]);
        }, 3);
    }

    public function sample(): void
    {
        $now = CarbonImmutable::now(config('marketplace.timezone'));
        $active = $this->active();
        $this->save($now, function ($row) use ($now, $active) {
            $row['minutes'][$now->format('H:i')] = $active;

            return $row;
        });
    }

    public function report(int $days): array
    {
        if (! config('marketplace_watch.measure')) {
            return ['active' => null, 'visits' => null, 'bags' => null, 'trend' => [], 'history' => [], 'last_sample' => null];
        }
        $now = CarbonImmutable::now(config('marketplace.timezone'));
        $daily = Operation::where('kind', self::KIND)
            ->where('subject_id', '>=', (int) $now->subDays(max(2, 2 * $days - 1))->format('Ymd'))->orderBy('subject_id')->get();
        $history = [];
        $times = [];
        foreach ($daily as $day) {
            $row = $day->payload;
            $date = CarbonImmutable::createFromFormat('!Ymd', (string) $day->subject_id, $now->tz)->toDateString();
            $history[$date] = ['visits' => $row['visits'], 'bags' => $row['bags']];
            if ($day->subject_id >= (int) $now->subDays(2)->format('Ymd')) {
                $times[$date] = $row['minutes'];
            }
        }
        $trend = [];
        foreach (range(29, 0) as $ago) {
            $time = $now->subMinutes($ago);
            $key = $time->format('H:i');
            $trend[] = ['time' => $key, 'today' => $times[$time->toDateString()][$key] ?? null,
                'yesterday' => $times[$time->subDay()->toDateString()][$key] ?? null];
        }
        $today = $history[$now->toDateString()] ?? [];
        $latest = null;
        foreach ($times as $date => $minutes) {
            if ($minutes) {
                $latest = $date.' '.array_key_last($minutes);
            }
        }

        return ['active' => $this->active(), 'visits' => $today['visits'] ?? 0, 'bags' => $today['bags'] ?? 0,
            'trend' => $trend, 'history' => $history, 'last_sample' => $latest];
    }
}
