<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\VendorAccount;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Internal booth balances only. A refund is settled by a ledger entry, never by the cancellation itself. */
final class BoothCancellation
{
    public const KIND = 'mm_booth_cancellation';

    public const TEMPLATES = [
        'refund' => 'If the organizer cancels, we refund the booth fee paid.',
        'credit' => 'If the organizer cancels, we credit the booth fee paid toward a future date with this organizer.',
        'retain' => 'If the organizer cancels, the booth fee is nonrefundable.',
    ];

    public const LABELS = ['refund' => 'Refund owed', 'credit' => 'Booth credit', 'retain' => 'Nonrefundable', 'review' => 'Organizer review', 'settled' => 'Refund recorded'];

    public function issuer(int $marketId, int $organizer): string
    {
        $organization = CoordinatorAccess::date($marketId)?->payload['organization'] ?? null;

        return $organization ? 'organization:'.$organization : 'organizer:'.$organizer;
    }

    public function accept(VendorAccount $vendor, ?Identity $identity): void
    {
        if (! $vendor->needsBoothAgreement()) {
            return;
        }
        $vendor->details = [...$vendor->details, 'booth_agreement' => [
            'policy' => $vendor->details['booth_policy'], 'fee' => $vendor->fee_cents,
            'issuer' => $vendor->details['issuer'], 'revision' => $vendor->revision,
            'accepted_at' => now()->toIso8601String(), 'identity' => $vendor->maker_id ? $identity?->id : null,
        ]];
    }

    public function record(Market $market): void
    {
        DB::transaction(function () use ($market) {
            $date = Market::where('status', 'cancelled')->lockForUpdate()->findOrFail($market->id);
            $vendors = VendorAccount::where('market_id', $date->id)->orderBy('id')->lockForUpdate()->get();
            foreach ($vendors as $vendor) {
                $this->restore($vendor);
                if ($vendor->paid_cents < 1) {
                    continue;
                }
                $terms = $vendor->details['booth_agreement'] ?? null;
                $type = array_search($terms['policy'] ?? '', self::TEMPLATES, true) ?: 'review';
                $balance = Operation::firstOrCreate(['kind' => self::KIND, 'uuid' => CoordinatorAccess::key('cancelled-vendor/'.$vendor->id)], [
                    'subject_id' => $vendor->id, 'status' => $type, 'payload' => [
                        'market' => $date->id, 'maker' => $vendor->maker_id, 'agreement' => $terms,
                        'issuer' => $terms['issuer'] ?? null, 'paid' => $vendor->paid_cents,
                        'used' => 0, 'refunded' => 0, 'remaining' => $type === 'retain' ? 0 : $vendor->paid_cents,
                    ],
                ]);
                if ($balance->wasRecentlyCreated) {
                    Audit::create(['action' => 'market.booth_balance', 'subject_id' => $vendor->id, 'details' => ['market' => $date->id, 'status' => $type, 'paid' => $vendor->paid_cents]]);
                }
            }
        }, 3);
    }

    /** A confirmed refund or late provider payment changes the open balance once, under its vendor lock. */
    public function reconcile(Market $market, VendorAccount $vendor, int $amount, bool $refund): void
    {
        if ($market->status !== 'cancelled') {
            return;
        }
        $row = Operation::where('kind', self::KIND)->where('subject_id', $vendor->id)->lockForUpdate()->first();
        if (! $row) {
            if (! $refund) {
                $this->record($market);
            }

            return;
        }
        $payload = $row->payload;
        $payload[$refund ? 'refunded' : 'paid'] += $amount;
        $remaining = $payload['paid'] - $payload['used'] - $payload['refunded'];
        $payload['remaining'] = $row->status === 'retain' ? 0 : max(0, $remaining);
        $status = $row->status;
        if ($remaining < 0 || ! $refund) {
            $status = 'review';
        } elseif ($remaining === 0 && ! $payload['used']) {
            $status = 'settled';
        }
        $row->update(['payload' => $payload, 'status' => $status]);
    }

