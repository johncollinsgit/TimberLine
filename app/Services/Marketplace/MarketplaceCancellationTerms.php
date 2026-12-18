<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\OrderLine;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

/** Separate, opt-in addendum. Accepting it never supersedes an existing rate or order. */
class MarketplaceCancellationTerms
{
    public const KIND = 'mm_cancellation_terms';

    public const VERSION = 1;

    public const TEXT = 'For new Markets & Makers card purchases on the standard or Retail rate, refunds reverse your original net earnings. We cover processing costs for ordinary buyer cancellations. If you cannot fulfill an item or ship the wrong goods, we may deduct your share of the actual nonrefundable card fee after review. We prorate it by the refunded item amount, including item tax, and exclude shipping. Refunds and applicable fees may reduce future earnings. We credit any amount already recovered by a transfer reversal. Disputed amounts can delay payouts.';

    public function __construct(private MarketplaceStripePlatform $platform) {}

    public function available(): bool
    {
        return $this->platform->enabled() && (! $this->platform->live() || config('marketplace.stripe_platform.refund_terms_approved'));
    }

    public function digest(): string
    {
        return hash('sha256', self::VERSION.'|'.self::TEXT);
    }

    private function key(int $makerId): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, "mm:terms:{$makerId}:".$this->platform->fingerprint().':'.$this->digest())->toString();
    }

    public function receipt(int $makerId): ?Operation
    {
        return Operation::where('uuid', $this->key($makerId))->where('subject_id', $makerId)
            ->where('kind', self::KIND)->where('status', 'accepted')->first();
    }

    public function accept(Maker $maker, Identity $identity, string $digest): Operation
    {
        abort_unless($this->available() && hash_equals($this->digest(), $digest), 409, 'Review the current cancellation terms.');

        return DB::transaction(function () use ($maker, $identity, $digest) {
            Maker::whereKey($maker->id)->where('status', 'approved')->lockForUpdate()->firstOrFail();
            abort_unless($identity->active && Membership::where('maker_id', $maker->id)->where('identity_id', $identity->id)
                ->where('active', true)->where('role', 'owner')->lockForUpdate()->first(), 403);
            if ($accepted = $this->receipt($maker->id)) {
                return $accepted;
            }
            $receipt = Operation::create([
                'uuid' => $this->key($maker->id), 'kind' => self::KIND, 'subject_id' => $maker->id, 'status' => 'accepted',
                'payload' => ['identity_id' => $identity->id, 'version' => self::VERSION, 'terms' => self::TEXT,
                    'digest' => $digest, 'platform' => $this->platform->fingerprint()],
            ]);
            Audit::create(['identity_id' => $identity->id, 'action' => 'maker.cancellation_terms_accepted',
                'subject_id' => $maker->id, 'details' => ['receipt' => $receipt->uuid, 'digest' => $digest]]);

            return $receipt;
        });
    }

    public function agreedAtCheckout(OrderLine $line): ?string
    {
        $checkout = $line->order->checkout;
        $item = collect($checkout->snapshot['lines'] ?? [])->first(fn ($row) => ($row['maker_id'] ?? null) === $line->maker_id
            && ($row['listing_id'] ?? null) === $line->listing_id && ($row['rate_id'] ?? null) === $line->rate_id);
        if (empty($item['recovery_receipt']) || ! isset($item['fees']['processing_cents'])) {
            return null;
        }
        $receipt = Operation::where('uuid', $item['recovery_receipt'])->where('kind', self::KIND)
            ->where('subject_id', $line->maker_id)->where('status', 'accepted')->first();
        if (! $receipt || $receipt->created_at->gt($checkout->created_at)
            || ($receipt->payload['platform'] ?? null) !== ($checkout->snapshot['merchant']['platform_fingerprint'] ?? null)
            || ($receipt->payload['digest'] ?? null) !== $this->digest()) {
            return null;
        }

        return $receipt->uuid;
    }
}
