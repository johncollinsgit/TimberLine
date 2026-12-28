<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** A read model of verified marketplace receipts. Never a balance available for withdrawal. */
final class NightWatchRevenue
{
    public function __construct(
        private readonly MarketplaceStripePlatform $platform,
        private readonly MarketplaceAccounting $accounting,
        private readonly VerifiedPurchase $purchases,
    ) {}

    public function measure(NightWatchWindow $window, NightWatchTerritory $territory): void
    {
        $this->orders($window, $territory);
        $this->plus($window);
        $this->hosted($window);
    }

    private function orders(NightWatchWindow $window, NightWatchTerritory $territory): void
    {
        $orders = Order::where('test_mode', false)->where('provider', 'stripe')
            ->whereHas('checkout', fn ($q) => $q->whereBetween('paid_at', $window->bounds()));
        if (! (clone $orders)->exists()) {
            return;
        }

        // Use the same ownership, refund, shipping, tax and settlement checks as the ledger.
        // The platform report is all-or-nothing. Never render a partial balance as valid.
        $report = $this->platform->live() ? $this->accounting->report() : null;
        $rows = ($report['ok'] ?? false) && $report['live'] ? array_column($report['rows'], null, 'order_id') : [];
        if ($rows) {
            $firstSales = DB::table('marketplace_order_lines as l')
                ->join('marketplace_orders as o', 'o.id', '=', 'l.order_id')
                ->join('marketplace_checkouts as c', 'c.id', '=', 'o.checkout_id')
                ->whereIntegerInRaw('o.id', array_keys($rows))->groupBy('l.maker_id')
                ->selectRaw('min(c.paid_at) as first_payment')->get();
            foreach ($firstSales as $first) {
                $window->add(CarbonImmutable::parse($first->first_payment, 'UTC'), ['first_sales' => 1]);
            }
        }
        foreach ($orders->with(['checkout', 'lines.maker:id,name', 'lines.returns', 'lines.eventPickup.market:id,name'])->lazyById(100) as $order) {
            $paid = $order->checkout->paid_at->toImmutable();
            $row = $rows[$order->id] ?? null;
            if (! $row || $row['review'] || $row['checkout_id'] !== $order->checkout_id) {
                $window->add($paid, ['held' => 1]);

                continue;
            }
            $window->add($paid, [
                'orders' => 1, 'captured_cents' => $row['captured_cents'], 'refunds_cents' => $row['refunded_cents'],
                'sales_cents' => $row['net_cents'] - $row['tax_cents'] - $row['shipping_cents'],
                'tax_cents' => $row['tax_cents'], 'shipping_cents' => $row['shipping_cents'],
                'maker_cents' => $row['maker_cents'], 'organizer_cents' => $row['organizer_cents'],
            ]);

            $window->recordSale($paid, $order->lines, $order->group_key);
            $items = collect($order->checkout->snapshot['lines'] ?? [])->keyBy('listing_id');
            $missing = false;
            $pickup = false;
            foreach ($order->lines as $line) {
                if (! $this->purchases->eligibleLine($line)) {
                    continue;
                }
                $pickup = $pickup || $line->eventPickup?->status === 'collected'
                    || (! $line->eventPickup && str_starts_with($order->group_key, 'pickup:'));
                $commission = $this->earned($line, $items->get($line->listing_id)['fees'] ?? []);
                if ($commission === null) {
                    $missing = true;

                    continue;
                }
                $day = $window->add($paid, ['commission_cents' => $commission, 'revenue_cents' => $commission]);
                if ($day) {
                    $territory->credit($line->eventPickup, (string) $order->email_hash, $day, $commission);
                }
            }
            $window->add($paid, ['missing_fees' => (int) $missing, 'pickups' => (int) $pickup]);
        }
    }

