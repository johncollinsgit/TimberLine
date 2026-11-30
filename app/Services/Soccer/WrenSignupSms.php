<?php

namespace App\Services\Soccer;

use App\Services\Marketing\Messaging\TenantMessagingAccountResolver;
use Illuminate\Support\Facades\Log;

class WrenSignupSms
{
    public function __construct(private WrenOrganizerConsent $consent) {}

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
            $phone = $this->consent->configuredPhone($tenant);
            if (! $phone) {
                return null;
            }
            $revision = $this->consent->activeRevision($tenant, $phone);
            if (! $revision) {
                return null;
            }
            $route = app(TenantMessagingAccountResolver::class)->resolveWrenSignupSms($tenant);
            if (! $route) {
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

        return ['channel' => 'roster_sms', 'program' => $program, 'season' => $season, 'phone' => $phone, 'sender' => $route['sender'], 'consent_revision' => $revision, 'body' => $body];
    }

    public function deliver(int $tenant, array $payload, string $deliveryKey): array
    {
        $current = $this->payload($tenant, $payload['program'] ?? '', $payload['season'] ?? null);
        if (! $current || $current['phone'] !== ($payload['phone'] ?? null) || $current['sender'] !== ($payload['sender'] ?? null)
            || $current['consent_revision'] !== ($payload['consent_revision'] ?? null)) {
            return ['status' => 'suppressed', 'provider_message_id' => null, 'error' => 'roster_recipient_or_sender_unavailable'];
        }

        return app(WrenOrganizerSmsSender::class)->send($tenant, $current['phone'], $current['body'], $deliveryKey, $current['sender']);
    }
}
