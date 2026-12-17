<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Operation;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

/** Acknowledged metering is distinct from an invoice or a matched Partner payment. */
class ShopifyFeeEvidence
{
    public function balances(array $receiptIds, bool $lock = false): array
    {
        $totals = [];
        $query = Operation::whereIn('subject_id', $receiptIds)->whereIn('kind', ['mm_direct_commission', 'mm_fee_evidence'])->orderBy('id');
        foreach ($query->when($lock, fn ($q) => $q->lockForUpdate())->get() as $row) {
            $id = $row->subject_id;
            if ($row->kind === 'mm_direct_commission') {
                $result = $row->result ?? [];
                $totals[$id]['duplicate'] = isset($totals[$id]['notice']);
                $totals[$id]['notice'] = $row->status;
                $totals[$id]['review'] = ($totals[$id]['review'] ?? false) || $row->status === 'review';
                $totals[$id]['pending'] = $result['pending']['attributes']['value'] ?? null;
                $totals[$id]['held'] = $result['held_correction']['attributes']['value'] ?? $result['held_usage']['attributes']['value'] ?? null;
                $totals[$id]['submitted'] = $result['submitted_cents'] ?? 0;
                $totals[$id]['reversed'] = $result['reversed_cents'] ?? 0;
            } else {
                $delta = $row->payload['delta'];
                $totals[$id][$row->status] = ($totals[$id][$row->status] ?? 0) + $delta;
                $totals[$id][$row->status.'_credits'] = ($totals[$id][$row->status.'_credits'] ?? 0) + max(0, -$delta);
                $totals[$id]['records'][] = $row;
            }
        }

        return $totals;
    }

    public static function fingerprint(Operation $receipt, array $balance): string
    {
        $ids = array_map(fn ($record) => $record->id, $balance['records'] ?? []);
        unset($balance['records']);

        return hash('sha256', json_encode([$receipt->id, $receipt->status, $receipt->result, $balance, $ids], JSON_THROW_ON_ERROR));
    }

    public function record(int $receiptId, string $stage, int $amount, string $reference, int $actor, ?string $fingerprint = null): void
    {
        $reference = trim($reference);
        abort_unless(in_array($stage, ['billed', 'collected'], true) && $amount !== 0 && filled($reference), 422);
        DB::transaction(function () use ($receiptId, $stage, $amount, $reference, $actor, $fingerprint) {
            $receipt = Operation::where('kind', MarketplaceHostedShopify::FEE)->whereIn('status', ['receivable', 'reversed'])->lockForUpdate()->findOrFail($receiptId);
            abort_unless(($receipt->result['test'] ?? null) === false && is_int($receipt->result['fee_cents'] ?? null), 422);
            $uuid = Uuid::uuid5(Uuid::NAMESPACE_URL, 'mm/partner/'.$stage.'/'.strtolower(trim($reference)))->toString();
            if ($prior = Operation::where('uuid', $uuid)->first()) {
                abort_unless($prior->kind === 'mm_fee_evidence' && $prior->subject_id === $receiptId && $prior->payload['delta'] === $amount, 409);

                return;
            }
            $totals = $this->balances([$receiptId], true)[$receiptId] ?? [];
            abort_if($fingerprint !== null && ! hash_equals(self::fingerprint($receipt, $totals), $fingerprint),
                409, 'This receipt changed. Refresh and check the statement again.');
            abort_if(($totals['duplicate'] ?? false) || ($amount > 0 && ($totals['review'] ?? false)), 409, 'Resolve the billing review first.');
            $current = $totals[$stage] ?? 0;
            $ceiling = min((int) $receipt->result['fee_cents'], (int) ($totals['submitted'] ?? 0));
            if ($stage === 'collected') {
                $ceiling = min($ceiling, (int) ($totals['billed'] ?? 0));
            }
            abort_unless($current + $amount >= 0 && ($amount < 0 || $current + $amount <= $ceiling), 422, 'Match only the unreconciled balance on this receipt.');
            $entry = Operation::create(['uuid' => $uuid, 'kind' => 'mm_fee_evidence', 'subject_id' => $receiptId, 'status' => $stage,
                'actor_user_id' => $actor, 'payload' => ['delta' => $amount, 'reference' => $reference]]);
            Audit::create(['actor_user_id' => $actor, 'action' => 'channel.'.$stage, 'subject_id' => $receiptId, 'details' => ['record' => $entry->id, 'delta' => $amount]]);
        }, 3);
    }
}
