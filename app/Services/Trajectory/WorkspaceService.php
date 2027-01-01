<?php

namespace App\Services\Trajectory;

use App\Models\Trajectory\Account;
use App\Models\Trajectory\Allocation;
use App\Models\Trajectory\Connection;
use App\Models\Trajectory\Event;
use App\Models\Trajectory\Record;
use App\Models\Trajectory\Space;
use App\Models\Trajectory\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class WorkspaceService
{
    public function categories(Space $space): array
    {
        $defined = Record::where('space_id', $space->id)->where('kind', 'category_definition')->where('active', true)->get()
            ->map(fn ($record) => $record->data['key'])->all();

        return array_values(array_unique([...config('trajectory.categories'), ...array_keys($space->settings['income_categories'] ?? []), ...$defined]));
    }

    public function manage(User $user, Space $space): void
    {
        app(FinanceAccess::class)->authorize($user, $space);
        abort_if($space->kind === 'household' && $space->owner_user_id !== $user->id, 403, 'Only the household owner can change ownership and sharing settings.');
    }

    public function save(User $user, Space $space, array $data): ?array
    {
        $this->manage($user, $space);

        return DB::transaction(function () use ($user, $space, $data): ?array {
            $space = Space::whereKey($space->id)->lockForUpdate()->firstOrFail();
            $this->manage($user, $space);
            $before = $space->only(['name', 'settings']);
            if ($space->kind === 'household' && array_key_exists('debt_extra_cents', $data)) {
                abort_unless(isset($data['debt_payoff_method'], $data['debt_payoff_version']), 422, 'Choose a debt payoff method using the current plan version.');
            }
            $payoff = isset($data['debt_payoff_method']) ? app(DebtPayoffPlanService::class) : null;
            if ($payoff) {
                $changes = $payoff->changes($space, $data['debt_payoff_method'], $data['debt_extra_cents'], $data['debt_payoff_version']);
                unset($data['debt_payoff_method'], $data['debt_extra_cents'], $data['debt_payoff_version']);
                $data = [...$data, ...$changes];
            }
            $planVersion = $data['monthly_plan_version'] ?? null;
            unset($data['monthly_plan_version']);
            if ($space->kind === 'household' && array_intersect(['income_expectations', 'income_categories', 'flexible_monthly_cents'], array_keys($data))) {
                $current = (int) ($space->settings['monthly_plan_version'] ?? 0);
                abort_if($planVersion !== null && (int) $planVersion !== $current, 409, 'Your monthly plan changed. Close the editor and refresh before saving again.');
                $data['monthly_plan_version'] = $current + 1;
            }
            if (isset($data['income_categories'])) {
                // Never remove a category that is still used by historical records.
                $data['income_categories'] = [...($space->settings['income_categories'] ?? []), ...$data['income_categories']];
                abort_if(count($data['income_categories']) > 60, 422, 'Use at most 60 custom income categories.');
            }
            $name = $data['name'] ?? $space->name;
            unset($data['name']);
            if ($payoff && ! $data && $space->name === $name) {
                return $payoff->current($space);
            }
            $settings = [...($space->settings ?? []), ...$data];
            // A cleared override must also disappear for consumers checking array_key_exists.
            if ($space->kind === 'household' && array_key_exists('flexible_monthly_cents', $data) && $data['flexible_monthly_cents'] === null) {
                unset($settings['flexible_monthly_cents']);
            }
            $space->update(['name' => $name, 'settings' => $settings]);
            Event::create(['space_id' => $space->id, 'actor_id' => $user->id, 'action' => 'workspace_settings', 'before' => $before, 'after' => $space->only(['name', 'settings'])]);

            return $payoff?->current($space);
        });
    }

    public function assign(User $user, Space $source, Account $account, Space $target): void
    {
        $this->manage($user, $source);
        $this->manage($user, $target);
        abort_unless($account->space_id === $source->id, 404);
        abort_if($source->id === $target->id, 422, 'This account already belongs here.');
        $connection = $account->connection_id ? Connection::findOrFail($account->connection_id) : null;
        if ($connection) {
            $anchor = Space::findOrFail($connection->space_id);
            $this->manage($user, $anchor);
            abort_unless(($connection->coverage['owner_user_id'] ?? $anchor->owner_user_id) === $user->id, 403, 'Only the bank connection owner can assign its accounts.');
        }
        DB::transaction(function () use ($user, $source, $target, $account, $connection): void {
            if ($connection) {
                Connection::whereKey($connection->id)->lockForUpdate()->firstOrFail();
            }
            Space::whereIn('id', [$source->id, $target->id])->orderBy('id')->lockForUpdate()->get();
            $account = Account::where('space_id', $source->id)->lockForUpdate()->findOrFail($account->id);
            app(CashBalanceSourceService::class)->assertUnlinked($source->fresh(), $account);
            $transactions = Transaction::where('account_id', $account->id)->lockForUpdate()->get();
            $ids = $transactions->pluck('id');
            abort_if(Allocation::whereIn('transaction_id', $ids)->where('space_id', '!=', $source->id)->exists(), 422, 'Resolve shared transaction allocations before moving this account.');
            foreach (Record::where('space_id', $source->id)->where('active', true)->get() as $record) {
                foreach (['account_id', 'payment_account_id', 'debt_account_id'] as $key) {
                    abort_if(($record->data[$key] ?? null) === $account->id, 422, 'Edit or archive the linked plan “'.$record->name.'” before moving its account.');
                }
                abort_if($ids->contains($record->data['transaction_id'] ?? null), 422, 'Unlink the matched record “'.$record->name.'” before moving this account.');
            }
            abort_if(Event::where('space_id', $source->id)->where('action', 'reconcile')->whereIn('record_id', $ids)->exists(), 422, 'This account has reconciled transfers. Review those matches before changing ownership.');
            $account->update(['space_id' => $target->id]);
            Transaction::whereIn('id', $ids)->update(['space_id' => $target->id, 'version' => DB::raw('version + 1')]);
            Allocation::whereIn('transaction_id', $ids)->update(['space_id' => $target->id]);
            foreach ($transactions as $tx) {
                if (! in_array($tx->category, $this->categories($target), true)) {
                    Transaction::whereKey($tx->id)->update(['category' => 'uncategorized', 'reviewed' => false, 'explanation' => 'Review category after account ownership changed.']);
                }
            }
            foreach ([$source, $target] as $space) {
                Event::create(['space_id' => $space->id, 'actor_id' => $user->id, 'action' => 'account_ownership', 'record_id' => $account->id, 'before' => ['space_id' => $source->id], 'after' => ['space_id' => $target->id, 'transaction_count' => $ids->count()]]);
            }
        });
    }
}
