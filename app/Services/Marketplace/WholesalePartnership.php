<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Operation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Private supplier agreements only. A rehearsal never allocates storefront inventory or creates an order. */
final class WholesalePartnership
{
    public static function queue()
    {
        return Operation::where('kind', 'mm_wholesale');
    }

    public static function forMaker(int $id)
    {
        return self::queue()->where('subject_id', $id);
    }

    public function update(Maker $maker, array $input, ?int $operator, ?int $identity): void
    {
        $request = Validator::make($input, ['action' => 'required|string', 'revision' => 'required|integer|min:0'])->validate();
        $action = $request['action'];
        $allowed = $operator !== null ? [
            'invite' => ['new', 'requested', 'closed'], 'price' => ['quoted', 'offered'],
            'sample' => ['approved', 'cancelled', 'settled'], 'received' => ['shipped'],
            'issue' => ['rehearsed', 'revision_requested'], 'settle' => ['rehearsed', 'credit_approved'],
        ] : [
            'request' => ['new', 'closed'], 'quote' => ['invited', 'quoted', 'offered'], 'approve' => ['offered'],
            'ship' => ['sample'], 'approve_credit' => ['return_review'], 'revise_credit' => ['return_review'],
        ];
        $allowed['cancel'] = ['sample'];
        $allowed['close'] = ['requested', 'invited', 'quoted', 'offered', 'approved', 'sample', 'shipped', 'rehearsed',
            'cancelled', 'return_review', 'revision_requested', 'credit_approved', 'settled'];
        abort_unless(($operator !== null) !== ($identity !== null) && isset($allowed[$action]), 403);

        DB::transaction(function () use ($maker, $input, $request, $action, $operator, $identity, $allowed) {
            $maker = Maker::where('status', 'approved')->lockForUpdate()->findOrFail($maker->id);
            $deal = self::forMaker($maker->id)->lockForUpdate()->first() ?? new Operation([
                'kind' => 'mm_wholesale', 'uuid' => (string) Str::uuid(), 'subject_id' => $maker->id, 'connection_id' => 0, 'status' => 'new',
            ]);
            $data = $deal->payload ?? [];
            $revision = (int) $request['revision'];
            abort_unless(($data['revision'] ?? 0) === $revision && in_array($deal->status, $allowed[$action], true), 409, 'This agreement changed. Reload it to review the latest terms.');
            $stamp = ['at' => now()->toISOString(), 'actor' => $operator ?? $identity];

            switch ($action) {
                case 'request':
                    $data = ['interest' => $stamp];
                    $state = 'requested';
                    break;
                case 'invite':
                    $data = ['invitation' => $stamp];
                    $state = 'invited';
                    break;
                case 'quote':
                    // A new quote invalidates the complete prior offer, including retail approval.
                    $data = ['invitation' => $data['invitation'], 'quoted' => $stamp, ...$this->quote($input)];
                    $state = 'quoted';
                    break;
                case 'price':
                    $policy = PilotPolicy::current();
                    $data['lines'] = $this->price($input, $data['lines'], $policy);
                    $data['policy_version'] = $policy['version'];
                    $data['minimum_bps'] = $policy['margin_bps'];
                    $data['commission_cents'] = 0;
                    $data['operator_approval'] = $stamp;
                    $state = 'offered';
                    break;
                case 'approve':
                    Validator::make($input, ['accept' => 'accepted'])->validate();
                    abort_unless($data['minimum_bps'] === PilotPolicy::current()['margin_bps'], 409, 'Ask the operator to refresh the pricing approval.');
                    $data['supplier_approval'] = $stamp;
                    $state = 'approved';
                    break;
                case 'sample':
                    $sample = Validator::make($input, ['line' => 'required|integer|min:0', 'units' => 'required|integer|min:1'])->validate();
                    $terms = Operation::where('kind', 'mm_wholesale_terms')->where('subject_id', $maker->id)
                        ->where('status', 'approved')->findOrFail($data['agreement_id'])->payload;
                    $line = $terms['lines'][$sample['line']] ?? null;
                    abort_unless($line && $sample['units'] <= $line['stock'], 422, 'Choose an available quantity.');
                    $units = (int) $sample['units'];
                    $data['sample'] = ['sku' => $line['sku'], 'units' => $units, 'due' => now()->addDays($terms['ship_days'])->toDateString(),
                        'created' => $stamp, 'retail_cents' => $line['retail'] * $units, 'freight_cents' => $line['freight'] * $units,
                        'supplier_cents' => ($line['cost'] + $line['freight']) * $units, 'margin_cents' => $line['margin'] * $units];
                    $state = 'sample';
                    break;
                case 'cancel':
                    $data['sample']['cancelled'] = [...$stamp, 'by' => $operator !== null ? 'operator' : 'supplier'];
                    $state = 'cancelled';
                    break;
                case 'ship':
                    $data['sample']['packed'] = $stamp;
                    $data['sample']['tracking'] = 'PRACTICE-'.$data['agreement_id'].'-'.$revision;
                    $state = 'shipped';
                    break;
                case 'received':
                    $data['sample']['received'] = $stamp;
                    $state = 'rehearsed';
                    break;
                case 'issue':
                    $data['sample']['issue'] = [...$this->adjustment($input, $data['sample']), 'proposed' => $stamp];
                    $state = 'return_review';
                    break;
                case 'revise_credit':
                    $data['sample']['issue']['revision_requested'] = $stamp;
                    $state = 'revision_requested';
                    break;
                case 'approve_credit':
                    Validator::make($input, ['accept' => 'accepted'])->validate();
                    $data['sample']['issue']['approved'] = $stamp;
                    $state = 'credit_approved';
                    break;
                case 'settle':
                    Validator::make($input, ['accept' => 'accepted'])->validate();
                    $data['sample']['settled'] = $stamp;
                    $state = 'settled';
                    break;
                case 'close':
                    $data = [];
                    $state = 'closed';
                    break;
            }

            $data['revision'] = ++$revision;
            if ($action === 'approve') {
                $snapshot = Operation::create(['uuid' => (string) Str::uuid(), 'kind' => 'mm_wholesale_terms', 'subject_id' => $maker->id,
                    'connection_id' => 0, 'status' => 'approved', 'payload' => $data, 'actor_user_id' => $data['operator_approval']['actor']]);
                $data['agreement_id'] = $snapshot->id;
            }
            if (in_array($action, ['cancel', 'settle'], true)) {
                $data['sample']['result'] = self::summary($data['sample']);
                // Preserve the completed exercise when a second one starts or the partnership closes.
                Operation::create(['uuid' => (string) Str::uuid(), 'kind' => 'mm_wholesale_practice', 'subject_id' => $maker->id,
                    'connection_id' => 0, 'status' => $state, 'actor_user_id' => $operator,
                    'payload' => ['agreement_id' => $data['agreement_id'], 'revision' => $revision, 'sample' => $data['sample']]]);
            }
            $deal->fill(['status' => $state, 'payload' => $data])->save();
            Audit::create(['actor_user_id' => $operator, 'identity_id' => $identity, 'action' => 'wholesale.'.$action,
                'subject_id' => $deal->id, 'details' => ['maker' => $maker->id, 'revision' => $revision, 'state' => $state]]);
        });
    }

