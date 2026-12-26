<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\PickupLocation;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** Only move allocations in the buyer's bag. Checkout still reserves and prices them. */
final class BagDelivery
{
    public function __construct(private EventPickupOffers $offers, private SellerLaunch $launch, private MarketplaceAccess $access) {}

    /** Fresh choices and any existing checkouts in the same bag session. */
    public function forNewItems(Request $request, Collection $listings): array
    {
        $context = $this->context($request, $listings, []);
        $selections = [];
        foreach ($listings as $listing) {
            [$options] = $this->available($listing, 1, null, $context);
            $selections[$listing->id] = $options;
        }

        return ['options' => $selections, 'holds' => $context['holds']];
    }

    private function context(Request $request, Collection $listings, array $groups): array
    {
        $viewer = $this->access->identity($request);
        $holds = Checkout::where('session_hash', app(MarketplaceCheckout::class)->owner($request))
            ->whereIn('status', ['creating', 'sending', 'unknown', 'ready', ...MarketplaceCardWindow::OPEN, 'wallet_ready', 'wallet_session', 'wallet_submitting', 'wallet_submitted', 'wallet_unknown', 'paypal_ready', 'paypal_creating', 'paypal_approval', 'paypal_capture_sending', 'paypal_capture_unknown'])
            ->orderBy('id')->get(['group_key', 'uuid', 'identity_id']);
        $held = $holds->pluck('group_key')->all();
        $ids = $listings->flatMap(fn ($listing) => $listing->pickup_location_ids ?? [])->merge(
            collect($groups)->filter(fn ($group) => str_starts_with($group, 'pickup:'))->map(fn ($group) => (int) substr($group, 7))
        )->unique();
        $locations = PickupLocation::whereIn('id', $ids)->where('active', true)->get()->keyBy('id');
        $markets = Market::whereIn('pickup_location_id', $ids)->get()->keyBy('pickup_location_id');

        return compact('viewer', 'held', 'holds', 'locations', 'markets');
    }

