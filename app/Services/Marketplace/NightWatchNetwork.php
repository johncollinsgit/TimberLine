<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Owner-only network. Dateless shopper actions, order details and private conversations stay outside the graph. */
final class NightWatchNetwork
{
    private array $nodes = [];

    private array $market = [];

    public function __construct(private readonly NightWatchWindow $window) {}

    private function touch(?string $id, string $kind, mixed $at): void
    {
        if (! $id || ! isset($this->nodes[$id]) || ! $at) {
            return;
        }
        $time = is_int($at) ? CarbonImmutable::createFromTimestampUTC($at) : CarbonImmutable::parse($at, 'UTC');
        if ($time->lt($this->window->from) || $time->gt($this->window->to)) {
            return;
        }
        $date = $time->setTimezone($this->window->to->timezone)->toDateString();
        $events = &$this->nodes[$id]['events'][$date];
        $events[$kind] = ($events[$kind] ?? 0) + 1;
        $this->nodes[$id]['latest'] = max($this->nodes[$id]['latest'], $time->timestamp);
    }

    private function day(mixed $time): ?string
    {
        return $time ? CarbonImmutable::parse($time, 'UTC')->setTimezone($this->window->to->timezone)->toDateString() : null;
    }

    private function shops(): void
    {
        $sales = $this->window->makerSaleTimes();
        $approvals = DB::table('marketplace_audits')->where('action', 'maker.approved')
            ->selectRaw('subject_id, min(created_at) as first_at')->groupBy('subject_id')
            ->pluck('first_at', 'subject_id');
        $shops = Maker::whereIn('status', ['approved', 'pending'])->where('created_at', '<=', $this->window->to->utc())
            ->select(['id', 'name', 'slug', 'status', 'city', 'created_at', 'approved_at'])
            ->whereIntegerNotInRaw('id', config('marketplace_watch.test_maker_ids', []))
            ->orderBy('id')->cursor();
        foreach ($shops as $maker) {
            $key = 's'.$maker->id;
            $this->nodes[$key] = [
                'key' => $key, 'name' => $maker->name, 'type' => 'maker', 'status' => $maker->status,
                'since' => $this->day($maker->created_at), 'city' => $maker->city,
                'url' => route('marketplace.operator.maker.detail', $maker->id),
                'page' => $maker->status === 'approved' ? 'Maker / '.$maker->slug : null,
                'latest' => 0, 'events' => [],
            ];
            $this->touch($key, 'Joined', $maker->created_at);
            $this->touch($key, 'Approved', $approvals[$maker->id] ?? $maker->approved_at);
            foreach ($sales[$maker->id] ?? [] as $at) {
                $this->touch($key, 'Orders', $at);
            }
            foreach ($this->window->paidPlusTimes($maker->id) as $term) {
                $this->touch($key, 'Plus payments', $term['paid']);
            }
        }
    }

    private function markets(): void
    {
        $dates = Market::where('status', 'published')->whereNull('superseded_by_market_id')
            ->select(['id', 'name', 'address', 'created_at', 'starts_at', 'timezone', 'slug'])
            ->where('created_at', '<=', $this->window->to->utc())->orderBy('starts_at')->orderBy('id')->cursor();
        foreach ($dates as $date) {
            $identity = Str::lower(Str::squish($date->name).'|'.Str::squish($date->address));
            $key = $this->market[$date->id] = 'm'.substr(hash('sha256', $identity), 0, 20);
            $since = $this->day($date->created_at);
            $this->nodes[$key] ??= [
                'key' => $key, 'name' => $date->name, 'type' => 'market', 'dates' => [],
                'since' => $since, 'events' => [], 'latest' => 0,
            ];
            $this->nodes[$key]['since'] = min($this->nodes[$key]['since'], $since);
            $this->nodes[$key]['dates'][] = [
                'date' => $date->starts_at->copy()->setTimezone($date->timezone)->toDateString(),
                'since' => $since, 'url' => route('marketplace.public.markets.show', $date->slug),
                'page' => 'Market / '.$date->slug,
            ];
            $this->touch($key, 'Dates listed', $date->created_at);
        }
    }

    public function graph(): array
    {
        $this->nodes = $this->market = [];
        $this->shops();
        $this->markets();
        $links = [];
        $range = [$this->window->from->utc(), $this->window->to->utc()];
        $roster = DB::table('marketplace_market_makers')->where('status', 'approved')
            ->where('created_at', '<=', $range[1])->select(['market_id', 'maker_id', 'created_at', 'updated_at'])->cursor();
        foreach ($roster as $row) {
            $shop = 's'.$row->maker_id;
            $market = $this->market[$row->market_id] ?? null;
            if (! $market || ! isset($this->nodes[$shop])) {
                continue;
            }
            $key = $shop.'-'.$market;
            $links[$key] ??= ['shop' => $shop, 'market' => $market, 'dates' => []];
            $links[$key]['dates'][] = $this->day($row->created_at);
            foreach ([$shop, $market] as $id) {
                $this->touch($id, 'Roster updates', $row->updated_at ?? $row->created_at);
            }
        }
        $applications = DB::table('marketplace_maker_applications')->whereNotIn('status', ['draft', 'withdrawn'])
            ->whereBetween('submitted_at', $range)->select('market_id', 'maker_id', 'submitted_at')->cursor();
        foreach ($applications as $row) {
            $shop = 's'.$row->maker_id;
            $market = $this->market[$row->market_id] ?? null;
            if ($market && isset($this->nodes[$shop])) {
                $this->touch($shop, 'Applications', $row->submitted_at);
                $this->touch($market, 'Applications', $row->submitted_at);
            }
        }
        foreach (DB::table('marketplace_saved_events')->whereBetween('saved_at', $range)->select('market_id', 'saved_at')->cursor() as $save) {
            $this->touch($this->market[$save->market_id] ?? null, 'Saves', $save->saved_at);
        }
        foreach (DB::table('marketplace_listings')->whereBetween('created_at', $range)->select('maker_id', 'created_at')->cursor() as $item) {
            $this->touch('s'.$item->maker_id, 'Products added', $item->created_at);
        }
        $posts = CommunityEntry::visible()->whereNull('parent_id')->whereNull('reported_at')
            ->whereIn('actor_kind', ['maker', 'market'])->whereBetween('published_at', $range)
            ->select('actor_kind', 'market_id', 'maker_id', 'published_at')->cursor();
        foreach ($posts as $post) {
            $this->touch($post->actor_kind === 'maker' ? 's'.$post->maker_id : ($this->market[$post->market_id] ?? null), 'Public posts', $post->published_at);
        }

        return ['nodes' => array_values($this->nodes), 'links' => array_values($links)];
    }
}
