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
        $allowed = $operator ? [
            'invite' => ['new', 'requested', 'closed'], 'price' => ['quoted', 'offered'], 'sample' => ['approved'],
            'received' => ['shipped'], 'close' => ['requested', 'invited', 'quoted', 'offered', 'approved', 'sample', 'shipped', 'rehearsed'],
        ] : [
            'request' => ['new', 'closed'], 'quote' => ['invited', 'quoted', 'offered'], 'approve' => ['offered'],
            'ship' => ['sample'], 'close' => ['requested', 'invited', 'quoted', 'offered', 'approved', 'sample', 'shipped', 'rehearsed'],
        ];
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
                    $line = $data['lines'][$sample['line']] ?? null;
                    abort_unless($line && $sample['units'] <= $line['stock'], 422, 'Choose an available quantity.');
                    $data['sample'] = ['sku' => $line['sku'], 'units' => (int) $sample['units'], 'due' => now()->addDays($data['ship_days'])->toDateString(),
                        'supplier_cents' => ($line['cost'] + $line['freight']) * $sample['units'], 'margin_cents' => $line['margin'] * $sample['units']];
                    $state = 'sample';
                    break;
                case 'ship':
                    $data['sample']['packed'] = $stamp;
                    $state = 'shipped';
                    break;
                case 'received':
                    $data['sample']['received'] = $stamp;
                    $state = 'rehearsed';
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
            $deal->fill(['status' => $state, 'payload' => $data])->save();
            Audit::create(['actor_user_id' => $operator, 'identity_id' => $identity, 'action' => 'wholesale.'.$action,
                'subject_id' => $deal->id, 'details' => ['maker' => $maker->id, 'revision' => $revision, 'state' => $state]]);
        });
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
