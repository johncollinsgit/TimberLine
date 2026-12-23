<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\CustomerTopEight;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Services\Marketplace\CustomerFavorites;
use App\Services\Marketplace\EditorialShopCatalog;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MemberSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

class CustomerFavoritesController extends Controller
{
    public function __construct(private MarketplaceAccess $access, private CustomerFavorites $favorites) {}

    public function index(Request $request)
    {
        $requested = match ($request->query('view')) {
            'saved', 'liked', 'makers' => $request->query('view'),
            default => null,
        };
        $identity = $this->access->identity($request);
        if (! $identity) {
            return MemberSession::orderSignIn($requested ? 'favorites-'.$requested : 'favorites');
        }
        $list = CustomerTopEight::find($identity->id);
        $savedReferralIds = $this->favorites->savedReferralIds($identity);
        $referrals = $savedReferralIds->isEmpty() ? collect() : app(EditorialShopCatalog::class)->items()->keyBy('preference_id');

        $makers = $this->favorites->makers($list);
        $saved = $this->favorites->products($identity, 'saved');
        $liked = $this->favorites->products($identity, 'liked');
        $aliases = $this->favorites->savedTagSelections($identity);
        $selections = $this->favorites->savedSelections($identity, $aliases)->orderBy('title')->paginate(8, ['*'], 'selections')->withQueryString();
        $taggedProducts = $this->favorites->savedTags($identity)->whereNotIn('id', $aliases->keys())->latest('id')->paginate(8, ['*'], 'tags')->withQueryString();
        $savedReferrals = $savedReferralIds->map(fn (int $id) => $referrals->get($id))->filter()->values();
        $unavailable = $this->favorites->unavailableSaves($identity, $savedReferrals->pluck('preference_id'));
        $savedCount = $saved->total() + $selections->total() + $taggedProducts->total() + $savedReferrals->count() + $unavailable->total();
        $view = $requested ?? ($savedCount ? 'saved' : ($liked->total() ? 'liked' : ($makers->isNotEmpty() ? 'makers' : 'saved')));

        return response()->view('marketplace.customer-favorites', [
            ...compact('view', 'makers', 'saved', 'liked', 'savedCount', 'selections', 'taggedProducts', 'savedReferrals', 'unavailable'),
            'shareKey' => $list?->share_key,
            'shopIdentity' => $identity,
            'savedReferralIds' => $savedReferralIds,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function removeSave(Request $request, string $kind, int $id)
    {
        $identity = $this->access->identity($request);
        abort_unless($identity, 403);
        $this->favorites->removeSave($identity, $kind, $id);

        return to_route('marketplace.public.account.favorites', ['view' => 'saved'], 303)->withFragment('saved-products');
    }

    public function preference(Request $request, string $slug, string $kind)
    {
        $identity = $this->access->identity($request);
        abort_unless($identity, 403);
        $request->validate(['selected' => 'required|boolean', 'from' => 'sometimes|in:favorites,home', 'find' => 'nullable|string|max:100',
            'home_turn' => 'sometimes|integer|between:0,999999999']);
        $listing = Listing::publiclyVisible()->where('slug', $slug)->firstOrFail();
        $this->favorites->setPreference($identity, $listing, $kind, $request->boolean('selected'));
        if ($request->expectsJson()) {
            return response()->json(['selected' => $request->boolean('selected')])->header('Cache-Control', 'private, no-store');
        }

        if ($request->input('from') === 'home') {
            $this->rememberHomeTurn($request);

            return redirect()->route('marketplace.public.home', ['find' => $request->input('find')])->withFragment('home-listing-'.$listing->id);
        }

        return $request->input('from') === 'favorites'
            ? $this->returnToList($request, $kind)
            : redirect()->route('marketplace.public.product', $slug);
    }

    private function rememberHomeTurn(Request $request): void
    {
        if (! $request->filled('find')) {
            $turn = $request->has('home_turn') ? $request->integer('home_turn') : $request->session()->get('marketplace_home_turn');
            $request->session()->flash('marketplace_saved_home_turn', $turn);
        }
    }

    public function referral(Request $request, EditorialShopCatalog $catalog, string $makerSlug, string $productSlug)
    {
        $identity = $this->access->identity($request);
        abort_unless($identity, 403);
        $data = $request->validate([
            'selected' => 'required|boolean', 'from' => 'required|in:shop,product,favorites,profile,home', 'find' => 'nullable|string|max:100',
            'home_turn' => 'sometimes|integer|between:0,999999999',
            'profile_slug' => 'required_if:from,profile|alpha_dash|max:160', 'profile_section' => 'required_if:from,profile|in:overview,products',
            'category_slug' => 'nullable|alpha_dash|max:100', 'filters' => 'sometimes|array:q,city,delivery,budget,category,page',
            'filters.q' => 'nullable|string|max:100', 'filters.city' => 'nullable|string|max:100', 'filters.category' => 'nullable|string|max:80',
            'filters.delivery' => 'nullable|in:shipping,pickup', 'filters.budget' => 'nullable|in:25,50,100', 'filters.page' => 'nullable|integer|min:1',
        ]);
        $item = $catalog->items()->firstWhere('id', $makerSlug.'/'.$productSlug);
        abort_unless(is_int($item['preference_id'] ?? null) && $item['preference_id'] > 0, 404);
        $this->favorites->saveReferral($identity, $item['preference_id'], $request->boolean('selected'));

        if ($data['from'] === 'home') {
            $this->rememberHomeTurn($request);

            return redirect()->route('marketplace.public.home', ['find' => $data['find'] ?? null])->withFragment('shop-good-'.$item['preference_id']);
        }
        if ($data['from'] === 'favorites') {
            return redirect()->route('marketplace.public.account.favorites')->withFragment('saved-products');
        }
        if ($data['from'] === 'profile') {
            return redirect()->route('marketplace.public.maker', ['slug' => $data['profile_slug'], 'section' => $data['profile_section']])
                ->withFragment('shop-good-'.$item['preference_id']);
        }
        if ($data['from'] === 'product') {
            return Route::has('marketplace.public.shop.good')
                ? redirect()->route('marketplace.public.shop.good', [$makerSlug, $productSlug])
                : redirect()->route('marketplace.public.maker', $makerSlug);
        }
        $filters = $data['filters'] ?? [];
        $browse = filled($data['category_slug'] ?? null)
            ? redirect()->route('marketplace.public.shop.category', ['categorySlug' => $data['category_slug'], ...$filters])
            : redirect()->route('marketplace.public.shop', $filters);

        return $browse->withFragment('shop-good-'.$item['preference_id']);
    }

    public function maker(Request $request, string $slug)
    {
        $identity = $this->access->identity($request);
        abort_unless($identity, 403);
        $data = $request->validate([
            'action' => 'required|in:add,remove,rank',
            'shared' => 'sometimes|boolean',
            'position' => 'required_if:action,rank|integer|between:1,8',
            'from' => 'sometimes|in:favorites',
        ]);
        $maker = Maker::where('status', 'approved')->where('slug', $slug)->firstOrFail();
        $this->favorites->changeMaker($identity, $maker, $data['action'], isset($data['position']) ? (int) $data['position'] : null, $request->boolean('shared'));

        return $request->input('from') === 'favorites'
            ? $this->returnToList($request, 'makers')
            : redirect()->route('marketplace.public.maker', $slug);
    }

    public function share(Request $request)
    {
        $identity = $this->access->identity($request);
        abort_unless($identity, 403);
        $request->validate(['enabled' => 'required|boolean']);
        $this->favorites->share($identity, $request->boolean('enabled'));

        return $this->returnToList($request, 'makers');
    }

    private function returnToList(Request $request, string $view)
    {
        return redirect()->route('marketplace.public.account.favorites', $request->input('view') === $view ? ['view' => $view] : []);
    }

    public function shared(string $key)
    {
        $list = CustomerTopEight::where('share_key', $key)->whereIn('identity_id', Identity::select('id')->where('active', true))->firstOrFail();
        $makers = $this->favorites->makers($list);
        abort_if($makers->isEmpty(), 404);

        return response()->view('marketplace.shared-top-eight', compact('makers'))
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex');
    }
}