    private function available(Listing $listing, int $quantity, ?string $from, array $context): array
    {
        ['viewer' => $viewer, 'held' => $held, 'locations' => $locations, 'markets' => $markets] = $context;
        $options = $eventLimits = $smaller = [];
        $maximum = null;
        if ($listing->status === 'approved' && $listing->maker->status === 'approved' && ! in_array($from, $held, true)) {
            $native = config('marketplace.checkout_provider') === 'everbranch';
            $external = $native ? (SquarespaceStock::levels($listing) ?? app(ShopifyLocationStock::class)->studioLevels($listing)) : null;
            $stock = $native ? ($external === null ? $listing->levels->pluck('quantity', 'shopify_location_gid') : collect($external)) : null;
            if ($native && $from !== null) {
                $maximum = min(99, (int) $stock->get(app(MarketplaceStock::class)->location($listing, $from), 0));
            }
            if ($listing->shipping && $this->launch->allowed($listing, 'shipping') && (! $native || $stock->get('eb:shipping:'.$listing->maker_id, 0) >= 1)) {
                $options['shipping'] = ['title' => 'Ship to me'];
            }
            if ($listing->pickup_location_ids && $this->launch->allowed($listing, 'pickup')) {
                foreach ($listing->pickup_location_ids as $id) {
                    if ($markets->has($id) || ! $locations->has($id) || ($native && $stock->get('eb:pickup:'.$id, 0) < 1)) {
                        continue;
                    }
                    if (app(MarketplaceMarkets::class)->pickupAvailable($listing->maker, (int) $id, $listing->id)) {
                        $options['pickup:'.$id] = ['title' => $locations[$id]->name, 'address' => $locations[$id]->address];
                    }
                }
                if ($viewer) {
                    foreach ($this->offers->productChoices($listing, $viewer) as $choice) {
                        $market = $choice['offer']->market;
                        $id = $market->pickup_location_id;
                        if ($native && $from === 'pickup:'.$id) {
                            $maximum = min($maximum, $choice['max']);
                        }
                        if (! $choice['ready'] || $choice['max'] < ($native ? 1 : $quantity) || ! $locations->has($id)
                            || $markets->get($id)?->id !== $market->id) {
                            continue;
                        }
                        $target = 'pickup:'.$id;
                        $eventLimits[$target] = $choice['max'];
                        $options[$target] = [
                            'title' => $market->name, 'address' => $market->address, 'market_slug' => $market->slug,
                            ...($from === 'pickup:'.$id ? ['offer_id' => $choice['offer']->id] : []),
                            'booth' => app(EventBooths::class)->current($market->id, $listing->maker_id),
                            'window' => $market->starts_at->copy()->timezone($market->timezone)->format('D, M j · g:i a').' – '.$market->ends_at->copy()->timezone($market->timezone)->format('g:i a T'),
                            'cutoff' => $choice['cutoff']->copy()->timezone($market->timezone)->format('M j, g:i a T'),
                            'cutoff_at' => $choice['cutoff']->copy()->timezone($market->timezone)->toIso8601String(),
                            ...($from === null ? ['custom' => $choice['offer']->kind === 'resellable' ? null : EventPickupPolicy::options($choice['policy'])] : []),
                            'terms' => $choice['terms'], 'agreement' => $choice['agreement'], 'ask_id' => $choice['ask']?->id,
                        ];
                    }
                }
            }
            if ($native && $from !== null && ! isset($options[$from])) {
                $maximum = 0;
            }
        }
        if ($options && ($from === null || $native)) {
            foreach (array_keys($options) as $target) {
                if (in_array($target, $held, true)) {
                    unset($options[$target]);

                    continue;
                }
                $units = $native ? $stock->get(app(MarketplaceStock::class)->location($listing, $target), 0)
                    : $listing->levels->firstWhere('shopify_location_gid', $target === 'shipping'
                        ? $listing->shipping_location_gid : $locations->get((int) substr($target, 7))?->shopify_location_gid)?->quantity;
                $limit = min((int) $units, $eventLimits[$target] ?? 99, 99);
                if ($limit < $quantity) {
                    if ($native && $limit > 0) {
                        $smaller[$target] = $options[$target] + ['quantity' => $limit, 'previous_quantity' => $quantity, 'same_delivery' => $target === $from];
                    }
                    unset($options[$target]);
                } elseif ($from === null) {
                    $options[$target]['limit'] = $limit;
                }
            }
        }

        return [$options, $maximum, $smaller];
    }

    public function choices(Request $request, array $groups): array
    {
        $cart = $request->session()->get('marketplace_cart', []);
        $all = $items = $blocked = [];
        $lines = collect($groups)->pluck('lines')->collapse();
        $context = $this->context($request, $lines->pluck('listing'), array_keys($groups));
        ['held' => $held, 'viewer' => $viewer] = $context;
        foreach ($lines as $line) {
            $key = $line['key'];
            $listing = $line['listing'];
            $from = $cart[$key]['group'];
            [$options, $maximum, $smaller] = $this->available($listing, $line['quantity'], $from, $context);
            $current = $options[$from] ?? null;
            $heldHere = in_array($from, $held, true);
            $changed = ($line['agreement'] ?? null) !== ($current['agreement'] ?? null)
                || (isset($line['ask_id']) && (int) $line['ask_id'] !== ($current['ask_id'] ?? null));
            if (! $heldHere && (! $current || $changed)) {
                $blocked[$from] = true;
            }
            $items[$key] = ['current' => $current, 'held' => $heldHere, 'maximum' => $maximum, 'review' => ! $heldHere && (! $current || $changed),
                'days' => MakerShippingSetup::prepDays($listing), 'options' => []];
            $choices = $current ? $options : $options + $smaller;
            foreach ($choices as $target => $option) {
                if (in_array($target, $held, true)) {
                    continue;
                }
                $same = $from === $target;
                if (! $same && isset($cart[$listing->id.':'.$target])) {
                    continue;
                }
                $option += ['target' => $target, 'key' => $key, 'maker' => $listing->maker->name, 'title_item' => $listing->title, 'quantity' => $line['quantity']];
                if (isset($option['agreement']) && ! isset($option['previous_quantity'])) {
                    $all[$target][] = $option;
                }
                if (! $same || $changed || isset($option['previous_quantity'])) {
                    $items[$key]['options'][] = $this->bundle([$option]);
                }
            }
        }
        $together = [];
        if ($lines->count() > 1 && $lines->pluck('listing.id')->unique()->count() === $lines->count()) {
            foreach ($all as $target => $options) {
                if (count($options) === $lines->count() && count($groups[$target]['lines'] ?? []) !== $lines->count()) {
                    $together[] = $this->bundle($options);
                }
            }
        }

        return compact('items', 'together', 'blocked', 'viewer');
    }

