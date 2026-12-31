<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Maker;
use App\Services\Marketplace\MakerAgreement;
use App\Services\Marketplace\MakerLaunchGuide;
use App\Services\Marketplace\MakerPromise;
use App\Services\Marketplace\MakerStripeOnboarding;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceFedEx;
use App\Services\Marketplace\MarketplaceLabels;
use App\Services\Marketplace\MarketplaceLaunch;
use App\Services\Marketplace\MarketplaceWallet;
use App\Services\Marketplace\SellerLaunch;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SellerLaunchController extends Controller
{
    public function show(Request $request, int $id, MarketplaceAccess $access, SellerLaunch $launch)
    {
        $maker = $access->maker($request, $id);
        abort_unless($access->canPlanMarketDates($request, $maker), 403);

        $data = $launch->summary($maker);
        $data['studioSetup'] = $launch->studioSetup($maker, $data);
        $data['firstProduct'] = $maker->status === 'pending' && ! $maker->listings()->exists();
        $data['myPromise'] = app(MakerPromise::class)->signed($access->identity($request), $maker);
        if ($data['native']) {
            $data['pendingAgreements'] = app(MakerAgreement::class)->pending($maker);
            $onboarding = app(MakerStripeOnboarding::class);
            $status = $onboarding->status($maker, $access->identity($request));
            $data['payoutStatus'] = $status === 'ready' && ! $onboarding->destination($id) ? 'support' : $status;
        }
        $data['pickupGap'] = isset($data['methods']['pickup']) && ! $data['checked']['pickup']['tested']
            ? $launch->pickupGap($maker) : null;
        $data['nextStep'] = $this->nextStep($maker, $data);
        $data['firstProduct'] = $data['firstProduct'] && ! $data['nextStep'];

        return response()->view('marketplace.seller-setup', ['maker' => $maker, ...$data])
            ->header('Cache-Control', 'private, no-store');
    }

    private function nextStep(Maker $maker, array $setup): ?array
    {
        $path = $setup['plan']['path'] ?? null;
        $canImport = ! in_array($path, ['community', 'shopify'], true) && ! $setup['studioSetup'];
        $emptyCatalog = $setup['firstProduct'] || ($maker->status === 'approved' && $setup['listings']->isEmpty() && ! $maker->listings()->exists());
        if ($canImport && $emptyCatalog) {
            $selection = app(MakerLaunchGuide::class)->selection($maker);
            if (! empty($selection['selected'])) {
                return ['Your saved import', $selection['step'], $selection['url']];
            }
        }

        if ($maker->status !== 'approved' || ! $path) {
            return null;
        }

        $dashboard = fn (string $tab) => route('marketplace.public.maker.dashboard', ['id' => $maker->id, 'tab' => $tab]);
        $studio = $setup['studioSetup'];
        $hasDelivery = isset($setup['methods']['pickup']) || isset($setup['methods']['shipping']);
        $untested = collect($setup['checked'])->search(fn (array $method) => ! $method['tested']);
        $payout = $setup['payoutStatus'] ?? null;
        $needsProduct = $setup['native'] && $setup['listings']->isEmpty();
        $pending = $needsProduct && ! $studio && $maker->listings()->where('status', 'pending')->exists();

        return match (true) {
            $path === 'community' => ['Your maker page is live', 'View your page', route('marketplace.public.maker', ['slug' => $maker->slug, 'visitor' => 1])],
            $needsProduct && ! $pending => ['Prepare a product for sale', 'Open products', $dashboard('products')],
            $setup['native'] && $setup['pendingAgreements'] > 0 => ['Your selling terms are ready', 'Review maker agreement', $dashboard('agreements')],
            $studio && $studio['prep'] === null => ['Set studio pickup prep time', 'Open delivery settings', route('marketplace.public.maker.delivery', $maker->id)],
            $setup['native'] && ! $hasDelivery => ['Set up delivery', 'Choose pickup or shipping', route('marketplace.public.maker.delivery', $maker->id)],
            isset($setup['methods']['shopify']) && (! $setup['connected'] || $setup['hosted']->isEmpty() || ! $setup['terms']) => ['Get your Shopify products ready', 'Open Shopify catalog', route('marketplace.public.selected-catalog', $maker->id)],
            in_array($payout, ['new', 'reserved', 'incomplete', 'bank_schedule', 'verifying'], true) => ['Finish configuring payouts', 'Open finances', $dashboard('earnings').'#payout-setup'],
            ! empty($studio['waiting']) => ['Studio pickup needs attention', 'Review studio pickup', '#setup-test-pickup'],
            $untested === 'pickup' && $setup['pickupGap'] === 'location' => ['No pickup location yet', 'Find a pickup market', $dashboard('markets')],
            $untested === 'pickup' && $setup['pickupGap'] === 'address' => ['Pickup address needs review', 'Change delivery', route('marketplace.public.maker.delivery', $maker->id)],
            $pending && ! $maker->listings()->where('status', 'pending')->inStock()->exists() => [
                'Choose a product to sell', 'Delivery & stock', route('marketplace.public.maker.delivery', ['id' => $maker->id, 'step' => 'items']),
            ],
            $pending => ['Product approval pending', 'View products', $dashboard('products')],
            $untested !== false => ['Check your '.$setup['methods'][$untested].' setup', 'Open test', '#setup-test-'.$untested],
            $setup['native'] && ! in_array($payout, ['ready', 'managed'], true) => ['Payout setup needs attention', 'Open finances', $dashboard('earnings').'#payout-setup'],
            ! isset($setup['plan']['submitted']) => ['Your setup checks passed', 'Review and submit', '#submit-shop-setup'],
            default => null,
        };
    }

    public function update(Request $request, int $id, MarketplaceAccess $access, SellerLaunch $launch, MarketplaceFedEx $fedex)
    {
        $maker = $access->maker($request, $id);
        abort_unless($access->canPlanMarketDates($request, $maker), 403);
        $owner = $access->identity($request);
        $needsPromise = $request->input('action') === 'submit' && ! app(MakerPromise::class)->signed($owner, $maker);
        $data = $request->validate(['revision' => 'required|string|size:64', 'action' => 'required|in:path,test,submit',
            'path' => ['required_if:action,path', Rule::in(array_keys(SellerLaunch::PATHS))],
            'method' => 'required_if:action,test|in:shipping,pickup,shopify',
            'rights' => 'accepted_if:action,submit', 'maker_promise' => $needsPromise ? 'accepted' : 'sometimes|accepted']);
        $action = $data['action'];
        $test = $action === 'test' ? $launch->rehearsal($maker, $data['method'], $data['method'] === 'shipping' ? $fedex->address($request) : null) : null;
        $launch->save($maker, $data['revision'], $owner->id, $action, function ($plan, $shop) use ($data, $action, $test, $launch, $owner) {
            abort_unless(in_array($shop->status, ['pending', 'approved'], true), 403);
            if ($action === 'path') {
                if (($plan['path'] ?? '') !== $data['path']) {
                    $plan = ['path' => $data['path']];
                }
            } elseif ($action === 'test') {
                $method = $data['method'];
                abort_unless(isset($launch->methods($shop, $plan)[$method]) && hash_equals($test['signature'], $launch->signature($shop, $method)), 409);
                if ($method === 'shopify' && ($plan['tests'][$method]['stores'] ?? []) !== $test['stores']) {
                    unset($plan['verified'][$method]);
                }
                $plan['tests'][$method] = $test + ['at' => now()->toISOString()];
            } else {
                $path = $plan['path'] ?? '';
                $methods = $launch->methods($shop, $plan);
                if (! $path || (in_array($path, ['both', 'marketplace'], true) && ! isset($methods['shipping']) && ! isset($methods['pickup']))) {
                    throw ValidationException::withMessages(['path' => 'Save how you sell and choose delivery for your marketplace products.']);
                }
                foreach ($methods as $method => $label) {
                    if (($plan['tests'][$method]['signature'] ?? '') !== $launch->signature($shop, $method)) {
                        throw ValidationException::withMessages(['test' => 'Complete the '.$label.' check before submitting.']);
                    }
                }
                app(MakerPromise::class)->sign($owner, $shop);
                $plan['rights'] = ['identity' => $owner->id, 'version' => 1];
                $plan['submitted'] = now()->toISOString();
            }

            return $plan;
        });

        return redirect()->route('marketplace.public.maker.setup', $id)->with('status', match ($action) {
            'path' => 'Saved. Continue whenever you’re ready.',
            'test' => 'Check passed. No payment was taken or postage purchased.',
            'submit' => 'Sent to the Markets & Makers team for review.',
        });
    }

    public function index(Request $request, SellerLaunch $launch, MarketplaceLaunch $channels, MarketplaceFedEx $fedex)
    {
        $request->validate(['q' => 'nullable|string|max:80']);
        $makers = Maker::query()->when($request->filled('q'), fn ($q) => $q->where('name', 'like', '%'.$request->input('q').'%'))
            ->orderBy('name')->orderBy('id')->paginate(16)->withQueryString();
        $rows = $makers->getCollection()->map(fn ($maker) => ['maker' => $maker, ...$launch->summary($maker)]);
        $choices = $channels->options();
        $selected = $channels->selection(app(MarketplaceAccess::class)->settings());
        $wallet = app(MarketplaceWallet::class)->ready();
        $shipping = $fedex->configured() && config('marketplace.fedex.labels');
        $attention = app(MarketplaceLabels::class)->attention();

        return response()->view('marketplace.seller-readiness', compact('makers', 'rows', 'choices', 'selected', 'wallet', 'shipping', 'attention'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function review(Request $request, int $id, SellerLaunch $launch)
    {
        $data = $request->validate(['action' => 'required|in:approve,pause', 'method' => 'required|in:shipping,pickup,shopify',
            'revision' => 'required|string|size:64', 'signature' => 'required|string|size:64',
            'proof' => 'required_if:action,approve|nullable|string|min:5|max:160', 'reconciled' => 'accepted_if:action,approve']);
        $actor = $request->user()->id;
        $method = $data['method'];
        $launch->save(Maker::findOrFail($id), $data['revision'], $actor, $data['action'].'.'.$method, function ($plan, $maker) use ($data, $method, $launch, $actor) {
            if ($data['action'] === 'pause') {
                unset($plan['verified'][$method]);

                return $plan;
            }
            abort_unless($maker->status === 'approved' && isset($plan['submitted'],$plan['rights'],$launch->methods($maker, $plan)[$method])
                && ($plan['tests'][$method]['signature'] ?? null) === $data['signature']
                && hash_equals($launch->signature($maker, $method), $data['signature']), 409, 'The test is missing or out of date.');
            $plan['verified'][$method] = ['signature' => $data['signature'], 'proof' => $data['proof'], 'actor' => $actor, 'at' => now()->toISOString()];

            return $plan;
        }, true);

        return back()->with('status', 'Seller checkout eligibility updated. Global payment controls are unchanged.');
    }
}
