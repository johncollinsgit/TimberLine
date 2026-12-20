<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class EventPickupPolicy
{
    public const HOURS = [24, 48, 72, 96, 120, 144, 168];

    public const CUTOFF_FIELDS = ['order_days_before', 'order_time'];

    public const DEFAULTS = ['version' => 1, 'hours' => 48, 'alternative' => true, 'shipping' => true];

    public static function forMaker(Maker $maker): array
    {
        return $maker->private_details['event_pickup_policy'] ?? self::DEFAULTS;
    }

    public function update(Maker $maker, Identity $identity, array $data, bool $duringSetup = false): void
    {
        DB::transaction(function () use ($maker, $identity, $data, $duringSetup) {
            $shop = Maker::whereIn('status', $duringSetup ? ['pending', 'approved'] : ['approved'])->lockForUpdate()->findOrFail($maker->id);
            abort_unless(Membership::where('identity_id', $identity->id)->where('maker_id', $shop->id)
                ->where('active', true)->where('role', 'owner')->lockForUpdate()->first(), 403);
            $current = self::forMaker($shop);
            abort_unless($current['version'] === (int) $data['version'], 409, 'Your pickup terms changed. Reload to review the new version.');
            $policy = ['version' => $current['version'], 'hours' => (int) $data['hours'],
                'alternative' => (bool) ($data['alternative'] ?? false), 'shipping' => (bool) ($data['shipping'] ?? false)];
            // Older forms omit both fields. An explicitly blank pair clears the shop cutoff.
            $cutoff = $current;
            if (array_key_exists('order_days_before', $data) || array_key_exists('order_time', $data)) {
                $cutoff = Validator::make($data, [
                    'order_days_before' => 'bail|required_with:order_time|present_with:order_time|nullable|integer|between:1,90',
                    'order_time' => 'bail|required_with:order_days_before|present_with:order_days_before|nullable|date_format:H:i',
                ], [
                    'required_with' => 'Set both the days and time for event pickup, or clear both.',
                    'present_with' => 'Set both the days and time for event pickup, or clear both.',
                    'order_days_before.between' => 'Choose 1 to 90 calendar days before the event.',
                    'order_time.date_format' => 'Enter a valid cutoff time in hours and minutes.',
                ])->validate();
            }
            if (filled($cutoff['order_days_before'] ?? null)) {
                $policy['order_days_before'] = (int) $cutoff['order_days_before'];
                $policy['order_time'] = $cutoff['order_time'];
            }
            if ($policy === $current) {
                return;
            }
            $policy['version']++;
            $shop->update(['private_details' => [...($shop->private_details ?? []), 'event_pickup_policy' => $policy]]);
            Audit::create(['identity_id' => $identity->id, 'action' => 'pickup.policy_updated', 'subject_id' => $shop->id, 'details' => $policy]);
        }, 3);
    }

    public static function options(array $policy): string
    {
        $choices = array_filter([$policy['alternative'] ? 'another pickup' : null, $policy['shipping'] ? 'a paid shipping quote' : null]);
        $options = $choices ? 'You can request '.implode(' or ', $choices).'.' : 'No replacement pickup or shipping is offered for missed collections.';

        return 'Collect during the event. If you miss it, you have '.$policy['hours'].' hours after closing to resolve your order. '.$options
            .($policy['shipping'] ? ' Shipping requires your approval and a separate payment.' : '');
    }

    public static function standardTerms(array $policy): string
    {
        return $policy === self::DEFAULTS ? EventPickupOffers::STANDARD_TERMS
            : self::options($policy).' Uncollected resellable goods are refunded to the original payment method.';
    }
}
