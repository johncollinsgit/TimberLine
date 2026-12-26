<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\InventoryLevel;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\PickupAsk;
use App\Models\Marketplace\PickupOffer;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

class EventPickupOffers
{
    public const STANDARD_TERMS = 'After the event, we hold resellable items for 48 hours. You can confirm a new pickup or request paid shipping. Uncollected resellable goods are refunded to the original payment method.';

    // Compare final quantities in UTC first. Subtract the two shopping windows exactly once.
    public const LEAD_MINUTES = MarketplaceCardWindow::PAY_MINUTES + MarketplaceCardWindow::CANCEL_MINUTES;

    public function cutoff(Market $market): CarbonInterface
    {
        return $this->marketDeadline($market)->copy()->subMinutes(self::LEAD_MINUTES);
    }

    private function marketDeadline(Market $market): CarbonInterface
    {
        $default = $market->starts_at->copy()->timezone($market->timezone)->subDay()->setTime(17, 0)->utc();

        return $market->pickup_cutoff_at?->lt($default) ? $market->pickup_cutoff_at : $default;
    }

    public function makerCutoff(Market $market, Maker $maker): CarbonInterface
    {
        return $this->makerDeadline($market, $maker)->copy()->subMinutes(self::LEAD_MINUTES);
    }

    private function makerDeadline(Market $market, Maker $maker): CarbonInterface
    {
        $limit = $this->marketDeadline($market);
        $policy = EventPickupPolicy::forMaker($maker);
        if (! isset($policy['order_days_before'], $policy['order_time'])) {
            return $limit;
        }

        // Count local dates, not 24-hour intervals. Use the first occurrence of a repeated
        // hour, and the first valid minute after a spring-forward gap in US zones.
        $local = $market->starts_at->copy()->timezone($market->timezone)
            ->subDays($policy['order_days_before'])->setTimeFromTimeString($policy['order_time'].':00');
        if ($local->format('H:i') !== $policy['order_time']) {
            $local = $local->startOfHour();
        }
        $earlier = $local->copy()->utc()->subHour()->timezone($market->timezone);
        if ($earlier->format('Y-m-d H:i') === $local->format('Y-m-d H:i')) {
            $local = $earlier;
        }

        return $local->lt($limit) ? $local->utc() : $limit;
    }

    public function offerCutoff(PickupOffer $offer): CarbonInterface
    {
        return $this->finalCutoff($offer)->copy()->subMinutes(self::LEAD_MINUTES);
    }

    public function finalCutoff(PickupOffer $offer): CarbonInterface
    {
        $market = $offer->market;
        $cutoff = $this->makerDeadline($market, $offer->maker);
        $days = MakerShippingSetup::prepDays($offer->listing, $offer->maker);
        if (! $days) {
            return $cutoff;
        }
        // Work backwards at the market's local opening hour, including across daylight saving changes.
        $prep = $market->starts_at->copy()->timezone($market->timezone)->subWeekdays($days)->utc();

        return $prep->lt($cutoff) ? $prep : $cutoff;
    }

    public function eligible(PickupOffer $offer): bool
    {
        $program = $offer->program;
        $market = $offer->market;
        $organizer = $program?->organizer;

        return $offer->active && $offer->listing?->status === 'approved' && $offer->maker?->status === 'approved'
            && $offer->listing->maker_id === $offer->maker_id && $program?->active && $organizer?->status === 'approved'
            && $market?->starts_at && $market->ends_at?->gt($market->starts_at)
            && $organizer->market_id === $market->id && $organizer->identity?->active && $market->pickup_location_id
            && in_array($market->pickup_location_id, array_map('intval', $offer->listing->pickup_location_ids ?? []), true)
            && $this->offerCutoff($offer)->isFuture() && app(MarketplaceMarkets::class)->pickupAvailable($offer->maker, $market->pickup_location_id);
    }

    public function snapshot(PickupOffer $offer): array
    {
        $market = $offer->market;
        $policy = EventPickupPolicy::forMaker($offer->maker);
        $days = MakerShippingSetup::prepDays($offer->listing, $offer->maker);

        return ['version' => 1, 'offer_id' => $offer->id, 'market_id' => $market->id, 'market' => $market->name,
            'address' => $market->address, 'timezone' => $market->timezone, 'starts_at' => $market->starts_at->toIso8601String(),
            'ends_at' => $market->ends_at->toIso8601String(), 'cutoff_at' => $this->finalCutoff($offer)->toIso8601String(),
            ...($days !== null ? ['processing_days' => $days] : []),
            'kind' => $offer->kind, 'terms' => $offer->kind === 'resellable' ? EventPickupPolicy::standardTerms($policy) : $offer->terms,
            // Keep version-one signatures valid for pending requests until the maker changes the policy.
            ...($policy['version'] > 1 ? ['policy' => $policy] : []),
            'price_cents' => $offer->listing->price_cents, 'organizer_assignment_id' => $offer->program->organizer_assignment_id,
            'organizer_identity_id' => $offer->program->organizer->identity_id];
    }

    public function agreement(PickupOffer $offer): string
    {
        return hash('sha256', json_encode($this->snapshot($offer), JSON_THROW_ON_ERROR));
    }

    public function availableUnits(PickupOffer $offer): int
    {
        $market = $offer->market;
        $remote = SquarespaceStock::levels($offer->listing);
        if ($remote !== null) {
            return $remote['eb:pickup:'.$market->pickup_location_id] ?? 0;
        }
        $location = config('marketplace.checkout_provider') === 'everbranch'
            ? app(MarketplaceStock::class)->location($offer->listing, 'pickup:'.$market->pickup_location_id)
            : $market->pickupLocation?->shopify_location_gid;

        return (int) InventoryLevel::where('listing_id', $offer->listing_id)->where('shopify_location_gid', $location)->value('quantity');
    }

