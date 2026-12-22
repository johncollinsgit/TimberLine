<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\CommunityEntry;
use App\Services\Marketplace\HostedShopPay;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceHostedShopify;
use App\Services\Marketplace\ShopifyLocationStock;
use App\Services\Marketplace\ShopifySelectedCatalog;
use App\Services\Marketplace\StorePhotos;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class SelectedCatalogController extends Controller
{
    public function visit(Request $request, int $selection, ShopifySelectedCatalog $catalog)
    {
        $viewer = app(MarketplaceAccess::class)->identity($request);
        $story = null;
        if ($request->filled('story')) {
            $story = CommunityEntry::visible()->forParticipant($viewer)->whereNull('parent_id')
                ->where('actor_kind', 'maker')->findOrFail($request->integer('story'));
            abort_unless(($story->story_context['product'] ?? null) === 'selection:'.$selection, 404);
        }
        $lookup = fn () => ChannelVariant::publiclyVisible()
            ->when($story, fn ($query) => $query->where('maker_id', $story->maker_id))->find($selection);
        $row = $lookup();
        if ($row) {
            $catalog->refresh($row->id);
            $row = $lookup();
        }
        // A shopper may have opened the feed before the maker withdrew the option.
        if ($story && ! ($row?->snapshot['available'] ?? false)) {
            return redirect()->route('marketplace.public.community.show', $story->id);
        }
        abort_unless($row, 404);
        abort_unless($row->snapshot['available'] ?? false, 410, 'This variant is sold out at the maker’s store.');

        $canBuy = app(\App\Services\Marketplace\StoreOrderChannels::class)->ready($row);
        $canShopPay = $canBuy && MarketplaceHostedShopify::offersShopPay($row);
        $saved = $viewer && app(\App\Services\Marketplace\CustomerFavorites::class)->savedSelections($viewer)->whereKey($row->id)->exists();

        $options = ChannelVariant::publiclyVisible()->where($row->only([
            'maker_id', 'shop_domain', 'product_id', 'shopify_store_id', 'channel_installation_id',
        ]))->orderBy('id')->get();

        $gallery = StorePhotos::gallery($row, $options);

        return response()->view('marketplace.store-preview', compact('row', 'viewer', 'saved', 'canBuy', 'canShopPay', 'options', 'gallery'))->header('Cache-Control', 'private, no-store');
    }

    public function save(Request $request, int $selection, MarketplaceAccess $access)
    {
        $viewer = $access->identity($request);
        abort_unless($viewer, 403);
        $request->validate(['selected' => 'required|boolean']);
        $row = ChannelVariant::publiclyVisible()->findOrFail($selection);
        app(\App\Services\Marketplace\CustomerFavorites::class)->saveSelection($viewer, $row->id, $request->boolean('selected'));

        if ($request->expectsJson()) {
            return response()->json(['selected' => $request->boolean('selected')])->header('Cache-Control', 'private, no-store');
        }

        if ($request->input('from') === 'favorites') {
            return redirect()->route('marketplace.public.account.favorites', ['view' => 'saved']);
        }

        return redirect()->route('marketplace.public.selected-catalog.visit', $selection);
    }

    public function enableOrders(Request $request, int $id, int $selection, MarketplaceAccess $access)
    {
        $maker = $access->maker($request, $id);
        $data = $request->validate(['accept' => 'accepted', 'terms' => 'required|string|max:80']);
        $row = ChannelVariant::publiclyVisible()->where('maker_id', $maker->id)->findOrFail($selection);
        app(\App\Services\Marketplace\StoreOrderChannels::class)->accept($row, $access->identity($request)->id, $data['terms']);

        return redirect()->route('marketplace.public.selected-catalog', $maker->id)->with('status', 'Commission terms saved. Check seller setup for checkout availability.');
    }

    public function shopPay(Request $request, int $id, int $installation, MarketplaceAccess $access, HostedShopPay $wallet)
    {
        $maker = $access->maker($request, $id);
        $owner = $access->identity($request);
        abort_unless($owner && ! $request->attributes->has('studio_maker'), 403);
        $data = $request->validate(['enabled' => 'required|boolean', 'revision' => 'required|string|size:64']);
        $wallet->save($maker, $owner->id, $installation, $data['revision'], $request->boolean('enabled'));

        return redirect()->route('marketplace.public.selected-catalog', ['id' => $id, 'payments' => 1])
            ->with('status', $request->boolean('enabled') ? 'Shop Pay selected for eligible Shopify checkouts.' : 'Shop Pay shortcut hidden.');
    }

    public function show(Request $request, int $id, MarketplaceAccess $access, ShopifySelectedCatalog $catalog)
    {
        $maker = $access->maker($request, $id);
        $browse = $request->validate([
            'after' => 'nullable|string|max:2000', 'picker' => 'nullable|boolean',
            'collection' => ['nullable', 'string', 'regex:/^[1-9][0-9]{0,19}$/D'],
        ]);
        $group = $browse['collection'] ?? null;
        $selected = ChannelVariant::where('maker_id', $maker->id)->orderBy('title')->paginate(24, ['*'], 'selected');
        $direct = \App\Models\Marketplace\Operation::where('kind', 'mm_direct_store_install')->where('subject_id', $maker->id)->where('status', 'connected')->get();
        $pilotDomain = MarketplaceHostedShopify::shopPayDomain($maker->slug);
        $usingDirectPicker = $pilotDomain && $direct->contains(fn ($install) => ($install->payload['domain'] ?? null) === $pilotDomain);
        $page = null;
        $state = null;
        $channel = null;
        $domain = null;
        $shared = [];

        try {
            if (! $usingDirectPicker && ($direct->isEmpty() || $maker->tenant_id)) {
                $store = $catalog->store($maker);
                $domain = $store->shop_domain;
                $channel = app(\App\Services\Marketplace\EvergroveChannelInstallation::class)->makerStatus($maker, $store);
                $page = $catalog->browse($store, $browse['after'] ?? null, $group, ! $request->expectsJson());
                $counts = app(ShopifyLocationStock::class)->quantities($maker, $page['variants']->keys());
                foreach ($counts as $id => $count) {
                    $option = $page['variants']->get($id);
                    $page['variants']->put($id, [...$option, 'availableForSale' => $option['availableForSale'] && $count > 0]);
                }
                $page['review'] = $catalog->reviewToken($maker, $store, $group ?? 'catalog', $page['variants']->keys()->all());
                $shared = ChannelVariant::where('maker_id', $maker->id)->where('shopify_store_id', $store->id)
                    ->where('shop_domain', $domain)->whereIn('variant_id', $page['variants']->pluck('legacyResourceId'))
                    ->pluck('variant_id')->map(fn ($id) => (string) $id)->all();
                if ($request->expectsJson() && $request->boolean('picker')) {
                    $products = $page['variants']->groupBy('product.legacyResourceId')->map(function ($options) use ($shared) {
                        $product = $options->first()['product'];
                        $image = data_get($product, 'featuredMedia.image.url');

                        return [
                            'id' => (string) $product['legacyResourceId'], 'title' => $product['title'],
                            'photo' => str_starts_with((string) $image, 'https://cdn.shopify.com/') ? $image : null,
                            'variants' => $options->map(fn ($option) => [
                                'id' => (string) $option['legacyResourceId'], 'title' => $option['title'],
                                'price' => $option['price'], 'available' => $option['availableForSale'],
                                'shared' => in_array((string) $option['legacyResourceId'], $shared, true),
                            ])->values(),
                        ];
                    })->values();

                    return response()->json([
                        'products' => $products, 'next' => $page['next'], 'oversize' => $page['oversize'], 'review' => $page['review'],
                    ])->header('Cache-Control', 'private, no-store');
                }
            }
        } catch (ConnectionException|HttpExceptionInterface $e) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'This selection could not be loaded. Try again.'], 503);
            }
            $state = $group ? 'This collection could not be loaded. Return to your catalog to try another.' : 'Connect an installed USD retail Shopify store with product and inventory read access to browse variants.';
        }

        $enabledShops = [];
        foreach ($selected->pluck('shop_domain')->unique() as $selectedDomain) {
            try {
                $installed = app(\App\Services\Marketplace\MarketplaceHostedShopify::class)->settings($selectedDomain);
                if (($installed['enabled'] ?? false) && (int) $installed['maker_id'] === $maker->id) {
                    $enabledShops[] = $selectedDomain;
                }
            } catch (ConnectionException|HttpExceptionInterface) {
                continue;
            }
        }

        $terms = \App\Services\Marketplace\StoreOrderChannels::terms();
        $channels = app(\App\Services\Marketplace\StoreOrderChannels::class);
        $receipts = \App\Models\Marketplace\Operation::where('kind', 'hosted_store_terms')->where('subject_id', $maker->id)
            ->where('status', 'accepted')->whereIn('uuid', $selected->getCollection()->map(fn ($row) => $channels->receiptKey($row, $terms)))->pluck('uuid')->all();

        $owner = $request->attributes->has('studio_maker') ? null : $access->identity($request);
        $walletOptions = $owner ? app(HostedShopPay::class)->options($maker, $owner->id) : [];

        return response()->view('marketplace.selected-catalog', compact('maker', 'page', 'state', 'selected', 'enabledShops', 'direct', 'channel', 'domain', 'shared', 'receipts', 'channels', 'walletOptions'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function select(Request $request, int $id, MarketplaceAccess $access, ShopifySelectedCatalog $catalog)
    {
        $maker = $access->maker($request, $id);
        if ($request->has('catalog_page')) {
            $checked = $request->validate([
                'catalog_page' => 'required|string|max:255',
                'share' => 'accepted',
                'collection' => ['nullable', 'string', 'regex:/^[1-9][0-9]{0,19}$/D'],
                'preview' => 'required_with:collection|nullable|string|max:48000',
                'reviews' => 'sometimes|array|list|min:1|max:160', 'reviews.*' => 'string|max:48000',
                'confirm_collection' => ($request->filled('collection') || $request->has('reviews')) ? 'accepted' : 'nullable',
                'variants' => 'required|array|list|min:1|max:'.(($request->filled('collection') || $request->has('reviews')) ? ShopifySelectedCatalog::COLLECTION_LIMIT : 24),
                'variants.*' => ['string', 'distinct:strict', 'regex:/^[1-9][0-9]{0,19}$/D'],
                'after' => 'nullable|string|max:2000',
            ], ['variants.required' => 'Check at least one product to share.']);
            $catalog->shareChecked($maker, $checked['catalog_page'], $checked['variants'], $checked['reviews'] ?? (isset($checked['collection']) ? [$checked['preview']] : []), $checked['collection'] ?? null);

            return redirect()->route('marketplace.public.selected-catalog', ['id' => $id, 'after' => $checked['after'] ?? null, 'collection' => $checked['collection'] ?? null])
                ->with('status', 'Your checked products are shared on Markets & Makers.');
        }
        $data = $request->validate(['variant' => ['required', 'string', 'regex:/^[1-9][0-9]{0,19}$/D'], 'share' => 'accepted']);
        $catalog->select($maker, $data['variant']);

        return redirect()->route('marketplace.public.selected-catalog', $id)->with('status', 'Variant shared on Markets & Makers.');
    }

    public function remove(Request $request, int $id, int $selection, MarketplaceAccess $access)
    {
        $maker = $access->maker($request, $id);
        ChannelVariant::where('maker_id', $maker->id)->whereNull('channel_installation_id')->findOrFail($selection)->delete();

        return redirect()->route('marketplace.public.selected-catalog', $id)->with('status', 'Variant removed from Markets & Makers.');
    }

    public function updates(Request $request, int $id, MarketplaceAccess $access, ShopifySelectedCatalog $catalog)
    {
        $maker = $access->maker($request, $id);
        $request->validate(['updates' => 'accepted']);
        $catalog->enableUpdates($maker);

        return redirect()->route('marketplace.public.selected-catalog', $id)->with('status', 'Shopify confirmed the product and inventory subscriptions.');
    }
}
