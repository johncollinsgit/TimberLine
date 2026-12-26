<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\EventPickupLine;
use App\Services\Marketplace\EventPickupShipping;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceNotifications;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class EventPickupResolutionController extends Controller
{
    public function __construct(private MarketplaceAccess $access) {}

    private function owned(Request $request, int $line): EventPickupLine
    {
        $viewer = $this->access->identity($request);
        abort_unless($viewer, 403);

        $record = EventPickupLine::whereHas('line.order', fn ($q) => $q->forBuyer($viewer))->lockForUpdate()->findOrFail($line);

        abort_unless((int) ($record->terms['agreed_by'] ?? $viewer->id) === (int) $viewer->id, 404);

        return $this->lockOrder($record);
    }

    private function lockOrder(EventPickupLine $record): EventPickupLine
    {
        $record->line->setRelation('order', $record->line->order()->lockForUpdate()->firstOrFail());

        return $record;
    }

    public function refund(Request $request, int $line)
    {
        $request->validate(['confirm' => 'accepted', 'quote' => 'required|string|size:64']);
        DB::transaction(function () use ($request, $line) {
            $record = $this->owned($request, $line);
            abort_unless(hash_equals($record->quoteKey(), $request->input('quote'))
                && $record->line->order->heldForPickupChange() && $record->cancellationDeadline()
                && $record->terms['kind'] === 'resellable', 409);
            if (isset($record->private_details['refund_requested_at'])) {
                return;
            }
            $now = now()->utc();
            $record->update(['status' => $record->status === 'shipping_offered' ? 'shipping_invoice_review' : 'refund_due', 'resolve_at' => $now,
                'private_details' => [...$record->private_details, 'refund_at' => $now->toIso8601String(),
                    'refund_requested_at' => $now->toIso8601String()]]);
        }, 3);

        return back()->with('status', 'Refund requested. We’ll confirm when the payment provider completes it.');
    }

    public function choose(Request $request, int $line)
    {
        $data = $request->validate(['choice' => 'required|in:shipping,alternative', 'details' => 'required|string|max:1000']);
        DB::transaction(function () use ($request, $line, $data): void {
            $record = $this->owned($request, $line);
            abort_unless($record->allows($data['choice']), 409, 'That option is not part of the pickup agreement.');
            abort_unless($record->canArrange(), 409, 'This order needs marketplace review.');
            if ($record->status === $data['choice'].'_requested' && ($record->private_details['customer_request'] ?? null) === $data['details']) {
                return;
            }
            abort_unless($record->buyerCanRequest(), 409, 'Review the current arrangement.');
            $record->update(['status' => $data['choice'].'_requested', 'private_details' => [...($record->private_details ?? []),
                'customer_request' => $data['details'], 'shipping_accepted_at' => null, 'shipping_key' => 'mm-pickup-'.$line.'-'.Str::random(12)]]);
            app(MarketplaceNotifications::class)->makerPickupArrangement($record->line, $record->private_details['shipping_key'],
                $data['choice'] === 'shipping' ? 'The buyer requested a shipping quote.' : 'The buyer requested another pickup.');
        }, 3);

        return back()->with('status', 'Your request was sent. Check this order for the proposed arrangement.');
    }

    public function propose(Request $request, int $makerId, int $line)
    {
        $maker = $this->access->maker($request, $makerId);
        $data = $request->validate(['details' => 'required|string|max:1000', 'collect_at' => 'required|date_format:Y-m-d\TH:i']);
        DB::transaction(function () use ($maker, $line, $data): void {
            $record = $this->lockOrder(EventPickupLine::whereHas('line', fn ($q) => $q->where('maker_id', $maker->id))->lockForUpdate()->findOrFail($line));
            $date = Carbon::createFromFormat('!Y-m-d\TH:i', $data['collect_at'], $record->terms['timezone']);
            abort_unless($record->canArrange(), 409, 'This order needs marketplace review.');
            if ($record->status === 'alternative_offered' && $record->private_details['alternative_at'] === $date->copy()->utc()->toIso8601String() && $record->private_details['alternative_terms'] === $data['details']) {
                return;
            }
            abort_unless($record->makerCanOffer() && $date->isFuture(), 409, 'Refresh the current pickup before proposing a future time.');
            $record->update(['status' => 'alternative_offered', 'private_details' => [...($record->private_details ?? []),
                'alternative_terms' => $data['details'], 'alternative_at' => $date->utc()->toIso8601String()]]);
            $this->notice($record, 'A new pickup arrangement is ready for you to review.');
        }, 3);

        return back()->with('status', 'Alternative sent to the customer for confirmation.');
    }

    public function remedy(Request $request, int $makerId, int $line)
    {
        $maker = $this->access->maker($request, $makerId);
        $data = $request->validate(['choice' => 'required|in:shipping,refund', 'previous_status' => 'required|string|max:40']);
        DB::transaction(function () use ($maker, $line, $data): void {
            $record = $this->lockOrder(EventPickupLine::whereHas('line', fn ($q) => $q->where('maker_id', $maker->id))->lockForUpdate()->findOrFail($line));
            abort_unless($record->line->order->heldForPickupChange() && $record->canArrange(), 409);
            $shipping = $data['choice'] === 'shipping';
            $status = $shipping ? 'shipping_suggested' : 'refund_review';
            if ($record->status === $status) {
                return;
            }
            abort_unless($record->makerCanOffer() && $record->status === $data['previous_status'] && (! $shipping || $record->status !== 'shipping_requested'), 409, 'Review the latest customer request.');
            $record->update(['status' => $status]);
            $this->notice($record, $shipping ? 'Your maker offered shipping. Open your order to request a quote.' : 'Your maker requested a refund review for this item. The marketplace team will review the original payment.');
        }, 3);

        return back()->with('status', $data['choice'] === 'shipping' ? 'The customer can now request a shipping quote.' : 'Refund review requested for this item.');
    }

    public function invoice(Request $request, int $line, EventPickupShipping $shipping)
    {
        $data = $request->validate(['invoice_id' => 'required|string|max:110']);
        $record = EventPickupLine::where('status', 'shipping_requested')->findOrFail($line);
        abort_unless($record->canArrange(), 409);
        $invoice = $shipping->invoice($record, $data['invoice_id']);
        abort_if($invoice['paid'], 409, 'Use a new unpaid invoice for the customer to review.');
        DB::transaction(function () use ($record, $invoice): void {
            $current = $this->lockOrder(EventPickupLine::lockForUpdate()->findOrFail($record->order_line_id));
            abort_unless($current->status === 'shipping_requested' && $current->canArrange() && $current->private_details['shipping_key'] === $record->private_details['shipping_key'], 409);
            $current->update(['status' => 'shipping_offered', 'resolve_at' => $current->line->order->heldForPickupChange() && ! $current->cancellationDeadline()
                ? $current->resolve_at->max(now()->addHours(48)) : $current->resolve_at, 'private_details' => [...$current->private_details, 'invoice' => $invoice]]);
            $this->notice($current, 'A paid shipping quote is ready for you to review.');
        });

        return back()->with('status', 'Validated shipping quote sent for customer approval.');
    }

    public function accept(Request $request, int $line, EventPickupShipping $shipping)
    {
        $request->validate(['accepted' => 'accepted', 'quote' => 'required|string|size:64']);
        $link = DB::transaction(function () use ($request, $line, $shipping) {
            $record = $this->owned($request, $line);
            $details = $record->private_details;
            abort_unless($record->canArrange()
                && hash_equals($record->quoteKey(), $request->input('quote')), 409, 'Review the current arrangement.');
            if ($record->status === 'alternative_confirmed') {
                return null;
            }
            if ($record->status === 'alternative_offered') {
                $date = Carbon::parse($details['alternative_at']);
                abort_unless($date->isFuture(), 409);
                $record->update(['status' => 'alternative_confirmed', 'reminder_at' => $date->copy()->subDay(), 'reminded_at' => null,
                    'resolve_at' => $date->copy()->addHours($record->resolutionHours()), 'private_details' => [...$details, 'accepted_at' => now()->toIso8601String()]]);

                return null;
            }
            abort_unless(! $record->line->order->review_required && $record->resolve_at->isFuture() && in_array($record->status, ['shipping_offered', 'shipping_accepted'], true), 409, 'The team must clear the order for shipping before payment.');
            $invoice = $shipping->invoice($record, $details['invoice']['id']);
            abort_unless($invoice['cents'] === $details['invoice']['cents'], 409, 'The shipping price changed. Request a new quote.');
            if ($record->status === 'shipping_offered') {
                abort_if($invoice['paid'], 409, 'The operator must reconcile this payment.');
                $record->update(['status' => 'shipping_accepted', 'resolve_at' => now()->addHours(48),
                    'private_details' => [...$details, 'shipping_accepted_at' => now()->toIso8601String()]]);
            }
            if ($invoice['paid']) {
                $record->update(['status' => 'shipping_paid']);
                app(MarketplaceNotifications::class)->pickupOrderNotice($record->line, 'pickup_option', $record->order_line_id.':shipping_paid', 'Your shipping payment was confirmed.');

                return null;
            }

            return $invoice['url'];
        });

        return $link ? redirect()->away($link) : back()->with('status', 'Your order arrangement has been confirmed.');
    }

    private function notice(EventPickupLine $record, string $message): void
    {
        app(MarketplaceNotifications::class)->pickupOrderNotice($record->line, 'pickup_option',
            $record->order_line_id.':'.$record->status.':'.$record->updated_at->getTimestamp(), $message);
    }
}
