<?php

namespace App\Support;

use App\Services\Billing\StorePricing;

final class PublicPricing
{
    private static function dollars(int $cents): string
    {
        return '$'.number_format($cents / 100, $cents % 100 === 0 ? 0 : 2);
    }

    public static function storeMonthly(): string
    {
        return self::dollars(StorePricing::current()['monthly_cents']);
    }

    public static function summary(): string
    {
        return strtr((string) config('product_surfaces.public_offer.summary'), [
            '{storeMonthly}' => self::storeMonthly(),
            '{storeDeadline}' => StorePricing::introductory() && self::trialsOpen()
                ? 'Start a Store trial by '.StorePricing::cutoff()->subDay()->format('M j, Y').' (ET) to keep this rate. New trials from '.StorePricing::cutoff()->format('M j').' are '.self::dollars(StorePricing::regular()['monthly_cents']).'/month. '
                : '',
        ]);
    }

    public static function trialsOpen(): bool
    {
        return config('self_service.trial_enabled') && config('self_service.registration_enabled');
    }

    // Resolve at request time so a cached configuration never freezes a promotion.
    public static function plans(): array
    {
        $plans = (array) config('product_surfaces.public_plans');
        $offers = ['store' => StorePricing::current()] + config('product_surfaces.assisted_launches');
        foreach ($offers as $key => $offer) {
            $plans['monthly'][$key] = self::dollars($offer['monthly_cents']);
            $plans['setup'][$key] = self::dollars($offer['setup_cents']);
        }
        $plans['cards']['store']['price_display'] = str_replace('{storeMonthly}', $plans['monthly']['store'], $plans['cards']['store']['price_display']);
        $plans['regular'] = self::dollars(StorePricing::regular()['monthly_cents']);
        $plans['deadline'] = StorePricing::introductory() && self::trialsOpen() ? StorePricing::cutoff() : null;
        // Keep the phone label with the full row name and its plan-specific values.
        $plans['comparison'] = [
            ['One-time setup', 'Setup fee', $plans['setup']],
            ['Website set up by John', 'Site by John', ['store' => false, 'solo' => true, 'signature' => true]],
            ['Job scheduling and materials', 'Jobs & materials', ['store' => false, 'solo' => true, 'signature' => true]],
            ['Customized business web app', 'Custom app', ['store' => false, 'solo' => true, 'signature' => true]],
            ['Custom workflows and automations', 'Automations', ['store' => false, 'solo' => 'Limited', 'signature' => true]],
            ['Custom integrations', 'Integrations', ['store' => false, 'solo' => false, 'signature' => true]],
            ['Bespoke features', 'Custom features', ['store' => false, 'solo' => false, 'signature' => true]],
            ['Developer time per month', 'Dev time/mo', [
                'store' => 'None',
                'solo' => $offers['solo']['monthly_minutes'].' min',
                'signature' => ($offers['signature']['monthly_minutes'] / 60).' hours',
            ]],
        ];

        return $plans;
    }
}
