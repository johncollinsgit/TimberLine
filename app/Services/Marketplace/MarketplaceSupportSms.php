<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Operation;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class MarketplaceSupportSms
{
    public function connection(): ?array
    {
        $account = config('marketplace.support_twilio_account');
        $token = config('marketplace.support_twilio_token');
        $from = config('marketplace.support_alert_from');
        if (! $account && ! $token && ! $from) {
            $account = config('marketing.twilio.account_sid');
            $token = config('marketing.twilio.auth_token');
            $from = config('marketplace.support_phone');
        }
        $to = config('marketplace.support_alert_to');
        if (! $account || ! $token || ! preg_match('/^\+[1-9][0-9]{7,14}$/D', (string) $from)
            || ! preg_match('/^\+[1-9][0-9]{7,14}$/D', (string) $to)) {
            return null;
        }

        return compact('account', 'token', 'from', 'to');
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
                $current->update(['status' => $terminal ? $state : 'accepted', 'result' => [...$current->result,
                    'provider_status' => $state, 'error_code' => $receipt['error_code'] ?? null, 'checked_at' => now()->toIso8601String()]]);
            }
        });
    }
}
