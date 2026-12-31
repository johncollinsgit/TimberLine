<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\OrderLine;
use App\Models\Marketplace\PickupLocation;
use App\Models\Marketplace\Setting;
use App\Models\Marketplace\WorkspaceLink;
use App\Services\Marketplace\ApplicationHandoff;
use App\Services\Marketplace\EventPacking;
use App\Services\Marketplace\MakerAgreement;
use App\Services\Marketplace\MakerCommunity;
use App\Services\Marketplace\MakerFinances;
use App\Services\Marketplace\MakerHome;
use App\Services\Marketplace\MakerPlusAccess;
use App\Services\Marketplace\MakerPlusDashboard;
use App\Services\Marketplace\MakerProfile;
use App\Services\Marketplace\MakerPromise;
use App\Services\Marketplace\MakerSalesDirectory;
use App\Services\Marketplace\MakerShopPreview;
use App\Services\Marketplace\MakerStripeOnboarding;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceCatalog;
use App\Services\Marketplace\MarketplaceFulfillment;
use App\Services\Marketplace\MarketplaceShopify;
use App\Services\Marketplace\MarketplaceTowns;
use App\Services\Marketplace\MemberSession;
use App\Services\Marketplace\OrderCorrespondence;
use App\Services\Marketplace\ShopifyLocationStock;
use App\Services\Marketplace\ShopImportFile;
use App\Services\Marketplace\ShopImportWebsite;
use App\Services\Marketplace\ShopIntake;
use App\Services\Marketplace\ShopperShowcase;
use App\Services\Marketplace\SquarespaceConnection;
use App\Services\Marketplace\SquarespaceStock;
use App\Services\Marketplace\StoreProductCards;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MakerController extends Controller
{
    public function index(Request $request, MarketplaceAccess $access, ShopIntake $intake)
    {
        $identity = $access->identity($request);
        // A second page load (or another tab) can consume flash input before the picker opens.
        // Resolve the opaque preview only in the current maker's encrypted cache namespace.
        $previewKey = $request->query('preview', old('shop_preview'));
        $preview = $identity ? $intake->read($identity, $previewKey) : null;
        $previewMissing = $identity && $request->query->has('preview') && ! $preview;
        $fields = $preview ? ['website' => $preview['url'], ...$preview['profile']] : [];
        if (! $request->query->has('preview') || ($preview && $previewKey === old('shop_preview'))) {
            $fields = array_replace($fields, $request->session()->getOldInput());
        }
        $memberships = $identity?->memberships()->where('active', true)->with('maker')->get() ?? collect();
        $hasShops = $memberships->contains('role', 'owner');

        $handle = $identity ? $request->session()->get('mm_shopify_link') : null;
        $shopifyDomain = $handle ? cache()->get('mm-shopify-handoff:'.hash('sha256', $handle))['domain'] ?? null : null;

        $quickStart = $identity && $memberships->isEmpty() && ! $preview && ! $previewMissing && empty($shopifyDomain)
            && ($request->query('start') === 'quick' || old('quick_maker') === '1');
        $towns = [];
        if ($quickStart) {
            // Reuse only this application's corrections. Never suggest a private shopper address or nearby-search preference.
            $fields = old('quick_maker') === '1' ? array_intersect_key($fields, array_flip(['name', 'city', 'story'])) : [];
            $places = MarketplaceTowns::places();
            $towns = array_keys($places);
            if (! array_key_exists('city', $fields) && ShopperShowcase::enabled()) {
                $person = app(MakerCommunity::class)->discoverablePeople(null)->where('p.identity_id', $identity->id)->first(['p.showcase']);
                $fields['city'] = MarketplaceTowns::match(ShopperShowcase::choices($person)['town'] ?? '', $places);
            }
        }

        return response()->view('marketplace.sell', compact('identity', 'preview', 'memberships', 'hasShops', 'shopifyDomain', 'previewKey', 'previewMissing', 'fields', 'quickStart', 'towns'))
            ->header('Referrer-Policy', 'same-origin')
            ->header('Cache-Control', 'private, no-store');
    }

    public function website(Request $request, MarketplaceAccess $access, ShopImportWebsite $web, ShopIntake $intake)
    {
        $identity = $access->identity($request);
        abort_unless($identity, 403);
        $data = $request->validate(['website' => 'nullable|required_without:file|string|max:1800', 'file' => 'nullable|file|max:5120|extensions:csv', 'permission' => 'required|accepted',
            'name' => 'nullable|string|max:160', 'city' => 'nullable|string|max:100', 'story' => 'nullable|string|max:5000', 'category' => 'nullable|string|max:80']);
        if ($request->hasFile('file')) {
            $source = app(ShopImportFile::class)->preview($data['file']);
            $source += ['platform' => 'CSV', 'url' => null, 'profile' => ['name' => null, 'logo' => null]];
        } else {
            $source = $web->preview($data['website'], true);
        }
        foreach (['name', 'city', 'story', 'category'] as $key) {
            if (filled($data[$key] ?? null)) {
                $source['profile'][$key] = $data[$key];
            }
        }

        return redirect()->route('marketplace.public.sell', ['preview' => $intake->preview($identity, $source)]);
    }

    public function apply(Request $request, MarketplaceAccess $access, MarketplaceCatalog $catalog, ShopIntake $intake)
    {
        $identity = $access->identity($request);
        abort_unless($identity, 403);
        $data = $request->validate(['name' => 'required|string|max:160', 'city' => 'required|string|max:100', 'story' => 'required|string|max:5000',
            'website' => 'nullable|string|max:1800', 'category' => 'nullable|string|max:80', 'shop_preview' => 'nullable|uuid', 'selected' => 'sometimes|array|list|max:'.ShopImportFile::LIMIT,
            'selected.*' => 'string|size:64|distinct:strict', 'maker_promise' => 'required|accepted']);
        $preview = $intake->read($identity, $data['shop_preview'] ?? null);
        if ($request->filled('website')) {
            $data['private_details'] = ['bring_website' => ShopImportWebsite::address($data['website'])];
        }
        if ($request->filled('category')) {
            $data['private_details']['bring_category'] = $data['category'];
        }
        if ($preview && $preview['url'] !== ($data['private_details']['bring_website'] ?? null)) {
            $preview = null;
        }
        $selected = $data['selected'] ?? [];
        unset($data['selected']);
        if (($request->filled('shop_preview') && ! $preview) || array_diff($selected, array_column($preview['items'] ?? [], 'key'))) {
            throw ValidationException::withMessages(['shop_preview' => 'Your preview expired or changed. Preview your shop again to confirm the products.']);
        }
        if (! empty($preview['profile']['logo'])) {
            $data['private_details']['bring_logo'] = $preview['profile']['logo'];
        }
        unset($data['website'], $data['category'], $data['shop_preview'], $data['maker_promise']);
        $application = app(ApplicationHandoff::class)->duringSetup($request, $identity);
        if ($application && $request->integer('application_market') === $application->id) {
            $data['private_details']['market_application'] = ['owner' => $identity->id, 'market' => $application->id];
        }
        $squarespace = $request->boolean('connect_squarespace');
        if ($squarespace && ($preview || $request->boolean('connect_shopify') || $request->boolean('submit_link'))) {
            throw ValidationException::withMessages(['website' => 'Choose one store to connect.']);
        }
        $handle = $squarespace || $request->input('connect_shopify') === '0' ? null : $request->session()->get('mm_shopify_link');
        $quick = $handle && $request->boolean('submit_link') && ! $preview
            && cache()->has('mm-shopify-handoff:'.hash('sha256', $handle));
        $destination = null;
        $maker = DB::transaction(function () use ($catalog, $identity, $data, $intake, $preview, $selected, $quick, $handle, $request, &$destination) {
            if ($request->boolean('quick_maker')) {
                // The first-shop form may be replayed by a double tap or a browser retry.
                $identity->newQuery()->whereKey($identity->id)->lockForUpdate()->firstOrFail();
                if ($identity->memberships()->where('active', true)->where('role', 'owner')->exists()) {
                    throw ValidationException::withMessages(['name' => 'You already have a maker page. Open it below or choose Add another maker page.']);
                }
            }
            $maker = $catalog->apply($identity, $data);
            app(MakerPromise::class)->sign($identity, $maker);
            if ($quick) {
                $destination = app(\App\Services\Marketplace\EvergroveChannelInstallation::class)->prepareDirect(
                    $handle, $maker, $identity->id, $request->only(['data_agreement', 'agreement_store', 'agreement_digest'])
                );
            }
            if ($selected) {
                $count = $intake->createDrafts($maker, $preview, $selected);
                Audit::create(['identity_id' => $identity->id, 'subject_id' => $maker->id, 'action' => 'maker.import_confirmed',
                    'details' => ['source' => $preview['type'], 'count' => $count, 'future' => false]]);
            } elseif (! empty($preview['items'])) {
                $intake->stage($intake->draft($maker), $preview, $maker);
            }

            return $maker;
        });
        rescue(fn () => app(\App\Services\Marketplace\NightWatchSignup::class)->submitted($request, $identity));
        if ($preview) {
            $intake->forget($identity, $request->input('shop_preview'));
        }

        $request->session()->forget(ApplicationHandoff::SESSION);
        $request->session()->forget('mm_shopify_link');
        if ($squarespace) {
            $provider = app(SquarespaceConnection::class);
            if ($provider->ready()) {
                return $provider->start($request, $maker->id, $identity->id);
            }

            return redirect()->route('marketplace.public.bring', $maker->id)
                ->with('status', 'Application received. Squarespace is unavailable right now. You can still import a product file.');
        }
        if ($destination) {
            return redirect()->away($destination);
        }
        if ($handle && cache()->has('mm-shopify-handoff:'.hash('sha256', $handle))) {
            return redirect()->route('marketplace.public.channel.link', $handle);
        }
        if ($handle || $request->boolean('connect_shopify')) {
            return redirect()->route('marketplace.public.channel.setup', $maker->id)
                ->with('status', $handle ? 'Your Shopify link expired. Reopen your store to continue.' : 'Application received.');
        }

        if (isset($data['private_details']['market_application'])) {
            return redirect()->route('marketplace.public.applications.apply', ['marketId' => $application->id, 'maker' => $maker->id]);
        }

        if ($selected) {
            return redirect()->route('marketplace.public.maker.dashboard', $maker->id)
                ->with('status', 'Application received. Your selected products are private drafts.')->with('shop_imported', $maker->id);
        }

        if ($request->filled('website') || ! empty($preview['items'])) {
            return redirect()->route('marketplace.public.bring', $maker->id)
                ->with('status', 'Application received. Choose what to bring while we review it.');
        }

        // Only the destination changes. Billing consent always belongs to the separate offer.
        if ($request->boolean('quick_maker') && $request->input('after_signup') === 'preview_plus'
            && MakerPlusAccess::verifiedSession($request) && ! $request->attributes->has('studio_maker')) {
            return redirect()->route('marketplace.public.plus.workspace', $maker->id);
        }

        return redirect()->route('marketplace.public.maker.setup', $maker->id)->with('status', 'Application received.');
    }

    public function dashboard(Request $request, int $id, MarketplaceAccess $access, MakerAgreement $agreement, MakerPlusDashboard $plus, MakerHome $daily)
    {
        $sections = array_merge(...array_values(\App\Services\Marketplace\MarketplaceManagementPresentation::groups('maker')));
        $detail = $request->string('detail');
        $default = match (true) {
            $detail->startsWith('product-') => 'products',
            $request->has('page'), $detail->startsWith('line-') => 'orders',
            default => 'home',
        };
        $tab = $request->query('tab', $default);
        if (! is_string($tab) || ! in_array($tab, ['home', 'more', ...array_keys($sections)], true)) {
            $tab = 'home';
        }

        if ($tab === 'orders' && $request->isMethod('GET') && ! $request->expectsJson() && ! $request->prefetch()
            && ! $request->attributes->has('studio_maker') && ! $request->session()->has('marketplace_identity')) {
            // Keep an order destination only. Never store or replay an arbitrary URL or form.
            $line = preg_match('/^line-[1-9][0-9]{0,17}$/D', (string) $detail) ? (string) $detail : null;
            $request->session()->put(MemberSession::MAKER_ORDERS_RETURN, [
                'maker' => $id, 'detail' => $line, 'expires' => now()->addMinutes(15)->timestamp,
            ]);

            return redirect()->route('marketplace.public.account', ['role' => 'maker'])
                ->with('status', 'Sign in to return to your orders.')
                ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
        }

        $maker = $access->maker($request, $id);
        abort_if(in_array($tab, ['earnings', 'agreements'], true) && $request->attributes->has('studio_maker'), 403);

        // A saved email link must still find the selected line after newer orders arrive.
        $orderPage = null;
        $pageSize = 20;
        if ($tab === 'orders' && ! $request->hasAny(['page', 'open', 'pack'])
            && preg_match('/^line-([1-9][0-9]{0,17})$/D', (string) $detail, $match)) {
            $owned = OrderLine::where('maker_id', $maker->id);
            if ((clone $owned)->whereKey($match[1])->exists()) {
                $orderPage = 1 + intdiv($owned->where('id', '>', $match[1])->count(), $pageSize);
            }
        }

        // The daily view never loads listing forms, rate schedules or order history.
        $data = match ($tab) {
            'home' => ['home' => $daily->dashboard($maker, $request)],
            'booth-fees' => app(MakerSalesDirectory::class)->desk($maker, $access->identity($request)),
            'customers' => ['customers' => app(MakerSalesDirectory::class)->customers($maker)],
            'products' => [
                'sharedProducts' => app(MakerSalesDirectory::class)->sharedProducts($maker, app(StoreProductCards::class)),
                'listings' => $maker->listings()->with('levels')->latest('id')->get(),
                'studioPickup' => Setting::find(1)?->readiness['studio_pickups'][$maker->id] ?? null,
                'locations' => PickupLocation::query()->where('active', true)->get()
                    ->filter(fn ($location) => app(\App\Services\Marketplace\MarketplaceMarkets::class)->pickupAvailable($maker, $location->id)),
            ],
            'orders', 'pickups' => ['lines' => (match (true) {
                $request->integer('pack') > 0 => $daily->packingLines($maker, $request->integer('pack')),
                $request->boolean('open') => $daily->actionableLines($maker),
                default => OrderLine::query()->where('maker_id', $maker->id),
            })->when($tab === 'pickups', fn ($query) => $query->whereHas('order', fn ($order) => $order->where('group_key', 'like', 'pickup:%')))
                ->with(['order.checkout', 'eventPickup.market'])->latest('id')->paginate($pageSize, page: $orderPage)
                ->appends(array_filter(['tab' => $tab, 'pack' => $request->integer('pack'), 'open' => $request->boolean('open')]))],
            'markets' => app(\App\Services\Marketplace\MakerEventFinder::class)->forDashboard($maker),
            'storefronts' => ['storeLinks' => \App\Models\Marketplace\StoreLink::where('maker_id', $maker->id)->where('status', 'shared')->get()],
            'earnings' => app(MakerFinances::class)->summary($maker, $access->identity($request)),
            'agreements' => $agreement->review($maker, $access->identity($request)),
            'more' => ['plusFeature' => $plus->maker($access->identity($request), $maker)],
            default => [],
        };

        if ($tab === 'markets' && $request->integer('pickup_for') > 0 && $access->canPlanMarketDates($request, $maker)) {
            $data['pickupProduct'] = $maker->listings()->select('id', 'title', 'variant_label')->find($request->integer('pickup_for'));
        }
        if (isset($data['listings'])) {
            $data['variantFamilies'] = $data['listings']->whereNotNull('variant_family_id')->groupBy('variant_family_id');
            $data['shopifyBoundIds'] = ShopifyLocationStock::boundIds($data['listings']);
            $data['squarespaceByListing'] = SquarespaceStock::forListings($data['listings']);
        }
        if ($tab === 'agreements' && $data['marketplace'] && $data['agreements']->isNotEmpty()
            && $data['agreements']->every(fn ($offer) => $offer['acceptance'])) {
            $data['payoutSetupAction'] = app(MakerStripeOnboarding::class)->setupAction($maker, $access->identity($request));
        }
        if (isset($data['lines'])) {
            $data['packingTotals'] = $request->integer('pack') > 0 && $data['lines']->onFirstPage() && $data['lines']->isNotEmpty()
                ? app(EventPacking::class)->totals($maker, $request->integer('pack')) : collect();
            $data['namePickups'] = $request->attributes->has('studio_maker') ? [] : app(OrderCorrespondence::class)->namePickupLines($data['lines']);
        }

        return response()->view('marketplace.maker-dashboard', compact('maker', 'tab') + $data)
            ->header('Cache-Control', 'private, no-store');
    }

    public function save(Request $request, int $id, MarketplaceAccess $access, MarketplaceCatalog $catalog)
    {
        $maker = $access->maker($request, $id);
        $editing = $request->integer('listing_id');
        try {
            $action = $request->validate(['listing_action' => 'sometimes|required|in:draft,submit'])['listing_action'] ?? 'submit';
            // A first product without delivery uses the same private storage and revision checks as a partial draft.
            $defer = $request->boolean('defer_delivery') && in_array($maker->status, ['pending', 'approved'], true)
                && ! $request->boolean('shipping') && ! $request->filled('pickup_location_ids');
            $draft = $action === 'draft' || ($defer && (! $editing || $request->has('draft_revision')));
            $draftFlow = $draft || $request->has('draft_revision')
                || ($editing && $maker->listings()->whereKey($editing)->where('status', 'draft')->exists());
            $listing = $draftFlow
                ? $this->saveListingDraft($request, $maker, $catalog, $draft, $access->identity($request)?->id)
                : $this->saveListing($request, $maker, $catalog);
        } catch (ValidationException $error) {
            $target = route('marketplace.public.maker.dashboard', array_filter(['id' => $id, 'tab' => 'products', 'detail' => $editing ? 'product-'.$editing : null]));

            throw $error->errorBag('listing')->redirectTo($target.($editing ? '#edit-product-'.$editing : '#new-product'));
        }

        if ($draftFlow || $request->filled('submission_id')) {
            $target = route('marketplace.public.maker.dashboard', [
                'id' => $maker->id, 'tab' => 'products', 'detail' => 'product-'.$listing->id,
            ], false).($draftFlow ? '#edit-product-' : '#product-').$listing->id;
            if ($request->expectsJson()) {
                return response()->json(['url' => $target])->header('Cache-Control', 'private, no-store');
            }

            return redirect()->to($target, $draftFlow ? 302 : 303)
                ->with('status', $listing->status === 'draft' ? 'Private draft saved.' : 'Listing saved for review.');
        }

        return back()->with('status', $listing->needsDeliverySetup() ? 'Product draft saved.' : 'Listing saved for review.');
    }

    private function saveListingDraft(Request $request, Maker $maker, MarketplaceCatalog $catalog, bool $draft, ?int $actor): Listing
    {
        return DB::transaction(function () use ($request, $maker, $catalog, $draft, $actor) {
            // Lock a creation retry and draft edits to this shop before writing files.
            Maker::whereKey($maker->id)->lockForUpdate()->firstOrFail();
            if ($id = $request->integer('listing_id')) {
                $revision = (int) $request->validate(['draft_revision' => 'required|integer|min:1'])['draft_revision'];
                $listing = $maker->listings()->lockForUpdate()->findOrFail($id);
                abort_unless($listing->status === 'draft' && $listing->revision === $revision, 409,
                    'This draft changed. Reopen the product to review the latest version.');

                return $this->saveListing($request, $maker, $catalog, $listing, $draft);
            }
            abort_unless($draft, 422);
            $keyField = $request->boolean('defer_delivery') && ! $request->has('draft_request') ? 'submission_id' : 'draft_request';
            $key = $request->validate([$keyField => 'required|uuid'])[$keyField];
            if ($receipt = Operation::where('uuid', $key)->first()) {
                abort_unless($receipt->kind === 'listing_draft' && (int) $receipt->subject_id === $maker->id
                    && ($receipt->payload['identity_id'] ?? null) === $actor, 409);

                return $maker->listings()->findOrFail($receipt->result['listing_id'] ?? null);
            }
            $receipt = Operation::create(['uuid' => $key, 'kind' => 'listing_draft', 'connection_id' => 0,
                'subject_id' => $maker->id, 'payload' => ['identity_id' => $actor]]);
            $listing = $this->saveListing($request, $maker, $catalog, draft: true);
            $receipt->update(['status' => 'saved', 'result' => ['listing_id' => $listing->id]]);

            return $listing;
        });
    }

    private function saveListing(Request $request, Maker $maker, MarketplaceCatalog $catalog, ?Listing $listing = null, bool $draft = false): Listing
    {
        $required = $draft ? 'nullable' : 'required';
        $data = $request->validate([
            'submission_id' => 'nullable|uuid|prohibits:listing_id',
            'additional_variants' => 'sometimes|array|list|max:20',
            'additional_variants.*' => 'array:label,price',
            'additional_variants.*.label' => 'required|string|max:160|distinct:ignore_case',
            'additional_variants.*.price' => ['required', 'regex:/^[0-9]{1,5}(\.[0-9]{1,2})?$/'],
            'listing_id' => 'nullable|integer', 'title' => $required.'|string|max:160', 'variant_label' => 'nullable|string|max:160',
            'category' => $required.'|string|max:80', 'description' => $required.'|string|max:10000', 'price' => [$required, 'regex:/^[0-9]{1,5}(\.[0-9]{1,2})?$/'],
            'shipping' => 'nullable|boolean', 'pickup_location_ids' => 'nullable|array|max:10', 'pickup_location_ids.*' => 'integer', 'lead_time' => 'nullable|string|max:160',
            'defer_delivery' => 'sometimes|accepted',
            'image_urls' => 'nullable|string|max:6000', 'photos' => 'nullable|array|max:6', 'photos.*' => 'image|mimes:jpg,jpeg,png,webp|max:8192',
        ]);
        $listing ??= empty($data['listing_id']) ? null : $maker->listings()->findOrFail($data['listing_id']);
        foreach ($data['additional_variants'] ?? [] as $i => $option) {
            $cents = MarketplaceShopify::cents($option['price']);
            if ($cents < 1) {
                throw ValidationException::withMessages(['additional_variants' => 'Enter a price above zero for each variant.']);
            }
            $data['additional_variants'][$i] = ['label' => $option['label'], 'price_cents' => $cents];
        }
        $data['price_cents'] = filled($data['price'] ?? null) ? MarketplaceShopify::cents($data['price']) : 0;
        if ($data['price_cents'] <= 0 && (! $draft || filled($data['price'] ?? null))) {
            throw ValidationException::withMessages(['price' => 'Enter a price above zero.']);
        }
        $images = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $data['image_urls'] ?? ''))));
        foreach ($images as $url) {
            if (! filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_SCHEME) !== 'https') {
                throw ValidationException::withMessages(['image_urls' => 'Enter a public HTTPS image URL on each line.']);
            }
        }
        $photos = $request->file('photos', []);
        // A larger imported gallery may stay intact. Replacement uploads and links still share the six-photo limit.
        $replacements = count($images) + count($photos);
        $count = $replacements ?: count($listing?->images ?? []);
        if ($replacements > 6 || (! $draft && $count < 1)) {
            throw ValidationException::withMessages(['photos' => 'Add one to six product photos. Upload a photo or enter a public HTTPS image URL.']);
        }
        if ($draft && ! $count && blank($data['title'] ?? null)) {
            throw ValidationException::withMessages(['title' => 'Add a product title or photo to start a draft.']);
        }
        $data['title'] = $data['title'] ?? '';
        $data['category'] = $data['category'] ?? '';
        $data['description'] = $data['description'] ?? '';
        $data['photos'] = $photos;
        $data['images'] = ($photos || $images) ? $images : ($listing?->images ?? []);
        $data['shipping'] = $request->boolean('shipping');
        if (! $draft && ($submission = $data['submission_id'] ?? null)) {
            unset($data['submission_id'], $data['price'], $data['image_urls']);

            return $catalog->submitOnce($maker, $data, $submission);
        }

        return $catalog->save($maker, $data, $listing, $draft);
    }

    public function draftPhoto(Request $request, int $id, int $listingId, string $file, MarketplaceAccess $access)
    {
        $maker = $access->maker($request, $id);
        $listing = $maker->listings()->where('status', 'draft')->findOrFail($listingId);
        $path = $listing->draftPhotoDirectory().'/'.$file;
        abort_unless(in_array($path, $listing->images ?? [], true) && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function previewShop(Request $request, int $id, MarketplaceAccess $access, MakerProfile $profile)
    {
        $maker = $access->maker($request, $id);
        abort_unless($access->canPlanMarketDates($request, $maker), 403);
        if ($maker->status === 'approved') {
            return redirect()->route('marketplace.public.maker', ['slug' => $maker->slug, 'visitor' => 1]);
        }

        // An owner-only, read-only draft. Never route private products through the shopper catalog.
        $groups = app(MakerShopPreview::class)->groups($maker);
        $page = max(1, min((int) ceil($groups->count() / 24), $request->integer('page', 1)));
        $slice = $groups->forPage($page, 24);
        $covers = $maker->listings()->whereIn('status', ['draft', 'pending', 'approved'])
            ->whereKey($slice->map(fn ($options) => $options->first()->id)->all())->get()->keyBy('id');
        $listings = new \Illuminate\Pagination\LengthAwarePaginator(
            $slice->map(fn ($options) => ['item' => $covers->get($options->first()->id), 'options' => $options])
                ->filter(fn ($card) => $card['item']),
            $groups->count(), 24, $page, ['path' => $request->url()]
        );
        $bio = $profile->biography($maker);
        $firstPhoto = array_key_first($profile->photos($maker));
        $cover = $firstPhoto !== null ? route('marketplace.public.maker.photos.preview', [$maker->id, $firstPhoto])
            : $profile->coverImage($maker);

        return response()->view('marketplace.shop-preview', compact('maker', 'listings', 'bio', 'cover'))
            ->header('Cache-Control', 'private, no-store')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function previewProduct(Request $request, int $id, int $listingId, MarketplaceAccess $access)
    {
        $maker = $access->maker($request, $id);
        $listing = $maker->listings()->findOrFail($listingId)->setRelation('maker', $maker);
        $previewBack = route('marketplace.public.maker.dashboard', ['id' => $id, 'tab' => 'products', 'detail' => 'product-'.$listingId]);

        $previewOptions = null;
        if ($request->query('from') === 'shop' && $maker->status === 'pending' && $access->canPlanMarketDates($request, $maker)) {
            $previewBack = route('marketplace.public.maker.shop-preview', ['id' => $maker->id, 'page' => max(1, $request->integer('page'))]);
            $previewOptions = app(MakerShopPreview::class)->groups($maker, $listing->title)
                ->first(fn ($group) => $group->contains('id', $listing->id));
        }

        return response()->view('marketplace.product', compact('listing', 'previewBack', 'previewOptions'))
            ->header('Cache-Control', 'private, no-store')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function pause(Request $request, int $id, int $listingId, MarketplaceAccess $access, MarketplaceShopify $shopify)
    {
        $listing = $access->maker($request, $id)->listings()->findOrFail($listingId);
        abort_if($listing->status === 'draft', 409, 'Submit this draft before pausing the product.');
        $listing->forceFill(['status' => 'paused'])->save();
        $shopify->pause($listing);

        return back()->with('status', 'Listing paused.');
    }

    public function accept(Request $request, int $id, MarketplaceAccess $access, MakerAgreement $agreement)
    {
        abort_if($request->attributes->has('studio_maker'), 403);
        $maker = $access->maker($request, $id);
        $data = $request->validate(['rate_id' => 'required|integer|min:1', 'accepted' => 'required|accepted', 'digest' => 'required|string|size:64']);
        $agreement->accept($maker, $access->identity($request), $data['rate_id'], $data['digest']);

        return redirect()->route('marketplace.public.maker.dashboard', ['id' => $id, 'tab' => 'agreements'])
            ->with('status', 'Agreement accepted. Your copy is saved here.');
    }

    public function inventory(Request $request, int $id, MarketplaceAccess $access, MarketplaceCatalog $catalog, MarketplaceShopify $shopify)
    {
        $maker = $access->maker($request, $id);
        $data = $request->validate(['listing_id' => 'required|integer', 'quantity' => 'required|integer|min:-100000|max:100000|not_in:0', 'location_gid' => 'required|string|max:100', 'uuid' => 'required|uuid']);
        $listing = $maker->listings()->findOrFail($data['listing_id']);
        $catalog->allocate($listing, $data['quantity'], $data['location_gid'], $data['uuid'], null, $access->identity($request));
        if (config('marketplace.checkout_provider') === 'shopify' && $listing->shopify_inventory_gid) {
            $shopify->syncInventory($listing);
        }

        return back()->with('status', 'Stock allocation saved.');
    }

    public function fulfill(Request $request, int $id, int $lineId, MarketplaceAccess $access, MarketplaceFulfillment $fulfillment)
    {
        $maker = $access->maker($request, $id);
        $line = OrderLine::query()->where('maker_id', $maker->id)->findOrFail($lineId);
        $data = $request->validate(['action' => 'required|in:ready,collected,shipped', 'uuid' => 'required|uuid', 'tracking_number' => 'nullable|string|max:160', 'tracking_url' => 'nullable|url:https|max:1000', 'pickup_code' => 'nullable|string|max:12', 'collector_name' => 'nullable|string|max:120',
            'pickup_method' => 'sometimes|in:code,name', 'name_confirmed' => 'sometimes|accepted']);
        $data['maker_identity_id'] = $access->identity($request)?->id;
        $fulfillment->fulfill($line, $data['action'], $data, $data['uuid']);

        if ($request->wantsJson() && $data['action'] !== 'shipped') {
            $line->refresh();
            $collected = $line->fulfillment_status === 'fulfilled' && $line->fulfilled_at;
            abort_unless($collected || ($data['action'] === 'ready' && $line->order->canShowPickupCode($line)), 409);
            $namePickups = $request->attributes->has('studio_maker') ? [] : app(OrderCorrespondence::class)->namePickupLines([$line]);

            return response()->json([
                'status' => $line->fulfillment_status,
                'handoff' => $collected ? '' : view('marketplace.partials.sales-fulfill', compact('maker', 'line', 'namePickups'))->fragment('pickup-handoff'),
            ])->header('Cache-Control', 'private, no-store');
        }

        return back()->with('status', 'Fulfillment updated.');
    }

    public function connect(Request $request, int $id, MarketplaceAccess $access)
    {
        $maker = $access->maker($request, $id);
        $token = Str::random(64);
        WorkspaceLink::query()->create(['maker_id' => $maker->id, 'identity_id' => $access->identity($request)->id, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addMinutes(15)]);

        return redirect()->away(rtrim(config('app.url'), '/').'/marketplace/connect/'.$token);
    }
}
