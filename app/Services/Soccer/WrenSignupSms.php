<?php

namespace App\Services\Soccer;

use App\Services\Marketing\MarketingSmsEligibilityService;
use App\Services\Marketing\Messaging\TenantMessagingAccountResolver;
use App\Services\Marketing\Messaging\TenantMessagingGateway;
use App\Services\Marketing\MessagingContactChannelStateService;
use App\Support\Marketing\MarketingIdentityNormalizer;
use Illuminate\Support\Facades\Log;

class WrenSignupSms
{
    public function __construct(private SoccerStore $store) {}

    public function withinSendingHours(): bool
    {
        $hour = now('America/New_York')->hour;

        return $hour >= 8 && $hour < 20;
    }

    public function payload(int $tenant, string $program, ?string $season = null): ?array
    {
        if (! in_array($program, ['soccer', 'watershed'], true)) {
            return null;
        }
        try {
            $configured = $this->store->settings($tenant)['roster_signup_sms_phone'] ?? null;
            $phone = app(MarketingIdentityNormalizer::class)->toE164($configured);
            if (! $phone) {
                return null;
            }
            $route = app(TenantMessagingAccountResolver::class)->resolveWrenSignupSms($tenant);
            if (! $route || $this->optedOut($tenant, $phone)) {
                return null;
            }
        } catch (\Throwable $error) {
            // An unavailable notification dependency must not interrupt the family's signup.
            Log::warning('Wren signup text unavailable', ['tenant_id' => $tenant, 'exception_type' => $error::class]);

            return null;
        }

        $query = ['tenant' => 'wren-family-soccer'];
        if ($program === 'soccer' && $season) {
            $query['season'] = $season;
        }
        $path = $program === 'soccer' ? '/soccer/players' : '/watershed';
        $link = rtrim(config('soccer.backend_origin'), '/').$path.'?'.http_build_query($query);
        if ($program === 'watershed') {
            $link .= '#class-rosters';
        }
        $label = $program === 'soccer' ? 'Wren Family Soccer' : 'Watershed Fellowship';
        $body = $label.': New signup. View roster: '.$link.' Reply STOP to unsubscribe. HELP for help.';

        return ['channel' => 'roster_sms', 'program' => $program, 'season' => $season, 'phone' => $phone, 'sender' => $route['sender'], 'body' => $body];
    }

    private function optedOut(int $tenant, string $phone): bool
    {
        $state = app(MessagingContactChannelStateService::class)->resolveSmsStatus($tenant, null, $phone);

        return in_array($state, ['unsubscribed', 'suppressed', 'bounced'], true)
            || app(MarketingSmsEligibilityService::class)->recordedOptOutPhones($tenant, [$phone]) !== [];
    }

    public function deliver(int $tenant, array $payload, string $deliveryKey): array
    {
        $current = $this->payload($tenant, $payload['program'] ?? '', $payload['season'] ?? null);
        if (! $current || $current['phone'] !== ($payload['phone'] ?? null) || $current['sender'] !== ($payload['sender'] ?? null)) {
            return ['status' => 'suppressed', 'provider_message_id' => null, 'error' => 'roster_recipient_or_sender_unavailable'];
        }
        try {
            $result = app(TenantMessagingGateway::class)->sendWrenSignupSms($tenant, $current['phone'], $current['body'], $deliveryKey, $current['sender']);
        } catch (\Throwable) {
            return ['status' => 'uncertain', 'provider_message_id' => null, 'error' => 'roster_dispatch_uncertain'];
        }

        $sid = $result['provider_message_id'] ?? null;
        $error = (string) ($result['error_code'] ?? '');
        if ($result['dry_run'] ?? false) {
            return ['status' => 'suppressed', 'provider_message_id' => null, 'error' => 'roster_dry_run'];
        }
        if (($result['success'] ?? false) && preg_match('/^SM[0-9a-f]{32}$/iD', (string) $sid)) {
            return ['status' => 'accepted', 'provider_message_id' => $sid, 'error' => null];
        }

        $status = match (true) {
            in_array($error, ['21610', 'roster_sender_changed'], true) => 'suppressed',
            ! $sid && in_array($error, ['20429', '429'], true) => 'failed',
            ! $sid && in_array($error, ['21211', '21408', '21606', '21614', '30034', 'invalid_payload', 'missing_credentials'], true) => 'rejected',
            default => 'uncertain',
        };

        return ['status' => $status, 'provider_message_id' => $sid, 'error' => $error ?: 'roster_receipt_missing'];
    }
}