    public function productChoices(Listing $listing, ?Identity $viewer): array
    {
        $offers = PickupOffer::with('market.pickupLocation', 'program.organizer.identity', 'maker', 'listing')
            ->where('listing_id', $listing->id)->where('active', true)->orderBy('market_id')->get();
        $asks = $viewer ? PickupAsk::whereIn('offer_id', $offers->pluck('id'))->where('identity_id', $viewer->id)
            ->where('status', 'approved')->where('expires_at', '>', now())
            ->where(fn ($q) => $q->whereNull('checkout_id')->orWhereHas('checkout', fn ($checkout) => $checkout->whereIn('status', ['expired', 'cancelled'])))
            ->orderByDesc('quantity')->get()->groupBy('offer_id') : collect();
        $choices = [];
        foreach ($offers as $offer) {
            if (! $this->eligible($offer)) {
                continue;
            }
            $agreement = $this->agreement($offer);
            $ask = $asks->get($offer->id)?->first(fn ($request) => hash_equals($request->terms_hash, $request->approvalHash($offer, $agreement)));
            $max = min(99, $this->availableUnits($offer), $ask?->quantity ?? 99);
            $choices[] = ['offer' => $offer, 'ask' => $ask, 'cutoff' => $this->offerCutoff($offer), 'agreement' => $agreement,
                'terms' => $this->snapshot($offer)['terms'], 'policy' => EventPickupPolicy::forMaker($offer->maker),
                'max' => $max, 'ready' => $max > 0 && ($offer->kind === 'resellable' || $ask)];
        }

        return $choices;
    }

    public function termsFor(Listing $listing, string $group, int $quantity, ?Identity $viewer, array $selection): array
    {
        if (! str_starts_with($group, 'pickup:')) {
            return [];
        }
        $market = Market::where('pickup_location_id', (int) substr($group, 7))->first();
        if (! $market) {
            return [];
        }
        $offer = PickupOffer::where('listing_id', $listing->id)->where('market_id', $market->id)->first();
        abort_unless($offer && $this->eligible($offer), 422, 'The maker has not opened pickup reservations for this event.');
        abort_unless($viewer, 403, 'Sign in to reserve an event pickup and receive reminders.');
        $terms = $this->snapshot($offer);
        $hash = $this->agreement($offer);
        abort_unless(hash_equals($hash, (string) ($selection['agreement'] ?? '')), 422, 'Review the current event pickup terms on the item page.');
        $askId = (int) ($selection['ask_id'] ?? 0);
        if ($offer->kind !== 'resellable' || $askId) {
            $ask = $viewer ? PickupAsk::where('identity_id', $viewer->id)->where('offer_id', $offer->id)->find($askId) : null;
            abort_unless($ask && $ask->status === 'approved' && $ask->expires_at->isFuture() && $quantity <= $ask->quantity
                && hash_equals($ask->approvalHash($offer, $hash), $ask->terms_hash), 422, 'Ask the maker first and wait for their approval of these terms and quantity.');
        }

        return ['pickup_terms' => [...$terms, 'policy' => $terms['policy'] ?? EventPickupPolicy::DEFAULTS,
            'agreement' => $hash, 'agreed_by' => $viewer->id, 'ask_id' => $askId ?: null]];
    }

    public function buyerEmail(Checkout $checkout, string $paymentEmail): string
    {
        if (collect($checkout->snapshot['lines'])->pluck('pickup_terms.offer_id')->filter()->isEmpty()) {
            return $paymentEmail;
        }

        // The account that agreed to the terms owns the private arrangements, including when another person pays.
        return Identity::findOrFail($checkout->identity_id)->email;
    }

    public function bindApprovals(Checkout $checkout): void
    {
        $cutoff = collect($checkout->snapshot['lines'])->pluck('pickup_terms.cutoff_at')->filter()->map(fn ($value) => Carbon::parse($value))->min();
        if ($cutoff) {
            // cutoff_at stays the agreed final deadline for old orders and hosted payment reconciliation.
            // A valid attempt keeps its remaining time to pay after new admissions close.
            abort_unless($cutoff->copy()->subMinutes(self::LEAD_MINUTES)->isFuture(), 422, 'Event pickup reservations have closed.');
            if ($checkout->provider !== 'stripe' || ($checkout->snapshot['manual_card'] ?? false)) {
                $expires = $checkout->created_at->copy()->addMinutes(MarketplaceCardWindow::PAY_MINUTES);
                if ($expires->lt($checkout->expires_at)) {
                    $checkout->update(['expires_at' => $expires]);
                }
            } elseif ($cutoff->lt($checkout->expires_at)) {
                $checkout->update(['expires_at' => $cutoff]);
            }
        }
        foreach ($checkout->snapshot['lines'] as $line) {
            if ($id = $line['pickup_terms']['ask_id'] ?? null) {
                $ask = PickupAsk::where('status', 'approved')->where('expires_at', '>', now())->lockForUpdate()->findOrFail($id);
                if ($ask->checkout_id && $ask->checkout_id !== $checkout->id) {
                    abort_unless(in_array($ask->checkout?->status, ['expired', 'cancelled'], true), 409, 'The maker approval is attached to an earlier checkout.');
                }
                $ask->update(['checkout_id' => $checkout->id]);
            }
        }
    }
}
