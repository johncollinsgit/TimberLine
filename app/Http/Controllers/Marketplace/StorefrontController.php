<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\PickupLocation;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceCheckout;
use App\Services\Marketplace\MarketplaceFeed;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StorefrontController extends Controller
{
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
        $posts = $feed->page($identity, $following);
        $followedMakers = $identity ? DB::table('marketplace_maker_follows')
            ->where('identity_id', $identity->id)->whereIn('maker_id', $posts->pluck('maker.id'))
            ->pluck('maker_id')->flip() : collect();
        $makers = Maker::query()->where('status', 'approved')->orderBy('name')->orderBy('id')->limit(4)->get();

        return view('marketplace.home', compact('posts', 'following', 'identity', 'followedMakers', 'makers'));
    }

    public function shop(Request $request)
    {
        $filters = $request->validate(['q' => 'nullable|string|max:100', 'category' => 'nullable|string|max:80', 'delivery' => 'nullable|in:shipping,pickup', 'city' => 'nullable|string|max:100']);
        $query = $this->listings();
        if ($search = $filters['q'] ?? null) {
            $query->where(fn ($q) => $q->where('title', 'like', '%'.$search.'%')->orWhere('description', 'like', '%'.$search.'%')->orWhereHas('maker', fn ($m) => $m->where('name', 'like', '%'.$search.'%')));
        }
        if ($category = $filters['category'] ?? null) {
            $query->where('category', $category);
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

        return view('marketplace.shop', [
            'listings' => $query->latest('id')->paginate(12)->appends($filters),
            'channelVariants' => ChannelVariant::publiclyVisible()->with('maker')
                ->when($search, fn ($q) => $q->where(fn ($sub) => $sub->where('title', 'like', '%'.$search.'%')->orWhereHas('maker', fn ($m) => $m->where('name', 'like', '%'.$search.'%'))))
                ->when($city, fn ($q) => $q->whereHas('maker', fn ($m) => $m->where('city', $city)))
                ->when($category || filled($filters['delivery'] ?? null), fn ($q) => $q->whereRaw('1 = 0'))
                ->orderBy('title')->orderBy('id')->paginate(12, ['*'], 'store_page')->withQueryString(),
            'categories' => $this->listings()->distinct()->orderBy('category')->pluck('category'),
            'cities' => Maker::query()->where('status', 'approved')->distinct()->orderBy('city')->pluck('city'),
            'filters' => $filters,
        ]);
    }

    public function makers()
    {
        return view('marketplace.makers', [
            'makers' => Maker::query()->where('status', 'approved')->orderBy('name')->orderBy('id')->paginate(8),
        ]);
    }

    public function product(string $slug)
    {
        $listing = $this->listings()->where('slug', $slug)->firstOrFail();

        return view('marketplace.product', ['listing' => $listing, 'locations' => PickupLocation::query()->whereIn('id', $listing->pickup_location_ids ?? [])->where('active', true)->get()->filter(fn ($location) => app(\App\Services\Marketplace\MarketplaceMarkets::class)->pickupAvailable($listing->maker, $location->id))]);
    }

    public function maker(string $slug, Request $request, MarketplaceAccess $access)
    {
        $maker = Maker::query()->where('slug', $slug)->where('status', 'approved')->firstOrFail();

        $markets = \App\Models\Marketplace\Market::where('status', 'published')->where('ends_at', '>=', now())
            ->whereHas('makers', fn ($q) => $q->where('marketplace_makers.id', $maker->id)->where('marketplace_market_makers.status', 'approved'))
            ->orderBy('starts_at')->limit(6)->get();
        $videos = MakerVideo::published()->where('maker_id', $maker->id)->orderByDesc('publish_at')->limit(6)->get();
        $channelArt = $maker->channelArt();
        $identity = $access->identity($request);
        $isFollowing = $identity && DB::table('marketplace_maker_follows')->where(['maker_id' => $maker->id, 'identity_id' => $identity->id])->exists();

        return view('marketplace.maker', [...compact('maker', 'identity', 'isFollowing'), 'markets' => $markets, 'videos' => $videos, 'liveShows' => app(\App\Services\Marketplace\MakerLiveStream::class)->visible($maker->id), 'channelArt' => $channelArt, 'listings' => $this->listings()->where('maker_id', $maker->id)->get(),
            'channelVariants' => ChannelVariant::publiclyVisible()->with('maker')->where('maker_id', $maker->id)->orderBy('title')->orderBy('id')->paginate(12, ['*'], 'store_page')]);
    }

    public function follow(Request $request, string $slug, MarketplaceAccess $access)
    {
        $maker = Maker::where('status', 'approved')->where('slug', $slug)->firstOrFail();
        $identity = $access->identity($request);
        abort_unless($identity, 403);
        $context = $request->validate(['following' => 'required|boolean', 'feed' => 'sometimes|in:all,following', 'posts' => 'sometimes|integer|min:1', 'post_anchor' => ['sometimes', 'regex:/^post-(maker|video|listing)-[0-9]+$/D']]);
        $pair = ['identity_id' => $identity->id, 'maker_id' => $maker->id];
        if ($request->boolean('following')) {
            DB::table('marketplace_maker_follows')->insertOrIgnore($pair);
        } else {
            DB::table('marketplace_maker_follows')->where($pair)->delete();
        }

        if (isset($context['feed'])) {
            $params = array_filter(['feed' => $context['feed'] === 'following' ? 'following' : null, 'posts' => $context['posts'] ?? null]);
            $fragment = $context['feed'] === 'following' && ! $request->boolean('following') ? 'feed' : ($context['post_anchor'] ?? 'feed');

            return redirect()->to(route('marketplace.public.home', $params).'#'.$fragment);
        }

        return redirect()->route('marketplace.public.maker', $maker->slug);
    }

    public function cart(Request $request, MarketplaceCheckout $checkout)
    {
        return view('marketplace.cart', ['groups' => $checkout->groups($request), 'shopPayReady' => config('marketplace.checkout_provider') === 'everbranch' && app(\App\Services\Marketplace\MarketplaceWallet::class)->ready(), 'checkoutReady' => $checkout->blockers() === []]);
    }

    public function add(Request $request, MarketplaceCheckout $checkout)
    {
        $data = $request->validate(['listing_id' => 'required|integer', 'quantity' => 'required|integer|min:1|max:99', 'group' => 'required|string|max:80']);
        $checkout->add($request, Listing::query()->findOrFail($data['listing_id']), $data['quantity'], $data['group']);

        return redirect('/cart')->with('status', 'Added to your bag.');
    }

    public function remove(Request $request)
    {
        $data = $request->validate(['key' => 'required|string|max:120']);
        $cart = $request->session()->get('marketplace_cart', []);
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

    public function progress(Request $request, string $uuid, MarketplaceCheckout $checkout)
    {
        $attempt = Checkout::query()->where('uuid', $uuid)->where('session_hash', $checkout->owner($request))->with('order.lines')->firstOrFail();
        $checkout->cleanPaidGroups($request);

        return view('marketplace.checkout-status', ['attempt' => $attempt]);
    }

    public function policy(string $type, MarketplaceAccess $access)
    {
        abort_unless(in_array($type, ['shipping', 'return', 'privacy'], true), 404);

        return view('marketplace.policy', ['title' => ucfirst($type === 'return' ? 'Returns' : $type), 'body' => $access->settings()->getAttribute($type.'_policy'), 'supportEmail' => $access->settings()->support_email]);
    }

    private function listings()
    {
        return Listing::query()->with('maker')->where('status', 'approved')->whereHas('maker', fn ($q) => $q->where('status', 'approved'));
    }
}
