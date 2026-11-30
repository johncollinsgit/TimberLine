<?php

namespace App\Services\Marketing\Messaging;

use App\Models\TenantMessagingAccount;
use RuntimeException;

class TenantMessagingAccountResolver
{
    /**
     * @return array{mode:string,account:?TenantMessagingAccount,provider:string}
     */
    public function resolve(int $tenantId, string $channel): array
    {
        $channel = $this->channel($channel);
        $account = TenantMessagingAccount::query()
            ->forAllTenants()
            ->where('tenant_id', $tenantId)
            ->where('channel', $channel)
            ->first();

        $sesEmail = $channel === 'email' && $account?->provider === 'ses_tenant'
            && config('ses_migration.tenant_enabled') && in_array($tenantId, config('ses_migration.tenant_ids', []), true);
        if (((bool) config('features.tenant_messaging_platform') || $sesEmail) && $account?->isReady()) {
            if ($channel === 'sms' && $account->provider === 'twilio_subaccount') {
                $this->assertIsolatedTwilioAccount($account);
            }
            $this->assertProviderCostIsAllowed($account->provider, $channel);

            return [
                'mode' => 'tenant',
                'account' => $account,
                'provider' => (string) $account->provider,
            ];
        }

        if ($this->isLegacyTenant($tenantId)) {
            return [
                'mode' => 'legacy',
                'account' => null,
                'provider' => $channel === 'email' ? 'sendgrid_global' : 'twilio_global',
            ];
        }

        throw new RuntimeException("Tenant {$tenantId} does not have a ready {$channel} messaging account.");
    }

    /** Resolve only a completed Wren sender registration for the organizer signup alert. */
    public function resolveWrenSignupSms(int $tenantId, ?string $expectedSender = null): ?array
    {
        if (config('marketing.sms.dry_run')) {
            return null;
        }
        $account = TenantMessagingAccount::query()->forAllTenants()
            ->where('tenant_id', $tenantId)->where('channel', 'sms')->where('provider', 'twilio_subaccount')
            ->whereHas('tenant', fn ($q) => $q->where('slug', 'wren-family-soccer'))->first();
        if (! $account?->isReady() || ! $account->verified_at || blank(data_get($account->credentials, 'auth_token'))) {
            return null;
        }
        $registration = (array) $account->registration;
        $sidPrefixes = ['secondary_customer_profile_sid' => 'BU', 'brand_sid' => 'BN', 'campaign_sid' => 'QE', 'messaging_service_sid' => 'MG'];
        foreach ($sidPrefixes as $field => $prefix) {
            if (! preg_match('/^'.$prefix.'[0-9a-f]{32}$/iD', (string) ($registration[$field] ?? ''))) {
                return null;
            }
        }
        if (! preg_match('/^\+[1-9]\d{7,14}$/D', (string) $account->sender_identifier)
            || $registration['messaging_service_sid'] !== $account->provider_resource_id
            || ($registration['phone_number'] ?? null) !== $account->sender_identifier
            || $account->provider_account_id === config('marketing.twilio.account_sid')) {
            return null;
        }
        try {
            $this->assertIsolatedTwilioAccount($account);
            $this->assertProviderCostIsAllowed($account->provider, 'sms');
        } catch (RuntimeException) {
            return null;
        }
        $sender = hash('sha256', implode('|', [$account->id, $account->provider_account_id, $account->provider_resource_id,
            $account->sender_identifier, $registration['brand_sid'], $registration['campaign_sid']]));
        if ($expectedSender !== null && ! hash_equals($sender, $expectedSender)) {
            return null;
        }

        return ['mode' => 'tenant', 'account' => $account, 'sender' => $sender];
    }

    public function resolveTwilioCallback(string $accountSid): TenantMessagingAccount
    {
        $accountSid = trim($accountSid);
        $account = TenantMessagingAccount::query()
            ->forAllTenants()
            ->where('channel', 'sms')
            ->where('provider', 'twilio_subaccount')
            ->where('provider_account_id', $accountSid)
            ->first();

        if (! $account?->isReady()) {
            throw new RuntimeException('The Twilio callback account is not registered or ready.');
        }

        $this->assertIsolatedTwilioAccount($account);

        return $account;
    }

    public function assertIsolatedTwilioAccount(TenantMessagingAccount $account): void
    {
        $sid = trim((string) $account->provider_account_id);
        if ($account->provider !== 'twilio_subaccount' || ! preg_match('/^AC[0-9a-f]{32}$/iD', $sid)
            || $sid === trim((string) config('services.twilio.account_sid'))
            || TenantMessagingAccount::query()->forAllTenants()->where('channel', 'sms')
                ->where('provider_account_id', $sid)->where('id', '!=', $account->id)->exists()) {
            throw new RuntimeException('Tenant texting account needs operator reconciliation; a platform or shared account cannot be used.');
        }
    }

    public function isLegacyTenant(int $tenantId): bool
    {
        return in_array($tenantId, $this->legacyTenantIds(), true);
    }

    /** @return array<int,int> */
    public function legacyTenantIds(): array
    {
        $configured = config('marketing.messaging.platform.legacy_tenant_ids', [1]);
        $values = is_array($configured) ? $configured : explode(',', (string) $configured);

        return collect($values)
            ->map(fn (mixed $value): int => (int) $value)
            ->filter(fn (int $value): bool => $value > 0)
            ->unique()
            ->values()
            ->all();
    }

    public function assertProviderCostIsAllowed(string $provider, string $channel): void
    {
        $provider = match ($provider) {
            'twilio_subaccount' => 'twilio',
            default => $provider,
        };
        $cost = (int) config("marketing.messaging.platform.provider_cost_micros.{$provider}.{$channel}", 0);
        $ceiling = (int) config("marketing.messaging.platform.provider_cost_ceiling_micros.{$channel}", 0);

        if ($cost <= 0 || $ceiling <= 0 || $cost > $ceiling) {
            throw new RuntimeException("Provider {$provider} exceeds the configured {$channel} cost ceiling.");
        }
    }

    protected function channel(string $channel): string
    {
        $channel = strtolower(trim($channel));

        if (! in_array($channel, ['email', 'sms', 'mms'], true)) {
            throw new RuntimeException("Unsupported messaging channel: {$channel}");
        }

        return $channel === 'mms' ? 'sms' : $channel;
    }
}
