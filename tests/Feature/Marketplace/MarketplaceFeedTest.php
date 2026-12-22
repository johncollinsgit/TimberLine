<?php

use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use App\Services\Marketplace\MarketplaceFeed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->freezeTime();
    $this->feed = app(MarketplaceFeed::class);
    $this->shop = fn (string $slug, int $days) => Maker::create([
        'slug' => $slug, 'name' => ucfirst($slug), 'city' => 'Easley', 'story' => 'Studio',
        'status' => 'approved', 'approved_at' => now()->subDays($days),
    ]);
    $this->film = fn (Maker $maker, $time, string $status = 'approved') => MakerVideo::create([
        'maker_id' => $maker->id, 'title' => 'In the studio', 'format' => 'short', 'source_type' => 'video/mp4',
        'source_path' => 'source.mp4', 'render_path' => 'render.mp4', 'status' => $status, 'publish_at' => $time,
    ]);
    $this->keys = fn ($page) => $page->getCollection()->map(fn ($item) => $item['kind'].':'.$item['record']->id)->all();
});

it('opens with different recent makers and preserves every post exactly once across the discovery boundary', function () {
    $clay = ($this->shop)('clay', 10);
    $wood = ($this->shop)('wood', 11);
    $glass = ($this->shop)('glass', 22);
    $textiles = ($this->shop)('textiles', 9);
    $chronological = [];
    foreach (range(1, 52) as $rank) {
        $maker = match ($rank) {
            13 => $wood,
            15, 18 => $glass,
            default => $clay,
        };
        $chronological[$rank] = 'video:'.($this->film)($maker, now()->subMinutes($rank))->id;
    }
    foreach ([$textiles, $clay, $wood, $glass] as $maker) {
        $chronological[] = 'maker:'.$maker->id;
    }
    foreach (range(1, 12) as $rank) {
        $chronological[] = 'video:'.($this->film)($glass, now()->subYear()->subMinutes($rank))->id;
    }
    $opening = array_map(fn ($rank) => $chronological[$rank], [1, 13, 15, 53, 2, 18, 55, 3]);
    $sequence = [];
    foreach (range(1, 9) as $number) {
        request()->query->set('posts', $number);
        ['posts' => $page] = $this->feed->page(null, false);
        expect($page->total())->toBe(68)->and($page->currentPage())->toBe($number)->and($page->count())->toBe($number === 9 ? 4 : 8);
        if ($number < 9) {
            expect($page->nextPageUrl())->toContain('posts='.($number + 1).'#feed');
        } else {
            expect($page->nextPageUrl())->toBeNull();
        }
        expect($this->feed->invitation($page, null, false)['after'] ?? null)->toBe(in_array($number, [2, 5, 8]) ? 4 : null);
        array_push($sequence, ...($this->keys)($page));
    }
    expect($sequence)->toBe([...$opening, ...array_diff($chronological, $opening)]);
    $this->travel(8)->days();
    request()->query->set('posts', 1);
    expect(($this->keys)($this->feed->page(null, false)['posts']))->toBe($opening);
});

it('keeps archived work in order and filters ineligible posts before mixing makers', function () {
    $clay = ($this->shop)('clay', 20);
    $wood = ($this->shop)('wood', 21);
    $glass = ($this->shop)('glass', 22);
    $private = ($this->shop)('private', 1);
    $private->update(['status' => 'pending']);
    ($this->film)($private, now());
    ($this->film)($glass, now()->addHour());
    ($this->film)($glass, now(), 'draft');
    $item = ['slug' => 'bowl', 'title' => 'Bowl', 'category' => 'Ceramics', 'description' => 'Clay bowl', 'price_cents' => 2500, 'images' => []];
    $bowl = $clay->listings()->create([...$item, 'status' => 'approved']);
    $glass->listings()->create([...$item, 'slug' => 'vase', 'status' => 'pending']);
    $owner = Identity::create(['email' => 'owner@example.test', 'active' => true]);
    $entry = ['actor_kind' => 'maker', 'identity_id' => $owner->id, 'status' => 'published', 'published_at' => now()->subDay(), 'public_name' => 'Wood'];
    $update = CommunityEntry::create([...$entry, 'request_key' => Str::uuid(), 'maker_id' => $wood->id]);
    CommunityEntry::create([...$entry, 'request_key' => Str::uuid(), 'maker_id' => $glass->id, 'parent_id' => $update->id]);
    CommunityEntry::create([...$entry, 'request_key' => Str::uuid(), 'maker_id' => $glass->id, 'status' => 'pending']);
    CommunityEntry::create([...$entry, 'request_key' => Str::uuid(), 'maker_id' => null]);
    $films = collect(range(1, 7))->map(fn () => 'video:'.($this->film)($clay, now())->id)->reverse()->values()->all();
    ['posts' => $page] = $this->feed->page(null, false);
    expect($page->total())->toBe(12)
        ->and(($this->keys)($page))->toBe(['listing:'.$bowl->id, 'community:'.$update->id, ...array_slice($films, 0, 6)]);
    $owner->update(['active' => false]);
    expect(($this->keys)($this->feed->page(null, false)['posts']))->toBe(['listing:'.$bowl->id, ...$films]);
});

it('keeps Following chronological and private even when discovery promotes a different maker', function () {
    $clay = ($this->shop)('clay', 5);
    $wood = ($this->shop)('wood', 6);
    $unfollowed = ($this->shop)('other', 1);
    ($this->film)($unfollowed, now());
    $newest = ($this->film)($clay, now()->subMinute());
    $next = ($this->film)($clay, now()->subMinutes(2));
    $older = ($this->film)($wood, now()->subMinutes(3));
    $viewer = Identity::create(['email' => 'viewer@example.test', 'active' => true]);
    $stranger = Identity::create(['email' => 'stranger@example.test', 'active' => true]);
    foreach ([$clay, $wood] as $maker) {
        DB::table('marketplace_maker_follows')->insert(['identity_id' => $viewer->id, 'maker_id' => $maker->id]);
    }
    ['posts' => $page, 'nextPage' => $nextPage] = $this->feed->page($viewer, true);
    expect(($this->keys)($page))->toBe(['video:'.$newest->id, 'video:'.$next->id, 'video:'.$older->id, 'maker:'.$clay->id, 'maker:'.$wood->id])
        ->and($nextPage)->toBeNull()
        ->and($this->feed->page($stranger, true)['posts']->count())->toBe(0)
        ->and($this->feed->page(null, true)['posts']->count())->toBe(0);
});
