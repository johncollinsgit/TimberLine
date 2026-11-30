<?php

namespace App\Services\Soccer;

use App\Services\Marketing\Messaging\TenantMessagingAccountResolver;
use App\Services\Marketing\Messaging\TenantMessagingUsageService;

class WrenOrganizerConfirmation
{
    public const CHANNEL = 'organizer_sms_confirmation';

    public function __construct(private SoccerStore $store) {}

    public function enqueue(int $tenant, int $user, int $revision, string $phone, string $sender): void
    {
        $event = app(SoccerEvents::class)->record($tenant, null, null, self::CHANNEL, [], $user, self::CHANNEL.':'.$revision);
        $this->store->insert('deliveries', $tenant, [
            'event_id' => $event, 'recipient_key' => hash('sha256', self::CHANNEL),
            'payload' => $this->store->encrypt(['channel' => self::CHANNEL, 'revision' => $revision, 'phone' => $phone, 'sender' => $sender]),
        ]);
    }

    private function delivery(int $tenant, int $revision): ?object
    {
        $event = $this->store->query('events', $tenant)->where('event_key', self::CHANNEL.':'.$revision)->value('id');

        return $event ? $this->store->query('deliveries', $tenant)->where('event_id', $event)->where('recipient_key', hash('sha256', self::CHANNEL))->first() : null;
    }

    public function status(int $tenant, int $revision): string
    {
        $row = $this->delivery($tenant, $revision);
        if (! $row) {
            return 'uncertain';
        }
        if (preg_match('/^SM[0-9a-f]{32}$/iD', (string) $row->provider_message_id)
            && in_array($row->status, ['accepted', 'queued', 'sending', 'sent', 'delivered'], true)) {
            return 'accepted';
        }
        if (in_array($row->status, ['pending', 'sending'], true) || ($row->status === 'failed' && ! $row->provider_message_id && $row->attempts < 5)) {
            return 'pending';
        }

        return $row->status === 'uncertain' ? 'uncertain' : 'declined';
    }

    public function confirm(int $tenant, int $revision): void
    {
        if ($row = $this->delivery($tenant, $revision)) {
            $this->attempt($tenant, $row);
        }
    }

    public function run(int $tenant, ?string $deliveryId): void
    {
        $rows = $this->store->query('deliveries', $tenant)->where('recipient_key', hash('sha256', self::CHANNEL))
            ->when($deliveryId, fn ($q) => $q->where('id', $deliveryId))
            ->whereNull('provider_message_id')->where(function ($q) {
                $q->where(fn ($q) => $q->whereIn('status', ['pending', 'failed'])->where('attempts', '<', 5)
                    ->where(fn ($q) => $q->whereNull('retry_at')->orWhere('retry_at', '<=', now())))
                    ->orWhere(fn ($q) => $q->where('status', 'sending')->where('updated_at', '<', now()->subMinutes(10)));
            })->oldest('created_at')->limit(10)->get();
        foreach ($rows as $row) {
            $this->attempt($tenant, $row);
        }
    }

    private function attempt(int $tenant, object $row): void
    {
        $claim = $this->store->query('deliveries', $tenant)->where('id', $row->id)->whereNull('provider_message_id')
            ->where('status', $row->status)->where('attempts', $row->attempts);
        $key = self::CHANNEL.':'.$row->id.':';
        if ($row->status === 'sending') {
            if ($row->updated_at >= now()->subMinutes(10)->toDateTimeString()) {
                return;
            }
            // A process may have died after provider acceptance. Recover a settled receipt without resending.
            $entry = app(TenantMessagingUsageService::class)->settledEntry($tenant, $key.$row->attempts);
            $sid = data_get($entry?->metadata, 'provider_result.provider_message_id');
            $accepted = preg_match('/^SM[0-9a-f]{32}$/iD', (string) $sid);
            $claim->update(['status' => $accepted ? 'accepted' : 'uncertain', 'provider_message_id' => $accepted ? $sid : null,
                'error' => $accepted ? null : 'confirmation_receipt_unknown', 'updated_at' => now()]);

            return;
        }
        if (! in_array($row->status, ['pending', 'failed'], true) || $row->attempts >= 5
            || ($row->retry_at && $row->retry_at > now()->toDateTimeString())) {
            return;
        }
        $attempt = $row->attempts + 1;
        if (! $claim->update(['status' => 'sending', 'attempts' => $attempt, 'updated_at' => now()])) {
            return;
        }
        try {
            $payload = $this->store->decrypt($row->payload);
            $consent = app(WrenOrganizerConsent::class);
            $enrollment = $consent->enrollment($tenant, $payload['phone']);
            if (($enrollment['revision'] ?? null) !== $payload['revision'] || $consent->blocked($tenant, $payload['phone'])
                || ! app(TenantMessagingAccountResolver::class)->resolveWrenSignupSms($tenant, $payload['sender'])) {
                $result = ['status' => 'suppressed', 'error' => 'confirmation_recipient_or_sender_unavailable', 'provider_message_id' => null];
            } else {
                $result = app(WrenOrganizerSmsSender::class)->send($tenant, $payload['phone'], WrenOrganizerConsent::CONFIRMATION, $key.$attempt, $payload['sender']);
            }
        } catch (\Throwable) {
            $result = ['status' => 'uncertain', 'error' => 'confirmation_dispatch_uncertain', 'provider_message_id' => null];
        }
        // A slow provider response can arrive after the recovery worker marked the attempt uncertain.
        $claimStates = $result['status'] === 'accepted' ? ['sending', 'uncertain'] : ['sending'];
        $this->store->query('deliveries', $tenant)->where('id', $row->id)->whereIn('status', $claimStates)
            ->where('attempts', $attempt)->whereNull('provider_message_id')->update([...$result, 'retry_at' => $result['status'] === 'failed' ? now()->addMinutes(5 * $attempt) : null, 'updated_at' => now()]);
    }
}
