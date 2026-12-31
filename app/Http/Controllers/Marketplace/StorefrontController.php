<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\CustomerTopEight;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\PickupLocation;
use App\Models\Marketplace\Setting;
use App\Services\Marketplace\CustomerFavorites;
use App\Services\Marketplace\CustomerOrders;
use App\Services\Marketplace\EditorialShopCatalog;
use App\Services\Marketplace\HomeCommunity;
use App\Services\Marketplace\HomeProducts;
use App\Services\Marketplace\HostedShopBag;
use App\Services\Marketplace\MakerCommunity;
use App\Services\Marketplace\MakerFollows;
use App\Services\Marketplace\MakerPlusAccess;
use App\Services\Marketplace\MarketConnections;
use App\Services\Marketplace\MarketDay;
use App\Services\Marketplace\MarketFollows;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceBrand;
use App\Services\Marketplace\MarketplaceCheckout;
use App\Services\Marketplace\MarketplaceFeed;
use App\Services\Marketplace\MarketplaceNativeCheckout;
use App\Services\Marketplace\MarketplacePilotAccess;
use App\Services\Marketplace\MarketplaceShopCategories;
use App\Services\Marketplace\PublicDiscovery;
use App\Services\Marketplace\ShopAgain;
use App\Services\Marketplace\ShopifyVideoAttribution;
use App\Services\Marketplace\ShopViews;
use App\Services\Marketplace\StoreProductCards;
use App\Services\Marketplace\VideoEngagement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StorefrontController extends Controller
{
    public function home(Request $request, MarketplaceFeed $feed, MarketplaceAccess $access)
    {
        // Preserve saved feed pages and the original storefront's search links.
        if ($request->wantsJson() || $request->hasAny(['posts', 'feed', 'preview', 'makers', 'q', 'category', 'delivery', 'city', 'page'])) {
            return $this->index($request, $feed, $access);
        }

        $term = trim($request->validate(['find' => 'nullable|string|max:100'])['find'] ?? '');
        $identity = $access->identity($request);
        $discovery = app(PublicDiscovery::class);
        $products = app(HomeProducts::class)->cards($request, $identity, $term);
        [$videos] = $discovery->videos($term, limit: 8, viewer: $identity);
        $markets = $discovery->markets($term, limit: 8);
        $makers = $discovery->matchingMakers($term)
            ->when($identity, fn ($q) => $q->whereNotIn('id', app(MakerCommunity::class)->blockedShops($identity)))
            ->latest('approved_at')->latest('id')->simplePaginate(12, page: 1);
        $community = null;
        if ($identity && MarketplaceBrand::basket()) {
            $blocked = Maker::whereIn('id', app(MakerCommunity::class)->blockedShops($identity))
                ->whereIn('slug', $products->pluck('maker')->merge($makers->pluck('slug')))->pluck('slug')->flip();
            $products = $products->reject(fn ($card) => $blocked->has($card['maker']));
            $makers->setCollection($makers->getCollection()->reject(fn ($maker) => $blocked->has($maker->slug)));
            if ($term === '') {
                $community = app(HomeCommunity::class)->forMember($identity);
            }
        }
        $savedListings = $identity ? DB::table('marketplace_product_preferences')
            ->where(['identity_id' => $identity->id, 'kind' => 'saved'])
            ->whereIn('listing_id', $products->where('kind', 'listing')->pluck('item.id'))->pluck('listing_id') : collect();

        return response()->view('marketplace.landing', compact('term', 'identity', 'markets', 'makers', 'videos', 'products', 'savedListings') + [
            'community' => $community,
            'shopIdentity' => $identity,
            'savedReferralIds' => app(CustomerFavorites::class)->savedReferralIds($identity),
        ])
            ->header('Cache-Control', 'private, no-store')->header('Vary', 'Accept');
    }

    public function index(Request $request, MarketplaceFeed $feed, MarketplaceAccess $access)
    {
        // Keep saved searches and directory pages from the combined storefront usable.
        if ($request->has('makers')) {
            return redirect()->route('marketplace.public.makers', ['page' => $request->integer('makers', 1)]);
        }
        $shopParameters = $request->only(['q', 'category', 'delivery', 'city', 'page']);
        if ($shopParameters !== []) {
            return redirect()->route('marketplace.public.shop', $shopParameters);
        }

        $following = $request->query('feed') === 'following';
        $identity = $access->identity($request);
        $pages = $feed->page($identity, $following);
        ['posts' => $posts, 'feedPage' => $feedPage, 'feedCursor' => $feedCursor, 'nextPage' => $nextPage] = $pages;
        $followedMakers = $identity ? DB::table('marketplace_maker_follows')
            ->where('identity_id', $identity->id)->whereIn('maker_id', $posts->pluck('maker.id'))
            ->pluck('maker_id')->flip() : collect();
        $reactions = app(VideoEngagement::class)->summary($posts->where('kind', 'video')->pluck('record'), $identity);
        $feedScope = hash_hmac('sha256', 'feed:'.(int) $following.':'.($identity?->id ?? 'guest'), config('app.key'));
        $invitation = $following ? null : $feed->invitation($posts, $identity, false);
        $data = $pages + compact('reactions', 'following', 'identity', 'followedMakers', 'feedScope', 'invitation');
        if (MarketplaceBrand::basket()) {
            $data['storyPreviews'] = app(\App\Services\Marketplace\StoryDiscussions::class)->previews($posts->getCollection(), $identity);
        }

        // Fetch just the next group of posts. The same URL still works as a normal link.
        if ($request->wantsJson()) {
            $response = response()->json([
                'page' => $feedPage, 'scope' => $feedScope, 'next' => $nextPage,
                'html' => view('marketplace.partials.feed-entries', $data)->render(),
            ]);
        } else {
            $firstPage = $feedPage === 1 && $feedCursor === null;
            $starting = $following && $identity && $firstPage
                && ($posts->isEmpty() || $request->query('find') === '1');
            $near = $starting ? trim($request->validate(['near' => 'nullable|string|max:100'])['near'] ?? '') : '';
            $town = $following && $identity && $firstPage ? $feed->suggestionTown($identity) : '';
            $hasTown = $town !== '';
            $marketSuggestions = $starting ? app(MarketFollows::class)->suggestions($identity, $near !== '' ? $near : $town, $near !== '') : collect();
            $makers = $starting ? $feed->firstFollows($identity, $near, $town)
                : $feed->sidebarMakers($identity, $following);
            $hasLocalMakers = $starting && $hasTown && $makers->contains(fn (Maker $maker) => strcasecmp((string) $maker->city, $town) === 0);
            $newNearby = ! $starting && $hasTown && $posts->isNotEmpty() ? $feed->newLocalMaker($identity, $town) : null;
            if (config('marketplace.return_study_members') && $posts->isEmpty() && $starting && $near === '' && $makers->isNotEmpty()) {
                $request->attributes->set('study_suggestions', ['slots' => $makers->count(), 'new' => $makers->where('new_nearby', true)->count()]);
            }
            $localAd = ! $following && $firstPage && $posts->isNotEmpty()
                ? app(\App\Services\Marketplace\MarketplaceLocalAds::class)->placement($request) : null;
            $authors = $identity ? app(\App\Services\Marketplace\CommunityAuthors::class)->postChoices($identity) : collect();
            if (MarketplaceBrand::basket() && $authors->isNotEmpty() && ! $starting) {
                $data['storyStudios'] = DB::table('marketplace_video_invitations')
                    ->whereIn('maker_id', $authors->pluck('maker_id')->filter())->pluck('maker_id')->flip();
            }
            if (MarketplaceBrand::basket()) {
                $data['storyProfile'] = $identity ? app(MakerCommunity::class)->discoverablePeople(null)
                    ->where('p.identity_id', $identity->id)->first(['p.public_name', 'p.public_portrait']) : null;
                $data['communityCircles'] = $starting ? collect() : app(\App\Services\Marketplace\MakerCircles::class)
                    ->readable($identity)->where('visibility', 'public')->orderByDesc('id')->limit(2)->get(['id', 'name']);
                $data['communityCalendar'] = $starting ? collect() : app(\App\Services\Marketplace\CommunityDates::class)->upcoming($identity);
            }
            $nearbyShoppers = app(\App\Services\Marketplace\CommunityPeople::class)->nearby($identity);
            $response = response()->view('marketplace.stories', $data + compact('makers', 'marketSuggestions', 'localAd', 'authors', 'starting', 'near', 'firstPage', 'hasTown', 'hasLocalMakers', 'newNearby', 'nearbyShoppers'));
        }

        return $response->header('Cache-Control', 'private, no-store')->header('Vary', 'Accept');
    }

    public function chooseMarket(Request $request, MarketDay $day)
    {
        $data = $request->validate(['market' => 'required|string|max:200', 'remember' => 'nullable|in:save,clear']);
        $slug = $data['market'];
        if (! $day->dates($slug, null)->has($slug)) {
            return redirect()->route('marketplace.public.shop')->withErrors(['market' => 'This date is no longer available. Choose another market.']);
        }

        $response = redirect()->route('marketplace.public.shop', ['market' => $slug]);

        return match ($data['remember'] ?? null) {
            'save' => $response->withCookie(cookie(MarketDay::COOKIE, $slug, 60 * 24 * 180, '/', null, $request->isSecure(), true, false, 'lax')),
            'clear' => $response->withoutCookie(MarketDay::COOKIE),
            default => $response,
        };
    }

    public function shop(Request $request, MarketplaceShopCategories $directory, EditorialShopCatalog $editorial, ?string $categorySlug = null)
    {
        $filters = $request->validate(['q' => 'nullable|string|max:100', 'category' => 'nullable|string|max:80', 'delivery' => 'nullable|in:shipping,pickup', 'city' => 'nullable|string|max:100', 'budget' => 'nullable|in:25,50,100']);
        $shopIdentity = app(MarketplaceAccess::class)->identity($request);
        $blocked = $shopIdentity ? app(MakerCommunity::class)->blockedShops($shopIdentity)->pluck('maker_id')->all() : [];
        $hidden = $blocked ? Maker::whereKey($blocked)->pluck('slug') : collect();
        $showcases = app(\App\Services\Marketplace\ShowcaseProducts::class)->items($shopIdentity);
        $storeGoods = $editorial->items()->whereNotIn('maker_slug', $hidden);
        $categories = $directory->all($showcases, $blocked);
        $menu = $directory->populated($categories, $storeGoods);
        $shopMakers = MarketplaceBrand::basket() ? Maker::where('status', 'approved')->whereNotIn('id', $blocked)
            ->where(fn ($q) => $q->whereIn('slug', $storeGoods->pluck('maker_slug')->concat($showcases->pluck('maker')))
                ->orWhereIn('id', Listing::publiclyVisible()->select('maker_id'))
                ->orWhereIn('id', ChannelVariant::publiclyVisible()->select('maker_id')))
            ->orderBy('name')->limit(6)->get() : collect();
        $category = $categories->get($categorySlug);
        abort_if($categorySlug !== null && ! $category, 404);
        if (! $category && filled($filters['category'] ?? null)) {
            $category = $categories->first(fn ($item) => $item['name'] === $filters['category'] || in_array($filters['category'], $item['labels'], true));
        }
        $query = $this->listings()->whereNotIn('maker_id', $blocked);
        if ($search = $filters['q'] ?? null) {
            $query->where(fn ($q) => $q->where('title', 'like', '%'.$search.'%')->orWhere('description', 'like', '%'.$search.'%')->orWhereHas('maker', fn ($m) => $m->where('name', 'like', '%'.$search.'%')));
        }
        if ($category) {
            $query->whereIn('category', $category['labels']);
            $filters['category'] = $category['name'];
        } elseif (filled($filters['category'] ?? null)) {
            $query->where('category', $filters['category']);
        }
        if (($filters['delivery'] ?? '') === 'shipping') {
            $query->where('shipping', true);
        }
        if (($filters['delivery'] ?? '') === 'pickup') {
            $query->whereNotNull('pickup_location_ids')->whereJsonLength('pickup_location_ids', '>', 0);
        }
        if ($city = $filters['city'] ?? null) {
            $query->whereHas('maker', fn ($m) => $m->where('city', $city));
        }

        if ($budget = $filters['budget'] ?? null) {
            $query->where('price_cents', '<=', (int) $budget * 100);
        }

        $relatedGoods = $storeGoods->unique('category_slug')->take(4);
        $storeGoods = $storeGoods->filter(function ($item) use ($filters, $category, $search, $city, $budget) {
            if (filled($filters['delivery'] ?? null)) {
                return false;
            }
            if ($category && $item['category_slug'] !== $category['slug']) {
                return false;
            }
            if (! $category && filled($filters['category'] ?? null) && $item['category'] !== $filters['category']) {
                return false;
            }

            return (! $city || $item['city'] === $city)
                && (! $budget || (isset($item['price_cents']) && $item['price_cents'] <= (int) $budget * 100))
                && (! $search || \Illuminate\Support\Str::contains(implode(' ', [$item['title'], $item['maker_name'], $item['category']]), $search, ignoreCase: true));
        })->values();

        $showcases = $showcases->filter(function ($card) use ($filters, $category, $search, $city, $budget) {
            $item = $card['item'];

            return ! $budget && blank($filters['delivery'] ?? null)
                && (! $city || $city === $item['city'])
                && (blank($filters['category'] ?? null) || in_array($item['category'], $category['showcases'] ?? [], true))
                && (! $search || \Illuminate\Support\Str::contains(implode(' ', [$item['title'], $item['category'], $item['name'], $item['city']]), $search, ignoreCase: true));
        })->values();
        $visibleVariants = ChannelVariant::publiclyVisible()->whereNotIn('maker_id', $blocked)
            ->when($budget, fn ($q) => $q->where('snapshot->price_cents', '<=', (int) $budget * 100))
            ->when($search, fn ($q) => $q->where(fn ($sub) => $sub->where('title', 'like', '%'.$search.'%')->orWhereHas('maker', fn ($m) => $m->where('name', 'like', '%'.$search.'%'))))
            ->when($city, fn ($q) => $q->whereHas('maker', fn ($m) => $m->where('city', $city)))
            ->when(filled($filters['category'] ?? null), fn ($q) => $q->whereIn('snapshot->category', $category['channels'] ?? []))
            ->when(filled($filters['delivery'] ?? null), fn ($q) => $q->whereRaw('1 = 0'));

        $listings = $query->onePerProduct()->latest('id')->paginate(12)->appends($filters);
        $storeProducts = app(StoreProductCards::class)->paginate($visibleVariants, $request->integer('store_variant'));
        $savedReferralIds = app(CustomerFavorites::class)->savedReferralIds($shopIdentity);
        $categories = $menu;
        $day = MarketplaceBrand::basket() && ! $request->boolean('all') && ! $category && ! array_filter($filters, fn ($value) => filled($value))
            && $listings->currentPage() === 1 && $storeProducts->currentPage() === 1
            ? app(MarketDay::class)->browse($request, $shopIdentity, $storeGoods, $listings->getCollection(), $storeProducts->getCollection(), $categories, $savedReferralIds, $showcases)
            : null;

        return response()->view('marketplace.shop', compact('day', 'shopMakers', 'listings', 'storeProducts', 'shopIdentity', 'savedReferralIds') + [
            'showcases' => $showcases,
            'marketPicks' => $day && ! $request->filled('market') ? app(HomeProducts::class)->cards($request, $shopIdentity, '', $showcases) : collect(),
            'storeGoods' => $storeGoods,
            'relatedGoods' => $relatedGoods,
            'categories' => $categories,
            'category' => $category,
            'cities' => Maker::query()->where('status', 'approved')->distinct()->orderBy('city')->pluck('city'),
            'filters' => $filters,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function makers(Request $request, MarketplaceAccess $access)
    {
        $identity = $access->identity($request);

        $filters = $request->validate(['q' => 'nullable|string|max:100', 'view' => 'nullable|in:all,new,local']);
        $directory = app(PublicDiscovery::class)->makerDirectory(trim($filters['q'] ?? ''), $filters['view'] ?? 'all', $identity);

        return response()->view('marketplace.makers', [
            ...$directory,
            'identity' => $identity,
            'followedMakers' => $identity ? DB::table('marketplace_maker_follows')->where('identity_id', $identity->id)->pluck('maker_id')->flip() : collect(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function editorialProduct(string $makerSlug, string $productSlug, Request $request, EditorialShopCatalog $catalog, \App\Services\Marketplace\MakerProfile $profile, MarketplaceAccess $access, CustomerFavorites $favorites)
    {
        $maker = Maker::where('status', 'approved')->where('slug', $makerSlug)->firstOrFail();
        $goods = $catalog->items()->where('maker_slug', $makerSlug);
        $item = $goods->firstWhere('slug', $productSlug);
        abort_unless($item, 404);
        $item['stock_status'] = app(\App\Services\Marketplace\ShopifyLocationStock::class)->editorialStatus($maker, $item);
        if (in_array($item['stock_status'], ['unknown', 'sold_out'], true)) {
            $item['checkout_url'] = null;
        }

        $identity = $access->identity($request);

        // Only the approved studio binding can replace a second product page.
        // Hosted checkout, quotes and ordinary variants retain their own selectors.
        $studioListing = isset($item['checkout_url']) && $item['stock_status'] === 'available'
            ? app(\App\Services\Marketplace\ShopifyLocationStock::class)->studioListing($maker, $item) : null;
        $pickup = null;
        $inviteOnly = false;
        if ($studioListing && $item['checkout_url'] === route('marketplace.public.product', $studioListing->slug)) {
            $item['checkout_url'] = null;
            $inviteOnly = ! app(MarketplacePilotAccess::class)->canShop($identity, $studioListing);
            if (! $inviteOnly && $studioListing->status === 'approved' && $studioListing->price_cents === $item['price_cents']
                && app(\App\Services\Marketplace\ExternalOrderStores::class)->available($studioListing)
                && app(\App\Services\Marketplace\SellerLaunch::class)->allowed($studioListing, 'pickup')) {
                $locations = $this->pickupLocations($studioListing);
                if ($locations->count() === 1) {
                    $pickup = ['listing' => $studioListing, 'identity' => $identity, 'locations' => $locations,
                        'canPurchase' => true, 'canShip' => false, 'eventChoices' => [],
                        'prepDays' => \App\Services\Marketplace\MakerShippingSetup::prepDays($studioListing)];
                }
            }
        }

        // A sold-out product can still have reviews. Only use the operator's exact catalog binding.
        $reviewListing = config('marketplace.product_reviews')
            ? ($studioListing ?? app(\App\Services\Marketplace\ShopifyLocationStock::class)->studioListing($maker, $item))
            : null;

        return response()->view('marketplace.editorial-product', [
            'pickup' => $pickup, 'inviteOnly' => $inviteOnly,
            ...app(\App\Services\Marketplace\ProductReviews::class)->forProduct($reviewListing, $identity),
            'studio' => app(\App\Services\Marketplace\StudioPickup::class)->forProduct($maker, $item),
            'shopIdentity' => $identity, 'savedReferralIds' => $favorites->savedReferralIds($identity), 'referralSource' => 'product',
            'item' => $item, 'maker' => $maker, 'markets' => $profile->markets($maker),
            'people' => $profile->linkedProfiles($maker, $identity), 'related' => $goods->where('slug', '!=', $productSlug)->take(4),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function product(string $slug, Request $request, MarketplaceAccess $access, CustomerFavorites $favorites)
    {
        $listing = $this->listings()->where('slug', $slug)->firstOrFail();
        $identity = $access->identity($request);
        $preferences = $identity ? $favorites->productPreferences($identity, $listing) : collect();

        $storeAvailable = app(\App\Services\Marketplace\ExternalOrderStores::class)->available($listing);
        $studio = app(\App\Services\Marketplace\ShopifyLocationStock::class)->studioLevels($listing);
        $squarespace = \App\Services\Marketplace\SquarespaceStock::levels($listing);
        $stock = $squarespace === null ? ($studio === null ? $listing->stock_quantity : array_sum($studio)) : max($squarespace ?: [0]);
        $canPurchase = $storeAvailable && $stock > 0 && app(\App\Services\Marketplace\MarketplaceRates::class)->accepted($listing)
            && app(\App\Services\Marketplace\MarketplaceCheckout::class)->blockers() === [];
        $launch = app(\App\Services\Marketplace\SellerLaunch::class);
        $canShip = $listing->shipping && $launch->allowed($listing, 'shipping');
        $canPickup = $launch->allowed($listing, 'pickup');
        $eventChoices = $storeAvailable && $canPickup ? app(\App\Services\Marketplace\EventPickupOffers::class)->productChoices($listing, $identity) : [];
        $people = app(\App\Services\Marketplace\MakerProfile::class)->linkedProfiles($listing->maker, $identity);

        $inviteOnly = $studio !== null && $canPurchase && ! app(MarketplacePilotAccess::class)->canShop($identity, $listing);

        return response()->view('marketplace.product', ['prepDays' => \App\Services\Marketplace\MakerShippingSetup::prepDays($listing), ...compact('listing', 'identity', 'preferences', 'eventChoices', 'people', 'canPurchase', 'canShip', 'inviteOnly'),
            'publicOptions' => $listing->variant_family_id ? Listing::publiclyVisible()
                ->where('maker_id', $listing->maker_id)->where('variant_family_id', $listing->variant_family_id)
                ->orderBy('id')->get(['id', 'variant_label', 'slug', 'price_cents']) : collect(),
            ...app(\App\Services\Marketplace\ProductReviews::class)->forProduct($listing, $identity),
            'markets' => app(\App\Services\Marketplace\MakerProfile::class)->markets($listing->maker),
            'locations' => $canPickup ? $this->pickupLocations($listing) : collect(),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function pickupLocations(Listing $listing): \Illuminate\Support\Collection
    {
        return PickupLocation::query()->whereIn('id', $listing->pickup_location_ids ?? [])
            ->whereNotIn('id', \App\Models\Marketplace\Market::select('pickup_location_id')->whereNotNull('pickup_location_id'))
            ->where('active', true)->get()
            ->filter(fn ($location) => app(\App\Services\Marketplace\MarketplaceMarkets::class)->pickupAvailable($listing->maker, $location->id, $listing->id));
    }

    public function maker(string $slug, Request $request, MarketplaceAccess $access, \App\Services\Marketplace\MakerProfile $profile)
    {
        $maker = Maker::query()->where('slug', $slug)->where('status', 'approved')->firstOrFail();

        $section = $request->validate(['section' => 'sometimes|in:overview,products,markets'])['section'] ?? 'overview';
        $markets = $profile->markets($maker, $section === 'markets');
        $viewer = $access->identity($request);
        $people = $profile->linkedProfiles($maker, $viewer);
        $businesses = $profile->businesses($maker);
        $makers = [$maker->id, ...$businesses->pluck('id')->all()];
        $bio = $profile->biography($maker);
        $listings = $this->listings()->whereIn('maker_id', $makers)->onePerProduct()->latest('id')->paginate(12)->appends(['section' => 'products'])->fragment('maker-goods');
        $storeGoods = $listings->currentPage() === 1
            ? app(EditorialShopCatalog::class)->items()->whereIn('maker_slug', [$maker->slug, ...$businesses->pluck('slug')->all()])
            : collect();
        $channelArt = $maker->channelArt();
        // Render only public profile content without mutating the owner's session.
        $visitor = $request->boolean('visitor');
        $identity = $visitor ? null : $viewer;
        $videos = MakerVideo::published()->withoutBlockedShops($identity)
            ->whereIn('maker_id', $makers)->with('maker')->orderByDesc('publish_at')->limit(6)->get();
        if ($visitor) {
            $listings->appends(['visitor' => 1]);
        }
        $posts = \App\Models\Marketplace\CommunityEntry::forFeed($identity)->where('maker_id', $maker->id)
            ->whereNull('parent_id')->orderByDesc('published_at')->orderByDesc('id')->limit(3)->get();
        $isFollowing = $identity && DB::table('marketplace_maker_follows')->where(['maker_id' => $maker->id, 'identity_id' => $identity->id])->exists();
        $topEight = $identity ? CustomerTopEight::find($identity->id) : null;
        $inTopEight = in_array($maker->id, $topEight?->maker_ids ?? [], true);
        $sharedTopEight = $topEight?->share_key !== null;
        $profileTopEight = $identity && app(CustomerFavorites::class)->onProfile($identity, $topEight);

        $storeProducts = app(StoreProductCards::class)->paginate(
            ChannelVariant::publiclyVisible()->whereIn('maker_id', $makers), $request->integer('store_variant')
        );

        $everbranchCollection = $section === 'markets' ? null : app(\App\Services\Marketplace\EverbranchShopCollection::class)->shared($maker);

        $response = response()->view('marketplace.maker', [
            'hasMakerPlus' => app(MakerPlusAccess::class)->active($maker->id),
            'supporters' => $section === 'overview' ? app(\App\Services\Marketplace\MakerSupporters::class)->publicSupporters($maker, $viewer) : collect(),
            ...compact('visitor', 'everbranchCollection', 'maker', 'identity', 'isFollowing', 'inTopEight', 'sharedTopEight', 'profileTopEight', 'businesses', 'bio', 'markets', 'people', 'posts', 'videos', 'channelArt', 'listings', 'storeGoods', 'storeProducts', 'section'), 'shopIdentity' => $identity, 'savedReferralIds' => app(CustomerFavorites::class)->savedReferralIds($identity), 'referralSource' => 'profile', 'liveShows' => app(\App\Services\Marketplace\MakerLiveStream::class)->visible($maker->id)])->header('Cache-Control', 'private, no-store');
        app(ShopViews::class)->record($maker, $request, $viewer);

        return $response;
    }

    public function follow(Request $request, string $slug, MarketplaceAccess $access)
    {
        $maker = Maker::where('status', 'approved')->where('slug', $slug)->firstOrFail();
        $identity = $access->identity($request);
        abort_unless($identity, 403);
        $context = $request->validate(['following' => 'required|boolean', 'feed' => 'sometimes|in:all,following',
            'posts' => 'sometimes|integer|min:1', 'post_anchor' => ['sometimes', 'regex:/^(?:post-(?:maker|video|listing)|community)-[0-9]+$/D'],
            'after' => ['sometimes', 'regex:/^[A-Za-z0-9_-]{1,250}$/D'],
            'directory' => 'sometimes|array:view,q,page', 'directory.view' => 'nullable|in:all,new,local',
            'directory.q' => 'nullable|string|max:100', 'directory.page' => 'nullable|integer|min:1']);
        if ($request->boolean('following')) {
            abort_if(app(MakerCommunity::class)->blockedShops($identity)->where('maker_id', $maker->id)->exists(), 404);
            app(MakerFollows::class)->follow($identity, $maker);
        } else {
            app(MakerFollows::class)->unfollow($identity, $maker);
        }

        if ($request->expectsJson()) {
            return response()->json(['selected' => $request->boolean('following')])
                ->header('X-Maker-Followers', (string) (app(MakerFollows::class)->counts([$maker->id])[$maker->id] ?? 0))
                ->header('Cache-Control', 'private, no-store');
        }

        if (isset($context['directory'])) {
            $directory = $context['directory'];

            return redirect()->route('marketplace.public.makers', array_filter([
                'view' => ($directory['view'] ?? 'all') !== 'all' ? $directory['view'] : null,
                'q' => trim($directory['q'] ?? ''),
                'page' => ($directory['page'] ?? 1) > 1 ? $directory['page'] : null,
            ], fn ($value) => $value !== null && $value !== ''))->withFragment('maker-'.$maker->id);
        }

        if (isset($context['feed'])) {
            $params = array_filter(['feed' => $context['feed'] === 'following' ? 'following' : null, 'posts' => $context['posts'] ?? null,
                'after' => $context['feed'] === 'following' ? ($context['after'] ?? null) : null]);
            $fragment = $context['feed'] === 'following' && ! $request->boolean('following') ? 'feed' : ($context['post_anchor'] ?? 'feed');

            return redirect()->to(route('marketplace.public.stories', $params).'#'.$fragment);
        }

        return redirect()->route('marketplace.public.maker', $maker->slug);
    }

    public function cart(Request $request, MarketplaceCheckout $checkout)
    {
        $groups = $checkout->groups($request);
        $delivery = app(\App\Services\Marketplace\BagDelivery::class)->choices($request, $groups);
        $fedex = app(\App\Services\Marketplace\MarketplaceFedEx::class);
        $rated = $fedex->required();
        $quote = $rated ? $fedex->current($request, $groups['shipping']['lines'] ?? []) : null;
        $settings = app(MarketplaceAccess::class)->settings()->readiness ?? [];
        $checkoutReady = $checkout->blockers() === [];
        $native = config('marketplace.checkout_provider') === 'everbranch';
        $holds = $checkout->cardHolds($request)->orderBy('id')->get()->keyBy('group_key');
        $shopGroups = app(HostedShopBag::class)->groups($request);
        $buyer = app(MarketplaceAccess::class)->identity($request);
        $returningShopper = ! $groups && ! $shopGroups ? $buyer : null;
        $prices = [];
        $pilot = app(MarketplacePilotAccess::class);
        if ($native && $checkoutReady) {
            foreach ($groups as $key => $group) {
                if (! isset($holds[$key]) && ! isset($delivery['blocked'][$key])) {
                    if ($issue = $pilot->bagIssue($request, $key, array_column($group['lines'], 'listing'))) {
                        $delivery['pilot_issue'][$key] = $issue;

                        continue;
                    }
                    $prices[$key] = app(MarketplaceNativeCheckout::class)->bagPrices($group, $settings, $rated);
                }
            }
        }

        return response()->view('marketplace.cart', [
            ...compact('groups', 'shopGroups', 'delivery', 'quote', 'rated', 'holds', 'prices', 'checkoutReady'),
            'freeShipping' => ! empty($settings['free_shipping_promotion']),
            'addressHint' => $rated && ! $quote && isset($prices['shipping']) ? $fedex->addressHint($request) : null,
            'shopPayReady' => $native && app(\App\Services\Marketplace\MarketplaceWallet::class)->ready(),
            'paypalReady' => $native && $checkoutReady && app(\App\Services\Marketplace\MarketplacePayPal::class)->ready(),
            'repeatOwner' => config('marketplace.shop_again') && $buyer ? ShopAgain::draftOwner($buyer) : null,
            'returningShopper' => $returningShopper !== null,
            'savedFinds' => $returningShopper ? app(CustomerFavorites::class)->forEmptyBag($returningShopper) : collect(),
            'recentMaker' => $returningShopper ? app(CustomerOrders::class)->recentFulfilledMaker($returningShopper) : null,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function shipping(Request $request, MarketplaceCheckout $checkout, \App\Services\Marketplace\MarketplaceFedEx $fedex)
    {
        $checkout->requireEditable($request, 'shipping');
        $entries = $checkout->groups($request)['shipping']['lines'] ?? [];
        abort_unless($entries && count($entries) <= 90 && $fedex->required() && ! $checkout->blockers(), 422);
        app(MarketplacePilotAccess::class)->guardBag($request, 'shipping', array_column($entries, 'listing'));
        foreach ($entries as $entry) {
            $listing = $entry['listing'];
            abort_unless($listing->status === 'approved' && $listing->maker->status === 'approved'
                && app(\App\Services\Marketplace\MarketplaceRates::class)->accepted($listing), 422);
            app(\App\Services\Marketplace\SellerLaunch::class)->guard($listing, 'shipping');
        }
        $fedex->quote($request, $entries);

        return redirect('/cart#shipping');
    }

    public function add(Request $request, MarketplaceCheckout $checkout)
    {
        $data = $request->validate(['listing_id' => 'required|integer', 'quantity' => 'required|integer|min:1|max:99', 'group' => 'required|string|max:80', 'addition' => 'sometimes|uuid']);
        $key = $data['addition'] ?? null;
        $recent = $request->session()->get('marketplace_bag_additions', []);
        if ($key && in_array($key, $recent, true)) {
            return redirect('/cart');
        }
        $checkout->add($request, Listing::query()->findOrFail($data['listing_id']), $data['quantity'], $data['group']);
        if ($key) {
            $request->session()->put('marketplace_bag_additions', array_slice([...$recent, $key], -20));
        }

        $request->attributes->set('marketplace_bag_added', true);

        return redirect('/cart')->with('status', 'Added to your bag.');
    }

    public function delivery(Request $request, MarketplaceCheckout $checkout, \App\Services\Marketplace\BagDelivery $delivery)
    {
        $delivery->change($request, $checkout);

        return redirect('/cart')->with('status', 'Delivery updated.');
    }

    public function quantity(Request $request, MarketplaceCheckout $checkout, \App\Services\Marketplace\BagDelivery $delivery)
    {
        $data = $request->validate([
            'key' => 'required|string|max:120',
            'previous' => 'required|integer|between:1,99',
            'quantity' => 'required|integer|between:1,99',
        ]);
        $delivery->quantity($request, $checkout, $data['key'], (int) $data['previous'], (int) $data['quantity']);

        return redirect('/cart');
    }

    public function remove(Request $request, MarketplaceCheckout $checkout)
    {
        $data = $request->validate(['key' => 'required|string|max:120']);
        $checkout->cleanPaidGroups($request);
        $cart = $request->session()->get('marketplace_cart', []);
        if (isset($cart[$data['key']])) {
            $checkout->requireEditable($request, $cart[$data['key']]['group']);
        }
        unset($cart[$data['key']]);
        $request->session()->put('marketplace_cart', $cart);

        return redirect('/cart');
    }

    public function checkout(Request $request, MarketplaceCheckout $checkout)
    {
        $data = $request->validate(['group' => 'required|string|max:80', 'uuid' => 'required|uuid', 'payment_method' => 'nullable|in:card,shop_pay,paypal']);
        $attempt = $checkout->begin($request, $data['group'], $data['uuid']);

        return redirect()->away($attempt->provider_cart['url']);
    }

    public function closeCheckout(Request $request, string $uuid, MarketplaceCheckout $checkout, MarketplaceNativeCheckout $native)
    {
        $attempt = Checkout::where('uuid', $uuid)->where('session_hash', $checkout->owner($request))
            ->where('provider', 'stripe')->firstOrFail();
        abort_if($attempt->identity_id && $attempt->identity_id !== app(MarketplaceAccess::class)->identity($request)?->id, 404);
        if ($attempt->status === 'ready') {
            $native->closeSession($attempt);
            $attempt->refresh();
        }
        if ($attempt->status === 'paid') {
            return redirect()->route('marketplace.public.checkout.status', $uuid);
        }
        if (! in_array($attempt->status, ['expired', 'cancelled'], true)) {
            return redirect('/cart')->withErrors(['checkout' => 'We’re still checking this payment. Check again shortly.']);
        }
        app(\App\Services\Marketplace\MarketplaceFedEx::class)->retireQuote($request, $attempt);

        return redirect('/cart')->with('status', 'Checkout closed. You can edit your bag.');
    }

    public function progress(Request $request, string $uuid, MarketplaceCheckout $checkout)
    {
        $attempt = Checkout::query()->where('uuid', $uuid)->where('session_hash', $checkout->owner($request))->firstOrFail();
        $viewer = app(MarketplaceAccess::class)->identity($request);
        abort_if($attempt->identity_id && (int) $attempt->identity_id !== $viewer?->id, 404);
        $paymentChoice = \App\Services\Marketplace\MarketplaceCardWindow::paymentChoice($attempt, $request->query('payment'));
        if ($attempt->snapshot['manual_card'] ?? false) {
            if ($attempt->status === 'cancelled') {
                app(\App\Services\Marketplace\MarketplaceFedEx::class)->retireQuote($request, $attempt);
            }
            if ($request->has('payment_intent_client_secret')) {
                return redirect()->route('marketplace.public.checkout.status', [$uuid, 'payment' => $paymentChoice, 'returned' => 1])
                    ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
            }
        }
        $checking = \App\Services\Marketplace\MarketplaceCardWindow::checking($attempt);
        $paused = ! $checking && $attempt->status === 'card_ready' && ! app(MarketplacePilotAccess::class)->canOffer($attempt);
        if ($request->wantsJson()) {
            $finished = in_array($attempt->status, ['expired', 'cancelled'], true)
                || ($attempt->status === 'paid' && $attempt->order()->exists());

            $status = compact('finished');
            if ($attempt->snapshot['manual_card'] ?? false) {
                $status['card_state'] = $checking ? 'checking' : ($paused ? 'paused' : $attempt->status);
            }

            return response()->json($status)
                ->header('Cache-Control', 'private, no-store');
        }

        $attempt->load('order.lines');
        $choices = null;
        $canViewOrder = false;
        $remaining = 0;
        if ($attempt->status === 'paid' && $attempt->order) {
            $remaining = count($checkout->groups($request)) + count(app(HostedShopBag::class)->groups($request));
            $canViewOrder = $viewer && Order::forBuyer($viewer)->whereKey($attempt->order->id)->exists();
            if ($canViewOrder && $viewer->id === (int) $attempt->order->identity_id) {
                $choices = app(MarketConnections::class)->choices($viewer, $attempt->order);
            }
        }

        $makerNames = [];
        if (($attempt->snapshot['manual_card'] ?? false) && ! in_array($attempt->status, ['paid', 'cancelled', 'expired'], true)) {
            $makerNames = Maker::where('status', 'approved')
                ->whereIn('id', array_column($attempt->snapshot['lines'] ?? [], 'maker_id'))
                ->pluck('name', 'id')->all();
        }

        $customerSession = null;
        $withoutSavedCards = $paymentChoice === 'one-time';
        if ($attempt->identity_id && $attempt->status === 'card_ready' && ! $checking && ! $paused
            && $attempt->expires_at->isFuture() && ! $request->has('returned') && ! $request->prefetch() && ! $request->isMethod('HEAD')) {
            // This only remembers the form choice. The original browser, buyer and hold are still required.
            $choicesByHold = array_filter($request->session()->get('marketplace_one_time', []), fn ($until) => $until > now()->timestamp);
            if ($withoutSavedCards) {
                $choicesByHold[$attempt->uuid] = $attempt->expires_at->timestamp;
            } else {
                unset($choicesByHold[$attempt->uuid]);
            }
            $request->session()->put('marketplace_one_time', $choicesByHold);
        }
        if (! $withoutSavedCards && ! $checking && ! $paused && ! $request->has('returned') && $attempt->status === 'card_ready'
            && isset($attempt->provider_cart['stripe_customer']) && $attempt->expires_at->isFuture()) {
            $customerSession = app(\App\Services\Marketplace\MarketplaceSavedCards::class)
                ->session($attempt, $viewer);
            $attempt->refresh();
            $checking = \App\Services\Marketplace\MarketplaceCardWindow::checking($attempt);
            $paused = ! $checking && $attempt->status === 'card_ready' && ! app(MarketplacePilotAccess::class)->canOffer($attempt);
        }

        return response()->view('marketplace.checkout-status', compact('customerSession', 'withoutSavedCards', 'attempt', 'choices', 'remaining', 'canViewOrder', 'paused', 'checking', 'makerNames', 'viewer'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function shopifyVideoChoice(Request $request)
    {
        $choice = $request->validate(['choice' => 'required|in:allow,decline']);
        ShopifyVideoAttribution::choose($request, $choice['choice'] === 'allow');

        return redirect()->to(route('marketplace.public.policy', 'privacy').'#shopify-video', 303);
    }

    public function policy(Request $request, string $type)
    {
        $titles = ['shipping' => 'Shipping & pickup', 'return' => 'Returns', 'privacy' => 'Privacy Policy', 'terms' => 'Terms of Service'];
        abort_unless(isset($titles[$type]), 404);
        $settings = Setting::find(1);

        return response()->view('marketplace.policy', [
            'videoAttribution' => $type === 'privacy' && ShopifyVideoAttribution::allowed($request),
            'type' => $type, 'title' => $titles[$type], 'body' => $type === 'terms' ? null : $settings?->getAttribute($type.'_policy'),
            'supportEmail' => $settings?->support_email,
        ])->header('Cache-Control', 'private, no-store');
    }

    private function listings()
    {
        return Listing::publiclyVisible()->with('maker');
    }
}
