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

        return EventPickupLine::whereHas('line.order', fn ($q) => $q->where('email_hash', hash('sha256', $viewer->email)))->lockForUpdate()->findOrFail($line);
    }

    public function choose(Request $request, int $line)
    {
        $data = $request->validate(['choice' => 'required|in:shipping,alternative', 'details' => 'required|string|max:1000']);
        DB::transaction(function () use ($request, $line, $data): void {
            $record = $this->owned($request, $line);
            abort_unless(in_array($record->status, ['reserved', 'alternative_confirmed'], true) && $record->resolve_at->isFuture() && ! $record->line->order->review_required, 409);
            $record->update(['status' => $data['choice'].'_requested', 'private_details' => [...($record->private_details ?? []),
                'customer_request' => $data['details'], 'shipping_accepted_at' => null, 'shipping_key' => 'mm-pickup-'.$line.'-'.Str::random(12)]]);
        });

        return back()->with('status', 'Your request was sent. Your original pickup deadline applies until an alternative is confirmed.');
    }

    public function propose(Request $request, int $makerId, int $line)
    {
        $maker = $this->access->maker($request, $makerId);
        $data = $request->validate(['details' => 'required|string|max:1000', 'collect_at' => 'required|date_format:Y-m-d\TH:i']);
        DB::transaction(function () use ($maker, $line, $data): void {
            $record = EventPickupLine::whereHas('line', fn ($q) => $q->where('maker_id', $maker->id))->lockForUpdate()->findOrFail($line);
            $date = Carbon::createFromFormat('!Y-m-d\TH:i', $data['collect_at'], $record->terms['timezone']);
            abort_unless($record->status === 'alternative_requested' && $record->resolve_at->isFuture() && $date->isFuture(), 409);
            $record->update(['status' => 'alternative_offered', 'private_details' => [...$record->private_details,
                'alternative_terms' => $data['details'], 'alternative_at' => $date->utc()->toIso8601String()]]);
            $this->notice($record, 'A new pickup arrangement is ready for you to review.');
        });

        return back()->with('status', 'Alternative sent to the customer for confirmation.');
    }

    public function invoice(Request $request, int $line, EventPickupShipping $shipping)
    {
        $data = $request->validate(['invoice_id' => 'required|string|max:110']);
        $record = EventPickupLine::where('status', 'shipping_requested')->findOrFail($line);
        $invoice = $shipping->invoice($record, $data['invoice_id']);
        abort_if($invoice['paid'], 409, 'Use a new unpaid invoice for the customer to review.');
        DB::transaction(function () use ($record, $invoice): void {
            $current = EventPickupLine::lockForUpdate()->findOrFail($record->order_line_id);
            abort_unless($current->status === 'shipping_requested' && $current->resolve_at->isFuture() && $current->private_details['shipping_key'] === $record->private_details['shipping_key'], 409);
            $current->update(['status' => 'shipping_offered', 'private_details' => [...$current->private_details, 'invoice' => $invoice]]);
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
            abort_unless($record->resolve_at->isFuture() && ! $record->line->order->review_required
                && hash_equals($record->quoteKey(), $request->input('quote')), 409, 'Review the current arrangement.');
            if ($record->status === 'alternative_offered') {
                $date = Carbon::parse($details['alternative_at']);
                abort_unless($date->isFuture(), 409);
                $record->update(['status' => 'alternative_confirmed', 'reminder_at' => $date->copy()->subDay(), 'reminded_at' => null,
                    'resolve_at' => $date->copy()->addHours(48), 'private_details' => [...$details, 'accepted_at' => now()->toIso8601String()]]);

                return null;
            }
            abort_unless(in_array($record->status, ['shipping_offered', 'shipping_accepted'], true), 409);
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