    private function adjustment(array $input, array $sample): array
    {
        $amount = ['required', 'regex:/^[0-9]{1,9}(?:\.[0-9]{1,2})?$/D'];
        $values = Validator::make($input, [
            'reason' => 'required|in:return,damage', 'affected' => 'required|integer|min:1|max:'.$sample['units'],
            'customer_refund' => $amount, 'supplier_credit' => $amount,
        ])->validate();
        $affected = (int) $values['affected'];
        $refund = MarketplaceShopify::cents($values['customer_refund']);
        $credit = MarketplaceShopify::cents($values['supplier_credit']);
        $supplier = intdiv($sample['supplier_cents'], $sample['units']) * $affected;
        $retail = $supplier + intdiv($sample['margin_cents'], $sample['units']) * $affected;
        if ($refund > $retail || $credit > $supplier) {
            throw ValidationException::withMessages(['affected' => 'Use only the retail and supplier amounts for the affected units.']);
        }

        return ['reason' => $values['reason'], 'units' => $affected, 'customer_refund_cents' => $refund, 'supplier_credit_cents' => $credit];
    }

    public static function summary(array $sample): array
    {
        $issue = isset($sample['issue']['approved']) ? $sample['issue'] : [];
        $supplier = $sample['supplier_cents'] - ($issue['supplier_credit_cents'] ?? 0);
        $retail = $sample['supplier_cents'] + $sample['margin_cents'] - ($issue['customer_refund_cents'] ?? 0);
        if (isset($sample['cancelled'])) {
            $retail = $supplier = 0;
        }

        return ['retail_cents' => $retail, 'supplier_cents' => $supplier, 'margin_cents' => $retail - $supplier, 'commission_cents' => 0];
    }

    private function quote(array $input): array
    {
        $amount = ['required', 'regex:/^[0-9]{1,7}(?:\.[0-9]{1,2})?$/D'];
        $quote = Validator::make($input, [
            'lines' => 'required|array|list|min:1|max:40', 'lines.*.sku' => 'required|string|max:80|distinct:ignore_case',
            'lines.*.name' => 'required|string|max:150', 'lines.*.cost' => [...$amount, 'numeric', 'min:0.01'],
            'lines.*.freight' => $amount, 'lines.*.stock' => 'required|integer|min:1|max:1000000',
            'ship_days' => 'required|integer|min:1|max:365', 'terms' => 'required|string|max:1500',
        ])->validate();
        $lines = [];
        foreach ($quote['lines'] as $line) {
            $lines[] = ['sku' => $line['sku'], 'name' => $line['name'], 'stock' => (int) $line['stock'],
                'cost' => MarketplaceShopify::cents($line['cost']), 'freight' => MarketplaceShopify::cents($line['freight'])];
        }

        return ['lines' => $lines, 'terms' => $quote['terms'], 'ship_days' => (int) $quote['ship_days']];
    }

    private function price(array $input, array $lines, array $policy): array
    {
        $validated = Validator::make($input, ['retail' => 'required|array|list|size:'.count($lines),
            'retail.*' => ['required', 'regex:/^[0-9]{1,7}(?:\.[0-9]{1,2})?$/D'], 'accept' => 'accepted',
            'minimum_bps' => 'required|integer|in:'.$policy['margin_bps']])->validate();
        foreach ($lines as $i => $line) {
            $price = MarketplaceShopify::cents($validated['retail'][$i]);
            $landed = $line['cost'] + $line['freight'];
            $gross = $price - $landed;
            if ($gross * 10000 < $policy['margin_bps'] * $price) {
                $minimum = intdiv($landed * 10000 + (9999 - $policy['margin_bps']), 10000 - $policy['margin_bps']);
                throw ValidationException::withMessages(['retail.'.$i => $line['sku'].' needs at least $'.MarketplaceShopify::decimal($minimum).' retail.']);
            }
            $lines[$i] = [...$line, 'retail' => $price, 'margin' => $gross, 'margin_bps' => intdiv($gross * 10000, $price)];
        }

        return $lines;
    }
}
