<?php

namespace App\Services\Community;

use App\Services\Soccer\SoccerStore;

class CommunitySignupOutbox
{
    public const PREFIX = 'push:';

    public function __construct(private CommunityWebPush $push) {}

    public function enqueue(SoccerStore $store, int $tenant, string $program, string $eventId, array $roster): void
    {
        foreach ($this->push->recipients($tenant, $program) as $recipient) {
            $device = self::PREFIX.$recipient['subscription_id'];
            $identity = $program === 'soccer'
                ? ['event_id' => $eventId, 'recipient_key' => $device]
                : ['delivery_key' => $device.':'.$eventId];
            $store->insert('deliveries', $tenant, [
                ...$identity,
                'payload' => $store->encrypt(['channel' => 'web_push', ...$recipient, ...$roster]),
            ]);
        }
    }

    public function run(SoccerStore $store, int $tenant, string $program, ?string $deliveryId = null): void
    {
        $keyColumn = $program === 'soccer' ? 'recipient_key' : 'delivery_key';
        $rows = $store->query('deliveries', $tenant)->where($keyColumn, 'like', self::PREFIX.'%')
            ->when($deliveryId !== null, fn ($query) => $query->where('id', $deliveryId))
            ->where(fn ($query) => $query->where('status', 'pending')
                ->orWhere(fn ($retry) => $retry->where('status', 'retry')->where('updated_at', '<=', now()->subMinutes(5))))
            ->orderBy('created_at')->orderBy('id')->limit(5)->get();
        foreach ($rows as $row) {
            $delivery = $store->query('deliveries', $tenant)->where('id', $row->id);
            if (! (clone $delivery)->where('status', $row->status)->where('updated_at', $row->updated_at)
                ->update(['status' => 'sending', 'updated_at' => now()])) {
                continue;
            }
            $payload = $store->decrypt($row->payload);
            $attempt = ($payload['attempts'] ?? 0) + 1;
            try {
                $result = $this->push->deliver($tenant, $program, $payload, $program.':signup-push:'.$row->id);
            } catch (\Throwable) {
                // The push service may have accepted the notification before the connection failed.
                $result = ['status' => 'uncertain', 'error' => 'push_delivery_uncertain'];
            }
            $status = $result['status'];
            $delivery->where('status', 'sending')->update([
                'status' => $status === 'failed' ? ($attempt < 5 ? 'retry' : 'rejected') : $status,
                'payload' => $store->encrypt([...$payload, 'attempts' => $attempt, 'error' => $result['error']]),
                'updated_at' => now(),
                ...($program === 'soccer' ? ['attempts' => $attempt, 'error' => $result['error']] : []),
            ]);
        }
    }
}
