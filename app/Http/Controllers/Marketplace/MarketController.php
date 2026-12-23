<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Audit;
use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\EventPickupLine;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\PickupLocation;
use App\Models\Marketplace\StoreLink;
use App\Services\Marketplace\CommunityAuthors;
use App\Services\Marketplace\EventPickupCatalog;
use App\Services\Marketplace\MarketApplications;
use App\Services\Marketplace\MarketCovers;
use App\Services\Marketplace\MarketFollows;
use App\Services\Marketplace\MarketLocation;
use App\Services\Marketplace\MarketNotices;
use App\Services\Marketplace\MarketPages;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceNotifications;
use App\Services\Marketplace\MarketVenueSearch;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MarketController extends Controller
{
    public function index(Request $request, MarketplaceAccess $access)
    {
        $filters = $this->discoveryFilters($request);
        $overview = \App\Services\Marketplace\MarketplaceBrand::basket();
        if ($overview && ! empty($filters['default_area'])) {
            $filters = ['area' => 'all'];
        }
        $extra = $request->validate([
            'day' => 'nullable|date_format:Y-m-d',
            'near' => 'nullable|required_with:distance|in:1',
            'distance' => 'nullable|integer|in:'.implode(',', MarketLocation::RADII),
            'south' => 'required_with:distance',
        ]);
        $filters['day'] = $extra['day'] ?? null;
        $filters['distance'] = $extra['distance'] ?? null;
        $day = $filters['day'] ? CarbonImmutable::parse($filters['day'], 'America/New_York') : null;
        $matching = $this->discoveryMarkets($filters)
            ->when($day, fn ($query) => $query->where('starts_at', '<', $day->addDay()->utc())->where('ends_at', '>', $day->utc()))
            ->when($filters['distance'], fn ($query) => MarketLocation::withinDistance($query, $filters));
        $markets = (clone $matching)
            ->with(['makers' => fn ($q) => $q->where('marketplace_market_makers.status', 'approved')->where('marketplace_makers.status', 'approved')])
            ->with('source')->orderBy('starts_at')->orderBy('id')->paginate(60)->withQueryString();

        app(MarketCovers::class)->attach($markets->getCollection());
        app(MarketNotices::class)->attach($markets->getCollection());

        $extraPins = collect();
        if ($overview && $markets->total() > $markets->count()) {
            // Keep the list paginated. The map needs just the other matching dates with public coordinates.
            $extraPins = $matching->whereNotIn('marketplace_markets.id', $markets->pluck('id'))
                ->whereHas('source', fn ($source) => $source->whereNotNull('latitude')->whereNotNull('longitude'))
                ->with('source:market_id,venue_slug,latitude,longitude')
                ->orderBy('starts_at')->orderBy('id')
                ->get(['id', 'slug', 'name', 'starts_at', 'ends_at', 'timezone']);
            app(MarketNotices::class)->attach($extraPins);
        }

        $planner = $access->identity($request);
        $goingIds = $planner ? DB::table('marketplace_market_rsvps')->where('identity_id', $planner->id)
            ->whereIn('market_id', $markets->pluck('id'))->pluck('market_id')->all() : [];

        return response()->view('marketplace.markets', compact('markets', 'filters', 'planner', 'goingIds', 'extraPins'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, string $slug)
    {
        $focus = $request->query('maker');
        $alias = Market::where('slug', $slug)->value('superseded_by_market_id');
        if ($alias) {
            $canonical = Market::where('status', 'published')->whereKey($alias)->firstOrFail(['slug']);

            return redirect()->route('marketplace.public.markets.show', ['slug' => $canonical->slug, 'maker' => is_string($focus) ? $focus : null], 301);
        }
        $market = Market::where('slug', $slug)->whereNull('superseded_by_market_id')->where('status', 'published')->with(['source', 'makers' => fn ($q) => $q
            ->where('marketplace_makers.status', 'approved')->where('marketplace_market_makers.status', 'approved')->orderBy('name')])->firstOrFail();
        $venue = config('marketplace_venues')[$market->source?->venue_slug] ?? null;

        app(\App\Services\Marketplace\MarketNotices::class)->attach($market->newCollection([$market]));
        $focusedMaker = is_string($focus) && $market->ends_at->isFuture() && ! $market->hasCancellationNotice
            ? $market->makers->firstWhere('slug', $focus) : null;
        $pickupOffers = $market->ends_at->isFuture() ? app(EventPickupCatalog::class)->available($market) : collect();

        app(MarketCovers::class)->attach($market->newCollection([$market]));

        $pages = app(MarketPages::class);
        $brand = $pages->dateBrand($market);
        $claimed = $market->organizers()->where('status', 'approved')->whereHas('identity', fn ($q) => $q->where('active', true))->exists();
        if ($claimed || $brand['custom'] || $brand['inherited']) {
            $scope = $pages->venue($market);
            $profile = [
                'name' => $market->name, 'place' => $venue['place'] ?? $market->address,
                'address' => $market->address, 'about' => $market->description,
                'official_url' => $market->source?->external() ? $market->source->source_url : ($venue['official_url'] ?? null),
                'calendar_url' => $venue['calendar_url'] ?? null,
            ];

            return $this->guide($profile, $scope ?? 'market-'.$market->id, $market->newCollection([$market]), $brand, $market, $pickupOffers, $claimed, $focusedMaker);
        }

        $roster = $focusedMaker ? $market->makers->sortByDesc(fn (Maker $maker) => $maker->is($focusedMaker)) : $market->makers;
        $nextDate = $pages->nextDate($market);

        return response()->view('marketplace.market-event', compact('market', 'venue', 'pickupOffers', 'roster', 'focusedMaker', 'nextDate'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function follow(Request $request, string $venue, MarketplaceAccess $access, MarketFollows $follows)
    {
        $profile = $follows->profile($venue) ?? abort(404);
        $fromFeed = $request->input('feed') === 'following';
        $data = $request->validate(['following' => 'required|boolean', 'date' => 'required_if:feed,following|integer|min:1']);
        $member = $access->identity($request);
        if (! $member && $fromFeed) {
            abort_if($request->expectsJson(), 403);

            return \App\Services\Marketplace\MemberSession::orderSignIn('following')->setStatusCode(303);
        }
        if (! $member) {
            $request->session()->put('mm_follow_venue', ['slug' => $venue, 'expires' => now()->addMinutes(30)->timestamp]);

            return redirect()->route('marketplace.public.account', ['role' => 'customer'])
                ->with('status', 'Sign in to follow '.$profile['name'].'.');
        }
        $following = $request->boolean('following');
        if ($fromFeed && $following) {
            $follows->confirmSuggestion($venue, (int) $data['date']);
        }
        $follows->set($member, $venue, $following);

        if ($fromFeed) {
            return $request->expectsJson() ? response()->json(['selected' => $following])->header('Cache-Control', 'private, no-store')
                : redirect()->route('marketplace.public.stories', ['feed' => 'following'], 303)->withFragment('feed');
        }

        return redirect()->to($profile['url'])->with('status', ($following ? 'Following ' : 'Unfollowed ').$profile['name'].'.');
    }

    public function venue(string $venue, MarketPages $pages)
    {
        $profile = config('marketplace_venues')[$venue] ?? abort(404);
        $dates = Market::whereNull('superseded_by_market_id')->where('status', 'published')->where('ends_at', '>', now())
            ->whereHas('source', fn ($query) => $query->where('venue_slug', $venue))
            ->with(['source', 'makers' => fn ($q) => $q->where('marketplace_makers.status', 'approved')
                ->where('marketplace_market_makers.status', 'approved')])
            ->orderBy('starts_at')->orderBy('id')->get();
        app(MarketCovers::class)->attach($dates);

        return $this->guide($profile, $venue, $dates, $pages->venueBrand($venue));
    }

    private function guide(array $profile, string $venue, \Illuminate\Database\Eloquent\Collection $dates, array $brand,
        ?Market $event = null, ?\Illuminate\Support\Collection $pickupOffers = null, bool $claimed = true, ?Maker $focusedMaker = null)
    {
        $pages = app(MarketPages::class);
        $planner = app(MarketplaceAccess::class)->identity(request());
        $canFollow = $claimed || isset(config('marketplace_venues')[$venue]);
        $following = $canFollow && $planner && app(MarketFollows::class)->following($planner, $venue);
        $cover = $pages->cover($dates->first(), $profile['address']);
        $post = $dates->first() ? app(MarketCovers::class)->instagram($dates->first()) : null;
        $makers = $pages->makers($dates, $event !== null && $event->ends_at->isFuture() && ! $event->hasCancellationNotice, $focusedMaker?->id);
        $dates = $dates->filter(fn ($date) => $date->ends_at->isFuture())->values();
        $attending = $planner ? DB::table('marketplace_market_rsvps')->where('identity_id', $planner->id)
            ->whereIn('market_id', $dates->modelKeys())->pluck('market_id')->all() : [];
        $media = $event ? route('marketplace.public.markets.media', $event->slug) :
            route('marketplace.public.markets.venue-media', $venue);
        $nextDate = $event ? $pages->nextDate($event) : null;
        $isTr = false;

        return response()->view('marketplace.tr.directory', compact('profile', 'venue', 'planner', 'following',
            'makers', 'dates', 'attending', 'brand', 'cover', 'event', 'pickupOffers', 'claimed', 'canFollow', 'isTr', 'media', 'post', 'nextDate'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function feed(Request $request, MarketplaceAccess $access, CommunityAuthors $communityAuthors)
    {
        $filters = $this->discoveryFilters($request);
        $viewer = $access->identity($request);
        $authors = $viewer ? $communityAuthors->choices($viewer)->filter(fn ($choice) => $choice['kind'] === 'market') : collect();
        $posts = CommunityEntry::forFeed($viewer)->whereNull('parent_id')->where('actor_kind', 'market')
            ->when(isset($filters['south']), fn ($query) => $query->whereHas('market', fn ($market) => $this->inArea($market, $filters)))
            ->when($filters['q'] ?? null, fn ($query, $term) => $query->where(function ($matching) use ($term): void {
                $like = '%'.addcslashes(trim($term), '%_\\').'%';
                $matching->where('body', 'like', $like)->orWhere('public_name', 'like', $like)
                    ->orWhereHas('market', fn ($market) => $market->where(fn ($q) => $q->where('name', 'like', $like)
                        ->when(MarketVenueSearch::matchingSlugs($term), fn ($query, $slugs) => $query->orWhereHas('source', fn ($source) => $source->whereIn('venue_slug', $slugs)))));
            }))
            ->orderByDesc('published_at')->orderByDesc('id')->paginate(12)->withQueryString();

        $nearby = collect();
        if ($posts->total() === 0 && $posts->currentPage() === 1) {
            $events = $this->discoveryMarkets(config('marketplace.discovery_bounds'))
                ->with('source')->orderBy('starts_at')->orderBy('id')->lazy(30)
                ->unique(fn (Market $market) => $market->name.'|'.$market->address)->take(3);
            $nearby = (new Market)->newCollection($events->all());
            app(MarketCovers::class)->attach($nearby);
            app(MarketNotices::class)->attach($nearby);
        }

        $organizerPosts = collect();
        $bulletins = (new Market)->newCollection();
        $organizerPage = max(1, (int) ($request->validate(['organizer_page' => 'nullable|integer|min:1|max:1000'])['organizer_page'] ?? 1));
        $moreOrganizerPosts = false;
        if ($posts->currentPage() === 1) {
            $sourceKeys = collect(config('marketplace_event_instagram', []))->pluck('events')->flatten()->unique();
            $covers = app(MarketCovers::class);
            // These are calendar notes written by Markets & Makers, never posts attributed to an organizer.
            // Resolve the current listing on each request so a claim, withdrawal or date change takes effect immediately.
            if ($organizerPage === 1) {
                $dates = $this->discoveryMarkets($filters)->with('source')
                    ->whereHas('source', fn ($query) => $query->whereNotNull('source_url')->where('source_key', 'not like', 'local:pin:%'))
                    ->whereDoesntHave('organizers', fn ($query) => $query->where('status', 'approved'))
                    ->whereNotNull('description')->orderBy('starts_at')->orderBy('id')->limit(120)->get()
                    ->filter(fn (Market $market) => filled($market->description) && ! $covers->instagram($market))
                    ->unique(fn (Market $market) => $market->name.'|'.$market->address)->take(6);
                $bulletins = (new Market)->newCollection($dates->all());
                $covers->attach($bulletins);
                app(MarketNotices::class)->attach($bulletins);
            }
            $organizerPosts = $this->discoveryMarkets($filters)->with('source')
                ->where(fn ($query) => $query->whereNotNull('cover_photo->instagram->post')
                    ->orWhereHas('source', fn ($source) => $source->whereIn('source_key', $sourceKeys)))
                ->orderBy('starts_at')->orderBy('id')->lazy(24)
                ->map(fn (Market $market) => ['market' => $market, 'post' => $covers->instagram($market)])
                ->filter(fn ($item) => filled($item['post']['post'] ?? null))
                ->unique('post.post')->skip(($organizerPage - 1) * 12)->take(13)->values()->collect();
            $moreOrganizerPosts = $organizerPosts->count() > 12;
            $organizerPosts = $organizerPosts->take(12);
            $covers->attach((new Market)->newCollection($organizerPosts->pluck('market')->all()));
            $organizerPosts = $organizerPosts->map(function ($item) use ($covers) {
                $photo = $covers->display($item['market'], 'card');

                return [...$item, 'photo' => $photo['scope'] !== 'venue' && isset($photo['credit']) ? $photo : null];
            })->sortByDesc(fn ($item) => (bool) $item['photo'])->values();
        }

        return view('marketplace.market-feed', compact('posts', 'viewer', 'authors', 'filters', 'nearby', 'bulletins', 'organizerPosts', 'organizerPage', 'moreOrganizerPosts'));
    }

    private function discoveryFilters(Request $request): array
    {
        $filters = $request->validate(['q' => 'nullable|string|max:160', 'area' => 'nullable|in:all',
            'maker' => 'nullable|string|max:160', 'market' => 'nullable|integer|min:1',
            'south' => 'nullable|required_with:west,north,east|numeric|between:-90,90',
            'north' => 'nullable|required_with:south,west,east|numeric|between:-90,90|gt:south',
            'west' => 'nullable|required_with:south,north,east|numeric|between:-180,180',
            'east' => 'nullable|required_with:south,north,west|numeric|between:-180,180|gt:west']);
        if (! isset($filters['south']) && empty($filters['q']) && empty($filters['area']) && empty($filters['market']) && empty($filters['maker'])) {
            $filters = [...$filters, ...config('marketplace.discovery_bounds'), 'default_area' => true];
        }

        return $filters;
    }

    private function discoveryMarkets(array $filters)
    {
        return Market::whereNull('marketplace_markets.superseded_by_market_id')->where('marketplace_markets.status', 'published')->where('marketplace_markets.ends_at', '>=', now())
            ->when($filters['market'] ?? null, fn ($query, $id) => $query->whereKey($id))
            ->when(isset($filters['south']), fn ($query) => $this->inArea($query, $filters))
            ->when($filters['maker'] ?? null, fn ($query, $slug) => $query->whereHas('makers', fn ($makers) => $makers->where('marketplace_makers.slug', $slug)
                ->where('marketplace_makers.status', 'approved')->where('marketplace_market_makers.status', 'approved')))
            ->when($filters['q'] ?? null, fn ($query, $term) => $query->where(function ($matching) use ($term): void {
                $like = '%'.addcslashes(trim($term), '%_\\').'%';
                $matching->where('marketplace_markets.name', 'like', $like)
                    ->orWhere('marketplace_markets.address', 'like', $like)
                    ->orWhere('marketplace_markets.description', 'like', $like)
                    ->when(MarketVenueSearch::matchingSlugs($term), fn ($query, $slugs) => $query->orWhereHas('source', fn ($source) => $source->whereIn('venue_slug', $slugs)))
                    ->orWhereHas('makers', fn ($makers) => $makers->where('marketplace_makers.name', 'like', $like)
                        ->where('marketplace_makers.status', 'approved')->where('marketplace_market_makers.status', 'approved'));
            }));
    }

    private function inArea($query, array $filters)
    {
        return $query->where(function ($area) use ($filters): void {
            $area->whereHas('source', fn ($source) => $source
                ->whereBetween('latitude', [$filters['south'], $filters['north']])
                ->whereBetween('longitude', [$filters['west'], $filters['east']]));
            // A manually published market may have no verified map pin yet. Keep it
            // findable in the default list; explicit map-area searches use pins only.
            if ($filters['default_area'] ?? false) {
                $area->orWhereDoesntHave('source', fn ($pin) => $pin->whereNotNull('latitude')->whereNotNull('longitude'));
            }
        });
    }

    public function save(Request $request)
    {
        $pickupActive = $request->boolean('offer_pickup') && $request->input('status') === 'published';
        $data = $request->validate([...MarketLocation::RULES, 'market_id' => 'nullable|integer', 'name' => 'required|string|max:160', 'kind' => 'required|in:market,show,popup', 'status' => 'required|in:draft,published,cancelled,completed', 'description' => 'nullable|string|max:10000', 'address' => 'required|string|max:3000', 'image_url' => 'nullable|url:https|max:1000', 'timezone' => 'required|timezone', 'starts_at' => 'required|date', 'ends_at' => 'required|date|after:starts_at', 'pickup_cutoff_at' => 'nullable|date|before_or_equal:ends_at', 'pickup_instructions' => 'nullable|string|max:3000', ...PickupLocation::taxAddressRules($pickupActive)]);
        DB::transaction(function () use ($data, $request): void {
            $proposal = null;
            if ($request->filled('proposal_id')) {
                $id = $request->validate(['proposal_id' => 'required|integer|min:1'])['proposal_id'];
                $proposal = \App\Models\Marketplace\Operation::where('kind', OrganizerDatesController::KIND)->lockForUpdate()->findOrFail($id);
                abort_unless((int) ($proposal->payload['market_id'] ?? 0) === (int) ($data['market_id'] ?? 0), 409);
                if ($proposal->status === 'applied') {
                    return;
                }
                abort_unless($proposal->status === 'requested', 409, 'This proposal has already been reviewed.');
                abort_if($proposal->payload['market_id'] && ! \App\Models\Marketplace\MarketOrganizer::where('identity_id', $proposal->subject_id)
                    ->where('market_id', $proposal->payload['market_id'])->where('status', 'approved')->exists(), 409, 'This organizer no longer manages the requested date.');
            }
            $market = empty($data['market_id']) ? new Market(['slug' => Str::slug($data['name']).'-'.Str::lower(Str::random(6)), 'created_by' => $request->user()->id]) : Market::whereNull('superseded_by_market_id')->lockForUpdate()->findOrFail($data['market_id']);
            foreach (['starts_at', 'ends_at', 'pickup_cutoff_at'] as $key) {
                $data[$key] = empty($data[$key]) ? null : CarbonImmutable::parse($data[$key], $data['timezone'])->utc();
            }
            $before = $market->exists ? $market->only(['starts_at', 'ends_at', 'address', 'status']) : [];
            if ($market->exists && isset($proposal?->payload['revision'])) {
                abort_unless(hash_equals(MarketLocation::version($market), $proposal->payload['revision']), 409, 'The market changed after submission. Review the current listing.');
            }
            $addressChanged = $before && $before['address'] !== $data['address'];
            $moved = $before && MarketLocation::moved($market, $data);
            $market->fill(array_diff_key($data, array_flip(['market_id', 'tax_address', 'latitude', 'longitude'])))->save();
            MarketLocation::save($market, $data, $addressChanged, null, $request->user()->id);
            if ($request->boolean('offer_pickup')) {
                $pickup = $market->pickup_location_id ? PickupLocation::findOrFail($market->pickup_location_id) : new PickupLocation(['shopify_location_gid' => 'eb:market:'.$market->id]);
                $pickup->fill(['tax_address' => array_filter($data['tax_address'] ?? []), 'name' => $market->name, 'address' => $market->address, 'instructions' => ($data['pickup_instructions'] ?? '')."\n".$market->starts_at->setTimezone($market->timezone)->format('M j, Y g:i a').'–'.$market->ends_at->setTimezone($market->timezone)->format('g:i a T'), 'active' => $market->status === 'published'])->save();
                $market->forceFill(['pickup_location_id' => $pickup->id])->save();
            } elseif ($market->pickup_location_id) {
                PickupLocation::whereKey($market->pickup_location_id)->update(['active' => false]);
            }
            $audit = Audit::create(['actor_user_id' => $request->user()->id, 'action' => 'market.saved', 'subject_id' => $market->id, 'details' => ['status' => $market->status]]);
            if ($proposal) {
                $proposal->update(['status' => 'applied', 'actor_user_id' => $request->user()->id, 'result' => ['market_id' => $market->id, 'audit_id' => $audit->id]]);
                if (! $proposal->payload['market_id']) {
                    \App\Models\Marketplace\MarketOrganizer::firstOrCreate(['identity_id' => $proposal->subject_id, 'market_id' => $market->id],
                        ['requested_name' => $market->name, 'context' => $proposal->payload['context'], 'status' => 'requested']);
                }
            }
            $changed = $before && ($moved || $before != $market->only(['starts_at', 'ends_at', 'address', 'status']));
            if ($changed && $before['status'] === 'published') {
                app(MarketplaceNotifications::class)->marketDetailsChanged($market, $audit->id);
            }
            if ($changed && $market->pickup_location_id) {
                $openLine = fn ($q) => $q->whereNull('fulfilled_at')->whereColumn('refunded_quantity', '<', 'quantity');
                Order::where('group_key', 'pickup:'.$market->pickup_location_id)->where('review_required', false)
                    ->whereHas('lines', fn ($q) => $openLine($q)->where(fn ($line) => $line->whereDoesntHave('eventPickup')
                        ->orWhereHas('eventPickup', fn ($record) => $record->where('market_id', $market->id)->whereNotIn('status', EventPickupLine::PAID_SHIPPING_STATUSES))))
                    ->update(['review_required' => true, 'review_reason' => Order::PICKUP_CHANGED]);
                $message = $market->status === 'cancelled' ? 'This pickup market was cancelled.' : 'The details of your pickup market changed.';
                $notifications = app(MarketplaceNotifications::class);
                $records = EventPickupLine::with('line.order', 'line.maker')->where('market_id', $market->id)->whereNotIn('status', EventPickupLine::PAID_SHIPPING_STATUSES)->whereHas('line', $openLine)
                    ->whereHas('line.order', fn ($order) => $order->where('group_key', 'pickup:'.$market->pickup_location_id));
                foreach ($records->lazyById(100, 'order_line_id') as $record) {
                    $notifications->pickupOrderNotice($record->line, 'pickup_option', 'market-change:'.$audit->id.':'.$record->order_line_id,
                        $market->name.' · '.$message.' Open your order to review the pickup.');
                    if ($record->line->order->heldForPickupChange()) {
                        $notifications->makerPickupArrangement($record->line, 'market-change:'.$audit->id, $message.' Review the paid pickup in your orders.');
                    }
                }
            }
        });

        if ($request->filled('proposal_id')) {
            return redirect()->route('marketplace.operator.markets.date-requests')->with('status', 'Date proposal saved.');
        }

        return back()->with('status', 'Market saved.');
    }

    public function participant(Request $request, int $id)
    {
        $data = $request->validate(['maker_id' => 'required|integer', 'status' => 'required|in:invited,applied,approved,declined,withdrawn', 'booth' => 'nullable|string|max:100', 'notes' => 'nullable|string|max:3000']);
        $market = Market::whereNull('superseded_by_market_id')->findOrFail($id);
        $maker = Maker::findOrFail($data['maker_id']);
        abort_if($data['status'] === 'approved' && $maker->status !== 'approved', 422, 'Approve the maker before their market participation.');
        DB::transaction(function () use ($market, $maker, $data, $request): void {
            Market::whereNull('superseded_by_market_id')->whereKey($market->id)->lockForUpdate()->firstOrFail();
            $pair = ['market_id' => $market->id, 'maker_id' => $maker->id];
            $before = DB::table('marketplace_market_makers')->where($pair)->first();
            app(MarketApplications::class)->changingRoster($market, $maker, $data['status'], $data['booth'] ?? null);
            DB::table('marketplace_market_makers')->updateOrInsert($pair, ['status' => $data['status'], 'booth' => $data['booth'] ?? null, 'notes' => $data['notes'] ?? null, 'approved_by' => $request->user()->id, 'created_at' => $before?->created_at ?? now(), 'updated_at' => now()]);
            if ($data['status'] !== 'approved') {
                app(\App\Services\Marketplace\MarketplaceMarkets::class)->reviewMakerDeparture($market, $maker);
            }
            $audit = Audit::create(['actor_user_id' => $request->user()->id, 'action' => 'market.maker_updated', 'subject_id' => $market->id, 'details' => ['maker_id' => $maker->id, 'status' => $data['status']]]);
            if ($data['status'] === 'invited' && $before?->status !== 'invited') {
                app(\App\Services\Marketplace\MarketplaceNotifications::class)->makerInvited($maker, $market, $audit->id);
            }
        });

        return back()->with('status', 'Maker participation updated.');
    }

    public function apply(Request $request, int $id, MarketplaceAccess $access)
    {
        $maker = $access->maker($request, $id);
        $data = $request->validate(['market_id' => 'required|integer', 'action' => 'required|in:apply,withdraw,accept,decline']);
        if ($data['action'] === 'apply') {
            return redirect()->route('marketplace.public.applications.apply', ['marketId' => $data['market_id'], 'maker' => $maker->id]);
        }
        DB::transaction(function () use ($maker, $data): void {
            $market = Market::whereNull('superseded_by_market_id')->where('status', 'published')->where('ends_at', '>', now())->lockForUpdate()->findOrFail($data['market_id']);
            $key = ['market_id' => $market->id, 'maker_id' => $maker->id];
            $table = DB::table('marketplace_market_makers');
            $old = (clone $table)->where($key)->lockForUpdate()->first();
            $status = match ($data['action']) {
                'accept' => 'approved', 'decline' => 'declined', 'withdraw' => 'withdrawn',
            };
            if ($old?->status === $status) {
                return;
            }
            if (in_array($data['action'], ['accept', 'decline'], true)) {
                abort_unless($old?->status === 'invited', 409, 'This shop has no open invitation for this date.');
                abort_if($data['action'] === 'accept' && $maker->status !== 'approved', 409, 'Shop approval is required to accept this invitation.');
                if ($data['action'] === 'accept') {
                    app(MarketNotices::class)->attach($market->newCollection([$market]));
                    abort_if($market->hasCancellationNotice, 409, 'The organizer cancelled this date.');
                }
            } else {
                abort_unless(in_array($old?->status, ['applied', 'approved'], true), 409, 'There is no participation to withdraw.');
            }
            app(MarketApplications::class)->changingRoster($market, $maker, $status, $old?->booth);
            $table->updateOrInsert($key, ['status' => $status, 'updated_at' => now(), 'created_at' => $old->created_at ?? now()]);
            if ($status === 'withdrawn' && $old?->status === 'approved') {
                app(\App\Services\Marketplace\MarketplaceMarkets::class)->reviewMakerDeparture($market, $maker);
            }
        });

        return back()->with('status', match ($data['action']) {
            'accept' => 'Invitation accepted. Your shop is on the market roster.',
            'decline' => 'Invitation declined.',
            default => 'Market participation request saved.',
        });
    }

    public function link(Request $request, int $id, MarketplaceAccess $access)
    {
        $maker = $access->maker($request, $id);
        $data = $request->validate(['platform' => ['required', \Illuminate\Validation\Rule::in(array_keys(StoreLink::PLATFORMS))], 'url' => 'required|url:https|max:1000', 'label' => 'nullable|string|max:160']);
        $url = parse_url($data['url']);
        abort_if(isset($url['user']) || isset($url['pass']), 422, 'Use the public storefront URL.');
        StoreLink::create([...$data, 'maker_id' => $maker->id, 'identity_id' => $access->identity($request)->id, 'status' => 'shared']);

        return back()->with('status', 'Storefront shared with Markets and Makers.');
    }

    public function unlink(Request $request, int $id, int $linkId, MarketplaceAccess $access)
    {
        $maker = $access->maker($request, $id);
        StoreLink::where('maker_id', $maker->id)->findOrFail($linkId)->update(['status' => 'removed']);

        return back()->with('status', 'Storefront link removed.');
    }

    public function details(Request $request, int $id, MarketplaceAccess $access)
    {
        $maker = $access->maker($request, $id);
        $data = $request->validate(['legal_business_name' => 'nullable|string|max:160', 'contact_name' => 'nullable|string|max:160', 'phone' => 'nullable|string|max:40', 'business_address' => 'nullable|string|max:2000', 'notes' => 'nullable|string|max:3000']);
        DB::transaction(function () use ($maker, $data) {
            $locked = $maker->newQuery()->lockForUpdate()->findOrFail($maker->id);
            $locked->update(['private_details' => array_replace($locked->private_details ?? [], $data)]);
        });

        return back()->with('status', 'Private business details saved for Markets and Makers.');
    }
}
