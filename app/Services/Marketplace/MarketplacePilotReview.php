<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Listing;
use App\Models\Marketplace\PickupLocation;
use Illuminate\Http\Request;

/** Operator evidence applies only to the invitation list and delivery options that were reviewed. */
final readonly class MarketplacePilotReview
{
    private function __construct(
        public string $scope,
        public bool $configured,
        public ?string $pickupGroup,
        public ?string $pickupLabel,
    ) {}

    public static function current(): ?self
    {
        $pilot = app(MarketplacePilotAccess::class);
        if (! $pilot->active()) {
            return null;
        }
        $items = MarketplacePilotParticipants::entries('pilot_maker_listings', 2);
        $recipients = MarketplacePilotParticipants::entries('pilot_payout_maker_ids');
        $events = (bool) config('marketplace.stripe_platform.event_cards');
        $selection = config('marketplace.shopify_stock_pilot');
        $ids = array_map(fn (string $pair) => explode(':', $pair)[1], $items);
        $listings = Listing::whereKey($ids)->orderBy('id')->get()->keyBy('id');
        $delivery = $listings->map(fn (Listing $item) => [
            $item->maker_id, $item->revision, $item->status, $item->shipping, $item->pickup_location_ids,
        ]);
        $studio = null;
        $singleStudio = ! $events && count($items) === 1 && is_string($selection)
            && preg_match('/^([1-9][0-9]*):([1-9][0-9]*):([1-9][0-9]*)$/D', $selection, $parts)
            && $items[0] === $parts[1].':'.$parts[2] && $recipients === [$parts[1]];
        if ($singleStudio) {
            $listing = $listings->get($parts[2]);
            $binding = $listing?->status === 'approved' && (string) $listing->maker_id === $parts[1] && $listing->maker?->status === 'approved'
                ? ShopifyLocationStock::binding($listing) : null;
            $group = $binding ? app(ShopifyLocationStock::class)->studioGroup($listing, $binding) : null;
            if ($group === 'pickup:'.$parts[3] && ($place = PickupLocation::where('active', true)->find($parts[3]))) {
                $studio = [
                    'group' => $group, 'label' => $listing->title.' · '.$place->name,
                    'address' => $place->address, 'instructions' => $place->instructions, 'tax_address' => $place->tax_address,
                    // An unsaved suggestion and a maker's confirmed two-day promise are different.
                    'prep_days' => MakerShippingSetup::prepDays($listing), 'lead_time' => $listing->lead_time,
                    'signature' => app(SellerLaunch::class)->signature($listing->maker, 'pickup'),
                    'profile' => app(MarketplaceAccess::class)->settings()->readiness['studio_pickups'][$listing->maker_id] ?? null,
                ];
            }
        }
        $scope = hash('sha256', json_encode([
            'v1', app(MarketplaceStripePlatform::class)->fingerprint(), app(MarketplaceAccess::class)->store()?->id,
            MarketplacePilotParticipants::entries('pilot_buyer_ids'), $items, $recipients, $events, $selection, $delivery, $studio,
        ], JSON_THROW_ON_ERROR));

        return new self($scope, $pilot->configured() && (! $singleStudio || $studio !== null), $studio['group'] ?? null, $studio['label'] ?? null);
    }

    public function approved(array $readiness, string $check): bool
    {
        $record = $readiness['pilot_review'] ?? [];

        return $this->configured && ($record['scope'] ?? null) === $this->scope && ($record[$check] ?? false) === true;
    }

    public function blockers(array $readiness): array
    {
        $reasons = [];
        if (! $this->approved($readiness, 'access')) {
            $reasons[] = 'Verify invited shoppers and blocked guest checkout.';
        }
        if (! $this->approved($readiness, 'delivery')) {
            $reasons[] = $this->pickupGroup ? 'Approve studio pickup for this item.' : 'Approve delivery for the current pilot.';
        }

        return $reasons;
    }

    public static function save(Request $request, array $readiness): array
    {
        $review = self::current();
        $message = 'Checkout access changed. Reload and review the current settings.';
        if (! $review) {
            abort_if($request->hasAny(['pilot_scope', 'pilot_access', 'pilot_delivery']), 409, $message);
            unset($readiness['pilot_review']);
            $readiness['guest_checkout'] = $request->boolean('guest_checkout');
            $readiness['shipping'] = $request->boolean('shipping');

            return $readiness;
        }

        abort_unless($request->input('pilot_scope') === $review->scope && ! $request->hasAny(['guest_checkout', 'shipping']), 409, $message);
        $request->validate(['pilot_access' => 'sometimes|accepted', 'pilot_delivery' => 'sometimes|accepted']);
        abort_if(! $review->configured && $request->hasAny(['pilot_access', 'pilot_delivery']), 409, $message);

        // A narrow review must never leave the unrestricted launch checks enabled.
        $readiness['guest_checkout'] = $readiness['shipping'] = false;
        $readiness['pilot_review'] = [
            'scope' => $review->scope, 'access' => $request->boolean('pilot_access'), 'delivery' => $request->boolean('pilot_delivery'),
        ];

        return $readiness;
    }
}
