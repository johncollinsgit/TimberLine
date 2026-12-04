<?php

namespace App\Services\Shipping;

use Illuminate\Support\Str;

final class PackingRateGroups
{
    /** These aliases identify a delivery service; cubic and weight-based are pricing methods for the same parcel. */
    private const SERVICES = [
        'usps-ground-advantage' => ['USPS Ground Advantage', ['usps ground advantage', 'usps groundadvantage', 'ground advantage', 'groundadvantage']],
        'usps-priority-mail' => ['USPS Priority Mail', ['usps priority', 'usps priority mail', 'usps prioritymail', 'priority mail']],
        'usps-priority-mail-express' => ['USPS Priority Mail Express', ['usps express', 'usps priority mail express', 'usps prioritymail express', 'usps prioritymailexpress', 'priority mail express']],
        'ups-ground' => ['UPS Ground', ['ups ground']],
        'ups-ground-saver' => ['UPS Ground Saver', ['ups ground saver', 'ups groundsaver']],
        'ups-three-day-select' => ['UPS 3 Day Select', ['ups 3 day select', 'ups 3dayselect', 'ups 3 dayselect']],
        'ups-second-day-air' => ['UPS 2nd Day Air', ['ups 2nd day air', 'ups 2nddayair']],
        'ups-next-day-air' => ['UPS Next Day Air', ['ups next day air', 'ups nextdayair']],
        'ups-next-day-saver' => ['UPS Next Day Air Saver', ['ups next day air saver', 'ups nextdayairsaver']],
        'ups-next-day-early' => ['UPS Next Day Air Early', ['ups next day air early', 'ups nextdayairearlyam']],
        'fedex-economy' => ['FedEx SmartPost', ['fedex smart post', 'fedex smartpost']],
        'fedex-express-saver' => ['FedEx Express Saver', ['fedex express saver']],
        'fedex-2day' => ['FedEx 2Day', ['fedex 2day', 'fedex 2 day']],
        'fedex-2day-am' => ['FedEx 2Day A.M.', ['fedex 2day am', 'fedex 2 day am', 'fedex 2day a.m.']],
        'fedex-standard-overnight' => ['FedEx Standard Overnight', ['fedex standard overnight']],
        'fedex-priority-overnight' => ['FedEx Priority Overnight', ['fedex priority overnight']],
        'fedex-first-overnight' => ['FedEx First Overnight', ['fedex first overnight']],
        'fedex-ground' => ['FedEx Ground', ['fedex ground', 'fedex fedex_ground', 'fedexdefault fedex_ground', 'fedex default fedex ground']],
        'fedex-home-delivery' => ['FedEx Home Delivery', ['fedex home delivery', 'fedex ground_home_delivery', 'fedexdefault ground_home_delivery', 'fedex default home delivery', 'fedex ground home delivery']],
    ];

    public static function describe(array $row): array
    {
        $source = $row['source_service'] ?? $row['service'];
        $name = Str::lower(Str::squish(str_replace(['®', '™'], '', $source)));
        // EasyPost can prefix service codes with the carrier account brand (FedExDefault).
        // Leave unrecognized qualifiers intact so Saturday, AM and other distinct services stay separate.
        if (preg_match('/^fedex(?:\s*default)?[ _]+(.+)$/D', $name, $fedex)) {
            $service = preg_replace('/^fedex[ _]+/', '', $fedex[1]);
            $name = 'fedex '.str_replace('_', ' ', $service);
        }
        $base = $name;
        $basis = null;
        $suffix = '/\s+(?:\((cubic(?: rate)?|weight[- ]based(?: rate)?)\)|(cubic(?: rate)?|weight[- ]based(?: rate)?))$/D';
        if (preg_match($suffix, $name, $match, PREG_OFFSET_CAPTURE)) {
            $base = substr($name, 0, $match[0][1]);
            $basis = str_contains($match[0][0], 'cubic') ? 'Cubic' : 'Weight-based';
        }

        foreach (self::SERVICES as $key => [$label, $aliases]) {
            $comparableName = in_array($key, ['usps-ground-advantage', 'usps-priority-mail'], true) ? $base : $name;
            if (in_array($comparableName, $aliases, true)) {
                return array_replace($row, [
                    'source_service' => $source, 'group_key' => $key, 'group_label' => $label,
                    'rate_basis' => $row['rate_basis'] ?? $basis,
                ]);
            }
        }

        // Unknown bare names like "Ground" may refer to different carriers. Compare only the same explicit carrier and exact description.
        $carrierNamed = preg_match('/^(?:usps|ups|fedex|fedexdefault|dhl|canada post)\s/', $name);
        $identity = ($carrierNamed ? '' : $row['provider'].'|').$name;

        return array_replace($row, [
            'source_service' => $source, 'group_key' => 'service-'.hash('sha256', $identity),
            'group_label' => $row['service'], 'rate_basis' => $row['rate_basis'] ?? null,
        ]);
    }

    /** The caller supplies either still-current quotes or the historical quotes from a single recorded comparison. */
    public static function forRows(array $rows): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $row = self::describe($row);
            $key = $row['group_key'];
            $groups[$key] ??= ['key' => $key, 'label' => $row['group_label'], 'rows' => []];
            $groups[$key]['rows'][] = $row;
        }
        foreach ($groups as &$group) {
            usort($group['rows'], fn ($a, $b) => [$a['total_cents'], $a['provider'], $a['source_service']] <=> [$b['total_cents'], $b['provider'], $b['source_service']]);
            $quotes = collect($group['rows']);
            $group['min_total_cents'] = $group['rows'][0]['total_cents'];
            $group['winner_providers'] = $quotes->whereStrict('total_cents', $group['min_total_cents'])->pluck('provider')->unique()->values()->all();
            $group['provider_count'] = $quotes->pluck('provider')->unique()->count();
        }
        unset($group);
        usort($groups, fn ($a, $b) => [$a['min_total_cents'], $a['label'], $a['key']] <=> [$b['min_total_cents'], $b['label'], $b['key']]);

        return $groups;
    }
}
