<?php

namespace App\Services\Trajectory;

use App\Models\Trajectory\Account;
use App\Models\Trajectory\Connection;
use App\Models\Trajectory\Space;
use App\Models\Trajectory\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class LiveCardCheckService
{
    public function check(User $user, Space $space, string $from, string $through, ?int $accountId): array
    {
        $access = app(FinanceAccess::class);
        $access->authorize($user, $space);
        if ($accountId) {
            Account::where('space_id', $space->id)->findOrFail($accountId);
        }
        $accounts = Account::where('space_id', $space->id)->when($accountId, fn ($q) => $q->whereKey($accountId))->whereIn('kind', ['credit', 'cash'])->get();
        $results = [];
        foreach ($accounts as $a) {
            $results[$a->id] = ['id' => $a->id, 'name' => $a->name, 'kind' => $a->kind, 'status' => $a->connection_id ? 'Unavailable' : 'No bank connection', 'balance_cents' => null, 'balance_as_of' => null, 'payment_cents' => null, 'count' => null, 'history_updated' => null];
        }
        $checked = now()->toIso8601String();
        foreach ($accounts->whereNotNull('connection_id')->groupBy('connection_id') as $id => $group) {
            $c = Connection::whereKey($id)->where('status', '!=', 'disconnected')->first();
            if (! $c || ! $c->access_token) {
                continue;
            }
            $origin = Space::find($c->space_id);
            $owner = User::find($c->coverage['owner_user_id'] ?? $origin?->owner_user_id);
            if (! $origin || ! $owner || ! $access->allows($owner, $origin) || ! $access->allows($owner, $space)) {
                continue;
            }
            $prefix = $c->provider.':'.$c->id.':';
            $mapped = [];
            foreach ($group as $account) {
                if (! str_starts_with($account->source_key, $prefix) || $account->currency !== 'USD' || $space->currency !== 'USD') {
                    continue;
                }
                $remote = substr($account->source_key, strlen($prefix));
                $target = $c->coverage['account_spaces'][$remote] ?? null;
                if (($target !== null && (int) $target !== $space->id) || ($target === null && $origin->id !== $space->id)) {
                    continue;
                }
                $mapped[$remote] = $account;
            }
            if (! $mapped) {
                continue;
            }
            $reviewed = Transaction::whereIn('account_id', array_map(fn ($a) => $a->id, $mapped))->where('space_id', $space->id)
                ->where('pending', false)->where('removed', false)->where('reviewed', true)->where('flow', 'card_payment')->whereBetween('posted_on', [$from, $through])->get()->keyBy('source_key');
            if ($c->provider === 'plaid') {
                $this->plaid($c, $mapped, $from, $through, $reviewed, $results);
            } elseif ($c->provider === 'simplefin') {
                $this->simpleFin($c, $mapped, $from, $through, $reviewed, $results);
            }
        }

        return ['accounts' => array_values($results), 'checked_at' => $checked, 'from' => $from, 'through' => $through];
    }

    private function plaid(Connection $c, array $mapped, string $from, string $through, $reviewed, array &$out): void
    {
        $plaid = app(PlaidService::class);
        $auth = ['access_token' => $c->access_token];
        $credit = array_keys(array_filter($mapped, fn ($a) => $a->kind === 'credit'));
        if ($credit) {
            try {
                $data = $plaid->call('/accounts/balance/get', [...$auth, 'options' => ['account_ids' => $credit]]);
                foreach ($data['accounts'] ?? [] as $account) {
                    $id = $account['account_id'] ?? '';
                    $b = $account['balances'] ?? [];
                    if (! in_array($id, $credit, true) || ($account['type'] ?? null) !== 'credit' || ($b['iso_currency_code'] ?? null) !== 'USD' || ! is_numeric($b['current'] ?? null)) {
                        continue;
                    }
                    $out[$mapped[$id]->id]['balance_cents'] = Money::cents($b['current']);
                    $out[$mapped[$id]->id]['balance_as_of'] = PlaidService::sourceTime($b['last_updated_datetime'] ?? null)?->toIso8601String();
                }
            } catch (ValidationException|HttpExceptionInterface $e) {
                // A failed balance product must not discard independently verified transactions.
            }
        }
        try {
            $seen = [];
            $offset = 0;
            $expected = null;
            $present = [];
            $totals = array_fill_keys(array_keys($mapped), [0, 0]);
            do {
                $data = $plaid->call('/transactions/get', [...$auth, 'start_date' => $from, 'end_date' => $through, 'options' => ['account_ids' => array_keys($mapped), 'count' => 500, 'offset' => $offset]]);
                abort_unless(is_int($data['total_transactions'] ?? null) && $data['total_transactions'] >= 0 && is_array($data['transactions'] ?? null), 503);
                $expected ??= $data['total_transactions'];
                abort_if($expected !== $data['total_transactions'] || $expected > 100000, 503);
                foreach ($data['accounts'] ?? [] as $a) {
                    $rid = $a['account_id'] ?? '';
                    if (isset($mapped[$rid]) && ($a['balances']['iso_currency_code'] ?? null) === 'USD' && ($a['type'] ?? null) === ($mapped[$rid]->kind === 'cash' ? 'depository' : 'credit')) {
                        $present[$rid] = true;
                    }
                }
                foreach ($data['transactions'] as $t) {
                    $rid = $t['account_id'] ?? '';
                    $tid = $t['transaction_id'] ?? '';
                    abort_unless(is_string($tid) && $tid !== '' && isset($mapped[$rid]) && is_numeric($t['amount'] ?? null) && isset($t['date'],$t['pending']), 503);
                    abort_if(isset($seen[$tid]), 503);
                    $seen[$tid] = true;
                    if ($t['pending'] || $t['date'] < $from || $t['date'] > $through) {
                        continue;
                    }
                    if (($t['iso_currency_code'] ?? null) !== 'USD') {
                        unset($totals[$rid]);

                        continue;
                    }
                    if (! isset($totals[$rid])) {
                        continue;
                    }
                    $amount = -Money::cents($t['amount']);
                    $row = $reviewed->get($mapped[$rid]->source_key.':'.$tid);
                    $providerPayment = ($t['personal_finance_category']['detailed'] ?? null) === 'LOAN_PAYMENTS_CREDIT_CARD_PAYMENT';
                    if ($providerPayment || $this->matches($row, $amount, $t['date'])) {
                        $this->count($totals[$rid], $mapped[$rid], $amount);
                    }
                }
                $n = count($data['transactions']);
                $offset += $n;
                abort_if(($offset < $expected && ! $n) || $offset > $expected, 503);
            } while ($offset < $expected);
            $updated = null;
            try {
                $status = $plaid->call('/item/get', $auth);
                $updated = $status['status']['transactions']['last_successful_update'] ?? $status['item']['status']['transactions']['last_successful_update'] ?? null;
            } catch (ValidationException|HttpExceptionInterface $e) {
            }
            foreach ($totals as $rid => [$sum,$count]) {
                if (isset($present[$rid])) {
                    $out[$mapped[$rid]->id] = [...$out[$mapped[$rid]->id], 'payment_cents' => $sum, 'count' => $count, 'status' => 'Bank checked', 'history_updated' => $updated];
                }
            }
        } catch (ValidationException|HttpExceptionInterface $e) {
            // Unavailable activity is represented by null, including incomplete pagination.
        }
    }

    private function simpleFin(Connection $c, array $mapped, string $from, string $through, $reviewed, array &$out): void
    {
        try {
            $data = app(SimpleFinService::class)->cardObservations($c, $from, $through);
        } catch (ValidationException|HttpExceptionInterface $e) {
            return;
        }
        foreach ($mapped as $rid => $a) {
            $row = $data[$rid] ?? [];
            if (($row['currency'] ?? null) !== 'USD') {
                continue;
            }
            $timestamp = $row['balance-date'] ?? null;
            $asOf = is_int($timestamp) && $timestamp > 0 && $timestamp <= now()->timestamp ? CarbonImmutable::createFromTimestampUTC($timestamp)->toIso8601String() : null;
            $sign = $c->coverage['balance_multipliers'][$rid] ?? null;
            if ($a->kind === 'credit' && $asOf && is_numeric($row['balance'] ?? null) && in_array($sign, [1, -1], true) && empty($c->coverage['balance_review_pending'][$rid]) && empty($c->coverage['zero_balance_review'][$rid])) {
                $out[$a->id]['balance_cents'] = Money::cents($row['balance']) * $sign;
                $out[$a->id]['balance_as_of'] = $asOf;
            }
            if (! is_array($row['transactions'] ?? null)) {
                continue;
            }
            $total = [0, 0];
            $seen = [];
            foreach ($row['transactions'] as $t) {
                if (! empty($t['pending'])) {
                    continue;
                }
                if (! is_string($t['id'] ?? null) || $t['id'] === '' || isset($seen[$t['id']]) || ! is_int($t['posted'] ?? null) || ! is_numeric($t['amount'] ?? null)) {
                    continue 2;
                }
                $seen[$t['id']] = true;
                $date = CarbonImmutable::createFromTimestampUTC($t['posted'])->toDateString();
                if ($date < $from || $date > $through) {
                    continue;
                }
                $amount = Money::cents($t['amount']);
                if ($this->matches($reviewed->get($a->source_key.':'.hash('sha256', $t['id'])), $amount, $date)) {
                    $this->count($total, $a, $amount);
                }
            }
            $out[$a->id] = [...$out[$a->id], 'payment_cents' => $total[0], 'count' => $total[1], 'status' => 'Bank checked', 'history_updated' => $asOf];
        }
    }

    private function matches(?Transaction $row, int $amount, string $date): bool
    {
        return $row && $row->amount_cents === $amount && $row->posted_on->toDateString() === $date;
    }

    private function count(array &$totals, Account $a, int $amount): void
    {
        if (($a->kind === 'cash' && $amount < 0) || ($a->kind === 'credit' && $amount > 0)) {
            $totals[0] += abs($amount);
            $totals[1]++;
        }
    }
}
