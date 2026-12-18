<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class ShopifyPrivacyWebhookEvent extends Model
{
    public const STATUS_RECEIVED = 'received';

    public const STATUS_MANUAL_REVIEW_REQUIRED = 'manual_review_required';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_IGNORED_INVALID = 'ignored_invalid';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'topic',
        'shop_domain',
        'webhook_id',
        'payload_hash',
        'payload_summary',
        'status',
        'action_required',
        'handled_at',
        'reviewed_at',
        'notes',
    ];

    protected static function booted(): void
    {
        static::saving(static function (self $event): void {
            if ($event->status === self::STATUS_COMPLETED && ($event->payload_summary['app'] ?? null) === 'markets-and-makers') {
                // Preserve the delivery fingerprint for retries, but remove lookup identifiers on closure.
                $event->forceFill(['shop_domain' => null, 'payload_summary' => ['app' => 'markets-and-makers'],
                    'action_required' => false, 'reviewed_at' => $event->reviewed_at ?? now(), 'notes' => 'Markets & Makers privacy review completed.']);
            }
        });
    }

    /** Preserve the existing JSON format for other apps and legacy deliveries. */
    protected function payloadSummary(): Attribute
    {
        return Attribute::make(
            get: static function (?string $raw): ?array {
                $summary = $raw === null ? null : json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
                if (($summary['app'] ?? null) === 'markets-and-makers' && isset($summary['lookup_encrypted'])) {
                    return json_decode(Crypt::decryptString($summary['lookup_encrypted']), true, 512, JSON_THROW_ON_ERROR);
                }

                return $summary;
            },
            set: static function (?array $summary): ?string {
                if ($summary === null) {
                    return null;
                }
                $json = json_encode($summary, JSON_THROW_ON_ERROR);
                if (($summary['app'] ?? null) !== 'markets-and-makers') {
                    return $json;
                }

                return json_encode(['app' => $summary['app'], 'lookup_encrypted' => Crypt::encryptString($json)], JSON_THROW_ON_ERROR);
            },
        );
    }

    protected function casts(): array
    {
        return [
            'action_required' => 'boolean',
            'handled_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }
}
