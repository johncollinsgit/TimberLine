<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Audit;
use App\Models\Marketplace\EventPickupLine;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\PickupAsk;
use App\Models\Marketplace\PickupOffer;
use App\Models\Marketplace\PickupProgram;
use App\Services\Marketplace\EventPacking;
use App\Services\Marketplace\EventPickupOffers;
use App\Services\Marketplace\EventPickupPolicy;
use App\Services\Marketplace\MarketNotices;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\OrderCorrespondence;
use App\Services\Marketplace\StudioPickup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EventPickupController extends Controller
{
    public function __construct(private MarketplaceAccess $access, private EventPickupOffers $offers) {}

    public function program(Request $request, int $market)
    {
        $viewer = $this->access->identity($request);
        abort_unless($viewer, 403);
        $data = $request->validate(['enabled' => 'required|boolean']);
        DB::transaction(function () use ($market, $viewer, $data): void {
            $event = Market::where('status', 'published')->whereNotNull('pickup_location_id')->lockForUpdate()->findOrFail($market);
            $organizers = MarketOrganizer::where('market_id', $event->id)->where('status', 'approved')
                ->whereHas('identity', fn ($q) => $q->where('active', true))->lockForUpdate()->get();
            $claim = $organizers->firstWhere('identity_id', $viewer->id);
            abort_unless($claim, 403);
            if ($data['enabled']) {
                abort_unless($event->pickupLocation?->active && $this->offers->cutoff($event)->isFuture(), 409, 'This date is no longer available for new reservations.');
            }
            $program = PickupProgram::find($market);
            abort_unless($program ? $program->organizer_assignment_id === $claim->id : $organizers->count() === 1, 409, 'The marketplace operator must designate the organizer for this event.');
            PickupProgram::updateOrCreate(['market_id' => $market], ['organizer_assignment_id' => $claim->id, 'active' => (bool) $data['enabled']]);
        });

        return back()->withFragment('event-pickups')->with('status', $data['enabled'] ? 'New pickup reservations are open.' : 'New pickup reservations are closed. Existing orders keep their pickup arrangements.');
    }

    public function maker(Request $request, int $makerId)
    {
        $maker = $this->access->maker($request, $makerId);
        $markets = Market::where('status', 'published')->where('ends_at', '>', now())->whereNotNull('pickup_location_id')
            ->whereHas('pickupProgram', fn ($q) => $q->where('active', true)->whereHas('organizer', fn ($organizer) => $organizer
                ->where('status', 'approved')->whereHas('identity', fn ($identity) => $identity->where('active', true))))
            ->whereNull('superseded_by_market_id')->whereHas('pickupLocation', fn ($q) => $q->where('active', true))
            ->whereHas('makers', fn ($q) => $q->where('marketplace_makers.id', $maker->id)->where('marketplace_makers.status', 'approved')
                ->where('marketplace_market_makers.status', 'approved'))->orderBy('starts_at')->get();
        app(MarketNotices::class)->attach($markets);
        $markets = $markets->filter(fn (Market $market) => ! $market->hasCancellationNotice
            && $this->offers->makerCutoff($market, $maker)->isFuture()
            && app(StudioPickup::class)->permits($maker, $market->pickup_location_id));

        // A link for a closed date must never silently switch to another event.
        $pickupDate = $request->has('market') ? $markets->firstWhere('id', $request->integer('market')) : $markets->first();
        $listings = $pickupDate ? $maker->listings()->where('status', 'approved')->orderBy('title')->get()
            ->filter(function ($listing) use ($pickupDate, $maker) {
                if (! in_array($pickupDate->pickup_location_id, array_map('intval', $listing->pickup_location_ids ?? []), true)) {
                    return false;
                }

                $offer = (new PickupOffer)->setRelation('market', $pickupDate)->setRelation('listing', $listing)->setRelation('maker', $maker);

                return $this->offers->offerCutoff($offer)->isFuture();
            }) : collect();
        $activeOffers = PickupOffer::with('market', 'listing', 'maker')->where('maker_id', $makerId)->where('active', true)->get();
        $asks = PickupAsk::with('offer.market', 'offer.listing')->whereIn('offer_id', PickupOffer::select('id')->where('maker_id', $makerId))
            ->where('status', 'pending')->where('expires_at', '>', now())->orderBy('expires_at')->paginate(20);

        $resolutions = EventPickupLine::with('line.order', 'market')->whereHas('line', fn ($q) => $q->where('maker_id', $makerId)
            ->whereNull('fulfilled_at')->whereColumn('refunded_quantity', '<', 'quantity'))
            ->where(fn ($q) => $q->whereIn('status', ['alternative_requested', 'shipping_requested', 'shipping_paid', 'maker_review', 'refund_review'])
                ->orWhere(fn ($work) => $work->where('status', 'reserved')->whereIn('terms->kind', ['personalized', 'perishable'])
                    ->whereHas('line.order', fn ($order) => $order->where('status', 'partially_refunded')->where('review_required', false)))
                ->orWhere(fn ($held) => $held->whereIn('status', ['reserved', 'shipping_suggested', 'shipping_offered', 'alternative_offered', 'alternative_confirmed'])
                    ->whereHas('line.order', fn ($order) => $order->where('review_required', true)->whereIn('review_reason', \App\Models\Marketplace\Order::PICKUP_HOLDS))))
            ->orderBy('resolve_at')->paginate(25, ['*'], 'arrangements')->fragment('arrangements');

        $returns = EventPickupLine::with('line')->whereHas('line', fn ($q) => $q->where('maker_id', $makerId))
            ->where('status', 'refunded')->whereNotNull('refund_key')->whereNotIn('order_line_id', Audit::select('subject_id')->where('action', 'pickup.stock_reviewed'))
            ->orderBy('resolve_at')->paginate(10, ['*'], 'returns');

        $handoffs = EventPickupLine::with('line.order', 'market')->whereIn('status', EventPickupLine::HANDOFF_STATUSES)->whereNull('collected_at')
            ->where('resolve_at', '>', now())->whereHas('line', fn ($q) => $q->where('maker_id', $makerId)
            ->whereNull('fulfilled_at')->where('fulfillment_status', '!=', 'fulfilled')->whereColumn('refunded_quantity', '<', 'quantity')
            ->whereHas('order', fn ($order) => $order->where('status', 'paid')->where('group_key', 'like', 'pickup:%')
                ->where('review_required', false)->where('test_mode', false)))
            ->orderBy('reminder_at')->orderBy('order_line_id')->paginate(25, ['*'], 'pack')->fragment('packing');
        $packingTotals = $handoffs->onFirstPage() ? app(EventPacking::class)->totals($maker) : collect();
        $namePickups = $request->attributes->has('studio_maker') ? [] : app(OrderCorrespondence::class)->namePickupLines(
            $handoffs->getCollection()->map(fn ($pickup) => (clone $pickup->line)->setRelation('eventPickup', $pickup))
        );
        $policy = EventPickupPolicy::forMaker($maker);

        return response()->view('marketplace.pickup.maker', compact('maker', 'markets', 'pickupDate', 'listings', 'activeOffers', 'asks', 'resolutions', 'returns', 'handoffs', 'packingTotals', 'namePickups', 'policy'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function policy(Request $request, int $makerId, EventPickupPolicy $policy)
    {
        $maker = $this->access->maker($request, $makerId);
        $identity = $this->access->identity($request);
        abort_unless($identity, 403);
        $data = $request->validate(['version' => 'required|integer|min:1', 'hours' => ['required', 'integer', \Illuminate\Validation\Rule::in(EventPickupPolicy::HOURS)],
            'alternative' => 'boolean', 'shipping' => 'boolean']);
        $policy->update($maker, $identity, [...$data, ...$request->only(EventPickupPolicy::CUTOFF_FIELDS)]);

        return back()->with('status', 'Saved for new reservations. Paid pickups keep the terms the buyer accepted.');
    }

    public function returnStock(Request $request, int $makerId, int $line, \App\Services\Marketplace\EventPickupStock $stock)
    {
        $maker = $this->access->maker($request, $makerId);
        $viewer = $this->access->identity($request);
        abort_unless($viewer, 403);
        $data = $request->validate(['quantity' => 'required|integer|min:0|max:99999', 'inspected' => 'accepted']);
        $stock->review($maker, $viewer, $line, (int) $data['quantity']);

        return back()->with('status', 'Your stock decision was recorded.');
    }

    public function offer(Request $request, int $makerId)
    {
        $maker = $this->access->maker($request, $makerId);
        $viewer = $this->access->identity($request);
        abort_unless($viewer && $maker->status === 'approved', 403);
        $data = $request->validate(['market_id' => 'required|integer', 'listing_id' => 'required|integer', 'enabled' => 'required|boolean',
            'kind' => 'required|in:resellable,perishable,personalized', 'terms' => 'required_unless:kind,resellable|nullable|string|max:1500']);
        DB::transaction(function () use ($data, $maker, $viewer): void {
            $listing = $maker->listings()->lockForUpdate()->findOrFail($data['listing_id']);
            $key = ['listing_id' => $listing->id, 'market_id' => $data['market_id']];
            if (! $data['enabled']) {
                PickupOffer::where($key)->where('maker_id', $maker->id)->update(['active' => false]);

                return;
            }
            $event = Market::where('status', 'published')->lockForUpdate()->findOrFail($data['market_id']);
            $program = PickupProgram::where('active', true)->whereHas('organizer', fn ($q) => $q->where('status', 'approved'))->findOrFail($event->id);
            abort_unless($program && $listing->status === 'approved' && $event->pickup_location_id
                && $event->makers()->where('marketplace_makers.id', $maker->id)->wherePivot('status', 'approved')->exists()
                && in_array($event->pickup_location_id, array_map('intval', $listing->pickup_location_ids ?? []), true),
                422, 'Select an approved product with this event enabled as a pickup location.');
            $offer = (new PickupOffer)->setRelation('market', $event)->setRelation('listing', $listing)->setRelation('maker', $maker);
            abort_unless($this->offers->offerCutoff($offer)->isFuture(), 422, 'The event pickup deadline for this product has passed.');
            PickupOffer::updateOrCreate($key, ['maker_id' => $maker->id, 'kind' => $data['kind'], 'terms' => $data['terms'] ?? null, 'active' => true, 'accepted_by' => $viewer->id]);
        });

        return back()->withFragment('offered')->with('status', $data['enabled'] ? 'Product pickup terms saved.' : 'New reservations stopped.');
    }

    public function index(Request $request)
    {
        $viewer = $this->access->identity($request);
        if (! $viewer) {
            return redirect()->route('marketplace.public.account');
        }
        $asks = PickupAsk::with('offer.market.pickupLocation', 'offer.listing', 'offer.maker', 'offer.program.organizer.identity')->where('identity_id', $viewer->id)->latest('id')->paginate(20);

        return view('marketplace.pickup.asks', ['asks' => $asks, 'offers' => $this->offers]);
    }

    public function ask(Request $request, int $offerId)
    {
        $viewer = $this->access->identity($request);
        abort_unless($viewer, 403);
        $data = $request->validate(['quantity' => 'required|integer|between:1,99', 'request_key' => 'required|uuid']);
        $offer = PickupOffer::findOrFail($offerId);
        abort_unless($this->offers->eligible($offer), 422, 'This event is no longer accepting requests.');
        DB::transaction(function () use ($viewer, $offer, $data): void {
            Identity::where('active', true)->lockForUpdate()->findOrFail($viewer->id);
            $ask = PickupAsk::firstOrCreate(['identity_id' => $viewer->id, 'request_key' => $data['request_key']], [
                'offer_id' => $offer->id, 'quantity' => $data['quantity'], 'terms_hash' => $this->offers->agreement($offer),
                'status' => 'pending', 'expires_at' => $this->offers->offerCutoff($offer),
            ]);
            abort_unless($ask->offer_id === $offer->id && $ask->quantity === (int) $data['quantity'], 409);
            if ($ask->wasRecentlyCreated) {
                app(\App\Services\Marketplace\MarketplaceNotifications::class)->pickupAskRequested($ask);
            }
        });

        return redirect()->route('marketplace.public.pickup.asks')->with('status', 'Your request was sent to the maker. There is no charge.');
    }

    public function decide(Request $request, int $makerId, int $askId)
    {
        $maker = $this->access->maker($request, $makerId);
        $viewer = $this->access->identity($request);
        abort_unless($viewer, 403);
        $data = $request->validate(['decision' => 'required|in:approved,declined', 'ready_confirmation' => 'nullable|string|size:64']);
        DB::transaction(function () use ($maker, $viewer, $askId, $data): void {
            $ask = PickupAsk::whereHas('offer', fn ($q) => $q->where('maker_id', $maker->id))->lockForUpdate()->findOrFail($askId);
            $decision = $data['decision'];
            abort_unless($ask->status === 'pending' && $ask->expires_at->isFuture(), 409, 'This request is no longer open.');
            if ($decision === 'approved') {
                abort_unless($this->offers->eligible($ask->offer) && hash_equals($ask->terms_hash, $this->offers->agreement($ask->offer))
                    && $this->offers->availableUnits($ask->offer) >= $ask->quantity, 422, 'Allocate the requested stock at this event and verify the original terms before approving.');
                if ($ask->offer->requiresReadinessConfirmation()) {
                    $hash = $ask->approvalHash($ask->offer, $ask->terms_hash);
                    abort_unless(hash_equals($hash, $data['ready_confirmation'] ?? ''), 422, 'Review the current estimate and confirm the full quantity will be ready for this market.');
                    $ask->terms_hash = $hash;
                    Audit::create(['identity_id' => $viewer->id, 'action' => 'pickup.readiness_confirmed', 'subject_id' => $ask->id,
                        'details' => ['maker_id' => $maker->id, 'market_id' => $ask->offer->market_id, 'quantity' => $ask->quantity, 'estimate' => $ask->offer->listing->lead_time,
                            'ready_by' => $ask->offer->market->starts_at->toIso8601String(), 'timezone' => $ask->offer->market->timezone]]);
                }
            }
            $ask->update(['status' => $decision, 'reviewed_by' => $viewer->id]);
            app(\App\Services\Marketplace\MarketplaceNotifications::class)->pickupAskReviewed($ask);
        });

        return back()->with('status', 'Pickup request reviewed.');
    }
}
