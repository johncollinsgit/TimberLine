<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Operation;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;
use Throwable;

/** Only Stripe sees the card. The encrypted operation binds one marketplace member to a platform customer. */
final class MarketplaceSavedCards
{
    public function __construct(private MarketplaceStripePlatform $platform, private MarketplaceAccess $access) {}

    private function binding(Checkout $checkout): ?string
    {
        $merchant = $checkout->snapshot['merchant'] ?? [];
        if (! config('marketplace.stripe_platform.saved_cards') || ! $checkout->identity_id
            || $checkout->provider !== 'stripe' || ! ($checkout->snapshot['manual_card'] ?? false)
            || ! ($merchant['stripe_platform'] ?? false) || ! $checkout->expires_at->isFuture()
            || ($merchant['platform_fingerprint'] ?? null) !== $this->platform->fingerprint()
            || ($merchant['store_id'] ?? null) !== $this->access->store()?->id
            || ! $this->platform->enabled()) {
            return null;
        }

        return Uuid::uuid5(Uuid::NAMESPACE_URL, implode(':', ['mm', 'shopper', $this->platform->fingerprint(),
            $merchant['store_id'], $checkout->identity_id]))->toString();
    }

    private function customer(Operation $record, Checkout $checkout): ?string
    {
        $id = $record->result['customer'] ?? '';
        if ($record->kind !== 'mm_shopper_customer' || $record->status !== 'ready'
            || $record->subject_id !== $checkout->identity_id || ! is_string($id)
            || ! preg_match('/^cus_[a-zA-Z0-9]+$/D', $id)) {
            return null;
        }

        return $id;
    }

    public function prepare(Checkout $checkout): ?string
    {
        try {
            if ($checkout->status !== 'card_setup' || ! ($uuid = $this->binding($checkout))) {
                return null;
            }
            $record = Operation::firstOrCreate(['uuid' => $uuid], [
                'kind' => 'mm_shopper_customer', 'subject_id' => $checkout->identity_id, 'status' => 'prepared',
                'payload' => ['metadata' => ['marketplace_binding' => $uuid]],
            ]);
            if ($record->status !== 'prepared') {
                return $this->customer($record, $checkout);
            }
            // Never replay an uncertain creation outside the provider's idempotency window.
            if ($record->kind !== 'mm_shopper_customer' || $record->subject_id !== $checkout->identity_id
                || ! $record->created_at->gt(now()->subHours(22))) {
                return null;
            }
            $response = $this->platform->forOrder($checkout->snapshot['merchant'])
                ->withHeaders(['Idempotency-Key' => 'mm-shopper-'.$uuid])
                ->timeout(6)->post('https://api.stripe.com/v1/customers', $record->payload);
            $id = $response->json('id');
            if (! $response->successful() || ! is_string($id) || ! preg_match('/^cus_[a-zA-Z0-9]+$/D', $id)
                || $response->json('livemode') !== $this->platform->live()
                || $response->json('metadata.marketplace_binding') !== $uuid) {
                return null;
            }

            return DB::transaction(function () use ($record, $id, $checkout) {
                $row = Operation::lockForUpdate()->findOrFail($record->id);
                if ($row->status === 'prepared') {
                    $row->update(['status' => 'ready', 'result' => ['customer' => $id]]);
                }

                return $this->customer($row, $checkout);
            });
        } catch (Throwable) {
            // Optional saving must never prevent a one-time payment or log a Stripe response.
            return null;
        }
    }

    public function session(Checkout $checkout, ?Identity $viewer): ?string
    {
        $id = $checkout->provider_cart['stripe_customer'] ?? null;
        if (! $id || ! $viewer || $viewer->id !== $checkout->identity_id || ! $viewer->active
            || $checkout->status !== 'card_ready' || MarketplaceCardWindow::checking($checkout)) {
            return null;
        }
        try {
            if (! ($uuid = $this->binding($checkout)) || ! app(MarketplacePilotAccess::class)->canOffer($checkout)) {
                return null;
            }
            $record = Operation::where('uuid', $uuid)->first();
            if (! $record || $this->customer($record, $checkout) !== $id) {
                return null;
            }
            // Only present a session that actually offers opt-in, on-session reuse and removal.
            $features = [
                'payment_method_save' => 'enabled', 'payment_method_save_usage' => 'on_session',
                'payment_method_redisplay' => 'enabled', 'payment_method_allow_redisplay_filters' => ['always'],
                'payment_method_remove' => 'enabled',
            ];
            $response = $this->platform->forOrder($checkout->snapshot['merchant'])->timeout(6)
                ->post('https://api.stripe.com/v1/customer_sessions', [
                    'customer' => $id,
                    'components' => ['payment_element' => ['enabled' => 'true', 'features' => $features]],
                ]);
            $secret = $response->json('client_secret');
            if (! $response->successful() || $response->json('customer') !== $id
                || $response->json('livemode') !== $this->platform->live()
                || ! is_int($response->json('expires_at')) || $response->json('expires_at') <= now()->timestamp
                || ! is_string($secret) || blank($secret)) {
                return null;
            }

            if ($response->json('components.payment_element.enabled') !== true) {
                return null;
            }
            foreach ($features as $feature => $value) {
                if ($response->json('components.payment_element.features.'.$feature) !== $value) {
                    return null;
                }
            }

            return $secret;
        } catch (Throwable) {
            return null;
        }
    }
}
