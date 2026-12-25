<?php

namespace App\Console\Commands;

use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\EventPickupLine;
use App\Models\Marketplace\PickupAsk;
use App\Services\Marketplace\EventBooths;
use App\Services\Marketplace\EventPickupSettlement;
use App\Services\Marketplace\EventPickupShipping;
use App\Services\Marketplace\MarketplaceFulfillment;
use App\Services\Marketplace\MarketplaceNotifications;
use App\Services\Marketplace\MarketplacePayPal;
use App\Services\Marketplace\MarketplaceWallet;
use App\Services\Marketplace\OrderUpdateEmails;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class MarketplaceEventPickups extends Command
{
    protected $signature = 'marketplace:event-pickups';

    protected $description = 'Remind buyers and makers, expire uncharged requests and reconcile opted-in pickup and shipping decisions';

    public function handle(MarketplaceNotifications $notifications, EventPickupSettlement $settlement, EventPickupShipping $shipping, MarketplaceFulfillment $fulfillment): int
    {
        if (! config('marketplace.enabled')) {
            return self::SUCCESS;
        }
        // Wallet submission and PayPal capture start inside this app. Their cancellation methods lock the checkout and reject an in-flight submission.
        Checkout::where('group_key', 'like', 'pickup:%')->where('expires_at', '<=', now())
            ->whereIn('status', ['paypal_ready', 'paypal_approval', 'wallet_ready', 'wallet_session'])->chunkById(50, function ($checkouts): void {
                foreach ($checkouts as $checkout) {
                    if (collect($checkout->snapshot['lines'])->pluck('pickup_terms.cutoff_at')->filter()->isEmpty()) {
                        continue;
                    }
                    try {
                        if ($checkout->provider === 'paypal') {
                            app(MarketplacePayPal::class)->cancel($checkout);
                        } elseif ($checkout->provider === 'shop_pay') {
                            app(MarketplaceWallet::class)->cancel($checkout);
                        }
                    } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $error) {
                        if ($error->getStatusCode() !== 409) {
                            throw $error;
                        }
                    }
                }
            });
        PickupAsk::whereIn('status', ['pending', 'approved'])->where(fn ($q) => $q->whereNull('checkout_id')->orWhereHas('checkout', fn ($c) => $c->whereIn('status', ['cancelled', 'expired'])))
            ->where('expires_at', '<=', now())->update(['status' => 'expired']);
        $active = ['reserved', 'alternative_requested', 'alternative_offered', 'alternative_confirmed', 'shipping_requested', 'shipping_offered'];
        EventPickupLine::whereIn('status', $active)->whereNull('reminded_at')->where('reminder_at', '<=', now())
            ->where('resolve_at', '>', now())->chunkById(50, function ($lines) use ($notifications): void {
                foreach ($lines as $candidate) {
                    DB::transaction(function () use ($candidate, $notifications): void {
                        $line = EventPickupLine::lockForUpdate()->findOrFail($candidate->order_line_id);
                        if ($line->reminded_at || $line->line->order->review_required || $line->line->fulfilled_at || $line->line->refunded_quantity >= $line->line->quantity) {
                            return;
                        }
                        // A confirmed replacement has its own pickup time, independent of the original market.
                        if ($line->status !== 'alternative_confirmed' && ! EventBooths::marketReminderDue($line->line->order, $line->line, $line)) {
                            return;
                        }
                        $label = $line->status === 'alternative_confirmed' ? 'your new pickup arrangement' : $line->terms['market'];
                        if (EventBooths::collectingAtEvent($line->line->order, $line->line, $line)
                            && ($booth = app(EventBooths::class)->current($line->market_id, $line->line->maker_id))) {
                            $label = $booth.' · '.$label;
                        }
                        if (in_array($line->status, EventPickupLine::HANDOFF_STATUSES, true)) {
                            $notifications->makerPackingReminder($line, $label);
                        }
                        if (config('marketplace_alerts.pickup_reminders')) {
                            app(OrderUpdateEmails::class)->marketPickup($line);
                        }
                        $message = 'Pickup reminder for '.\Illuminate\Support\Str::limit($line->line->title, 70).' at '.$label.'.';
                        if ($notifications->pickupOrderNotice($line->line, 'pickup_reminder', $line->order_line_id.':'.$line->reminder_at->getTimestamp(), \Illuminate\Support\Str::limit($message, 250))) {
                            $line->update(['reminded_at' => now()]);
                        }
                    });
                }
            }, 'order_line_id');

        $failed = 0;
        EventPickupLine::where('status', 'shipping_offered')->where('resolve_at', '<=', now())->update(['status' => 'shipping_invoice_review']);
        EventPickupLine::whereIn('status', ['shipping_accepted', 'shipping_invoice_review'])->chunkById(50, function ($lines) use ($shipping, $notifications, &$failed): void {
            foreach ($lines as $candidate) {
                try {
                    $quote = $candidate->private_details['invoice'];
                    $invoice = $shipping->invoice($candidate, $quote['id'], true);
                    abort_unless($invoice['cents'] === $quote['cents'], 409, 'Shipping quote changed.');
                    $unchanged = EventPickupLine::whereKey($candidate->order_line_id)->where('status', $candidate->status);
                    if ($invoice['paid']) {
                        DB::transaction(function () use ($candidate, $unchanged, $notifications): void {
                            $accepted = isset($candidate->private_details['shipping_accepted_at']);
                            if ($unchanged->update(['status' => $accepted ? 'shipping_paid' : 'shipping_payment_review']) && $accepted) {
                                $notifications->pickupOrderNotice($candidate->line, 'pickup_option', $candidate->order_line_id.':shipping_paid', 'Your shipping payment was confirmed.');
                            }
                        });
                    } elseif ($invoice['closed']) {
                        $unchanged->update(['status' => $candidate->resolve_at->isPast() ? 'refund_due' : 'reserved']);
                    } elseif ($candidate->status === 'shipping_accepted' && $candidate->resolve_at->isPast()) {
                        // A verified open invoice can still be paid at the provider. The operator must void it before the original order is refunded.
                        EventPickupLine::whereKey($candidate->order_line_id)->where('status', 'shipping_accepted')->update(['status' => 'shipping_invoice_review']);
                    }
                } catch (Throwable $error) {
                    $this->warn('Shipping confirmation needs review for line '.$candidate->order_line_id.'.');
                    $failed++;
                }
            }
        }, 'order_line_id');
        EventPickupLine::whereIn('status', [...$active, 'refund_due'])->where('resolve_at', '<=', now())->chunkById(50, function ($lines) use ($settlement, $fulfillment, &$failed): void {
            foreach ($lines as $record) {
                try {
                    $settlement->noShow($record->order_line_id, $fulfillment);
                } catch (Throwable $error) {
                    $this->warn('Original-provider refund needs reconciliation for line '.$record->order_line_id.'.');
                    $failed++;
                }
            }
        }, 'order_line_id');

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
