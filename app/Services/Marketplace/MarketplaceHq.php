<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class MarketplaceHq
{
    public function earnings(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $sales = $supplier = $processor = $shipping = $organizer = $unknown = $held = $orders = $refunds = 0;
        $products = [];
        $trend = [];
        $zone = config('marketplace.timezone', 'America/New_York');
        $day = $from->setTimezone($zone)->startOfDay();
        $duration = (int) $day->diffInDays($to->setTimezone($zone)->startOfDay()) + 1;
        $bucket = $duration > 100 ? 30 : ($duration > 31 ? 7 : 1);
        for ($i = 0; $i < $duration; $i += $bucket) {
            $trend[] = ['start' => $day->addDays($i)->format('M j'), 'net' => 0, 'orders' => 0, 'kept' => 0];
        }
        $clips = [];
        $settlement = app(MarketplaceOrders::class);
        $live = Order::where('test_mode', false)->whereBetween('created_at', [$from, $to]);
        foreach ($live->with('lines.eventPickup')->lazyById(150) as $order) {
            // Use the same financial holds that gate maker payouts and organizer accruals.
            if ($order->review_required || ! in_array($order->status, ['paid', 'partially_refunded', 'refunded'], true)
                || $order->currency !== 'USD' || $order->lines->isEmpty() || $settlement->financialReviewPending($order)) {
                $held++;

                continue;
            }
            $index = intdiv((int) $day->diffInDays($order->created_at->toImmutable()->setTimezone($zone)->startOfDay()), $bucket);
            $before = $sales - $supplier - $processor - $shipping - $organizer;
            $beforeSales = $sales;
            $orders++;
            $unknown += (int) ($order->processing_cost_cents === null);
            $processor += (int) $order->processing_cost_cents;
            $shipping += (int) $order->shipping_subsidy_cents + collect($order->shipping_refunds ?? [])->sum('platform_cost_cents');
            foreach ($order->lines as $line) {
                $sales += $net = $line->netMerchandiseCents();
                $supplier += $line->retainedMakerCents();
                $organizer += (int) $line->eventPickup?->organizer_accrued_cents;
                $refunds += $line->refunded_quantity;
                $units = $line->quantity - $line->refunded_quantity;
                if ($units < 1) {
                    continue;
                }
                $key = $line->maker_id.':'.$line->listing_id.':'.$line->title;
                $products[$key] ??= ['title' => $line->title, 'maker' => $line->maker_id, 'units' => 0, 'net' => 0];
                $products[$key]['units'] += $units;
                $products[$key]['net'] += $net;
                if ($line->video_tag_id) {
                    $clips[$line->video_tag_id] = ($clips[$line->video_tag_id] ?? 0) + $net;
                }
            }
            $trend[$index]['net'] += $sales - $beforeSales;
            $trend[$index]['kept'] += ($sales - $supplier - $processor - $shipping - $organizer) - $before;
            $trend[$index]['orders']++;
        }
        $billing = ['submitted' => 0, 'billed' => 0, 'collected' => 0, 'reversed' => 0, 'due' => 0, 'over' => 0];
        Operation::where('kind', MarketplaceHostedShopify::FEE)->whereIn('status', ['receivable', 'reversed'])->whereBetween('created_at', [$from, $to])
            ->chunkById(150, function ($receipts) use (&$billing) {
                $balances = app(ShopifyFeeEvidence::class)->balances($receipts->pluck('id')->all());
                foreach ($receipts as $receipt) {
                    if (($receipt->result['test'] ?? true) || ! is_int($receipt->result['fee_cents'] ?? null)) {
                        continue;
                    }
                    $row = $balances[$receipt->id] ?? [];
                    foreach (['submitted', 'billed', 'collected', 'reversed'] as $key) {
                        $billing[$key] += $row[$key] ?? 0;
                    }
                    $open = $receipt->result['fee_cents'] - ($row['collected'] ?? 0);
                    $billing['due'] += max(0, $open);
                    $billing['over'] += max(0, -$open);
                }
            });
        $hosted = 0;
        $hostedSales = 0;
        foreach (Operation::where('kind', MarketplaceHostedShopify::FEE)->where('status', 'receivable')->whereBetween('created_at', [$from, $to])->lazyById() as $commission) {
            $receipt = $commission->result;
            if (($receipt['test'] ?? true) || ! is_int($receipt['fee_cents'] ?? null)) {
                continue;
            }
            $hosted += $receipt['fee_cents'];
            $hostedSales += $receipt['merchandise_cents'] ?? 0;
            if ($tag = $receipt['video_tag_id'] ?? null) {
                $clips[$tag] = ($clips[$tag] ?? 0) + ($receipt['merchandise_cents'] ?? 0);
            }
        }
        $products = collect($products)->sortByDesc('net')->take(8);
        $gross = $sales - $supplier;
        $contribution = $gross - $processor - $shipping - $organizer;

        return compact('orders', 'sales', 'supplier', 'gross', 'processor', 'shipping', 'organizer', 'unknown', 'held', 'refunds', 'contribution', 'products', 'clips', 'billing', 'hosted', 'hostedSales', 'trend', 'bucket');
    }

    public function dashboard(int $days): array
    {
        $to = CarbonImmutable::now(config('marketplace.timezone', 'America/New_York'));
        $from = $to->startOfDay()->subDays($days - 1);
        $earnings = $this->earnings($from->utc(), $to->utc());
        $terms = PilotPolicy::current();
        $earnings['development'] = (int) round($terms['codex_cents'] * $days / 30);
        $earnings['overhead'] = (int) round($terms['overhead_cents'] * $days / 30);
        $earnings['after_costs'] = $earnings['contribution'] + $earnings['billing']['collected'] - $earnings['development'] - $earnings['overhead'];
        $traffic = DB::table('marketplace_invite_visits')->whereBetween('opened_at', [$from->utc(), $to->utc()]);
        $organizerVisits = DB::table('marketplace_audits')->where('action', OrganizerInvites::OPENED)
            ->whereBetween('created_at', [$from->utc(), $to->utc()]);
        $organizerFunnel = [
            'Organizer link visits' => (clone $organizerVisits)->count(),
            'Organizer sign-ins' => DB::table('marketplace_audits')->where('action', OrganizerInvites::JOINED)
                ->whereIn('subject_id', $organizerVisits->select('id'))->where('created_at', '<=', $to->utc())
                ->distinct()->count('subject_id'),
        ];
        $owners = DB::table('marketplace_memberships as m')->joinSub((clone $traffic)->select('identity_id')->distinct(), 'v', 'm.identity_id', '=', 'v.identity_id')
            ->join('marketplace_makers as b', 'b.id', '=', 'm.maker_id')->where('m.role', 'owner')->where('m.active', true)->where('b.created_at', '>=', $from->utc());
        $funnel = [
            'QR link visits' => (clone $traffic)->count(),
            'Signed in' => (clone $traffic)->whereNotNull('joined_at')->count(),
            'New shops' => (clone $owners)->distinct()->count('b.id'),
            'Approved shops' => $owners->where('b.status', 'approved')->distinct()->count('b.id'),
        ];
        $sources = $traffic->leftJoin('marketplace_markets as e', 'e.id', '=', 'market_id')->groupBy('e.name')
            ->selectRaw('e.name, count(*) as visits, count(joined_at) as conversions')->orderByDesc('visits')->limit(6)->get();
        $makers = DB::table('marketplace_maker_follows as f')->join('marketplace_makers as m', 'm.id', '=', 'f.maker_id')
            ->where('m.status', 'approved')->groupBy('m.name', 'm.id')->selectRaw('m.name,m.id,count(*) as fans')->orderByDesc('fans')->limit(6)->get();
        $names = Maker::whereIn('id', $earnings['products']->pluck('maker'))->pluck('name', 'id');
        $saved = DB::table('marketplace_product_preferences as p')->join('marketplace_listings as l', 'l.id', '=', 'p.listing_id')
            ->join('marketplace_makers as m', 'm.id', '=', 'l.maker_id')->where('p.kind', 'saved')->where('p.created_at', '>=', $from->utc())
            ->where('m.status', 'approved')->groupBy('l.title', 'l.id', 'm.name')->selectRaw('l.title,m.name,count(*) as saves')->orderByDesc('saves')->limit(5)->get();
        $posts = DB::table('marketplace_community_likes as l')->join('marketplace_community_entries as e', 'e.id', '=', 'l.entry_id')
            ->where('e.status', 'published')->where('e.published_at', '>=', $from->utc())->whereNull('e.parent_id')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('marketplace_circle_posts as cp')->whereColumn('cp.entry_id', 'e.id'))
            ->groupBy('e.id', 'e.public_name', 'e.body')->selectRaw('e.id,e.public_name,e.body,count(*) as hearts')->orderByDesc('hearts')->limit(5)->get();
        $events = DB::table('marketplace_saved_events as s')->join('marketplace_markets as e', 'e.id', '=', 's.market_id')->where('e.status', 'published')->whereNull('e.superseded_by_market_id')
            ->where('e.ends_at', '>=', now())->groupBy('e.name', 'e.slug')->selectRaw('e.name,e.slug,count(*) as saves')->orderByDesc('saves')->limit(6)->get();
        $clips = MakerVideo::with(['maker:id,name', 'tags:id,video_id,clicks'])->where('status', 'approved')->orderByDesc('views')->paginate(10)->withQueryString();
        $unsigned = Maker::where('status', 'approved')->whereNotExists(function ($q) {
            $q->selectRaw('1')->from('marketplace_audits as a')->join('marketplace_memberships as m', function ($on) {
                $on->on('m.identity_id', '=', 'a.identity_id')->on('m.maker_id', '=', 'a.subject_id');
            })->where('m.role', 'owner')->where('m.active', true)->where('a.action', MakerPromise::ACTION)->whereColumn('a.subject_id', 'marketplace_makers.id');
        });
        $attention = [
            ['Reported posts, people and videos', DB::table('marketplace_social_reports')->whereNull('reviewed_at')->count() + CommunityEntry::where('status', 'published')->whereNotNull('reported_at')->count(), route('marketplace.operator.community', ['filter' => 'reported'])],
            ['Orders needing review', Order::where('test_mode', false)->where('review_required', true)->count(), route('marketplace.operator.index', ['tab' => 'orders'])],
            ['Organizer claims awaiting owner approval', DB::table('marketplace_market_organizers')->where('status', 'requested')->count(), route('marketplace.operator.index', ['tab' => 'markets']).'#organizer-access'],
            ['Proposed dates and venue changes', Operation::where('kind', 'market_date_request')->where('status', 'requested')->count(), route('marketplace.operator.markets.date-requests')],
            ['New maker applications', Maker::where('status', 'pending')->count(), route('marketplace.operator.index', ['tab' => 'makers'])],
            ['Approved shops awaiting the promise', (clone $unsigned)->count(), '#promises'],
            ['Posts awaiting review', CommunityEntry::where('status', 'pending')->count(), route('marketplace.operator.community')],
            ['Products awaiting review', DB::table('marketplace_listings')->where('status', 'pending')->count(), route('marketplace.operator.index', ['tab' => 'listings'])],
            ['Shopify receipts needing review', Operation::where('kind', MarketplaceHostedShopify::FEE)->where('status', 'review')->count(), route('marketplace.operator.channel-commissions', ['state' => 'review'])],
            ['Supplier statements to review', DB::table('marketplace_statements')->where('status', 'review')->count(), route('marketplace.operator.index', ['tab' => 'statements'])],
            ['Pickup resolutions overdue', DB::table('marketplace_event_pickup_lines as p')->join('marketplace_order_lines as l', 'l.id', '=', 'p.order_line_id')->join('marketplace_orders as o', 'o.id', '=', 'l.order_id')->where('o.test_mode', false)->whereNull('p.collected_at')->whereIn('p.status', \App\Models\Marketplace\EventPickupLine::HANDOFF_STATUSES)->where('p.resolve_at', '<', now())->whereColumn('l.quantity', '>', 'l.refunded_quantity')->count(), route('marketplace.operator.pickup')],
        ];
        $unsigned = $unsigned->orderBy('name')->limit(30)->get(['id', 'name']);

        return compact('days', 'from', 'to', 'attention', 'unsigned', 'earnings', 'names', 'makers', 'saved', 'posts', 'clips', 'events', 'sources', 'funnel', 'organizerFunnel');
    }
}
