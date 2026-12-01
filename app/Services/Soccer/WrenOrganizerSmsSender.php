<?php

namespace App\Services\Soccer;

use App\Services\Marketing\Messaging\TenantMessagingGateway;

class WrenOrganizerSmsSender
{
    public function send(int $tenant, string $phone, string $body, string $deliveryKey, string $sender): array
    {
        try {
            $result = app(TenantMessagingGateway::class)->sendWrenSignupSms($tenant, $phone, $body, $deliveryKey, $sender);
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