    public function quantity(Request $request, MarketplaceCheckout $checkout, string $key, int $previous, int $quantity): void
    {
        abort_unless(config('marketplace.checkout_provider') === 'everbranch', 404);
        $groups = $checkout->groups($request);
        $cart = $request->session()->get('marketplace_cart', []);
        $entry = $cart[$key] ?? null;
        $group = $entry['group'] ?? '';
        $line = collect($groups[$group]['lines'] ?? [])->firstWhere('key', $key);
        if (! $line || ! in_array($line['quantity'], [$previous, $quantity], true)) {
            throw ValidationException::withMessages(['quantity' => 'Your bag changed. Review the current quantity.'])->redirectTo('/cart');
        }
        $checkout->requireEditable($request, $group);
        // Recheck the requested count against the original location, terms and approved pickup quantity.
        $line['quantity'] = $quantity;
        $plan = $this->choices($request, [$group => ['lines' => [$line]]]);
        $row = $plan['items'][$key];
        if ($row['held'] || $row['review'] || $quantity > $row['maximum'] || ! app(ExternalOrderStores::class)->available($line['listing'], $quantity)) {
            throw ValidationException::withMessages(['quantity' => 'That quantity isn’t available for this delivery. Review your bag.'])->redirectTo('/cart');
        }
        $this->offers->termsFor($line['listing'], $group, $quantity, $plan['viewer'], $entry);
        // Absolute quantities make double clicks idempotent. Keep the original attribution and approvals.
        $cart[$key]['quantity'] = $quantity;
        $request->session()->put('marketplace_cart', $cart);
    }

    private function bundle(array $options): array
    {
        return ['title' => $options[0]['title'], 'lines' => $options, 'token' => hash_hmac('sha256', json_encode($options, JSON_THROW_ON_ERROR), config('app.key'))];
    }

    public function change(Request $request, MarketplaceCheckout $checkout): void
    {
        $request->validate(['choice' => 'required|string|size:64']);
        $plan = $this->choices($request, $checkout->groups($request));
        $bundles = collect($plan['items'])->pluck('options')->collapse()->concat($plan['together']);
        $choice = $bundles->first(fn ($option) => hash_equals($option['token'], $request->input('choice')));
        if (! $choice) {
            throw ValidationException::withMessages(['choice' => 'Availability changed. Review delivery again.']);
        }
        if (isset($choice['lines'][0]['agreement'])) {
            $request->validate(['accept' => 'accepted']);
        }
        $cart = $request->session()->get('marketplace_cart');
        foreach ($choice['lines'] as $option) {
            $entry = $cart[$option['key']];
            $checkout->requireEditable($request, $entry['group']);
            $checkout->requireEditable($request, $option['target']);
            $listing = Listing::findOrFail($entry['listing_id']);
            $selection = array_filter(array_intersect_key($option, ['agreement' => true, 'ask_id' => true]));
            $this->launch->guard($listing, $option['target']);
            $quantity = $option['quantity'];
            if (isset($option['previous_quantity']) && ! app(ExternalOrderStores::class)->available($listing, $quantity)) {
                throw ValidationException::withMessages(['choice' => 'Availability changed. Review delivery again.'])->redirectTo('/cart');
            }
            $this->offers->termsFor($listing, $option['target'], $quantity, $plan['viewer'], $selection);
            unset($cart[$option['key']],$entry['agreement'],$entry['ask_id']);
            $entry['group'] = $option['target'];
            $entry['quantity'] = $quantity;
            $cart[$listing->id.':'.$entry['group']] = [...$entry, ...$selection];
        }
        $request->session()->put('marketplace_cart', $cart);
        $request->session()->forget('marketplace_fedex_quote');
    }
}
