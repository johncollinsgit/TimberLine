<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\CustomerTopEight;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Services\Marketplace\CirclePeople;
use App\Services\Marketplace\CommunityPeople;
use App\Services\Marketplace\CommunityPhotography;
use App\Services\Marketplace\CommunityPublishing;
use App\Services\Marketplace\CommunityReports;
use App\Services\Marketplace\CustomerFavorites;
use App\Services\Marketplace\MakerCircles;
use App\Services\Marketplace\MakerCommunity;
use App\Services\Marketplace\MakerSupporters;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplacePortrait;
use App\Services\Marketplace\ShopperShowcase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SocialController extends Controller
{
    public function __construct(private MarketplaceAccess $access, private MakerCommunity $social, private MakerCircles $groups) {}

    private function viewer(Request $request): Identity
    {
        return $this->access->identity($request) ?? abort(403);
    }

    public function myProfile(Request $request)
    {
        $viewer = $this->access->identity($request);
        if (! $viewer) {
            return redirect()->route('marketplace.public.account');
        }

        $compose = $request->boolean('compose') && config('marketplace.customer_posts');
        if ((! $compose || ShopperShowcase::enabled()) && $this->social->names('person', [$viewer->id])->has($viewer->id)) {
            // Posts is the default panel. Scrolling to #posts on page load
            // takes keyboard focus away from the new post dialog in Chrome.
            return redirect()->route('marketplace.public.social.profile', ['person', $viewer->id] + ($compose ? ['compose' => 1] : []))
                ->header('Cache-Control', 'private, no-store');
        }

        // A personal post does not require the member to publish a profile.
        return ($compose
            ? redirect()->route('marketplace.public.stories', ['compose' => 'personal'])->withFragment('personal-post')
            : redirect()->route('marketplace.public.social.hub')->withFragment('preferences'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function hub(Request $request, CommunityPhotography $photography)
    {
        $viewer = $this->access->identity($request);
        $actors = $this->social->actors($viewer);
        $selected = $request->validate(['as' => 'nullable|string|max:48', 'q' => 'nullable|string|max:100']);
        $actor = $actors->has($selected['as'] ?? '') ? $selected['as'] : $actors->keys()->first();
        $directory = $this->groups->circles($viewer)->orderBy('name')->orderBy('id');
        $seats = $this->groups->seatsFor($actors, $viewer);
        $personalCircleIds = (clone $seats)->select('circle_id');
        $yourCircles = (clone $directory)->whereIn('id', clone $personalCircleIds)
            ->paginate(8, ['*'], 'your_circles')->withQueryString()->fragment('circles');
        $yourSeats = $seats->whereIn('circle_id', $yourCircles->pluck('id'))->get()->groupBy('circle_id');
        $moderatedIds = $yourSeats->filter(fn ($seats) => $seats->contains(fn ($seat) => $seat->status === 'member' && $seat->moderator))->keys();
        $requestCounts = $this->groups->requestCounts($moderatedIds, $this->social, $viewer);
        $circles = $directory->whereNotIn('id', $personalCircleIds)->paginate(16, ['*'], 'circles')->withQueryString()->fragment('circles');
        $myCircles = $yourSeats->flatten(1)->map(fn ($seat) => (object) [
            'id' => $seat->circle_id, 'status' => $seat->status, 'actor_kind' => $seat->actor_kind,
        ])->sortBy(fn ($seat) => [['invited' => 0, 'member' => 1, 'requested' => 2][$seat->status], -$seat->id])->values();
        $founders = Maker::whereIn('id', $circles->pluck('founder_maker_id'))->get(['id', 'name', 'slug', 'image_url', 'status', 'private_details'])->keyBy('id');
        $circlePeople = CirclePeople::profiles($circles->where('visibility', 'public')->pluck('founder_identity_id')->filter(), $viewer);
        $verified = $viewer && CommunityPublishing::verified($request, $viewer);
        $joinable = collect();
        if ($verified && $actors->has('person:'.$viewer->id)) {
            $ids = $circles->where('visibility', 'public')->whereNotNull('founder_identity_id')->pluck('id');
            $joinable = $ids->diff(DB::table('marketplace_circle_members')->whereIn('circle_id', $ids)
                ->where(['actor_kind' => 'person', 'actor_id' => $viewer->id])->pluck('circle_id'));
        }
        $search = trim($selected['q'] ?? '');
        $people = collect();
        $edges = collect();
        $names = collect();
        if ($actor) {
            abort_unless($viewer, 403);
            [$kind,$id] = $this->social->actingAs($viewer, $actor);
            $edges = $this->social->edges($kind, $id)->filter(function ($e) use ($id) {
                $mine = (int) $e->low_id === $id ? 'low_blocked' : 'high_blocked';

                return $e->$mine || ((! $e->low_blocked && ! $e->high_blocked) && ($e->requested_by || $e->accepted));
            });
            $names = $this->social->names($kind, $edges->keys());
            if ($search !== '' && $kind === 'person') {
                $people = $this->social->discoverablePeople($viewer)->where('p.public_name', 'like', '%'.addcslashes($search, '%_\\').'%')
                    ->where('p.identity_id', '<>', $id)->orderBy('p.public_name')->limit(30)->pluck('p.public_name', 'p.identity_id');
            }
        }
        $privateBlocks = collect();
        if ($viewer && ! $actors->has('person:'.$viewer->id)) {
            $blocked = $this->social->edges('person', $viewer->id)
                ->filter(fn ($edge) => (int) $edge->low_id === $viewer->id ? $edge->low_blocked : $edge->high_blocked);
            if ($blocked->isNotEmpty()) {
                $labels = $this->social->names('person', $blocked->keys());
                $privateBlocks = $blocked->map(fn ($edge, $key) => $labels->get($key, 'Unavailable profile'));
            }
        }
        $incoming = $edges->filter(fn ($edge, $other) => $names->has($other) && ! $edge->accepted && ! $edge->low_blocked
            && ! $edge->high_blocked && $edge->requested_by && (int) $edge->requested_by === $other);
        $edges = $incoming->union($edges);
        $prefs = $viewer ? DB::table('marketplace_social_people')->where('identity_id', $viewer->id)->first() : null;

        $cover = $photography->craft('ceramics');
        $founderPhotos = $founders->map(fn ($founder) => $photography->maker($founder));
        $discovery = $circles->isEmpty() ? $photography->discover() : collect();

        $covers = $this->covers($photography);
        $choices = ShopperShowcase::enabled() ? ShopperShowcase::choices($prefs) : [];
        $list = $viewer && ShopperShowcase::enabled() ? CustomerTopEight::find($viewer->id) : null;
        $profilePicks = $list ? app(CustomerFavorites::class)->makers($list) : collect();
        if ($profilePicks->isNotEmpty()) {
            $profilePicks = $profilePicks->whereNotIn('id', $this->social->blockedShops($viewer)->pluck('maker_id'));
        }
        $showTopEight = (! $prefs && ! $list) || CustomerFavorites::profileChoice($prefs, $list);
        $affiliations = $viewer && ShopperShowcase::enabled() ? ShopperShowcase::affiliations($viewer->id) : collect();
        $pinnedProduct = ShopperShowcase::enabled() ? ShopperShowcase::product($prefs) : null;
        $highlights = $viewer ? ShopperShowcase::eligible($viewer->id)->with('photo')
            ->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [$prefs?->spotlight_id ?? 0])
            ->when(! empty($choices['posts']), fn ($q) => $q->orderByRaw('CASE WHEN id IN ('.implode(',', array_fill(0, count($choices['posts']), '?')).') THEN 0 ELSE 1 END', $choices['posts']))
            ->latest('published_at')->limit(30)->get(['id', 'body', 'published_at']) : collect();

        return response()->view('marketplace.social.hub', compact('profilePicks', 'joinable', 'verified', 'circlePeople', 'privateBlocks', 'showTopEight', 'affiliations', 'choices', 'pinnedProduct', 'incoming', 'covers', 'highlights', 'cover', 'founderPhotos', 'discovery', 'founders', 'viewer', 'actors', 'actor', 'circles', 'myCircles', 'yourCircles', 'yourSeats', 'requestCounts', 'people', 'edges', 'names', 'prefs', 'search'))
            ->header('Cache-Control', 'private, no-store');
    }

    private function covers(CommunityPhotography $photos): array
    {
        return [
            'ridge' => ['src' => asset('images/marketplace/welcome/blue-ridge.webp'), 'alt' => 'Blue Ridge mountains'],
            'meadow' => ['src' => asset('images/marketplace/welcome/makers-meadow.webp'), 'alt' => 'Market in the foothills'],
            'ceramics' => $photos->craft('ceramics'),
            'art-prints' => $photos->craft('art-prints'),
            'candles' => $photos->craft('candles'),
        ];
    }

    public function settings(Request $request)
    {
        $viewer = $this->viewer($request);
        $data = $request->validate(['public_name' => 'nullable|required_if:recognition,1|required_if:discoverable,1|string|max:100',
            'public_intro' => 'nullable|string|max:280',
            'cover_subject' => 'nullable|in:ridge,meadow,ceramics,art-prints,candles',
            'public_portrait' => 'nullable|file|mimes:jpeg,jpg,png,webp|max:4096|dimensions:max_width=6000,max_height=6000',
            'remove_portrait' => 'sometimes|boolean',
            'spotlight_id' => 'nullable|integer|min:1',
            'return_circle' => 'nullable|integer|min:1',
            'recognition' => 'sometimes|boolean', 'discoverable' => 'sometimes|boolean', 'share_passport' => 'sometimes|boolean', 'share_activity' => 'sometimes|boolean',
            'notify_circle' => 'sometimes|boolean', 'notify_recommendation' => 'sometimes|boolean', 'notify_friend' => 'sometimes|boolean']);
        $values = ['public_name' => $data['public_name'] ?? null, 'share_passport' => $request->boolean('discoverable') && $request->boolean('share_passport')];
        if (array_key_exists('share_activity', $data)) {
            $values['share_activity'] = $request->boolean('share_activity');
        }
        foreach (['recognition', 'discoverable', 'notify_circle', 'notify_recommendation', 'notify_friend'] as $flag) {
            $values[$flag] = $request->boolean($flag);
        }
        foreach (['public_intro', 'cover_subject', 'spotlight_id'] as $key) {
            if (array_key_exists($key, $data)) {
                $values[$key] = $data[$key];
            }
        }
        if (isset($values['spotlight_id']) && ! ShopperShowcase::eligible($viewer->id)->whereKey($values['spotlight_id'])->exists()) {
            throw ValidationException::withMessages(['spotlight_id' => 'Choose one of your published community posts.']);
        }
        if (ShopperShowcase::enabled() && $request->boolean('edit_showcase')) {
            $fields = $request->validate([
                'affiliations' => 'nullable|array|max:100',
                'affiliations.*' => ['string', 'distinct', 'regex:/^(maker|market):[1-9][0-9]{0,18}$/D'],
                'profile_posts' => 'nullable|array|max:24',
                'profile_posts.*' => 'integer|min:1|distinct',
                'public_town' => 'nullable|string|max:80',
                'share_following' => 'sometimes|boolean',
                'edit_top_eight' => 'sometimes|boolean',
                'share_top_eight' => 'sometimes|boolean',
                'pinned_product' => 'nullable|url:http,https|max:500',
                'profile_revision' => 'required|integer|min:0',
            ]);
            $values['showcase'] = ShopperShowcase::selection($viewer, $fields + $data);
        }
        if ($request->boolean('remove_portrait')) {
            $values['public_portrait'] = null;
        } elseif ($request->hasFile('public_portrait')) {
            $values['public_portrait'] = app(MarketplacePortrait::class)->croppedJpeg($request->file('public_portrait'));
        }
        DB::transaction(function () use ($viewer, $values, $request): void {
            Identity::where('active', true)->lockForUpdate()->findOrFail($viewer->id);
            $prefs = DB::table('marketplace_social_people')->where('identity_id', $viewer->id)->lockForUpdate()->first();
            if (isset($values['showcase']) && $request->integer('profile_revision') !== (int) ($prefs?->profile_revision ?? 0)) {
                throw ValidationException::withMessages(['profile_revision' => 'Your profile changed in another tab. Reload to review the latest choices.']);
            }
            if (isset($values['showcase'])) {
                // The owner manages automatic posts individually, independently of the legacy curated set.
                $selection = json_decode($values['showcase'], true, flags: JSON_THROW_ON_ERROR);
                $previous = ShopperShowcase::choices($prefs);
                $selection['timeline'] = $previous['timeline'] ?? [];
                $selection['public_follow_ids'] = $previous['public_follow_ids'] ?? [];
                if ($request->boolean('edit_top_eight')) {
                    $selection['share_top_eight'] = $values['discoverable'] && $request->boolean('share_top_eight');
                } elseif (isset($previous['share_top_eight'])) {
                    $selection['share_top_eight'] = $previous['share_top_eight'];
                }
                $values['showcase'] = json_encode($selection, JSON_THROW_ON_ERROR);
            }
            if (! $values['discoverable'] || ! $prefs?->discoverable || $prefs->public_name !== $values['public_name']) {
                \App\Services\Marketplace\MarketReminders::hideName($viewer->id);
            }
            if (array_key_exists('share_activity', $values)) {
                $values['activity_shared_at'] = $values['share_activity'] ? ($prefs?->activity_shared_at ?? now()) : null;
            }
            $values['profile_revision'] = ($prefs?->profile_revision ?? 0) + 1;
            DB::table('marketplace_social_people')->updateOrInsert(['identity_id' => $viewer->id], $values);
        });

        if ($values['discoverable'] && $request->input('after') === 'preview') {
            return redirect()->route('marketplace.public.social.profile', ['person', $viewer->id, 'visitor' => 1]);
        }
        if (! empty($data['return_circle']) && $this->groups->circles()->where('id', $data['return_circle'])->exists()) {
            return redirect()->route('marketplace.public.social.circle', $data['return_circle'])
                ->withFragment('circle-membership')->with('status', 'Community preferences saved.');
        }

        return redirect()->route('marketplace.public.social.hub')->with('status', 'Community preferences saved.');
    }

    public function profilePost(Request $request, int $entry)
    {
        abort_unless(ShopperShowcase::enabled(), 404);
        $viewer = $this->viewer($request);
        $request->validate(['show' => 'required|boolean', 'profile_revision' => 'required|integer|min:0']);
        $show = $request->boolean('show');
        DB::transaction(function () use ($viewer, $entry, $request, $show): void {
            Identity::where('active', true)->lockForUpdate()->findOrFail($viewer->id);
            $profile = DB::table('marketplace_social_people')->where('identity_id', $viewer->id)
                ->where('discoverable', true)->lockForUpdate()->firstOrFail();
            $roles = \App\Services\Marketplace\ProfileBusinessPosts::visibleRoles($viewer->id, $profile);
            ShopperShowcase::shareable($viewer->id, $roles)->whereKey($entry)->lockForUpdate()->firstOrFail();
            if (in_array($entry, ShopperShowcase::postIds($profile)) === $show) {
                return;
            }
            if ($request->integer('profile_revision') !== (int) $profile->profile_revision) {
                throw ValidationException::withMessages(['profile_revision' => 'Your profile changed. Reload to see your latest posts.']);
            }
            ShopperShowcase::setPost($profile, $entry, $show);
        });

        return back()->with('status', $show ? 'Added to your profile.' : 'Hidden from your profile. Still public in Community.');
    }

    public function profile(Request $request, string $kind, int $target, MakerSupporters $supporters, CommunityPhotography $photography)
    {
        $name = $this->social->names($kind, [$target])->get($target) ?? abort(404);
        $viewer = $this->access->identity($request);
        $actors = $this->social->actors($viewer)->filter(fn ($n, $k) => str_starts_with($k, $kind.':'));
        $ownProfile = $actors->has($kind.':'.$target);
        if ($kind === 'person' && $viewer && ! $ownProfile) {
            $edge = $this->social->edges($kind, $viewer->id)->get($target);
            abort_if($edge && ($edge->low_blocked || $edge->high_blocked), 404);
        }
        $maker = $kind === 'maker' ? Maker::findOrFail($target) : null;
        $circles = $this->groups->memberships($kind, $target, $viewer);
        $markets = $maker ? Market::where('status', 'published')->whereHas('makers', fn ($q) => $q->where('marketplace_makers.id', $maker->id)->where('marketplace_market_makers.status', 'approved'))
            ->orderByRaw('case when ends_at >= ? then 0 else 1 end', [now()])->orderBy('starts_at')->paginate(12) : collect();
        $names = $maker ? $supporters->publicSupporters($maker, $viewer) : collect();
        $connections = collect();
        foreach ($actors as $key => $label) {
            [, $id] = explode(':', $key);
            if ((int) $id === $target) {
                continue;
            }
            $edge = $this->social->edges($kind, (int) $id)->get($target);
            $connections->put($key, ['label' => $label, 'edge' => $edge, 'mutuals' => $this->social->mutuals($kind, (int) $id, $target),
                'sharedCircles' => $edge?->accepted ? $circles->whereIn('id', $this->groups->memberships($kind, (int) $id)->pluck('id')) : collect()]);
        }

        $member = $kind === 'person' ? Identity::where('active', true)->findOrFail($target) : null;
        $passport = $member ? app(\App\Services\Marketplace\MarketPassport::class)->forMember($member, true) : null;

        $person = $kind === 'person' ? $this->social->people()->where('p.identity_id', $target)->where('p.discoverable', true)
            ->firstOrFail(['p.public_intro', 'p.cover_subject', 'p.public_portrait', 'p.spotlight_id', 'p.share_activity', 'p.activity_shared_at', ...(ShopperShowcase::enabled() ? ['p.showcase', 'p.profile_revision', 'p.share_passport'] : [])]) : null;
        $activity = $person?->share_activity && $person->activity_shared_at
            ? app(\App\Services\Marketplace\ShopperActivity::class)->publicCounts($member) : null;
        $backdrop = $this->covers($photography)[$person?->cover_subject ?? 'ridge'] ?? $this->covers($photography)['ridge'];
        $highlight = ! ShopperShowcase::enabled() && $person?->spotlight_id ? ShopperShowcase::eligible($target)->with('photo')->find($person->spotlight_id) : null;
        $preview = $person && $ownProfile && $request->boolean('visitor');
        if ($preview) {
            $connections = collect();
        }

        if ($person && ShopperShowcase::enabled()) {
            $profileViewer = $preview ? null : $viewer;
            $list = CustomerTopEight::find($member->id);
            $top = CustomerFavorites::profileChoice($person, $list) ? app(CustomerFavorites::class)->makers($list) : collect();
            foreach (collect([$member, $profileViewer])->filter()->unique('id') as $participant) {
                if ($top->isNotEmpty()) {
                    $blocked = $this->social->blockedShops($participant)->whereIn('maker_id', $top->pluck('id'))->pluck('maker_id');
                    $top = $top->whereNotIn('id', $blocked)->values();
                }
            }
            if ($passport) {
                $passport['makers'] = collect();
            }

            return response()->view('marketplace.social.shopper', ShopperShowcase::timeline($member, $person, $profileViewer)
                + compact('person', 'top', 'activity', 'backdrop', 'preview', 'viewer', 'kind', 'target', 'name', 'circles', 'connections', 'ownProfile', 'passport'))
                ->header('Cache-Control', 'private, no-store');
        }

        $cover = $photography->maker($maker);
        $discovery = $maker ? collect() : $photography->discover();
        $craft = $photography->craft('art-prints');

        return response()->view('marketplace.social.profile', compact('person', 'activity', 'backdrop', 'highlight', 'preview', 'cover', 'discovery', 'craft', 'viewer', 'kind', 'target', 'name', 'maker', 'circles', 'markets', 'names', 'connections', 'ownProfile', 'passport'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function friendship(Request $request, string $kind, int $target)
    {
        $data = $request->validate(['actor' => 'required|string|max:48', 'action' => 'required|in:request,accept,decline,remove,block,unblock,share,private']);
        abort_unless(str_starts_with($data['actor'], $kind.':'), 422);
        $viewer = $this->viewer($request);
        $fromPeople = $kind === 'person' && $data['action'] === 'request' && $request->input('from') === 'people';
        $filters = $fromPeople ? $request->validate(CommunityPeople::filters()) : [];
        $this->social->friendship($viewer, $data['actor'], $target, $data['action']);
        if ($fromPeople) {
            return to_route('marketplace.public.community.people', $filters)->withFragment('person-'.$target);
        }
        if ($kind === 'person' && in_array($data['action'], ['block', 'unblock'], true)) {
            return redirect()->route('marketplace.public.social.hub')->withFragment('connections')
                ->with('status', $data['action'] === 'block' ? 'Profile blocked.' : 'Profile unblocked.');
        }

        return redirect()->route('marketplace.public.social.hub', ['as' => $data['actor']])->withFragment('connections')
            ->with('status', 'Friend settings updated.');
    }

    public function report(Request $request, string $kind, int $target, CommunityReports $reports)
    {
        $viewer = $this->viewer($request);
        $reports->submit($viewer, $kind, $target, $reports->reason($request));

        return back()->with('status', 'Your report is with the marketplace team.');
    }

    public function create(Request $request)
    {
        $viewer = $this->viewer($request);
        abort_unless(CommunityPublishing::verified($request, $viewer), 403);
        abort_if($request->has('actor') && $request->input('actor') !== 'person:'.$viewer->id, 403);
        $data = $request->validate(['name' => 'required|string|max:100', 'introduction' => 'required|string|max:500',
            'visibility' => 'required|in:public,private', 'founder_maker_id' => 'prohibited', 'founder_identity_id' => 'prohibited']);
        $circle = $this->groups->createPersonal($viewer, $data['name'], $data['introduction'], $data['visibility']);

        return redirect()->route('marketplace.public.social.circle', $circle);
    }

    public function circle(Request $request, int $id, CommunityPhotography $photography)
    {
        $viewer = $this->access->identity($request);
        $circle = $this->groups->circles($viewer)->where('id', $id)->firstOrFail();
        $privateCircle = $circle->visibility === 'private';
        $personal = $circle->founder_identity_id !== null;
        $verified = $viewer && (! $personal || CommunityPublishing::verified($request, $viewer));
        $query = $request->validate(['find' => 'nullable|string|max:100', 'alerts_page' => 'nullable|integer|min:1|max:10000']);
        $alertsBack = $viewer && isset($query['alerts_page'])
            ? route('marketplace.public.account.notifications', ['page' => $query['alerts_page'] > 1 ? $query['alerts_page'] : null]) : null;
        if ($personal) {
            $name = $viewer ? $this->groups->personalName($id, $viewer) : null;
            $actors = filled($name) ? collect(['person:'.$viewer->id => $name]) : collect();
        } else {
            $actors = $this->social->actors($viewer);
        }
        $canRead = $this->groups->canRead($id, $viewer);
        $cover = $personal ? $this->covers($photography)['ridge'] : $photography->craft('ceramics');
        $summary = compact('privateCircle', 'personal', 'canRead', 'verified', 'viewer', 'actors', 'alertsBack');
        if (! $canRead) {
            // The only membership information on a locked page is the viewer's own request.
            $seats = $viewer ? $this->groups->seat($id, 'person', $viewer->id)->get()->keyBy(fn ($s) => 'person:'.$s->actor_id) : collect();
            $circle = (object) array_intersect_key((array) $circle, array_flip(['id', 'name', 'introduction', 'visibility']));

            return response()->view('marketplace.social.circle', $summary + compact('circle', 'cover', 'seats'))
                ->header('Cache-Control', 'private, no-store');
        }
        $founderKey = $personal ? 'person:'.$circle->founder_identity_id : 'maker:'.$circle->founder_maker_id;
        $seats = $this->groups->members($id)->when($personal, fn ($q) => $q->where('actor_kind', 'person'))
            ->get()->keyBy(fn ($s) => $s->actor_kind.':'.$s->actor_id);
        $active = $seats->where('status', 'member');
        $moderators = $verified ? $actors->filter(fn ($n, $k) => $active->get($k)?->moderator) : collect();
        $postActors = $verified ? $actors->intersectByKeys($active) : collect();
        $listed = $moderators->isNotEmpty() ? $seats : $active;
        $peopleIds = $listed->where('actor_kind', 'person')->pluck('actor_id');
        $circlePeople = CirclePeople::profiles($peopleIds, $viewer);
        $names = collect();
        foreach ($circlePeople as $person) {
            $names->put('person:'.$person->identity_id, $person->public_name);
        }
        if ($privateCircle && ($hidden = $peopleIds->diff($circlePeople->keys()))->isNotEmpty()) {
            foreach ($this->groups->privateRosterNames($id, $viewer, $hidden) as $actorId => $name) {
                $names->put('person:'.$actorId, $name);
            }
        }
        foreach ($this->social->names('maker', $listed->where('actor_kind', 'maker')->pluck('actor_id'), $viewer) as $actorId => $name) {
            $names->put('maker:'.$actorId, $name);
        }
        $requests = $moderators->isEmpty() ? collect() : $seats->where('status', 'requested')->intersectByKeys($names);
        $memberMakerIds = $active->where('actor_kind', 'maker')->pluck('actor_id');
        $memberMakers = Maker::whereIn('id', $memberMakerIds)->where('status', 'approved')->get(['id', 'name', 'slug', 'image_url', 'status', 'private_details'])->keyBy('id');
        $markets = Market::where('status', 'published')->where('ends_at', '>=', now())->whereHas('makers', fn ($q) => $q->whereIn('marketplace_makers.id', $memberMakerIds)
            ->where('marketplace_makers.status', 'approved')->where('marketplace_market_makers.status', 'approved'))->orderBy('starts_at')->limit(12)->get();
        $posts = CommunityEntry::forFeed($viewer)->whereNull('parent_id')->whereIn('id', DB::table('marketplace_circle_posts')->where('circle_id', $id)->select('entry_id'))
            ->orderByDesc('published_at')->orderByDesc('id')->paginate(12);
        $recommendations = DB::table('marketplace_circle_posts as cp')->join('marketplace_makers as m', 'm.id', '=', 'cp.recommended_maker_id')
            ->where('m.status', 'approved')->whereIn('cp.entry_id', $posts->pluck('id'))->get(['cp.entry_id', 'm.name', 'm.slug'])->keyBy('entry_id');
        $find = trim($query['find'] ?? '');
        $matching = '%'.addcslashes($find, '%_\\').'%';
        $choices = ($postActors->isNotEmpty() || $moderators->isNotEmpty()) ? Maker::where('status', 'approved')->when($find !== '', fn ($q) => $q->where('name', 'like', $matching))->orderBy('name')->limit(50)->pluck('name', 'id') : collect();
        $invitePeople = $moderators->isNotEmpty() ? $this->social->discoverablePeople($viewer)
            ->whereNotIn('p.identity_id', $seats->where('actor_kind', 'person')->where('status', '!=', 'removed')->pluck('actor_id'))
            ->when($find !== '', fn ($q) => $q->where('p.public_name', 'like', $matching))->orderBy('p.public_name')->limit(50)->pluck('p.public_name', 'p.identity_id') : collect();

        $circleEntries = DB::table('marketplace_circle_posts')->where('circle_id', $id)->select('entry_id');
        $reported = $moderators->isEmpty() ? collect() : CommunityEntry::visible($viewer)->forParticipant($viewer)->whereNotNull('reported_at')
            ->where(fn ($q) => $q->whereIn('id', clone $circleEntries)->orWhereIn('parent_id', clone $circleEntries))->orderBy('reported_at')->limit(25)->get();

        $founder = $memberMakers->get($circle->founder_maker_id);
        $cover = $photography->maker($founder) ?? $cover;

        return response()->view('marketplace.social.circle', $summary + compact('cover', 'circlePeople', 'founderKey', 'memberMakers', 'find', 'reported', 'invitePeople', 'circle', 'seats', 'active', 'moderators', 'postActors', 'names', 'markets', 'posts', 'recommendations', 'choices', 'requests'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function change(Request $request, int $id)
    {
        $data = $request->validate(['actor' => 'required|string|max:48', 'action' => 'required|in:join,leave,accept,approve,invite,remove,promote', 'target' => ['nullable', 'regex:/^(maker|person):[1-9][0-9]{0,17}$/D']]);
        $viewer = $this->viewer($request);
        abort_if(! CommunityPublishing::verified($request, $viewer) && $this->groups->circles()->where('id', $id)->whereNotNull('founder_identity_id')->exists(), 403);
        $result = $this->groups->change($viewer, $id, $data['actor'], $data['action'], $data['target'] ?? null, $this->social);

        return back()->with('status', match ($result) {
            'requested' => 'Request sent. A moderator will review it.',
            'member' => 'You joined the circle.',
            'approve' => 'Membership approved.',
            default => 'Circle membership updated.',
        });
    }

    public function moderate(Request $request, int $id)
    {
        $data = $request->validate(['actor' => 'required|string|max:48', 'entry' => 'required|integer|min:1', 'action' => 'nullable|in:hide,dismiss']);
        DB::transaction(function () use ($request, $data, $id) {
            $viewer = $this->viewer($request);
            $circle = $this->groups->circles($viewer)->where('id', $id)->lockForUpdate()->firstOrFail();
            [$kind,$actorId] = $this->groups->actingAs($circle, $viewer, $data['actor']);
            abort_if($circle->founder_identity_id && ($kind !== 'person' || ! CommunityPublishing::verified($request, $viewer)), 403);
            abort_unless($this->groups->seat($id, $kind, $actorId)->where(['moderator' => true, 'status' => 'member'])->exists(), 403);
            $post = CommunityEntry::lockForUpdate()->findOrFail($data['entry']);
            abort_unless(DB::table('marketplace_circle_posts')->where(['circle_id' => $id, 'entry_id' => $post->parent_id ?? $post->id])->exists(), 404);
            abort_unless($post->status === 'published', 409);
            if (($data['action'] ?? 'hide') === 'dismiss') {
                abort_unless($post->reported_at, 409);
                $post->update(['reported_at' => null, 'report_reason' => null]);
            } else {
                $post->update(['status' => 'hidden', 'reported_at' => null, 'report_reason' => null]);
                $post->photo()->update(['featured_at' => null]);
            }
        });

        return back()->with('status', 'Moderation decision saved.');
    }
}
