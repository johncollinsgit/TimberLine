<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\LedgerEntry;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Statement;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MakerPayoutStatements
{
    public const LABELS = [
        'merchandise' => 'Product earnings',
        'shipping' => 'Shipping credits',
        'refund' => 'Refunds',
        'shipping_refund' => 'Shipping refunds',
        'postage' => 'Postage',
        'postage_void' => 'Postage credits',
        'postage_adjustment' => 'Postage adjustments',
        'cancellation_fee' => 'Cancellation fees',
        'transfer_reversal' => 'Transfer reversals',
    ];

    public function __construct(private MarketplaceStripePlatform $platform) {}

    /** Exclude the entire statement if even one entry belongs to another shop or mode. */
    public function forMaker(int $makerId, bool $test): Builder
    {
        $entries = LedgerEntry::forMaker($makerId, $test)->select('id');

        return Statement::where('maker_id', $makerId)->where('status', '!=', 'released')
            ->when($test, fn ($query) => $query->whereHas('entries'))
            ->whereDoesntHave('entries', fn ($query) => $query->whereNotIn('id', $entries));
    }

    public function describe(Statement $statement, bool $test): array
    {
        $status = MarketplaceSupplierTransfers::depositStatus($statement);
        // A historical transfer ID alone can never prove arrival at a bank.
        if ($status === 'paid' && str_starts_with((string) $statement->bank_reference, 'tr_')) {
            $status = 'processing';
        }
        if ($status === 'paid' && blank($statement->bank_reference)) {
            $status = 'review';
        }
        if ($status === 'deposited' && ! $this->confirmed($statement, $test)) {
            $status = 'review';
        }

        [$label, $activity, $note] = match ($status) {
            'deposited' => ['Deposited', 'Bank deposit confirmed', 'Your bank deposit was confirmed.'],
            'processing' => ['On the way', 'Sent to Stripe', 'Sent to Stripe. Bank deposit pending.'],
            'pending' => ['Transfer pending', 'Transfer pending', 'Waiting for Stripe to confirm the transfer.'],
            'failed' => ['Deposit failed', 'Check bank details', 'Check your bank details in Stripe and contact support.'],
            'paid' => ['Paid by bank', 'Paid by bank', 'Payment recorded by Markets & Makers.'],
            default => ['In review', 'In review', 'This statement is under review.'],
        };

        return [
            'uuid' => $statement->uuid,
            'date' => $statement->created_at->timezone(MarketplacePayoutCalendar::ZONE)->format('M j, Y'),
            'amount' => $statement->amount_cents,
            'reference' => $status === 'paid' ? $statement->bank_reference : null,
            'status' => $label,
            'activity' => $activity,
            'note' => $note,
            'confirmed' => $status === 'deposited' ? $statement->paid_at->timezone(MarketplacePayoutCalendar::ZONE)->format('M j, Y') : null,
        ];
    }

    private function confirmed(Statement $statement, bool $test): bool
    {
        $sends = Operation::where('kind', MarketplaceMakerSettlements::KIND)->where('subject_id', $statement->id)->limit(2)->get();
        $send = $sends->first();

        return $statement->paid_at && $sends->count() === 1 && $send->status === 'deposited'
            && MarketplacePayoutReconciliation::matchesStatement($send, $statement)
            && ($send->payload['source'] ?? null) === $this->platform->accountId()
            && ($send->payload['live'] ?? null) === ! $test
            && preg_match('/^po_[a-zA-Z0-9]+$/D', $send->result['payout_id'] ?? '')
            && ! in_array($send->result['payout_id'], $send->result['failed_payout_ids'] ?? [], true);
    }

    /** Export only frozen financial fields. No buyer information, payment references or provider data. */
    public function download(array $detail): StreamedResponse
    {
        $payout = $detail['payout'];
        $mode = $detail['sandbox'] ? 'sandbox' : 'live';

        return response()->streamDownload(function () use ($detail, $payout, $mode) {
            $file = fopen('php://output', 'w');
            $fees = ['Merchandise', 'Marketplace fee', 'Payment processing', 'Sold-item fees', 'Agreed seller fees'];
            fputcsv($file, ['mode', 'statement_date_et', 'status', 'deposit_confirmed_et', 'order_number', 'item', 'entry_date_et', 'entry',
                'merchandise_usd', 'marketplace_fee_usd', 'processing_fee_usd', 'sold_item_fee_usd', 'combined_fees_usd', 'net_usd'], ',', '"', '');
            foreach ($detail['orders'] as $order) {
                foreach ($order['rows'] as $row) {
                    fputcsv($file, [$mode, $payout['date'], $payout['status'], $payout['confirmed'], $this->csvText($order['number']),
                        $this->csvText($row['title']), $row['date'], $row['label'],
                        ...array_map(fn ($key) => isset($row['sale'][$key]) ? MarketCloseout::decimal($row['sale'][$key]) : '', $fees),
                        MarketCloseout::decimal($row['amount'])], ',', '"', '');
                }
            }
            fclose($file);
        }, 'maker-'.$mode.'-payout-'.$payout['uuid'].'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function csvText(?string $value): string
    {
        $value = trim((string) preg_replace('/[\x00-\x1f\x7f]/', ' ', (string) $value));

        return $value === '' || preg_match('/^[A-Za-z0-9#]/', $value) ? $value : "'".$value;
    }
}
