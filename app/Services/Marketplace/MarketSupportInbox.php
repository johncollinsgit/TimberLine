<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\SupportMessage;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class MarketSupportInbox
{
    public function receive(int $tenantId, string $kind, string $providerId, string $from, string $body, array $media = []): void
    {
        $prefix = match ($kind) {
            'sms' => '(?:SM|MM)', 'voicemail' => 'RE', default => throw new InvalidArgumentException('Unsupported support channel.'),
        };
        if ($tenantId < 1 || ! preg_match('/^'.$prefix.'[0-9a-fA-F]{32}$/D', $providerId)) {
            throw new InvalidArgumentException('Invalid support message identity.');
        }
        if (! preg_match('/^\+[1-9][0-9]{1,14}$/D', $from) && ! ($kind === 'voicemail' && $from === 'Anonymous caller')) {
            throw new InvalidArgumentException('Invalid support caller identity.');
        }
        if (! array_is_list($media) || count($media) > 10) {
            throw new InvalidArgumentException('Invalid support attachments.');
        }
        foreach ($media as $sid) {
            if (! is_string($sid) || ($kind === 'voicemail' ? $sid !== $providerId : ! preg_match('/^ME[0-9a-fA-F]{32}$/D', $sid))) {
                throw new InvalidArgumentException('Invalid support attachment identity.');
            }
        }
        DB::transaction(function () use ($tenantId, $kind, $providerId, $from, $body, $media) {
            $message = SupportMessage::firstOrCreate(['tenant_id' => $tenantId, 'kind' => $kind, 'provider_id' => $providerId],
                ['sender' => $from, 'body' => $body, 'media' => array_values(array_unique($media))]);
            if ($message->wasRecentlyCreated && $tenantId === (int) app(MarketplaceAccess::class)->store()?->tenant_id) {
                app(MarketplaceSupportSms::class)->queue($message);
            }
        });
    }

    public function media(int $tenantId, int $messageId, string $sid): array
    {
        $message = SupportMessage::forTenantId($tenantId)->findOrFail($messageId);
        abort_unless(in_array($sid, $message->media, true), 404);

        return ['kind' => $message->kind, 'provider_id' => $message->provider_id, 'sid' => $sid];
    }
}
