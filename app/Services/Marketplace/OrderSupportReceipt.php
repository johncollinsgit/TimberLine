<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\SupportMessage;
use Ramsey\Uuid\Uuid;

final class OrderSupportReceipt
{
    public function __construct(private MarketplaceAccess $access) {}

    private function scope(int $tenantId, Identity $buyer, int $orderId): array
    {
        return [
            'uuid' => Uuid::uuid5(Uuid::NAMESPACE_URL, "mm-support-receipt:$tenantId:{$buyer->id}:$orderId")->toString(),
            'kind' => 'mm_order_support_receipt',
            'subject_id' => $orderId,
        ];
    }

    /** Called inside the transaction that records the support message. */
    public function record(SupportMessage $message, Identity $buyer, int $orderId, ?int $lineId): void
    {
        $receipt = Operation::query()->lockForUpdate()
            ->firstOrCreate($this->scope($message->tenant_id, $buyer, $orderId), [
                'status' => 'recorded', 'payload' => ['latest' => 0, 'items' => []],
            ]);
        $before = $payload = $receipt->payload;
        $payload['latest'] = max($payload['latest'], $message->id);
        if ($lineId !== null) {
            $payload['items'][$lineId] = max($payload['items'][$lineId] ?? 0, $message->id);
        }
        if ($before !== $payload) {
            $receipt->update(['payload' => $payload]);
        }
    }

    /** The calling receipt or review must already belong to this verified buyer. */
    public function reference(Identity $buyer, int $orderId, ?int $lineId = null): ?string
    {
        $tenantId = $this->access->store()?->tenant_id;
        if (! $tenantId) {
            return null;
        }
        $payload = Operation::where($this->scope($tenantId, $buyer, $orderId))->first()?->payload ?? [];
        $id = $lineId === null ? ($payload['latest'] ?? null) : ($payload['items'][$lineId] ?? null);
        if (! $id || ! SupportMessage::forTenantId($tenantId)->where('kind', 'web')->whereKey($id)->exists()) {
            return null;
        }

        return 'MM-'.$id;
    }
}
