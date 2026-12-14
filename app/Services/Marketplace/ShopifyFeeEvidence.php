<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Operation;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

/** Acknowledged metering is distinct from an invoice or a matched Partner payment. */
class ShopifyFeeEvidence
{
    public function balances(array $receiptIds): array
    {
        $totals = [];
        foreach (Operation::whereIn('subject_id', $receiptIds)->whereIn('kind', ['mm_direct_commission', 'mm_fee_evidence'])->orderBy('id')->get() as $row) {
            $id = $row->subject_id;
            if ($row->kind === 'mm_direct_commission') {
                $totals[$id]['review'] = $row->status === 'review';
                $totals[$id]['submitted'] = $row->result['submitted_cents'] ?? 0;
                $totals[$id]['reversed'] = $row->result['reversed_cents'] ?? 0;
            } else {
                $totals[$id][$row->status] = ($totals[$id][$row->status] ?? 0) + $row->payload['delta'];
                $totals[$id]['records'][] = $row;
            }
        }

        return $totals;
    }

    public function record(int $receiptId, string $stage, int $amount, string $reference, int $actor): void
    {
        abort_unless(in_array($stage, ['billed', 'collected'], true) && $amount !== 0, 422);
        DB::transaction(function () use ($receiptId, $stage, $amount, $reference, $actor) {
            $receipt = Operation::where('kind', MarketplaceHostedShopify::FEE)->whereIn('status', ['receivable', 'reversed'])->lockForUpdate()->findOrFail($receiptId);
            abort_if($receipt->result['test'] ?? true, 422);
            $uuid = Uuid::uuid5(Uuid::NAMESPACE_URL, 'mm/partner/'.$stage.'/'.strtolower(trim($reference)))->toString();
            if ($prior = Operation::where('uuid', $uuid)->first()) {
                abort_unless($prior->kind === 'mm_fee_evidence' && $prior->subject_id === $receiptId && $prior->payload['delta'] === $amount, 409);

                return;
            }
            $totals = $this->balances([$receiptId])[$receiptId] ?? [];
            $current = $totals[$stage] ?? 0;
            $ceiling = min((int) $receipt->result['fee_cents'], (int) ($totals['submitted'] ?? 0));
            if ($stage === 'collected') {
                $ceiling = min($ceiling, (int) ($totals['billed'] ?? 0));
            }
            abort_unless($current + $amount >= 0 && ($amount < 0 || $current + $amount <= $ceiling), 422, 'Match only the unreconciled balance on this receipt.');
            $entry = Operation::create(['uuid' => $uuid, 'kind' => 'mm_fee_evidence', 'subject_id' => $receiptId, 'status' => $stage,
                'actor_user_id' => $actor, 'payload' => ['delta' => $amount, 'reference' => $reference]]);
            Audit::create(['actor_user_id' => $actor, 'action' => 'channel.'.$stage, 'subject_id' => $receiptId, 'details' => ['record' => $entry->id, 'delta' => $amount]]);
        });
    }
}
