<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Listing;
use App\Services\ManagedWebsite\WebsiteShippingPolicyService;
use App\Services\ManagedWebsite\WebsiteStripeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MarketplaceShipping
{
    public const SESSION = 'marketplace_shipping_quote';

    // No silent switch to an estimated flat rate on a live store.
    public function required(): bool
    {
        return config('marketplace.checkout_provider') === 'everbranch'
            && (app()->isProduction() || (! app()->environment('testing') && app(WebsiteStripeService::class)->live()) || config('marketplace.fedex.enabled') || config('marketplace.usps.enabled'));
    }

    public function address(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'street1' => ['required', 'string', 'max:80'],
            'street2' => ['nullable', 'string', 'max:50'],
            'city' => ['required', 'string', 'max:50'],
            'state' => ['required', 'regex:/^[A-Za-z]{2}$/D'],
            'zip' => ['required', 'regex:/^\d{5}(-\d{4})?$/D'],
            'phone' => ['required', 'string', 'regex:/^\+?[0-9 .()-]{10,22}$/D'],
        ]);
        $data['state'] = strtoupper($data['state']);
        $this->ensure(in_array($data['state'], WebsiteShippingPolicyService::STATES, true), 'Use a US state or DC for delivery.');
        $data['phone'] = preg_replace('/\D/', '', $data['phone']);
        $this->ensure(preg_match('/^1?\d{10}$/D', $data['phone']), 'Enter a US phone number for delivery.');

        return [...array_filter($data, 'filled'), 'country' => 'US'];
    }

    private function ensure(bool $ok, string $message): void
    {
        if (! $ok) {
            throw ValidationException::withMessages(['shipping' => $message]);
        }
    }

    /** A stack must fit inside the box in all three axes. Never mix makers or box presets. */
    public function pack(array $entries, ?MarketplaceCarrier $original = null): array
    {
        $boxes = $setups = $open = $carriers = [];
        foreach ($entries as $entry) {
            /** @var Listing $listing */
            $listing = $entry['listing'];
            $id = $listing->maker_id;
            $setup = $setups[$id] ??= MakerShippingSetup::forMaker($listing->maker);
            $carrier = $carriers[$id] ??= $original ?? MarketplaceCarrier::forMaker($listing->maker);
            if ($carrier === MarketplaceCarrier::Usps) {
                $this->ensure(! $listing->shopify_product_gid, 'Ship connected products through Shopify.');
            }
            $maxWeight = $carrier->maxWeightOunces();
            $item = $setup['items'][$listing->id] ?? [];
            $key = $item['package'] ?? '';
            $preset = $setup['packages'][$key] ?? [];
            if ($preset && $item) {
                $size = [$item['length'], $item['width'], $item['height']];
                $space = [$preset['length'], $preset['width'], $preset['height']];
                sort($size);
                sort($space);
                [$item['height'],$item['width'],$item['length']] = $size;
                [$preset['height'],$preset['width'],$preset['length']] = $space;
            }
            $this->ensure($listing->shipping && ! empty($setup['shipping']) && ! empty($setup['origin']) && $preset
                && ($preset['capacity'] ?? 0) >= 1 && ($preset['weight'] ?? -1) >= 0
                && ($item['weight'] ?? 0) > 0 && ($item['length'] ?? 0) > 0 && ($item['width'] ?? 0) > 0 && ($item['height'] ?? 0) > 0
                && max($item['length'], $item['width']) <= max($preset['length'], $preset['width'])
                && min($item['length'], $item['width']) <= min($preset['length'], $preset['width'])
                && $item['height'] <= $preset['height'] && $maxWeight >= $item['weight'] + $preset['weight'],
                'The maker needs to confirm the packaging for '.$listing->title.'.');
            $this->ensure($carrier->acceptsSize($preset), 'Use a smaller box for USPS. Length plus girth must be 130 inches or less.');
            $separate = ! empty($item['separate']) || ! empty($item['fragile']);
            for ($n = 0; $n < $entry['quantity']; $n++) {
                $slot = $open[$id][$key] ?? null;
                if ($separate || $slot === null || $boxes[$slot]['height_used'] + $item['height'] > $preset['height']
                    || array_sum($boxes[$slot]['items']) >= $preset['capacity'] || $boxes[$slot]['parcel']['weight'] + $item['weight'] > $maxWeight) {
                    $slot = count($boxes);
                    $this->ensure($slot < 12, 'This delivery needs more than 12 boxes. Split it into smaller orders.');
                    $boxes[] = [
                        'maker_id' => $id, 'carrier' => $carrier->value, 'account' => $carrier->account(),
                        'origin' => $setup['origin'], 'return' => ($setup['return'] ?? []) ?: $setup['origin'],
                        'parcel' => array_intersect_key($preset, array_flip(['length', 'width', 'height', 'weight'])),
                        'height_used' => 0, 'items' => [],
                    ];
                    if (! $separate) {
                        $open[$id][$key] = $slot;
                    }
                }
                $boxes[$slot]['height_used'] += $item['height'];
                $boxes[$slot]['parcel']['weight'] += $item['weight'];
                $boxes[$slot]['items'][$listing->id] = ($boxes[$slot]['items'][$listing->id] ?? 0) + 1;
            }
        }
        foreach ($boxes as &$box) {
            unset($box['height_used']);
            $box['parcel']['weight'] = ceil($box['parcel']['weight'] * 100) / 100;
        }
        $this->ensure(count($boxes) > 0, 'Choose a product to ship.');

        return $boxes;
    }

    private function ready(array $boxes): bool
    {
        return collect($boxes)->every(fn ($box) => MarketplaceCarrier::forBox($box)->checkoutReady());
    }

    private function rates(MarketplaceCarrier $carrier, array $shipment): array
    {
        $rates = [];
        foreach ($shipment['rates'] ?? [] as $rate) {
            if (($rate['carrier_account_id'] ?? '') !== $carrier->config('account')
                || ($rate['carrier'] ?? '') !== $carrier->value || ($rate['currency'] ?? '') !== 'USD'
                || ($rate['shipment_id'] ?? $shipment['id']) !== $shipment['id']
                || ($rate['mode'] ?? $shipment['mode']) !== $shipment['mode']
                || ! preg_match('/^rate_[A-Za-z0-9]+$/D', $rate['id'] ?? '')
                || ! preg_match('/^(\d{1,5})(?:\.(\d{1,2})0*)?$/D', $rate['rate'] ?? '', $parts)) {
                continue;
            }
            $service = $rate['service'] ?? '';
            if ($carrier === MarketplaceCarrier::Usps) {
                $kind = match ($service) {
                    'GroundAdvantage' => 'ground',
                    'Priority' => 'priority',
                    default => null,
                };
            } else {
                $kind = match (strtoupper(str_replace('_', '', $service))) {
                    'FEDEXGROUND','GROUND','GROUNDHOMEDELIVERY','FEDEXHOMEDELIVERY','HOMEDELIVERY' => 'ground',
                    'FEDEX2DAY','FEDEX2DAYAM','FEDEXEXPRESSSAVER','STANDARDOVERNIGHT','PRIORITYOVERNIGHT','FIRSTOVERNIGHT' => 'express',
                    default => null,
                };
            }
            $cents = (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
            if ($kind && $cents > 0) {
                $rates[$kind][] = ['rate_id' => $rate['id'], 'service' => $service, 'cents' => $cents, 'days' => (int) ($rate['delivery_days'] ?? 0)];
            }
        }
        $ground = collect($rates['ground'] ?? [])->sortBy('cents')->first();
        $this->ensure((bool) $ground, $carrier->value.' ground shipping is unavailable. Check the address or choose pickup.');
        $fast = collect($rates['express'] ?? [])->filter(fn ($r) => $r['days'] > 0 && $r['days'] < $ground['days'])->sortBy('cents')->first();
        $priority = collect($rates['priority'] ?? [])->sortBy('cents')->first();

        return array_filter(['ground' => $ground, 'priority' => $priority, 'express' => $fast]);
    }

    public function rate(array $boxes, array $destination): array
    {
        $choices = $seen = [];
        foreach ($boxes as $box) {
            $carrier = MarketplaceCarrier::forBox($box);
            $this->ensure($carrier->configured(), $carrier->value.' rates are temporarily unavailable. Pickup is available separately.');
            if ($carrier === MarketplaceCarrier::FedEx) {
                $this->ensure(! preg_match('/\bP\.?\s*O\.?\s*Box\b/i', $destination['street1']), 'Enter a street address where FedEx can deliver.');
            }
            $failure = 'We couldn’t confirm '.$carrier->value.' rates. Please try again shortly.';
            try {
                $response = $carrier->client()->post('shipments', ['shipment' => [
                    'carrier_accounts' => [$carrier->config('account')],
                    'from_address' => $box['origin'], 'to_address' => $destination, 'return_address' => $box['return'],
                    'parcel' => $box['parcel'], 'options' => ['label_format' => 'PDF', 'label_size' => '4x6'],
                ]]);
            } catch (\Illuminate\Http\Client\ConnectionException) {
                throw ValidationException::withMessages(['shipping' => $failure]);
            }
            $id = $response->json('id');
            $this->ensure($response->successful() && is_string($id) && preg_match('/^shp_[a-zA-Z0-9]+$/D', $id)
                && ! isset($seen[$id]) && $response->json('mode') === ($carrier->testMode() ? 'test' : 'production'), $failure);
            $seen[$id] = true;
            if ($carrier === MarketplaceCarrier::Usps) {
                $addressId = $response->json('to_address.id');
                $this->ensure(is_string($addressId) && preg_match('/^adr_[a-zA-Z0-9_]+$/D', $addressId), $failure);
                $box['address_hash'] = hash('sha256', $addressId);
            }
            foreach ($this->rates($carrier, $response->json()) as $kind => $rate) {
                if (! $carrier->acceptsSize($box['parcel'], $rate['service'])) {
                    continue;
                }
                $choices[$kind][] = [...$box, 'shipment_id' => $id, ...$rate];
            }
        }

        return array_filter($choices, fn ($choice) => count($choice) === count($boxes));
    }

    private function terms(Request $request, array $entries, array $boxes): string
    {
        $lines = array_map(fn ($e) => [$e['listing']->id, $e['listing']->revision, $e['listing']->price_cents, $e['quantity'], MakerShippingSetup::prepDays($e['listing'])], $entries);
        $settings = app(MarketplaceAccess::class)->settings()->readiness;

        return hash('sha256', json_encode([app(MarketplaceCheckout::class)->owner($request), $boxes, $lines,
            $settings['promotion_bps'] ?? 0, $settings['free_shipping_promotion'] ?? false, $settings['free_shipping_credit_per_maker_cents'] ?? null, app(WebsiteStripeService::class)->live()], JSON_THROW_ON_ERROR));
    }

    public function quote(Request $request, array $entries): void
    {
        $request->session()->forget(self::SESSION);
        $destination = $this->address($request);
        $boxes = $this->pack($entries);
        $this->ensure($this->ready($boxes), 'Shipping is paused for this order. Choose pickup where available.');
        $terms = $this->terms($request, $entries, $boxes);
        $choices = $this->rate($boxes, $destination);
        $settings = app(MarketplaceAccess::class)->settings()->readiness;
        if (! empty($settings['free_shipping_promotion'])) {
            $limit = (int) ($settings['free_shipping_credit_per_maker_cents'] ?? 0);
            $choices = array_filter($choices, fn ($parcels) => collect($parcels)->groupBy('maker_id')->every(fn ($group) => $group->sum('cents') <= $limit));
            $this->ensure(isset($choices['ground']), 'This shipment exceeds the approved free shipping allowance. Choose pickup or contact support.');
        }
        $request->session()->put(self::SESSION, Crypt::encryptString(json_encode([
            'terms' => $terms, 'destination' => $destination, 'choices' => $choices,
            'expires' => now()->addMinutes(15)->timestamp, 'uuid' => (string) Str::uuid(),
        ], JSON_THROW_ON_ERROR)));
    }

    public function current(Request $request, array $entries): ?array
    {
        $saved = $request->session()->get(self::SESSION);
        if (! $saved || ! $entries) {
            return null;
        }
        try {
            $quote = json_decode(Crypt::decryptString($saved), true);
            $boxes = $this->pack($entries);
            if (($quote['expires'] ?? 0) > now()->timestamp && $this->ready($boxes)
                && hash_equals($quote['terms'], $this->terms($request, $entries, $boxes))) {
                return $quote;
            }
        } catch (ValidationException|\Illuminate\Contracts\Encryption\DecryptException) {
            // Require a new quote after changes to packaging or credentials.
        }

        return null;
    }

    public function selected(Request $request, array $entries, string $uuid): array
    {
        $quote = $this->current($request, $entries);
        $parcels = $quote['choices'][$request->string('speed')->toString()] ?? null;
        $this->ensure($parcels && $uuid === $quote['uuid'], 'Your delivery details changed or the rates expired. Check shipping again before paying.');

        return ['destination' => $quote['destination'], 'parcels' => $parcels];
    }

    public function stripeAddress(array $address): array
    {
        return ['name' => $address['name'], 'phone' => $address['phone'], 'address' => array_filter([
            'line1' => $address['street1'], 'line2' => $address['street2'] ?? null,
            'city' => $address['city'], 'state' => $address['state'], 'postal_code' => $address['zip'], 'country' => 'US',
        ], 'filled')];
    }
}
