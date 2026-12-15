<?php

namespace App\Services\Marketplace;

// Each environment is a separate review. A rehearsal can never satisfy a live or device check.
class PilotChecklist
{
    public const AREAS = [
        'daily' => 'Daily review',
        'growth' => 'Growth & operations',
        'money' => 'Checkout & your money',
        'service' => 'Fulfillment & service',
    ];

    // Persisted IDs. Do not renumber earlier reviews when adding a new environment.
    public const ENVIRONMENTS = [
        1 => 'Local test', 2 => 'Sandbox', 3 => 'Physical device', 4 => 'Market day',
        5 => 'Live evidence', 6 => 'HQ review',
    ];

    /** Title, required environments and what the attached record must demonstrate. */
    public const CHECKS = [
        'daily' => [
            'imports' => ['Import failures', [6], 'Review support reports for failed imports. Compare saved selections with the source before resuming a draft. Never publish a partial import.'],
            'payments' => ['Orders on hold', [6], 'Check held orders and uncertain payment sessions. Keep inventory reserved until the original payment and stock agree.'],
            'uploads' => ['Video review', [6], 'Review submitted films and interrupted uploads. Recover the existing upload session and keep unapproved media private.'],
            'reminders' => ['Vendor reminders', [6], 'Check failed or uncertain sends against the original message and current consent. A missing response is not permission to resend.'],
            'labels' => ['Postage holds', [6], 'Look up the original carrier reference. Reprint a confirmed label. Confirm a void before replacing unused postage.'],
            'transfers' => ['Supplier statements', [6], 'Review open statements, due dates and unresolved transfers against the original bank references. Never pay an uncertain transfer twice.'],
            'mismatches' => ['Provider exceptions', [6], 'Match failed payment events and Shopify fees under review to original provider records. Escalate any unexplained difference before retrying.'],
        ],
        'growth' => [
            'security' => ['Security and release', [1, 2], 'Check account boundaries, revoked access and private labels. Restore an isolated backup, compare order counts and rehearse a route rollback while preserving order history and support.'],
            'operations' => ['Daily operations', [2, 4], 'Stop a worker and inject a timeout. Show the alert, owner, backup and safe recovery with no duplicate charges, labels, payouts or emails. Rehearse offline check-in and interrupted upload.'],
            'qr' => ['App and QR onboarding', [3], 'Scan paper and phone invitations on iPhone and Android. Check installation, Google return, shop switching, offline relaunch, shared links, role revocation and upgrades.'],
            'event-revenue' => ['Subscription and event revenue', [2, 5], 'Verify booth rent, payer consent, first free event, holds, waivers and proportional credits at both caps. Match settlement of credits, late refunds, subscription renewal and cancellation.'],
            'rewards' => ['Rewards and promotions', [2, 4], 'Preserve maker rewards. Replay a receipt, race the last funded perk, refund after redemption and test expiry. Verify separate opt-outs, cash, tokens and direct EBT records.'],
            'advertising' => ['Paid advertising', [2, 5], 'Check artwork, labeling, inventory, pacing, staff exclusion, attribution and missed-delivery credits for all four packages. Test all consent combinations and a queued opt-out. Match invoice, report and receipt.'],
            'iphone' => ['Native iPhone app', [3, 5], 'Verify signing, icon, privacy and TestFlight. Check camera access, upload recovery, sign-in, orders, playback, shared links and account removal on a phone. Confirm distribution.'],
            'region' => ['Regional launch', [4], 'Compare two supervised market days across seller types. Record unaided tasks and rescues, rerun failures and check for privacy incidents, duplicate payments, unexplained balances and unresolved blockers.'],
        ],
        'money' => [
            'pricing' => ['Pricing controls', [1], 'Verify standard and Retail rates, discount and rounding rules. Keep tax and postage outside commission. Change the terms, then reverse an older order at its accepted rate.'],
            'reporting' => ['HQ reporting', [2, 5], 'Tie processor, Shopify and bank statements to each line, refund and transfer. Show outstanding amounts, tax, liabilities and contribution separately. Resolve differences to the cent.'],
            'shopify' => ['Hosted Shopify fees', [2, 5], 'Match qualifying sales at both rates through billing, payout, partial refund and reversal. Verify unrelated purchases, repeated callbacks and abandoned orders create no fee.'],
            'failures' => ['Financial failures', [2], 'Replay missing, delayed and duplicate callbacks, disputes and failed transfers. Verify stock holds, single capture, correction and customer outcome against the original reference.'],
            'native' => ['Marketplace payments', [2, 5], 'Race the last item. Verify one seller’s pickup order, tax, capture, stock, receipt, refund and deposit. Prove mixed fulfillment separately.'],
            'earnings' => ['Maker earnings', [2, 5], 'Reconcile two makers from one order. Check discounts, fees, freight, pickup shares, refunds, rejected transfers and both deposits. A second approval must not pay twice.'],
            'wallets' => ['Wallet choices', [2, 5], 'Test each intended wallet separately. Confirm merchant, domain, authorization, cancellation, capture, tax, settlement and reversal for each one. Keep untested options on hold.'],
            'wholesale' => ['Managed wholesale', [2, 5], 'Verify signed supplier terms, cost, freight, permissions and margin. Check dispatch, tracking, cancellation, settlement and damaged returns without adding a retail commission.'],
        ],
        'service' => [
            'orders' => ['Customer orders', [1, 3], 'Verify private purchase history, guest recovery, makers, market dates, missing event details, split orders and refunds. Test another account cannot retrieve the order.'],
            'pickup' => ['Market pickup', [2, 4], 'Check lead times, stock, deadlines and mixed markets. Rehearse QR and manual handoff, a duplicate scan, missed pickup, maker absence, cancellation, reassignment and refund.'],
            'packing' => ['Packing', [4], 'Measure actual variant weights and cartons with padding. Confirm fragile items, multiple parcels and separate makers. Reject missing measurements and oversized shipments.'],
            'organizer' => ['Organizer earnings', [2, 5], 'Match a confirmed pickup to one capped organizer share and its statement. Check duplicate scans, uncollected orders, canceled markets and the correct refund reversal.'],
            'rates' => ['Carrier rates', [2, 5], 'Compare funded carrier quotes across three ZIP codes and multiple parcels. Reject changed carts, expired rates and bad addresses. Keep pickup available during a shipping outage.'],
            'tracking' => ['Labels and tracking', [2, 5], 'Scan thermal and letter prints. Verify private slips, timeout reprint, partial cancellation, confirmed void, repacking and replacement for only the affected maker. Track through delivery.'],
            'postage' => ['Postage accounting', [2, 5], 'Reconcile actual invoices, surcharges, duplicate updates and late credits. Show negative balances pause new labels and recover against future earnings after review.'],
            'returns' => ['Returns and refunds', [2, 5], 'Check damage, full and partial returns after payout. Repeat a two-maker shipping-only refund. Verify one refund, correct notices and no stock movement until inspection.'],
        ],
    ];
}
