<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Operation;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ChannelAgreement
{
    public const VERSION = '1.0';

    public const KIND = 'mm_data_agreement';

    public static function document(): string
    {
        return file_get_contents(resource_path('agreements/merchant-data-v1.md'));
    }

    public static function digest(): string
    {
        return hash('sha256', self::document());
    }

    /** Called inside the locked installation transaction. Never infer consent from installation. */
    public static function accept(Maker $maker, int $owner, string $domain, array $consent, array $previous, bool $privatePreview = false): array
    {
        abort_unless(($maker->status === 'approved' || ($privatePreview && $maker->status === 'pending')) && $maker->memberships()->where('identity_id', $owner)
            ->where('role', 'owner')->where('active', true)->exists(), 403);
        if (! in_array($consent['data_agreement'] ?? null, ['1', 1], true)
            || ($consent['agreement_store'] ?? null) !== $domain || ($consent['agreement_digest'] ?? null) !== self::digest()) {
            throw ValidationException::withMessages(['data_agreement' => 'Review the current agreement for this store and check the box to continue.']);
        }

        if (($previous['owner_id'] ?? null) === $owner && ($previous['maker_id'] ?? null) === $maker->id
            && ($previous['domain'] ?? null) === $domain && self::current($previous)) {
            return ['agreement_receipt' => $previous['agreement_receipt'], 'agreement_digest' => self::digest()];
        }
        $reference = (string) Str::uuid();
        Operation::create(['uuid' => $reference, 'kind' => self::KIND, 'subject_id' => $maker->id, 'status' => 'accepted',
            'payload' => ['version' => self::VERSION, 'digest' => self::digest(), 'document' => self::document(),
                'domain' => $domain, 'app_id' => config('evergrove_channel.app_id'), 'maker' => $maker->name,
                'shop_gid' => $previous['shop_gid'] ?? null,
                'owner_id' => $owner, 'role' => 'owner', 'accepted_at' => now()->utc()->toIso8601String(),
                'action' => 'Accepted the merchant data agreement for this store']]);

        return ['agreement_receipt' => $reference, 'agreement_digest' => self::digest()];
    }

    public static function current(array $data): bool
    {
        if (($data['agreement_digest'] ?? null) !== self::digest() || empty($data['agreement_receipt'])) {
            return false;
        }
        $receipt = self::receipts($data['maker_id'])->where('uuid', $data['agreement_receipt'])->first();
        $record = $receipt?->payload;

        return $record && $record['digest'] === self::digest() && $record['app_id'] === config('evergrove_channel.app_id')
            && $record['domain'] === $data['domain'] && $record['owner_id'] === $data['owner_id']
            && (! isset($record['shop_gid'], $data['shop_gid']) || $record['shop_gid'] === $data['shop_gid']);
    }

    public static function bind(array $data, string $shopId): void
    {
        $receipt = self::receipts($data['maker_id'])->where('uuid', $data['agreement_receipt'])->lockForUpdate()->firstOrFail();
        abort_if(isset($receipt->payload['shop_gid']) && $receipt->payload['shop_gid'] !== $shopId, 409);
        if (! isset($receipt->payload['shop_gid'])) {
            $receipt->update(['payload' => [...$receipt->payload, 'shop_gid' => $shopId]]);
        }
    }

    public static function receipts(int $maker)
    {
        return Operation::where('kind', self::KIND)->where('subject_id', $maker)->where('status', 'accepted')->latest('id');
    }

    public static function copy(Operation $receipt): string
    {
        $data = $receipt->payload;

        return implode("\n", ['Markets & Makers · Acceptance receipt', $receipt->uuid, $data['action'], $data['accepted_at'],
            'Merchant · '.str_replace(["\r", "\n"], ' ', $data['maker']), 'Store · '.$data['domain'], $data['shop_gid'] ?? 'Pending Shopify verification',
            'Owner reference · '.$data['owner_id'], 'App · '.$data['app_id'], 'Version · '.$data['version'], 'SHA-256 · '.$data['digest'],
            '', $data['document']]);
    }
}
