<?php

namespace App\Console\Commands;

use App\Jobs\Trajectory\SyncBank;
use App\Models\Trajectory\Account;
use App\Models\Trajectory\Connection;
use App\Models\Trajectory\Space;
use App\Models\User;
use App\Services\Trajectory\FinanceAccess;
use App\Services\Trajectory\PlaidService;
use Illuminate\Console\Command;

class RefreshPlaidBanks extends Command
{
    protected $signature = 'trajectory:refresh-plaid';

    protected $description = 'Refresh assigned Plaid accounts when a webhook has not supplied a recent update.';

    public function handle(PlaidService $plaid, FinanceAccess $access): int
    {
        if (! config('trajectory.enabled') || ! $plaid->ready()) {
            return self::SUCCESS;
        }

        $due = Connection::where('provider', 'plaid')->whereIn('status', ['connected', 'mapping_required', 'sync_pending', 'needs_attention'])
            ->where(fn ($query) => $query->whereNull('synced_at')->orWhere('synced_at', '<=', now()->subHours(6))->orWhere('status', 'sync_pending'));
        $failed = false;
        foreach ($due->lazyById() as $connection) {
            $space = Space::find($connection->space_id);
            $owner = User::find($connection->coverage['owner_user_id'] ?? $space?->owner_user_id);
            if (! $space || ! $owner || ! $access->allows($owner, $space)) {
                continue;
            }
            if (empty(array_filter($connection->coverage['account_spaces'] ?? [])) && ! Account::where('connection_id', $connection->id)->exists()) {
                continue;
            }
            try {
                SyncBank::dispatchSync($connection->id);
            } catch (\Throwable $error) {
                report($error);
                $failed = true;
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
