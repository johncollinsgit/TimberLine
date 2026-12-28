<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\OrderLine;
use App\Models\Marketplace\Setting;
use App\Services\Marketplace\MakerCommunity;
use App\Services\Marketplace\MakerPlusDashboard;
use App\Services\Marketplace\MarketApplications;
use App\Services\Marketplace\MarketClaimSeries;
use App\Services\Marketplace\MarketLayout;
use App\Services\Marketplace\MarketNotices;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceBrand;
use App\Services\Marketplace\MarketplaceMarkets;
use App\Services\Marketplace\MarketplaceNotifications;
use App\Services\Marketplace\MarketReminders;
use App\Services\Marketplace\OrganizerHome;
use App\Services\Marketplace\PaidMarketAttendance;
use App\Services\Marketplace\TravelersRestManagers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrganizerController extends Controller
{
    public function setup(Request $request, MarketplaceAccess $access)
    {
        $identity = $access->identity($request);
        $selectedMarket = $request->integer('claim_market') ?: null;
        if (! $identity) {
            $intent = \App\Services\Marketplace\MemberSession::organizerIntent([
                'role' => 'market', 'claim_market' => $request->query('claim_market'), 'action' => $request->query('action'),
            ]);

            return redirect()->route('marketplace.public.join', $intent ?: ['role' => 'market']);
        }
        $groups = app(MarketClaimSeries::class);
        $claims = MarketOrganizer::with('market:id,starts_at,ends_at,timezone')->whereNotIn('id', $groups->children())->where('identity_id', $identity->id)->latest('id')->paginate(10);
        $markets = Market::where('status', 'published')->whereNull('superseded_by_market_id')->where('ends_at', '>=', now())
            ->with('source:market_id,venue_slug')->orderBy('starts_at')->get(['id', 'name', 'starts_at', 'ends_at', 'timezone', 'address']);

        [$markets, $selectedMarket] = $groups->options($markets, $selectedMarket);
        $claimScopes = $groups->summaries($claims->getCollection());
        $change = $request->integer('change_market') ? Market::whereHas('organizers', fn ($q) => $q->where('identity_id', $identity->id)->where('status', 'approved'))
            ->whereNull('superseded_by_market_id')->whereIn('status', ['draft', 'published'])->where('ends_at', '>', now())->findOrFail($request->integer('change_market')) : null;
        $proposals = \App\Models\Marketplace\Operation::where('kind', OrganizerDatesController::KIND)->where('subject_id', $identity->id)->latest('id')->paginate(10, ['*'], 'proposals');

        $setupView = match (true) {
            (bool) $change, $request->query('action') === 'propose' => 'propose',
            (bool) $selectedMarket, $request->query('view') === 'claim' => 'claim',
            $request->query('view') === 'unlisted' => 'unlisted',
            $request->query('view') === 'requests', $claims->total() + $proposals->total() > 0 => 'requests',
            default => 'claim',
        };
        $claimDate = $setupView === 'claim' ? $markets->firstWhere('id', $selectedMarket) : null;
        $query = $request->query('q');
        $search = is_string($query) ? Str::limit(trim($query), 100, '') : '';
        if ($setupView === 'claim' && $search !== '' && ! $claimDate) {
            $normalize = fn (string $text) => str_replace(['travellers', '’', "'"], ['travelers', '', ''], Str::lower($text));
            $terms = Str::of($normalize($search))->squish()->explode(' ')->filter();
            $markets = $markets->filter(function (Market $market) use ($terms, $normalize) {
                $venue = config('marketplace_venues')[$market->source?->venue_slug] ?? [];
                $details = implode(' ', [$market->name, $market->address, $market->claim_label,
                    $venue['name'] ?? '', $venue['place'] ?? '', ...($venue['aliases'] ?? [])]);

                $details = $normalize($details);

                return $terms->every(fn (string $term) => str_contains($details, $term));
            });
        }
        $claims->appends(['view' => 'requests'])->fragment('requests');
        $proposals->appends(['view' => 'requests'])->fragment('requests');

        return response()->view('marketplace.organizer-setup', compact('identity', 'claims', 'markets', 'selectedMarket', 'change', 'proposals',
            'claimScopes', 'claimDate', 'search', 'setupView'))->header('Cache-Control', 'private, no-store');
    }

    public function claim(Request $request, MarketplaceAccess $access)
    {
        $identity = $access->identity($request);
        abort_unless($identity, 403);
        $data = $request->validate([
            'market_id' => 'nullable|integer|min:1',
            'requested_name' => 'required_without:market_id|nullable|string|max:160',
            'context' => 'required|string|max:1500',
        ]);
        DB::transaction(function () use ($identity, $data): void {
            Identity::where('active', true)->lockForUpdate()->findOrFail($identity->id);
            $market = empty($data['market_id']) ? null : Market::where('status', 'published')
                ->whereNull('superseded_by_market_id')->where('ends_at', '>=', now())->findOrFail($data['market_id']);
            $groups = app(MarketClaimSeries::class);
            if (($venue = $groups->venue($market)) && $groups->request($identity, $market, $venue, $data['context'])) {

                return;
            }
            $claim = MarketOrganizer::where('identity_id', $identity->id)->where('market_id', $market?->id)
                ->when(! $market, fn ($q) => $q->where('requested_name', $data['requested_name']))
                ->lockForUpdate()->first();
            if ($claim && in_array($claim->status, ['requested', 'approved'], true)) {
                return;
            }
            $claim ??= new MarketOrganizer(['identity_id' => $identity->id, 'market_id' => $market?->id]);
            $claim->fill(['requested_name' => $market?->name ?? $data['requested_name'], 'context' => $data['context'],
                'status' => 'requested', 'reviewed_by' => null])->save();
            Audit::create(['identity_id' => $identity->id, 'action' => 'market.organizer_requested', 'subject_id' => $claim->id]);
        });

        return redirect()->route('marketplace.public.organizer.setup', ['view' => 'requests'])->withFragment('requests')
            ->with('status', 'Organizer request saved.');
    }

    public function review(Request $request, int $assignmentId)
    {
        abort_unless(app(MarketplaceAccess::class)->canConfirmOrganizer($request->user()), 403);
        $data = $request->validate(['decision' => 'required|in:approve,decline,revoke', 'series' => 'nullable|uuid', 'market_id' => 'nullable|integer|min:1']);
        DB::transaction(function () use ($assignmentId, $data, $request): void {
            $claim = MarketOrganizer::lockForUpdate()->findOrFail($assignmentId);
            $decision = $data['decision'];
            abort_unless($claim->status === ($decision === 'revoke' ? 'approved' : 'requested'), 409, 'This request has already changed.');
            abort_if($claim->market_id && isset($data['market_id']) && (int) $claim->market_id !== (int) $data['market_id'], 422);
            if (app(MarketClaimSeries::class)->review($claim, $decision, $data['series'] ?? null, $request->user()->id)) {
                return;
            }
            if ($decision === 'approve') {
                abort_unless($claim->identity()->where('active', true)->exists(), 422, 'This marketplace account is inactive.');
                abort_unless($claim->market_id || isset($data['market_id']), 422, 'Choose the event to approve.');
                $market = Market::lockForUpdate()->findOrFail($claim->market_id ?? $data['market_id']);
                abort_if($market->superseded_by_market_id || $market->ends_at->lt(now()) || ! in_array($market->status, ['draft', 'published'], true), 409, 'Review the current event before granting access.');
                $existing = MarketOrganizer::where('identity_id', $claim->identity_id)->where('market_id', $market->id)
                    ->where('id', '!=', $claim->id)->lockForUpdate()->first();
                if ($existing) {
                    abort_if(app(MarketClaimSeries::class)->summaries(collect([$existing]))->isNotEmpty() || app(MarketClaimSeries::class)->children()->where('subject_id', $existing->id)->exists(), 409);
                    // An unlisted request may refer to an event that this identity previously managed.
                    $claim->update(['status' => 'matched', 'reviewed_by' => $request->user()->id]);
                    Audit::create(['actor_user_id' => $request->user()->id, 'identity_id' => $claim->identity_id,
                        'action' => 'market.organizer_request_matched', 'subject_id' => $claim->id,
                        'details' => ['market_id' => $market->id, 'assignment_id' => $existing->id]]);
                    $claim = $existing;
                }
                $claim->market_id = $market->id;
            }
            $claim->status = match ($decision) {
                'approve' => 'approved', 'decline' => 'declined', 'revoke' => 'revoked',
            };
            $claim->reviewed_by = $request->user()->id;
            $claim->save();
            if ($decision === 'approve' && $market->status === 'published') {
                app(MarketplaceNotifications::class)->organizerJoined($claim, $market->name, $market->source?->venue_slug);
            }
            if ($decision === 'revoke') {
                app(TravelersRestManagers::class)->revokeForAssignment($claim, $request->user()->id);
            }
            Audit::create(['actor_user_id' => $request->user()->id, 'identity_id' => $claim->identity_id,
                'action' => 'market.organizer_'.$claim->status, 'subject_id' => $claim->id, 'details' => ['market_id' => $claim->market_id]]);
        });

        return back()->with('status', 'Organizer access updated.');
    }

    public function dashboard(Request $request, MarketplaceAccess $access, MakerPlusDashboard $plus)
    {
        $identity = $access->identity($request);
        if (! $identity) {
            return redirect()->route('marketplace.public.join', ['role' => 'market']);
        }
        $owned = MarketOrganizer::where('identity_id', $identity->id)->where('status', 'approved');
        if (! $owned->exists()) {
            return redirect()->route('marketplace.public.organizer.setup');
        }
        $filters = $request->validate(['when' => 'nullable|in:upcoming,past', 'date' => 'nullable|integer|min:1', 'search' => 'nullable|string|max:160',
            'tasks' => 'nullable|integer|min:1']);
        $past = ($filters['when'] ?? '') === 'past';
        $dates = Market::whereNull('superseded_by_market_id')->whereIn('id', $owned->select('market_id'))->where('ends_at', $past ? '<' : '>=', now());
        $page = null;
        if (! empty($filters['date'])) {
            $target = (clone $dates)->findOrFail($filters['date']);
            $ahead = (clone $dates)->where(fn ($q) => $q->where('starts_at', $past ? '>' : '<', $target->starts_at)
                ->orWhere(fn ($q) => $q->where('starts_at', $target->starts_at)->where('id', '<', $target->id)))->count();
            $page = intdiv($ahead, 10) + 1;
        }
        $markets = $dates
            ->with(['pickupLocation:id,active', 'pickupProgram', 'organizers' => fn ($q) => $q->where('status', 'approved')
                ->whereHas('identity', fn ($identity) => $identity->where('active', true))->select('id', 'market_id', 'identity_id')])
            ->orderBy('starts_at', $past ? 'desc' : 'asc')->orderBy('id')->paginate(10, page: $page)->appends($request->only('when'));
        $selected = isset($target) ? $markets->firstWhere('id', $target->id) : $markets->first();
        $openForReview = $selected && ! app(MarketNotices::class)->cancelled($selected)
            && $selected->starts_at->isFuture() && in_array($selected->status, ['draft', 'published'], true);
        $dateFilter = isset($target) ? $target->id : null;
        $organizerHome = null;
        $countsUnavailable = false;
        try {
            $attendance = $selected ? app(MarketLayout::class)->roster($selected) : collect();
            $submitted = $openForReview
                ? app(MarketApplications::class)->reviewCounts($identity, collect([$selected->id]))->get($selected->id, 0) : 0;
            $needsApplicationSetup = $openForReview && ! $submitted
                && app(MarketApplications::class)->settings($selected->id)->mode === 'listing';
        } catch (\Illuminate\Contracts\Encryption\DecryptException|\Illuminate\Database\QueryException $error) {
            if ($past || ! MarketplaceBrand::basket()) {
                throw $error;
            }
            report($error);
            $countsUnavailable = true;
            $attendance = collect();
            $submitted = null;
            $needsApplicationSetup = false;
        }
        if (! $countsUnavailable && ! $past && MarketplaceBrand::basket()) {
            // A failed aggregate must not clear the queue or block the selected date's tools.
            $organizerHome = rescue(fn () => app(OrganizerHome::class)->forOrganizer(
                $identity, $dateFilter, (int) ($filters['tasks'] ?? 1)
            ));
        }
        $rosters = DB::table('marketplace_market_makers as participation')->join('marketplace_makers as maker', 'maker.id', '=', 'participation.maker_id')
            ->where('participation.market_id', $selected?->id)->where('maker.status', 'approved')
            ->whereIn('participation.status', ['approved', 'applied', 'invited'])
            ->orderBy('maker.name')->get(['participation.market_id', 'participation.status', 'participation.booth', 'maker.id', 'maker.name'])
            ->groupBy('market_id');
        // Orders retain a pickup location, not an event ID. Shared locations cannot establish event ownership.
        $pickupIds = Market::whereIn('pickup_location_id', array_filter([$selected?->pickup_location_id]))
            ->groupBy('pickup_location_id')->havingRaw('count(*) = 1')->pluck('pickup_location_id');
        $pickupGroups = $pickupIds->map(fn ($id) => 'pickup:'.$id);
        $pickups = OrderLine::join('marketplace_orders as orders', 'orders.id', '=', 'marketplace_order_lines.order_id')
            ->whereIn('orders.group_key', $pickupGroups)->where('orders.test_mode', false)
            ->whereNull('fulfilled_at')->whereColumn('refunded_quantity', '<', 'quantity')
            ->whereIn('fulfillment_status', ['unfulfilled', 'ready'])->groupBy('orders.group_key')
            ->selectRaw("orders.group_key, sum(case when orders.review_required = 1 then quantity - refunded_quantity else 0 end) as held,
                sum(case when orders.review_required = 0 and fulfillment_status = 'ready' then quantity - refunded_quantity else 0 end) as ready,
                sum(case when orders.review_required = 0 and fulfillment_status = 'unfulfilled' then quantity - refunded_quantity else 0 end) as waiting")
            ->get()->keyBy('group_key');
        $search = trim($filters['search'] ?? '');
        $candidates = $search === '' ? collect() : Maker::where('status', 'approved')->where('name', 'like', '%'.$search.'%')
            ->orderBy('name')->limit(30)->get(['id', 'name', 'city']);
        $support = Setting::whereKey(1)->value('support_email');

        $statements = \App\Models\Marketplace\OrganizerPickupStatement::where('identity_id', $identity->id)->latest('week_ending')->limit(10)->get();
        $unsettled = (int) DB::table('marketplace_pickup_organizer_entries')->where('identity_id', $identity->id)->whereNull('statement_id')->sum('amount_cents');

        $plusFeature = $plus->organizer($identity);

        $shopperRsvps = $selected && $selected->status === 'published' && config('marketplace.market_reminders')
            ? $this->shopperRsvps($selected, $past) : null;

        return response()->view('marketplace.organizer-dashboard', compact('identity', 'statements', 'unsettled', 'markets', 'selected', 'attendance', 'shopperRsvps', 'submitted', 'needsApplicationSetup', 'past', 'rosters', 'pickups', 'pickupIds', 'search', 'candidates', 'support', 'plusFeature',
            'organizerHome', 'dateFilter', 'countsUnavailable'))
            ->header('Cache-Control', 'private, no-store');
    }

    /** The approved date is the entire scope. A plan is neither a vendor check-in nor proof of a visit. */
    private function shopperRsvps(Market $date, bool $past): ?array
    {
        if ($date->hasCancellationNotice) {
            return null;
        }

        // Count people once, even when they have a plan and multiple paid pickups.
        $paid = app(PaidMarketAttendance::class)->identityIds($date->id);
        $plans = DB::table('marketplace_market_rsvps')->where('market_id', $date->id)->select('identity_id');
        $count = Identity::where('active', true)->where(fn ($q) => $q->whereIn('id', $plans)
            ->orWhereIntegerInRaw('id', $paid))->count();
        $summary = ['count' => $count, 'names' => collect(), 'previous' => null, 'next' => null];
        if (! $count || $past || $date->ends_at->isPast()) {
            return $summary;
        }

        // Recheck both permissions on every visit. Never select the shopper's account name or email.
        $guests = app(MakerCommunity::class)->people()
            ->join('marketplace_market_rsvps as r', 'r.identity_id', '=', 'p.identity_id')
            ->where('r.market_id', $date->id)->where('r.share_name', true)
            ->where('p.discoverable', true)->whereNotNull('p.public_name')
            ->orderBy('p.public_name')->orderBy('p.identity_id')
            ->simplePaginate(30, ['p.public_name'], 'shoppers')
            ->appends(['date' => $date->id])->fragment('shopper-rsvps');
        // A community name can itself contain a contact address or phone number.
        $summary['names'] = $guests->getCollection()->pluck('public_name')
            ->map(fn ($name) => MarketReminders::shareableName($name))->filter(fn ($name) => $name !== null)->values();
        $summary['previous'] = $guests->previousPageUrl();
        $summary['next'] = $guests->nextPageUrl();

        return $summary;
    }

    public function participant(Request $request, int $marketId, MarketplaceAccess $access, MarketplaceMarkets $service)
    {
        $identity = $access->identity($request);
        abort_unless($identity, 403);
        $data = $request->validate(['maker_id' => 'required|integer|min:1', 'action' => 'required|in:invite,approve,decline,booth', 'booth' => 'nullable|string|max:100']);
        DB::transaction(function () use ($identity, $marketId, $data, $service): void {
            MarketOrganizer::where('identity_id', $identity->id)->where('market_id', $marketId)->where('status', 'approved')
                ->lockForUpdate()->firstOrFail();
            $market = Market::whereNull('superseded_by_market_id')->lockForUpdate()->findOrFail($marketId);
            abort_if($market->ends_at->isPast() || ! in_array($market->status, ['draft', 'published'], true), 409, 'This event is closed.');
            $maker = Maker::where('status', 'approved')->lockForUpdate()->findOrFail($data['maker_id']);
            $entry = DB::table('marketplace_market_makers')->where('market_id', $marketId)->where('maker_id', $maker->id);
            $current = (clone $entry)->lockForUpdate()->first();
            $action = $data['action'];
            $allowed = match ($action) {
                'invite' => [null, 'declined', 'withdrawn'], 'approve' => ['applied'],
                'decline' => ['invited', 'applied', 'approved'], 'booth' => ['approved'],
            };
            abort_unless(in_array($current?->status, $allowed, true), 409, 'The maker’s participation has changed. Refresh the roster.');
            $status = match ($action) {
                'invite' => 'invited', 'approve', 'booth' => 'approved', 'decline' => 'declined',
            };
            $fields = ['status' => $status, 'updated_at' => now()];
            app(MarketApplications::class)->changingRoster($market, $maker, $status, $data['booth'] ?? null);
            if ($action !== 'booth') {
                $fields['approved_by'] = null;
            }
            if (in_array($action, ['booth', 'approve', 'invite'], true)) {
                $fields['booth'] = $data['booth'] ?? null;
            }
            if ($current) {
                $entry->update($fields);
            } else {
                $entry->insert([...$fields, 'market_id' => $marketId, 'maker_id' => $maker->id, 'created_at' => now()]);
            }
            if ($current?->status === 'approved' && $status === 'declined') {
                abort_if($market->pickup_location_id && Market::where('pickup_location_id', $market->pickup_location_id)
                    ->whereKeyNot($marketId)->exists(), 409, 'Ask the marketplace team to review this shared pickup location before removing the maker.');
                $service->reviewMakerDeparture($market, $maker);
            }
            $audit = Audit::create(['identity_id' => $identity->id, 'action' => 'market.organizer_roster_updated', 'subject_id' => $marketId,
                'details' => ['maker_id' => $maker->id, 'status' => $status]]);
            if ($action === 'invite') {
                app(\App\Services\Marketplace\MarketplaceNotifications::class)->makerInvited($maker, $market, $audit->id);
            }
        });

        return back()->with('status', 'Market roster updated.');
    }
}
