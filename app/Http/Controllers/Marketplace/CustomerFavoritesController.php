<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\CustomerTopEight;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Services\Marketplace\CustomerFavorites;
use App\Services\Marketplace\MarketplaceAccess;
use Illuminate\Http\Request;

class CustomerFavoritesController extends Controller
{
    public function __construct(private MarketplaceAccess $access, private CustomerFavorites $favorites) {}

    public function index(Request $request)
    {
        $identity = $this->access->identity($request);
        if (! $identity) {
            return redirect()->route('marketplace.public.account');
        }
        $list = CustomerTopEight::find($identity->id);

        return response()->view('marketplace.customer-favorites', [
            'makers' => $this->favorites->makers($list),
            'shareKey' => $list?->share_key,
            'saved' => $this->favorites->products($identity, 'saved'),
            'liked' => $this->favorites->products($identity, 'liked'),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function preference(Request $request, string $slug, string $kind)
    {
        $identity = $this->access->identity($request);
        abort_unless($identity, 403);
        $request->validate(['selected' => 'required|boolean', 'from' => 'sometimes|in:favorites']);
        $listing = Listing::publiclyVisible()->where('slug', $slug)->firstOrFail();
        $this->favorites->setPreference($identity, $listing, $kind, $request->boolean('selected'));

        return $request->input('from') === 'favorites'
            ? redirect()->route('marketplace.public.account.favorites')
            : redirect()->route('marketplace.public.product', $slug);
    }

    public function maker(Request $request, string $slug)
    {
        $identity = $this->access->identity($request);
        abort_unless($identity, 403);
        $data = $request->validate([
            'action' => 'required|in:add,remove,rank',
            'position' => 'required_if:action,rank|integer|between:1,8',
            'from' => 'sometimes|in:favorites',
        ]);
        $maker = Maker::where('status', 'approved')->where('slug', $slug)->firstOrFail();
        $this->favorites->changeMaker($identity, $maker, $data['action'], isset($data['position']) ? (int) $data['position'] : null);

        return $request->input('from') === 'favorites'
            ? redirect()->route('marketplace.public.account.favorites')
            : redirect()->route('marketplace.public.maker', $slug);
    }

    public function share(Request $request)
    {
        $identity = $this->access->identity($request);
        abort_unless($identity, 403);
        $request->validate(['enabled' => 'required|boolean']);
        $this->favorites->share($identity, $request->boolean('enabled'));

        return redirect()->route('marketplace.public.account.favorites');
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