    public function credits(VendorAccount $vendor): Collection
    {
        if (! $vendor->maker_id || empty($vendor->details['issuer']) || ! $vendor->accepted_at || $vendor->needsBoothAgreement()
            || ! $vendor->balanceCents() || $vendor->hold_until?->isPast() || ! $vendor->market->starts_at->isFuture()) {
            return collect();
        }
        $sources = VendorAccount::where('maker_id', $vendor->maker_id)->where('market_id', '!=', $vendor->market_id)->select('id');

        return Operation::where('kind', self::KIND)->where('status', 'credit')->whereIn('subject_id', $sources)->get()
            ->filter(fn ($row) => $this->applicable($row, $vendor));
    }

    private function applicable(Operation $row, VendorAccount $vendor): bool
    {
        return $row->status === 'credit' && $vendor->maker_id && $row->payload['maker'] === $vendor->maker_id
            && $row->payload['issuer'] && $row->payload['issuer'] === ($vendor->details['issuer'] ?? null)
            && $row->payload['market'] !== $vendor->market_id && $row->payload['remaining'] > 0;
    }

    public function apply(VendorAccount $account, Identity $identity, int $credit, int $revision, int $amount): void
    {
        DB::transaction(function () use ($account, $identity, $credit, $revision, $amount) {
            $market = Market::where('status', 'published')->where('starts_at', '>', now())->lockForUpdate()->findOrFail($account->market_id);
            $vendor = VendorAccount::where('market_id', $market->id)->lockForUpdate()->findOrFail($account->id);
            app(VendorDesk::class)->authorizeVendor($vendor, $identity, null);
            abort_unless($vendor->maker_id && $vendor->revision === $revision && $vendor->accepted_at && ! $vendor->needsBoothAgreement()
                && ! $vendor->hold_until?->isPast() && ! app(MarketNotices::class)->cancelled($market)
                && ($vendor->details['event'] ?? null) === app(MarketApplications::class)->eventVersion($market), 409);
            app(BoothInvoices::class)->assertChangeAllowed($vendor);
            $row = Operation::where('kind', self::KIND)->lockForUpdate()->findOrFail($credit);
            abort_unless($this->applicable($row, $vendor), 403);
            $p = $row->payload;
            abort_unless($amount > 0 && $amount === min($vendor->balanceCents(), $p['remaining']), 409, 'Reload this offer to see the current credit.');
            $p['remaining'] -= $amount;
            $p['used'] += $amount;
            $row->update(['payload' => $p]);
            // Reduce the fee. A credit is never a second cash receipt or an amount refundable as cash.
            $vendor->fee_cents -= $amount;
            $vendor->ledger = [...($vendor->ledger ?? []), ['kind' => 'credit', 'method' => 'credit', 'cents' => $amount,
                'reference' => $row->id, 'at' => now()->toIso8601String(), 'identity_id' => $identity->id]];
            $vendor->revision++;
            app(VendorRoster::class)->confirmIfReady($market, $vendor);
            $vendor->save();
            Audit::create(['identity_id' => $identity->id, 'action' => 'market.booth_credit_applied', 'subject_id' => $vendor->id,
                'details' => ['balance' => $row->id, 'amount' => $amount]]);
        }, 3);
    }

    /** A second cancellation or released hold restores only the actual credit applied to this reservation. */
    public function restore(VendorAccount $vendor): void
    {
        $ledger = $vendor->ledger ?? [];
        $restored = false;
        foreach ($ledger as $index => $line) {
            if ($line['kind'] !== 'credit' || isset($line['returned_at'])) {
                continue;
            }
            $row = Operation::where('kind', self::KIND)->lockForUpdate()->findOrFail($line['reference']);
            $p = $row->payload;
            $p['used'] -= $line['cents'];
            $p['remaining'] = max(0, $p['paid'] - $p['used'] - $p['refunded']);
            $row->update(['payload' => $p]);
            $vendor->fee_cents += $line['cents'];
            $ledger[$index]['returned_at'] = now()->toIso8601String();
            $restored = true;
        }
        if ($restored) {
            $vendor->ledger = $ledger;
            $vendor->revision++;
            $vendor->save();
        }
    }
}