    /** Keep the original seller terms. Prorate cumulative partial refunds in integer cents. */
    private function earned(OrderLine $line, array $fees): ?int
    {
        $gross = $line->quantity * $line->unit_price_cents;
        foreach (['marketplace_cents', 'processing_cents', 'sold_item_cents'] as $key) {
            if (! is_int($fees[$key] ?? null) || $fees[$key] < 0) {
                return null;
            }
        }
        if ($gross !== $line->makerTotalCents() + $fees['processing_cents'] + $fees['sold_item_cents'] + $fees['marketplace_cents']) {
            return null;
        }
        $fee = $fees['marketplace_cents'] - $line->discount_cents;
        $remaining = $fee - intdiv($fee * $line->refunded_quantity, $line->quantity);

        return $remaining - (int) $line->eventPickup?->organizer_accrued_cents;
    }

    /** Reconciliations can repeat across weeks and renewals replace the subscription's latest invoice. */
    private function plus(NightWatchWindow $window): void
    {
        if (! $this->platform->live() || ! filled($this->platform->accountId())) {
            return;
        }
        $audits = Audit::query()->from('marketplace_audits as a')
            ->join(MakerPlusBilling::TABLE.' as s', 's.uuid', '=', 'a.details->attempt')
            ->join('marketplace_payment_events as e', fn ($join) => $join->on('e.event_id', '=', 'a.details->event')
                ->on('e.merchant_key', '=', 's.account_id'))
            ->whereColumn('a.subject_id', 's.maker_id')->where('a.action', 'maker_plus.reconciled')
            ->where('s.livemode', true)->where('s.account_id', $this->platform->accountId())
            ->where('s.platform_fingerprint', $this->platform->fingerprint())
            ->where('e.provider', MakerPlusBillingEvents::PROVIDER)->where('e.status', 'processed')
            ->where('a.created_at', '<=', $window->to->utc())
            ->orderBy('a.id')->select(['a.details', 'a.created_at'])->cursor();

        $invoices = [];
        foreach ($audits as $audit) {
            $receipt = $audit->details;
            $invoice = $receipt['invoice'] ?? null;
            if (! $invoice || empty($receipt['charge'])) {
                continue;
            }
            if (($receipt['status'] ?? null) === 'review') {
                $invoices[$invoice]['review'] = true;

                continue;
            }
            $cents = $receipt['subtotal_cents'] ?? null;
            $tax = $receipt['tax_cents'] ?? null;
            if (($receipt['status'] ?? null) !== 'active' || ! is_int($cents) || $cents <= 0 || ! is_int($tax)
                || $tax < 0 || $cents + $tax !== ($receipt['total_cents'] ?? null)) {
                continue;
            }
            $invoices[$invoice] = ['date' => $invoices[$invoice]['date'] ?? $audit->created_at->toImmutable(),
                'plus_cents' => $cents, 'plus_tax_cents' => $tax];
        }
        foreach ($invoices as $invoice) {
            if (! empty($invoice['review'])) {
                continue;
            }
            $date = $invoice['date'];
            unset($invoice['date']);
            $window->add($date, ['subscriptions' => 1, 'revenue_cents' => $invoice['plus_cents'], ...$invoice]);
        }
    }

    /** Only a collected Shopify fee or credit is income. Never count an invoice or a usage notice. */
    private function hosted(NightWatchWindow $window): void
    {
        $events = Operation::where('kind', 'mm_fee_evidence')->where('status', 'collected')
            ->whereBetween('created_at', $window->bounds());
        $events->chunkById(100, function ($chunk) use ($window) {
            $receipts = Operation::where('kind', MarketplaceHostedShopify::FEE)->whereIn('status', ['receivable', 'reversed'])
                ->whereIn('id', $chunk->pluck('subject_id'))->get()->keyBy('id');
            foreach ($chunk as $entry) {
                $receipt = $receipts->get($entry->subject_id)?->result;
                $cents = $entry->payload['delta'] ?? null;
                if (($receipt['test'] ?? true) === false && is_int($receipt['fee_cents'] ?? null) && is_int($cents)) {
                    $window->add($entry->created_at->toImmutable(), ['hosted_cents' => $cents, 'revenue_cents' => $cents]);
                }
            }
        });
    }
}
