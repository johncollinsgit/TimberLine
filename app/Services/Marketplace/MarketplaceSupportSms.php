<?php

namespace App\Services\Marketplace;

use App\Jobs\NotifyMarketplaceSupport;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\SupportMessage;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

class MarketplaceSupportSms
{
    public function connection(): ?array
    {
        $account = config('marketplace.support_twilio_account');
        $token = config('marketplace.support_twilio_token');
        $from = config('marketplace.support_alert_from');
        if (! $account && ! $token && ! $from) {
            [$account, $token] = app(MarketplaceAlertTransport::class)->credentials();
            $from = config('marketplace.support_phone');
        }
        $to = config('marketplace.support_alert_to');
        if (! $account || ! $token || ! preg_match('/^\+[1-9][0-9]{7,14}$/D', (string) $from)
            || ! preg_match('/^\+[1-9][0-9]{7,14}$/D', (string) $to)) {
            return null;
        }

        return compact('account', 'token', 'from', 'to');
    }

    // Enable alerts only for the registered staff use case. Keep receipt access while paused.
    public function sender(): ?array
    {
        $connection = $this->connection();
        $service = (string) config('marketplace.support_alert_service');
        if (! config('marketplace.enabled') || ! $connection || $connection['from'] === $connection['to']
            || ! preg_match('/^MG[0-9a-f]{32}$/iD', $service)) {
            return null;
        }

        if ($this->staffStopped($connection['to'])) {
            return null;
        }

        return [...$connection, 'service' => $service];
    }

    public function staffStopped(string $phone): bool
    {
        return Operation::where('kind', 'mm_support_optout')->where('uuid', $this->optOutKey($phone))->exists();
    }

    private function optOutKey(string $phone): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'mm-staff-stop:'.hash_hmac('sha256', $phone, config('app.key')))->toString();
    }

    public function stopStaffAlerts(string $phone): void
    {
        if ($phone === config('marketplace.support_alert_to')) {
            Operation::firstOrCreate(['uuid' => $this->optOutKey($phone)], [
                'kind' => 'mm_support_optout', 'subject_id' => 0, 'status' => 'stopped', 'payload' => [],
            ]);
        }
    }

    public function queue(SupportMessage $message): void
    {
        if (! $message->wasRecentlyCreated) {
            return;
        }
        $sender = $this->sender();
        $key = Uuid::uuid5(Uuid::NAMESPACE_URL, 'mm-support:'.$message->id);
        $notice = Operation::firstOrCreate(['uuid' => $key->toString()], [
            'subject_id' => $message->id, 'kind' => 'mm_support_alert',
            'status' => $sender ? 'pending' : 'paused', 'payload' => [],
        ]);
        if ($sender && $notice->wasRecentlyCreated) {
            NotifyMarketplaceSupport::dispatch($notice->id)->afterCommit();
        }
    }

    public function reconcile(): void
    {
        $tenant = app(MarketplaceAccess::class)->store()?->tenant_id;
        if (! $tenant || ! $this->connection()) {
            return;
        }
        $query = Operation::where('kind', 'mm_support_alert')->where('status', 'accepted')
            ->whereIn('subject_id', SupportMessage::forTenantId($tenant)->select('id'))
            ->where('updated_at', '<=', now()->subMinutes(2))->orderBy('updated_at')->limit(10);
        foreach ($query->get() as $notice) {
            try {
                $this->refreshReceipt($notice);
            } catch (ValidationException) {
                // A temporary failure is not a negative delivery receipt. Rotate through the queue.
                Operation::whereKey($notice->id)->where('status', 'accepted')->update([
                    'status' => $notice->created_at->lt(now()->subDays(2)) ? 'unconfirmed' : 'accepted',
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function refreshReceipt(Operation $notice): void
    {
        $connection = $this->connection();
        $message = $notice->result['provider_id'] ?? null;
        if (! $connection || $notice->kind !== 'mm_support_alert' || $notice->status !== 'accepted'
            || ! preg_match('/^SM[0-9a-f]{32}$/iD', (string) $message)) {
            throw ValidationException::withMessages(['receipt' => 'The original sending account and message reference are needed to check delivery.']);
        }
        $account = $connection['account'];
        try {
            $response = Http::withoutRedirecting()->withBasicAuth($account, $connection['token'])->connectTimeout(4)->timeout(10)
                ->get("https://api.twilio.com/2010-04-01/Accounts/{$account}/Messages/{$message}.json");
        } catch (ConnectionException) {
            throw ValidationException::withMessages(['receipt' => 'Twilio could not be reached. Try checking the receipt again.']);
        }
        $receipt = $response->json();
        if (! $response->successful() || ($receipt['sid'] ?? '') !== $message || ($receipt['account_sid'] ?? '') !== $account
            || ($receipt['from'] ?? '') !== $connection['from'] || ($receipt['to'] ?? '') !== $connection['to']) {
            throw ValidationException::withMessages(['receipt' => 'Twilio could not verify the receipt against the configured support sender.']);
        }
        $state = $receipt['status'] ?? '';
        $terminal = in_array($state, ['delivered', 'failed', 'undelivered', 'canceled'], true);
        DB::transaction(function () use ($notice, $receipt, $state, $terminal) {
            $current = Operation::lockForUpdate()->where('status', 'accepted')->find($notice->id);
            if ($current) {
                $current->update(['status' => $terminal ? $state : ($current->created_at->lt(now()->subDays(2)) ? 'unconfirmed' : 'accepted'), 'result' => [...$current->result,
                    'provider_status' => $state, 'error_code' => $receipt['error_code'] ?? null, 'checked_at' => now()->toIso8601String()]]);
            }
        });
    }
}
