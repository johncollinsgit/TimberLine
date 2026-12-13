<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\Membership;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class MarketplaceFeed
{
    private const FIRST_INVITE = 12;

    private const INVITE_INTERVAL = 24;

    // Count real posts, not the intro or our own invitations. Never replace
    // a maker's slot, or tack a promotion onto the end of the feed.
    public function invitation(LengthAwarePaginator $posts, ?Identity $viewer, bool $following): ?array
    {
        if ($following || $posts->isEmpty()) {
            return null;
        }

        $slot = max(0, (int) ceil(($posts->firstItem() - self::FIRST_INVITE) / self::INVITE_INTERVAL));
        $position = self::FIRST_INVITE + $slot * self::INVITE_INTERVAL;
        if ($position > $posts->lastItem() || $position >= $posts->total()) {
            return null;
        }
        if ($viewer && Membership::where('identity_id', $viewer->id)->where('active', true)->exists()) {
            return null;
        }

        $art = [
            ['pottery-workbench', 'Help people find your work after market day.'],
            ['welcome/market', 'Let shoppers know where to find your booth.'],
            ['welcome/maker', 'Show your neighbors what you make.'],
            ['welcome/makers-meadow', 'Share your next market date.'],
        ];
        $after = $position - $posts->firstItem() + 1;
        [$image, $caption] = $art[($slot + intdiv(now()->timestamp, 86400)) % count($art)];

        return compact('after', 'slot', 'image', 'caption');
    }

    public function page(?Identity $identity, bool $following): LengthAwarePaginator
    {
        $makers = Maker::where('status', 'approved');
        $listings = Listing::where('status', 'approved')->whereHas('maker', fn ($query) => $query->where('status', 'approved'));
        $videos = MakerVideo::published();
        $profiles = (clone $makers)->selectRaw("'maker' as kind, id, id as maker_id, coalesce(approved_at, created_at) as posted_at");
        $goods = (clone $listings)->selectRaw("'listing' as kind, id, maker_id, created_at as posted_at");
        $films = (clone $videos)->selectRaw("'video' as kind, id, maker_id, publish_at as posted_at");
        $community = CommunityEntry::published()->whereNull('parent_id')->where('actor_kind', 'maker');
        $updates = (clone $community)->selectRaw("'community' as kind, id, maker_id, published_at as posted_at");
        $query = DB::query()->fromSub($profiles->unionAll($goods)->unionAll($films)->unionAll($updates), 'posts');
        if ($following) {
            $query->whereIn('maker_id', DB::table('marketplace_maker_follows')->select('maker_id')->where('identity_id', $identity?->id ?? 0));
        }
        $page = $query->orderByDesc('posted_at')->orderBy('kind')->orderByDesc('id')->paginate(8, ['*'], 'posts')->withQueryString()->fragment('feed');
        $groups = $page->getCollection()->groupBy('kind');
        $records = [];
        foreach (['maker' => $makers, 'listing' => $listings->with('maker'), 'video' => $videos->with('maker')] as $kind => $source) {
            $records[$kind] = $source->whereKey($groups->get($kind, collect())->pluck('id'))->get()->keyBy('id');
        }
        $records['community'] = CommunityEntry::forFeed($identity)->whereKey($groups->get('community', collect())->pluck('id'))->get()->keyBy('id');
        $posts = $page->getCollection()->map(function ($row) use ($records) {
            $record = $records[$row->kind]->get($row->id);
            if (! $record) {
                return null;
            }

            return ['kind' => $row->kind, 'record' => $record, 'maker' => $row->kind === 'maker' ? $record : $record->maker];
        })->filter()->values();
        $page->setCollection($posts);

        return $page;
    }
}
