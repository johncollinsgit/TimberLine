<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\EventPickupLine;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerApplication;
use App\Models\Marketplace\MakerMessage;
use App\Models\Marketplace\MakerReturn;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use App\Models\Marketplace\PickupAsk;
use App\Models\Marketplace\VendorAccount;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MakerHome
{
    public function __construct(
        private MakerPlus $calendar,
        private MakerConversations $messages,
        private MakerStats $stats,
        private MakerFollows $follows,
        private MarketNotices $notices,
        private MarketApplications $applications,
    ) {}

    /** Resolve private setup links only for the current authorized request. */
    public function dashboard(Maker $maker, Request $request): array
    {
        if (! MarketplaceBrand::basket()) {
            return $this->forMaker($maker);
        }

        try {
            $home = $this->forMaker($maker);

            return $home + app(MakerHomeActions::class)->forMaker($maker, $home, $request);
        } catch (DecryptException|QueryException $exception) {
            report($exception);

            return ['unavailable' => true];
        }
    }

    /** The caller authorizes the owner. Every read is scoped to the selected shop. */
    public function forMaker(Maker $maker): array
    {
        $approved = $maker->status === 'approved';
        $schedule = $approved ? $this->schedule($maker) : collect();
        $attending = $schedule->where('roster_status', 'approved');
        $applied = $schedule->filter(fn ($date) => $date->roster_status !== 'approved'
            && ($date->roster_status === 'applied' || in_array($date->application_status, [...MakerApplication::REVIEWABLE, 'offered', 'revision'], true)));
        $market = $attending->first();
        if ($market) {
            // An overnight market remains today's event until it ends.
            $market->today = $market->starts_at->lt(now($market->timezone)->endOfDay());
        }
        $audience = $approved ? ($this->follows->counts([$maker->id])[$maker->id] ?? 0) : 0;
        [$neighbor, $neighborAtMarket] = $approved && ! MarketplaceBrand::basket() ? $this->neighbor($maker, $market) : [null, false];
        [$replies, $conversation] = $approved ? $this->inbox($maker) : [0, null];
        [$orders, $pickups, $packingMarket, $tasks] = $approved ? $this->fulfillment($maker, $attending) : [0, 0, null, []];
        if ($schedule->isNotEmpty()) {
            $tasks = [...$tasks, ...$this->marketTasks($maker, $schedule)];
        }
        $tasks = collect($tasks)->sortBy(fn ($task) => [
            ! $task['urgent'], $task['deadline'] ?? PHP_INT_MAX, $task['starts'] ?? 0,
        ])->unique('url')->take(3)->values()->all();
        $stats = $approved ? $this->week($maker) : null;
        $firstProduct = $maker->status === 'pending' && ! $maker->listings()->exists();

        return compact('market', 'attending', 'applied', 'audience', 'neighbor', 'neighborAtMarket', 'replies', 'conversation', 'orders', 'pickups', 'packingMarket', 'tasks', 'stats', 'firstProduct');
    }

    /** One row per posted date. A confirmed booth takes precedence over its earlier application. */
    private function schedule(Maker $maker): Collection
    {
        $dates = Market::query()
            ->leftJoin('marketplace_market_makers as roster', fn ($join) => $join
                ->on('roster.market_id', '=', 'marketplace_markets.id')->where('roster.maker_id', $maker->id))
            ->leftJoin('marketplace_maker_applications as application', fn ($join) => $join
                ->on('application.market_id', '=', 'marketplace_markets.id')->where('application.maker_id', $maker->id))
            ->where('marketplace_markets.status', 'published')->whereNull('superseded_by_market_id')->where('ends_at', '>', now())
            ->where(fn ($query) => $query->whereIn('roster.status', ['approved', 'applied', 'invited'])
                ->orWhereIn('application.status', [...MakerApplication::REVIEWABLE, 'offered', 'revision', 'draft'])
                ->orWhereIn('marketplace_markets.id', VendorAccount::select('market_id')->where('maker_id', $maker->id)->whereIn('status', VendorAccount::ACTIVE)))
            ->orderBy('starts_at')->orderBy('marketplace_markets.id')
            ->select(['marketplace_markets.id', 'name', 'slug', 'starts_at', 'ends_at', 'timezone', 'address', 'cover_photo', 'image_url',
                'marketplace_markets.status', 'roster.booth', 'roster.status as roster_status', 'application.status as application_status'])
            ->withExists(['organizers as has_organizer' => fn ($q) => $q->where('status', 'approved')->whereHas('identity', fn ($q) => $q->where('active', true))])
            ->get();

        if ($dates->isNotEmpty()) {
            $this->notices->attach($dates);
        }

        return $dates->reject(fn (Market $date) => $date->hasCancellationNotice);
    }

    public function neighbors(Maker $maker): Builder
    {
        $owners = $maker->memberships()->where('active', true)->where('role', 'owner')->select('identity_id');

        return Maker::whereKeyNot($maker->id)->where('status', 'approved')
            ->whereDoesntHave('memberships', fn ($q) => $q->where('active', true)->where('role', 'owner')->whereIn('identity_id', $owners));
    }

    private function neighbor(Maker $maker, ?Market $market): array
    {
        $nearby = $this->neighbors($maker)->select('id', 'slug', 'name', 'city', 'image_url', 'status', 'private_details')->orderBy('id');
        $neighbor = null;
        if ($market) {
            $neighbor = (clone $nearby)->whereIn('id', DB::table('marketplace_market_makers')
                ->where('market_id', $market->id)->where('status', 'approved')->select('maker_id'))->first();
        }
        $atMarket = $neighbor !== null;
        if (! $neighbor && filled($maker->city)) {
            $neighbor = $nearby->where('city', $maker->city)->first();
        }
        if ($neighbor) {
            // A public gallery cover may have been uploaded in the profile editor.
            $neighbor->image_url = app(MakerProfile::class)->coverImage($neighbor);
            unset($neighbor->private_details);
            $neighbor->syncOriginal();
        }

        return [$neighbor, $atMarket];
    }

    private function inbox(Maker $maker): array
    {
        // Match the composer. Reading a message doesn't answer it, and a blocked
        // conversation can stay in history without allowing another reply.
        $members = $maker->memberships()->where('active', true)->select('identity_id');
        $open = MakerMessage::query()
            ->join('marketplace_maker_conversations as c', 'c.id', '=', 'marketplace_maker_messages.conversation_id')
            ->join('marketplace_identities as i', 'i.id', '=', 'c.identity_id')
            ->join('marketplace_maker_follows as f', fn ($q) => $q->on('f.identity_id', '=', 'c.identity_id')->on('f.maker_id', '=', 'c.maker_id'))
            ->where('c.maker_id', $maker->id)->whereNull('c.stopped_at')->where('i.active', true)
            ->whereNotIn('c.identity_id', (clone $members)->where('role', 'owner'))
            ->whereNotExists(fn ($q) => $q->from('marketplace_friendships')->where('actor_kind', 'person')
                ->where(fn ($q) => $q->where('low_blocked', true)->orWhere('high_blocked', true))
                ->where(fn ($q) => $q->where(fn ($q) => $q->whereColumn('low_id', 'c.identity_id')->whereIn('high_id', $members))
                    ->orWhere(fn ($q) => $q->whereColumn('high_id', 'c.identity_id')->whereIn('low_id', $members))))
            ->where('from_maker', false)->where('marketplace_maker_messages.id', fn ($q) => $q
            ->from('marketplace_maker_messages')->selectRaw('max(id)')->whereColumn('conversation_id', 'c.id'));

        $replies = $open->count();
        if (! $replies) {
            return [0, null];
        }
        $message = $open->leftJoinSub($this->messages->visibleFollowers($maker->id)->select('p.identity_id', 'p.public_name'), 'v', 'v.identity_id', '=', 'c.identity_id')
            ->orderByDesc('c.updated_at')->orderByDesc('c.id')->first(['conversation_id', 'body', 'v.public_name']);
        if (! $message) {
            return [0, null];
        }

        $text = Str::squish($message->body);

        return [$replies, [
            'name' => $message->public_name,
            'excerpt' => preg_match('/@|https?:\/\/|(?:\d[\s().+-]*){7}/iu', $text) ? 'Open this message to see the details.' : Str::limit($text, 95, '…'),
            'url' => route('marketplace.public.maker.conversation', [$maker->id, $message->conversation_id]),
        ]];
    }

    private function openLines(Maker $maker, bool $held = false): Builder
    {
        return OrderLine::where('maker_id', $maker->id)->whereNull('fulfilled_at')->where('fulfillment_status', '!=', 'fulfilled')
            ->whereColumn('refunded_quantity', '<', 'quantity')
            ->whereHas('order', fn ($q) => $q->where('status', 'paid')->where('test_mode', false)->where('review_required', $held)
                ->when($held, fn ($q) => $q->where('group_key', 'like', 'pickup:%')->whereIn('review_reason', Order::PICKUP_HOLDS)));
    }

    /** @return Builder<OrderLine> */
    public function packingLines(Maker $maker, int $marketId): Builder
    {
        $dates = $this->calendar->appearances()->where('maker.id', $maker->id)->select('event.id')->reorder();
        $market = Market::whereKey($marketId)->whereIn('id', $dates)->first(['id']);

        return $this->packing($maker, $market && ! $this->notices->cancelled($market) ? [$marketId] : [])
            ->select('marketplace_order_lines.*');
    }

    /** Use the same remaining paid lines for the card and the packing list. */
    private function packing(Maker $maker, array $dates): Builder
    {
        return $this->openLines($maker)
            ->join('marketplace_event_pickup_lines as pickup', 'pickup.order_line_id', '=', 'marketplace_order_lines.id')
            ->where('fulfillment_status', '!=', 'ready')->whereIn('pickup.market_id', $dates)
            ->where('pickup.status', 'reserved')->whereNull('pickup.collected_at')->where('pickup.resolve_at', '>', now())
            ->whereHas('order', fn ($q) => $q->where('group_key', 'like', 'pickup:%'));
    }

    /** @return Builder<OrderLine> */
    public function actionableLines(Maker $maker, ?Collection $attending = null): Builder
    {
        $dates = ($attending ?? $this->schedule($maker)->where('roster_status', 'approved'))->pluck('id');

        return $this->openLines($maker)->where(function ($lines) use ($dates) {
            $lines->doesntHave('eventPickup')->orWhereHas('eventPickup', function ($pickup) use ($dates) {
                // A canceled or replaced event isn't a routine handoff. Keep paid
                // alternatives and legacy orders without a matching date accessible.
                $pickup->where('status', 'shipping_paid')
                    ->orWhere(fn ($q) => $q->whereIn('status', EventPickupLine::HANDOFF_STATUSES)->whereNull('collected_at')
                        ->where('resolve_at', '>', now())->where(fn ($q) => $q->where('status', '!=', 'reserved')
                        ->orWhereIn('market_id', $dates)->orWhereDoesntHave('market')));
            });
        });
    }

    private function fulfillment(Maker $maker, Collection $attending): array
    {
        $tasks = [];
        $pickup = route('marketplace.public.pickup.maker', $maker->id);
        $holds = $this->openLines($maker, held: true);
        if ($holds->exists()) {
            $url = $holds->doesntHave('eventPickup')->exists()
                ? route('marketplace.public.maker.dashboard', ['id' => $maker->id, 'tab' => 'orders'])
                : $pickup.'#arrangements';
            $tasks[] = $this->task('Review a change to a paid pickup', $url, true);
        }

        $unfilled = $this->openLines($maker);
        if ((clone $unfilled)->whereHas('eventPickup', fn ($q) => $q->whereIn('status', ['alternative_requested', 'shipping_requested', 'maker_review', 'refund_review']))->exists()) {
            $tasks[] = $this->task('Review pickup arrangements', $pickup.'#arrangements');
        }
        if (MakerReturn::where('status', 'requested')->whereHas('line', fn ($q) => $q->where('maker_id', $maker->id)
            ->whereHas('order', fn ($order) => $order->where('status', 'paid')->where('test_mode', false)->where('review_required', false)))->exists()) {
            $tasks[] = $this->task('Review a return request', route('marketplace.public.returns.maker', $maker->id));
        }
        if (PickupAsk::where('status', 'pending')->where('expires_at', '>', now())
            ->whereHas('offer', fn ($q) => $q->where('maker_id', $maker->id)->where('active', true)
                ->whereIn('market_id', $attending->pluck('id')))->exists()) {
            $tasks[] = $this->task('Answer a pickup request', $pickup);
        }

        // Group by purchase, even when a basket contains multiple items or shops.
        $orders = $this->actionableLines($maker, $attending)->distinct()->count('order_id');
        $counts = $attending->isNotEmpty() && $orders
            ? $this->packing($maker, $attending->pluck('id')->all())->groupBy('pickup.market_id')
                ->selectRaw('pickup.market_id, count(distinct order_id) as orders_to_pack')->pluck('orders_to_pack', 'market_id')
            : collect();
        $packingMarket = $attending->first(fn ($date) => $counts->has($date->id));

        return [$orders, $packingMarket ? (int) $counts[$packingMarket->id] : 0, $packingMarket, $tasks];
    }

    /** Consider every relevant date before shortening the queue. The schedule already excludes cancellations. */
    private function marketTasks(Maker $maker, Collection $dates): array
    {
        $tasks = [];
        $ids = $dates->pluck('id');
        $vendors = VendorAccount::where('maker_id', $maker->id)->whereIn('status', VendorAccount::ACTIVE)
            ->whereIn('market_id', $ids)
            ->get(['id', 'maker_id', 'market_id', 'status', 'accepted_at', 'hold_until', 'fee_cents', 'paid_cents', 'due_on', 'details'])
            ->keyBy('market_id');
        $calls = $this->applications->availableCalls($ids);
        foreach ($dates as $event) {
            $vendor = $vendors->get($event->id);
            if ($vendor) {
                $invite = $vendor->status === 'invited' && ! $vendor->accepted_at;
                if (! $event->has_organizer || ($invite ? ! $event->starts_at->isFuture() : ! $vendor->outstanding())) {
                    continue;
                }
                $action = $invite ? 'Review booth offer' : ($vendor->balanceCents() ? 'Check booth payment' : 'Complete vendor forms');
                $deadline = null;
                $note = null;
                if (! $invite && $vendor->balanceCents()) {
                    // A calendar due date is local to the event. A hold is a specific instant.
                    if ($vendor->due_on) {
                        $deadline = CarbonImmutable::parse($vendor->due_on->toDateString(), $event->timezone)->endOfDay();
                        $note = 'Due '.$deadline->format('M j');
                    }
                    if ($vendor->hold_until && (! $deadline || $vendor->hold_until->lt($deadline))) {
                        $deadline = $vendor->hold_until->toImmutable()->setTimezone($event->timezone);
                        $note = 'Hold until '.$deadline->format('M j, g:i a T');
                    }
                }
                $tasks[] = $this->eventTask($event, $action, $vendor->privateUrl(), $deadline, $note);

                continue;
            }
            if (! $event->starts_at->isFuture()) {
                continue;
            }
            if ($event->roster_status === 'invited') {
                $url = route('marketplace.public.maker.dashboard', ['id' => $maker->id, 'tab' => 'markets']).'#market-'.$event->id;
                $tasks[] = $this->eventTask($event, 'Review invitation', $url);

                continue;
            }
            $call = $calls->get($event->id);
            if (! $call || in_array($event->roster_status, ['approved', 'applied'], true)) {
                continue;
            }
            $action = match ($event->application_status) {
                'offered' => 'Review your offer',
                'revision' => 'Update your application',
                'draft' => $call->accepting($event) ? 'Finish your application' : null,
                default => null,
            };
            if ($action) {
                // The public close time only governs new applications, not revisions or offers.
                $deadline = $event->application_status === 'draft' ? $call->closes_at?->toImmutable()->setTimezone($event->timezone) : null;
                $url = route('marketplace.public.applications.apply', ['marketId' => $event->id, 'maker' => $maker->id]);
                $tasks[] = $this->eventTask($event, $action, $url, $deadline, $deadline ? 'Apply by '.$deadline->format('M j, g:i a T') : null)
                    + ['button' => $event->application_status === 'offered' ? 'Review offer' : 'Continue application'];
            }
        }

        return $tasks;
    }

    private function eventTask(Market $event, string $action, string $url, ?CarbonImmutable $deadline = null, ?string $note = null): array
    {
        $detail = $event->name.' · '.$event->starts_at->timezone($event->timezone)->format('D, M j');

        return $this->task($action.' · '.$detail, $url, $deadline && $deadline->lte(now()->addDay())) + [
            'title' => $action, 'detail' => $detail, 'starts' => $event->starts_at->timestamp,
            'deadline' => $deadline?->timestamp, 'note' => $note,
        ];
    }

    private function task(string $label, string $url, bool $urgent = false): array
    {
        return compact('label', 'url', 'urgent');
    }

    private function week(Maker $maker): array
    {
        $summary = $this->stats->weeklySummary($maker, CarbonImmutable::now());
        $window = [$summary['from']->utc(), $summary['as_of']->utc()];

        return [
            'sales' => $summary['current']['net_cents'],
            'orders' => $summary['current']['orders'],
            // The follow pivot has no timestamp. Co-owners get the same event key.
            'followers' => DB::table('marketplace_customer_notifications')->where('maker_id', $maker->id)->where('kind', 'follow')
                ->whereBetween('created_at', $window)->distinct()->count('event_key'),
            'engagement' => MakerMessage::where('from_maker', false)->whereBetween('created_at', $window)
                ->whereIn('conversation_id', DB::table('marketplace_maker_conversations')->where('maker_id', $maker->id)->select('id'))->count(),
        ];
    }
}
