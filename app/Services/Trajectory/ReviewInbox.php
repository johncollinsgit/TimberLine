<?php

namespace App\Services\Trajectory;

use App\Models\Trajectory\Event;
use App\Models\Trajectory\Space;
use App\Models\User;
use Illuminate\Support\Collection;

class ReviewInbox
{
    public function build(Space $space, Collection $entries, User $viewer): array
    {
        app(FinanceAccess::class)->authorize($viewer, $space);
        $notes = Event::whereSpaceId($space->id)->where('action', 'review_setup')->latest('id')->first()?->after['notes'] ?? [];
        $decisions = Event::whereSpaceId($space->id)->where('action', 'review_decision')->orderByDesc('id')->get()->unique('record_id')->keyBy('record_id');
        $out = ['open' => [], 'optional' => [], 'completed' => []];
        foreach ($entries->reverse() as $row) {
            $note = $row['editable'] ? ($notes[$row['id']] ?? null) : null;
            if (($note['version'] ?? null) !== $row['version']) {
                $note = null;
            }
            $decision = $decisions->get($row['id'])?->after;
            if (! $row['reviewed']) {
                $kind = 'open';
            } elseif ($row['editable'] && ! empty($note['optional']) && $row['category'] === 'uncategorized'
                && empty($row['allocation_details']) && in_array($row['flow'], ['expense', 'refund'], true)) {
                $kind = 'optional';
            } elseif ($row['editable'] && ($decision['version'] ?? null) === $row['version']
                && in_array($decision['action'], ['automatic', 'pair', 'choice', 'skip'], true)) {
                $kind = 'completed';
                $note = ['reason' => $decision['evidence']['reason'] ?? 'Your choice.'];
                $row['decision_kind'] = $decision['action'];
                if (isset($decision['evidence']['receipt_id'])) {
                    $row['transfer_review'] = 'verified';
                }
            } else {
                continue;
            }
            $row['review_reason'] = $note['reason'] ?? $this->reason($row);
            $row['suggested_category'] = $note['category'] ?? null;
            $out[$kind][] = $row;
        }

        return $out;
    }

    private function reason(array $row): string
    {
        if (! $row['editable'] || ! empty($row['allocation_details']) || isset($row['statement_amount_cents'])) {
            return 'Check the split or shared purpose first.';
        }

        return match (true) {
            str_contains($row['explanation'] ?? '', 'bank changed') => $row['explanation'],
            $row['flow'] === 'card_payment' => 'Check the other side or an issuer confirmation.',
            $row['flow'] === 'transfer' || ClassificationService::possibleTransfer($row['merchant']) => 'Confirm the destination and purpose of this movement.',
            $row['flow'] === 'unclassified_deposit' => 'Is this income, a refund, a reimbursement or a transfer?',
            $row['flow'] === 'refund' => 'Which purchase does this refund belong to?',
            (bool) preg_match('/\b(check|atm|withdrawal)\b/i', $row['merchant']) => 'The bank did not identify what the money paid for.',
            ClassificationService::isAmbiguousMerchant($row['merchant']) => 'Check the order or payee. This description can cover several purposes.',
            default => 'Which category fits this transaction?',
        };
    }
}
