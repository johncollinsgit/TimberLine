<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\PickupLocation;
use App\Services\ManagedWebsite\WebsiteStripeService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

/** The seller opts into a lane. Only HQ can attest to its end-to-end rehearsal. */
class SellerLaunch
{
    public const PATHS = ['community' => 'Profile & videos', 'shopify' => 'Shopify', 'marketplace' => 'Markets & Makers', 'both' => 'Both checkouts'];

    public function enforced(): bool
    {
        return app()->isProduction() || (! app()->environment('testing') && app(WebsiteStripeService::class)->live()) || config('marketplace.seller_checks');
    }

    private function key(Maker $maker): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'marketsandmakers/seller-launch/'.$maker->id)->toString();
    }

    public function plan(Maker $maker): array
    {
        return Operation::where('kind', 'seller_launch')->where('uuid', $this->key($maker))->first()?->payload ?? [];
    }

    public function revision(array $plan): string
    {
        return hash('sha256', json_encode($plan, JSON_THROW_ON_ERROR));
    }

    public function save(Maker $maker, string $revision, int $actor, string $action, callable $edit, bool $operator = false): void
    {
        DB::transaction(function () use ($maker, $revision, $actor, $action, $edit, $operator) {
            $maker = Maker::lockForUpdate()->findOrFail($maker->id);
            $plan = $this->plan($maker);
            abort_unless(hash_equals($this->revision($plan), $revision), 409, 'Shop setup changed. Reload before continuing.');
            $next = $edit($plan, $maker);
            Operation::updateOrCreate(['uuid' => $this->key($maker)], ['kind' => 'seller_launch', 'subject_id' => $maker->id,
                'status' => isset($next['submitted']) ? 'submitted' : 'draft', 'payload' => $next]);
            Audit::create([($operator ? 'actor_user_id' : 'identity_id') => $actor, 'action' => 'seller_launch.'.$action, 'subject_id' => $maker->id,
                'details' => ['path' => $next['path'] ?? null, 'revision' => $this->revision($next)]]);
        });
    }

    public function methods(Maker $maker, array $plan): array
    {
        $methods = [];
        $path = $plan['path'] ?? '';
        if (in_array($path, ['shopify', 'both'], true)) {
            $methods['shopify'] = 'Shopify';
        }
        if (in_array($path, ['marketplace', 'both'], true)) {
            $setup = MakerShippingSetup::forMaker($maker);
            // The invited studio item is pickup-only. Leave the maker's normal shipping settings intact.
            if (($setup['shipping'] ?? false) && (! $setup['pickup'] || ! $this->studioItem($maker))) {
                $methods['shipping'] = 'FedEx shipping';
            }
            if ($setup['pickup'] ?? false) {
                $methods['pickup'] = 'Pickup';
            }
        }

        return $methods;
    }

    /** Explain missing pickup prerequisites without changing enrollment, stock or test results. */
    public function pickupGap(Maker $maker): ?string
    {
        if ($maker->status !== 'approved' || $this->studioItem($maker)) {
            return null;
        }

        // Only consider standalone locations and this maker's confirmed dates, then apply
        // the same studio, cancellation and cutoff checks as the actual pickup test.
        $dates = Market::whereNotNull('pickup_location_id')->select('pickup_location_id');
        $confirmed = (clone $dates)->where('status', 'published')->where('ends_at', '>', now())
            ->whereHas('makers', fn ($query) => $query->whereKey($maker->id)->where('marketplace_market_makers.status', 'approved'));
        $locations = PickupLocation::where('active', true)
            ->where(fn ($query) => $query->whereNotIn('id', $dates)->orWhereIn('id', $confirmed))->get();
        $markets = app(MarketplaceMarkets::class);
        $gap = 'location';
        foreach ($locations as $place) {
            if (! $markets->pickupAvailable($maker, $place->id)) {
                continue;
            }
            if ($place->hasValidTaxAddress()) {
                return null;
            }
            $gap = 'address';
        }

        return $gap;
    }

    public function signature(Maker $maker, string $method): string
    {
        $data = match ($method) {
            'shipping' => [app(MarketplaceFedEx::class)->account(), array_intersect_key(MakerShippingSetup::forMaker($maker),
                array_flip(['shipping', 'origin', 'return', 'packages', 'items', 'processing_days', 'processing_days_by_listing']))],
            'pickup' => [EventPickupPolicy::forMaker($maker), array_intersect_key(MakerShippingSetup::forMaker($maker), array_flip(['processing_days', 'processing_days_by_listing']))],
            'shopify' => StoreOrderChannels::connections($maker)->map(fn ($row) => [
                $row->id, $row->payload['domain'] ?? null, $row->payload['installed_at'] ?? null, $row->payload['mode'] ?? null,
            ])->all(),
        };
        if ($method === 'pickup' && ($studioId = ShopifyLocationStock::pilotListingId($maker))) {
            $listing = $maker->listings()->find($studioId);
            $place = app(StudioPickup::class)->deliveryLocation($maker, $studioId);
            $data[] = [config('marketplace.shopify_stock_pilot'), $listing?->revision, $listing ? ShopifyLocationStock::binding($listing)?->payload : null,
                $listing ? MakerShippingSetup::prepDays($listing, $maker) : null,
                $place?->only('id', 'name', 'address', 'instructions', 'tax_address')];
        }

        return hash('sha256', json_encode([$maker->id, $method, $data], JSON_THROW_ON_ERROR));
    }

    public function passed(Maker $maker, array $plan, string $method): bool
    {
        return isset($plan['submitted'], $plan['rights'], $plan['verified'][$method])
            && isset($this->methods($maker, $plan)[$method])
            && $plan['verified'][$method]['signature'] === $this->signature($maker, $method);
    }

    public function allowed(Listing $listing, string $method, bool $checkStock = true): bool
    {
        $remote = SquarespaceStock::levels($listing);
        if ($remote !== null && (! $remote || ($checkStock && max($remote) < 1))) {
            return false;
        }
        if ($binding = ShopifyLocationStock::binding($listing)) {
            if ($method !== 'pickup' || ! app(ShopifyLocationStock::class)->studioGroup($listing, $binding)) {
                return false;
            }
        }
        if (! $this->enforced() || config('marketplace.checkout_provider') !== 'everbranch') {
            return true;
        }
        $maker = $listing->maker;
        if (! $this->passed($maker, $this->plan($maker), $method)) {
            return false;
        }
        if ($method === 'shipping') {
            return app(MarketplaceFedEx::class)->configured() && config('marketplace.fedex.labels')
                && ! app(MarketplaceLabels::class)->blocked($maker->id)
                && isset(MakerShippingSetup::forMaker($maker)['items'][$listing->id])
                && (! $checkStock || ($remote['eb:shipping:'.$maker->id] ?? 0) > 0
                    || $listing->levels()->where('shopify_location_gid', 'eb:shipping:'.$maker->id)->where('quantity', '>', 0)->exists());
        }

        return true;
    }

    public function guard(Listing $listing, string $group, bool $checkStock = true): void
    {
        if (! $this->allowed($listing, $group === 'shipping' ? 'shipping' : 'pickup', $checkStock)) {
            throw ValidationException::withMessages(['checkout' => 'This maker is still preparing that delivery option. You can save this item for later.']);
        }
    }

    public function hosted(ChannelVariant $row): bool
    {
        if (! $this->enforced()) {
            return true;
        }

        $plan = $this->plan($row->maker);
        $installationId = StoreOrderChannels::installationId($row);

        return isset($plan['tests']['shopify']['stores'][$installationId])
            && $plan['tests']['shopify']['stores'][$installationId] === $row->shop_domain
            && $this->passed($row->maker, $plan, 'shopify');
    }

    public function summary(Maker $maker): array
    {
        $plan = $this->plan($maker);
        $listings = $maker->listings()->where('status', 'approved')->with('levels')->get();
        $rates = app(MarketplaceRates::class);
        $accepted = $listings->filter(fn ($item) => $rates->accepted($item));
        $methods = $this->methods($maker, $plan);
        $native = in_array($plan['path'] ?? '', ['marketplace', 'both'], true);
        $promised = Audit::where('action', MakerPromise::ACTION)->where('subject_id', $maker->id)
            ->whereIn('identity_id', $maker->memberships()->where('role', 'owner')->where('active', true)->select('identity_id'))->exists();
        $studio = $maker->status === 'approved' && MakerVideo::invited($maker->id);
        $connections = StoreOrderChannels::connections($maker);
        $connected = $connections->isNotEmpty();
        $billingDomains = $connections->map(fn ($install) => $install->payload['domain'] ?? null)->filter()->unique();
        $hosted = ChannelVariant::publiclyVisible()->where('maker_id', $maker->id)->whereIn('shop_domain', $billingDomains)->get()
            ->filter(fn ($row) => $connections->contains(fn ($install) => StoreOrderChannels::matches($row, $install)));
        $terms = $hosted->contains(fn ($row) => Operation::where('uuid', app(StoreOrderChannels::class)->receiptKey($row))
            ->where('kind', 'hosted_store_terms')->where('status', 'accepted')->exists());
        $checked = [];
        foreach ($methods as $method => $label) {
            $signature = $this->signature($maker, $method);
            $checked[$method] = ['signature' => $signature, 'passed' => $this->passed($maker, $plan, $method),
                'tested' => ($plan['tests'][$method]['signature'] ?? null) === $signature];
        }
        $revision = $this->revision($plan);
        $path = $plan['path'] ?? ($connected ? 'shopify' : 'community');

        return compact('plan', 'path', 'methods', 'listings', 'accepted', 'hosted', 'terms', 'native', 'promised', 'studio', 'connected', 'connections', 'checked', 'revision');
    }

    /** Identify the one invited studio product without polling Shopify or assuming it is approved. */
    private function studioItem(Maker $maker): ?array
    {
        if (config('marketplace.checkout_provider') !== 'everbranch' || config('marketplace.stripe_platform.event_cards')) {
            return null;
        }
        $pairs = MarketplacePilotParticipants::entries('pilot_maker_listings', 2);
        if (count($pairs) !== 1 || ! str_starts_with($pairs[0], $maker->id.':')) {
            return null;
        }
        $item = $maker->listings()->find((int) explode(':', $pairs[0])[1]);
        $binding = $item ? ShopifyLocationStock::binding($item) : null;
        if (! $binding || (int) $binding->subject_id !== $item->id
            || ! isset($binding->payload['variant'], $binding->payload['location'])
            || ! app(StudioPickup::class)->stockPickup($maker, $item->id, $binding->payload)) {
            return null;
        }

        return [$item, $binding];
    }

    public function studioSetup(Maker $maker, array $summary): ?array
    {
        if (! isset($summary['methods']['pickup']) || ! ($pair = $this->studioItem($maker))) {
            return null;
        }
        [$item, $binding] = $pair;
        $place = app(StudioPickup::class)->deliveryLocation($maker, $item->id);
        $waiting = match (true) {
            ! app(MarketplaceRates::class)->accepted($item) => 'Review your maker agreement to continue.',
            $item->status !== 'approved' => 'Pickup testing opens after product approval.',
            ! $place || ! $place->hasValidTaxAddress() || ! filled($place->instructions) => 'Our team needs to confirm the studio pickup details.',
            ! app(ShopifyLocationStock::class)->studioGroup($item, $binding) => 'Our team needs to connect the studio stock.',
            default => null,
        };

        return ['title' => $item->title, 'status' => $item->status, 'waiting' => $waiting,
            'prep' => MakerShippingSetup::prepDays($item, $maker)];
    }

    public function rehearsal(Maker $maker, string $method, ?array $address): array
    {
        $s = $this->summary($maker);
        abort_unless(isset($s['methods'][$method]) && $maker->status === 'approved', 422);
        $signature = $this->signature($maker, $method);
        if ($method === 'shopify') {
            $stores = [];
            foreach ($s['hosted'] as $row) {
                $installationId = StoreOrderChannels::installationId($row);
                if ($installationId && ! isset($stores[$installationId]) && app(StoreOrderChannels::class)->configured($row)) {
                    $stores[$installationId] = $row->shop_domain;
                }
            }
            if ($stores) {
                return compact('signature', 'stores') + ['summary' => 'Shopify checkout checks passed for '.implode(', ', $stores).'.'];
            }
            throw ValidationException::withMessages(['shopify' => 'Check the store’s Shopify checkout status. Share an available variant and accept its commission terms before testing.']);
        }
        $studioId = $method === 'pickup' ? ShopifyLocationStock::pilotListingId($maker) : null;
        $setup = $method === 'pickup' ? $this->studioSetup($maker, $s) : null;
        if (isset($setup['waiting'])) {
            throw ValidationException::withMessages(['test' => $setup['waiting']]);
        }
        foreach ($s['accepted'] as $item) {
            if ($studioId && $item->id !== $studioId) {
                continue;
            }
            $item->setRelation('maker', $maker);
            $levels = $item->levels->where('quantity', '>', 0)->pluck('shopify_location_gid')->all();
            if ($studioId) {
                $levels = array_keys(array_filter(app(ShopifyLocationStock::class)->studioLevels($item) ?? []));
            } elseif (($remote = SquarespaceStock::levels($item)) !== null) {
                $levels = array_keys(array_filter($remote));
            }
            if ($method === 'shipping' && $item->shipping && in_array('eb:shipping:'.$maker->id, $levels, true)
                && isset(MakerShippingSetup::forMaker($maker)['items'][$item->id])) {
                $service = app(MarketplaceFedEx::class);
                $rates = $service->rate($service->pack([['listing' => $item, 'quantity' => 1]]), $address);

                return compact('signature') + ['summary' => $item->title.' · FedEx Ground $'.number_format($rates['ground'][0]['cents'] / 100, 2)];
            }
            if ($method === 'pickup') {
                foreach ($item->pickup_location_ids ?? [] as $location) {
                    $place = PickupLocation::find($location);
                    if (! $place || ! in_array('eb:pickup:'.$location, $levels, true) || ! app(MarketplaceMarkets::class)->pickupAvailable($maker, $location, $item->id)
                        || ! $place->hasValidTaxAddress()) {
                        continue;
                    }
                    if (\App\Models\Marketplace\Market::where('pickup_location_id', $location)->exists()
                        && ! collect(app(EventPickupOffers::class)->productChoices($item, null))->contains(fn ($c) => (int) $c['offer']->market->pickup_location_id === (int) $location && $c['ready'])) {
                        continue;
                    }

                    if ($studioId && (! filled($place->instructions) || ! app(StudioPickup::class)->deliveryLocation($maker, $studioId)?->is($place))) {
                        continue;
                    }
                    $instructions = $studioId ? $place->instructions : EventPickupPolicy::standardTerms(EventPickupPolicy::forMaker($maker));

                    return compact('signature') + ['summary' => $item->title.' · '.$place->name.' · '.$instructions];
                }
            }
        }

        if ($setup) {
            throw ValidationException::withMessages(['test' => 'Check that '.$setup['title'].' is available in Shopify at your studio, then try again.']);
        }

        throw ValidationException::withMessages(['test' => 'Check approved products, accepted terms and dedicated stock for this delivery option. Market pickup also needs an active offer and a confirmed location.']);
    }
}
