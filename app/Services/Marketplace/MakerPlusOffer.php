<?php

namespace App\Services\Marketplace;

/** The frozen Checkout request is also the shop's original offer record. */
enum MakerPlusOffer: string
{
    case Original = 'monthly-v1';
    case Applications = 'monthly-v2';

    public const CURRENT = self::Applications;

    public const APPLICATIONS_CENTS = 800;

    public static function embedded(object $row): bool
    {
        return (json_decode($row->checkout_request, true)['ui_mode'] ?? null) === 'embedded_page';
    }

    public function cents(): int
    {
        return match ($this) {
            self::Original => 500,
            self::Applications => self::APPLICATIONS_CENTS,
        };
    }

    /** Version one predated offer metadata. Never infer an amount from today's configuration. */
    public static function accepted(object $row): ?self
    {
        $request = json_decode($row->checkout_request, true);
        $metadata = $request['metadata'] ?? null;
        $lines = $request['line_items'] ?? [];
        if (! is_array($metadata) || ($request['mode'] ?? null) !== 'subscription'
            || ($request['client_reference_id'] ?? null) !== $row->uuid
            || ($metadata['maker_plus'] ?? null) !== $row->uuid
            || ($metadata['maker_id'] ?? null) !== (string) $row->maker_id
            || ($request['subscription_data']['metadata'] ?? null) !== $metadata
            || ! empty($request['subscription_data']['trial_period_days']) || ! empty($request['subscription_data']['trial_end'])
            || ! in_array($request['automatic_tax']['enabled'] ?? null, [true, 'true'], true)
            || ! is_array($lines) || count($lines) !== 1
            || ($lines[0]['price'] ?? null) !== $row->price_id || ($lines[0]['quantity'] ?? null) !== 1) {
            return null;
        }
        if (! array_key_exists('maker_plus_offer', $metadata)) {
            return self::Original;
        }

        return $metadata['maker_plus_offer'] === self::Applications->value ? self::Applications : null;
    }
}
