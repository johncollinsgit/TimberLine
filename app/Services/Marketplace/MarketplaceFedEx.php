<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Listing;
use App\Services\ManagedWebsite\WebsiteStripeService;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** The shared checkout shipping service keeps its existing container and method names. */
class MarketplaceFedEx
{
    private const SESSION = 'marketplace_fedex_quote';

    // No silent switch to an estimated flat rate on a live store.
    public function required(): bool
    {
        return config('marketplace.checkout_provider') === 'everbranch'
            && (app()->isProduction() || (! app()->environment('testing') && $this->live())
                || MarketplaceCarrier::FedEx->config('enabled') || MarketplaceCarrier::Usps->config('enabled'));
    }

    public function live(): bool
    {
        return config('marketplace.stripe_platform.enabled')
            ? app(MarketplaceStripePlatform::class)->live()
            : app(WebsiteStripeService::class)->live();
    }

    public function configured(?MarketplaceCarrier $carrier = null): bool
    {
        $live = $this->live();

        return $carrier ? $carrier->configured($live)
            : MarketplaceCarrier::FedEx->configured($live) || MarketplaceCarrier::Usps->configured($live);
    }

    public function account(): string
    {
        $fedex = MarketplaceCarrier::FedEx->account();

        return MarketplaceCarrier::Usps->config('enabled')
            ? hash('sha256', $fedex.'|'.MarketplaceCarrier::Usps->account())
            : $fedex;
    }

    public function client(): PendingRequest
    {
        return MarketplaceCarrier::FedEx->client();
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
        $data['phone'] = preg_replace('/\D/', '', $data['phone']);
        $this->ensure(FedExParcelMap::domestic($data + ['country' => 'US'], allowPoBox: true), 'Enter a US address and a valid state or DC.');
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
    public function pack(array $entries, ?MarketplaceCarrier $originalCarrier = null): array
    {
        $boxes = $setups = $open = $carriers = [];
        foreach ($entries as $entry) {
            /** @var Listing $listing */
            $listing = $entry['listing'];
            $id = $listing->maker_id;
            $this->ensure($listing->maker && $listing->maker->id === $id && ! $listing->shopify_product_gid
                && is_int($entry['quantity'] ?? null) && $entry['quantity'] > 0
                && ($entry['group'] ?? 'shipping') === 'shipping', 'Choose a native shipping item and a positive quantity.');
            $setup = $setups[$id] ??= MakerShippingSetup::forMaker($listing->maker);
            $carrier = $carriers[$id] ??= $originalCarrier ?? MarketplaceCarrier::forMaker($listing->maker);
            $limit = $carrier->maxOunces();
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
                && $item['height'] <= $preset['height'] && $limit >= $item['weight'] + $preset['weight'],
                'The maker needs to confirm the packaging for '.$listing->title.'.');
            $this->ensure(FedExParcelMap::domestic($setup['origin'])
                && (empty($setup['return']) || FedExParcelMap::domestic($setup['return'])),
                'Confirm the maker’s US shipping and return addresses.');
            $separate = ! empty($item['separate']) || ! empty($item['fragile']);
            for ($n = 0; $n < $entry['quantity']; $n++) {
                $slot = $open[$id][$key] ?? null;
                if ($separate || $slot === null || $boxes[$slot]['height_used'] + $item['height'] > $preset['height']
                    || array_sum($boxes[$slot]['items']) >= $preset['capacity'] || $boxes[$slot]['parcel']['weight'] + $item['weight'] > $limit) {
                    $slot = count($boxes);
                    $this->ensure($slot < 12, 'This delivery needs more than 12 boxes. Split it into smaller orders.');
                    $boxes[] = [
                        'maker_id' => $id, 'origin' => $setup['origin'], 'return' => ($setup['return'] ?? []) ?: $setup['origin'],
                        'parcel' => array_intersect_key($preset, array_flip(['length', 'width', 'height', 'weight'])),
                        'height_used' => 0, 'items' => [],
                    ];
                    if ($carrier === MarketplaceCarrier::Usps || MarketplaceCarrier::Usps->config('enabled')) {
                        $boxes[$slot] += ['carrier' => $carrier->value, 'account' => $carrier->account()];
                    }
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
            $box['parcel']['weight'] = ceil(round($box['parcel']['weight'] * 100, 8)) / 100;
            $this->ensure(MakerShippingSetup::validParcel($box['parcel'], $carriers[$box['maker_id']]), 'Choose a smaller box or split the shipment.');
        }
        $this->ensure(count($boxes) > 0, 'Choose a product to ship.');

        return $boxes;
    }

    private function rates(MarketplaceCarrier $carrier, array $shipment, array $parcel): array
    {
        $rates = [];
        foreach ($shipment['rates'] ?? [] as $rate) {
            if (($rate['carrier_account_id'] ?? '') !== $carrier->config('account')
                || ! $carrier->matches($rate['carrier'] ?? null) || ($rate['currency'] ?? '') !== 'USD'
                || ($rate['mode'] ?? $shipment['mode']) !== $shipment['mode']
                || ($rate['shipment_id'] ?? $shipment['id']) !== $shipment['id']
                || ! preg_match('/^rate_[A-Za-z0-9]+$/D', $rate['id'] ?? '')) {
                continue;
            }
            $service = $rate['service'] ?? '';
            $kind = $carrier->speed($service);
            $cents = FedExParcelMap::cents($rate['rate'] ?? null);
            if ($kind && $cents > 0 && MakerShippingSetup::validParcel($parcel, $carrier, $service)) {
                $rates[$kind][] = ['rate_id' => $rate['id'], 'service' => $service, 'cents' => $cents, 'days' => (int) ($rate['delivery_days'] ?? 0)];
            }
        }
        $ground = collect($rates['ground'] ?? [])->sortBy('cents')->first();
        $this->ensure((bool) $ground, $carrier->value.' ground shipping is unavailable for this address. Check the address or choose an available pickup.');
        $fast = collect($rates['express'] ?? [])->filter(fn ($r) => $carrier === MarketplaceCarrier::Usps
            || ($r['days'] > 0 && $r['days'] < $ground['days']))->sortBy('cents')->first();

        return array_filter(['ground' => $ground, 'express' => $fast]);
    }

    public function rate(array $boxes, array $destination): array
    {
        $this->ensure(count($boxes) >= 1 && count($boxes) <= 12 && FedExParcelMap::domestic($destination, allowPoBox: true),
            'Confirm the packages and US destination before checking rates.');
        $choices = [];
        $seen = [];
        $live = $this->live();
        foreach ($boxes as $box) {
            $carrier = MarketplaceCarrier::forBox($box);
            $this->ensure($carrier->configured($live) && ($box['account'] ?? $carrier->account()) === $carrier->account(),
                $carrier->value.' rates are temporarily unavailable. Pickup orders can still be placed separately.');
            $this->ensure(FedExParcelMap::domestic($destination, allowPoBox: $carrier === MarketplaceCarrier::Usps),
                'Enter a US street address for a delivery that includes FedEx.');
            $this->ensure(MakerShippingSetup::validParcel($box['parcel'] ?? [], $carrier) && FedExParcelMap::domestic($box['origin'] ?? [])
                && FedExParcelMap::domestic($box['return'] ?? []), 'Check each package and its shipping addresses.');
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
                && ! $response->json('postage_label') && ! $response->json('selected_rate') && ! $response->json('tracking_code')
                && ! isset($seen[$id]) && $response->json('mode') === ($live ? 'production' : 'test'), $failure);
            $seen[$id] = true;
            if ($carrier === MarketplaceCarrier::Usps) {
                $addressId = $response->json('to_address.id');
                $this->ensure(is_string($addressId) && preg_match('/^adr_[A-Za-z0-9_]+$/D', $addressId), $failure);
                $box['address_hash'] = hash('sha256', $addressId);
            }
            foreach ($this->rates($carrier, $response->json(), $box['parcel']) as $kind => $rate) {
                $choices[$kind][] = [...$box, 'shipment_id' => $id, ...$rate];
            }
        }

        return array_filter($choices, fn ($choice) => count($choice) === count($boxes));
    }

    private function terms(Request $request, array $entries, array $boxes): string
    {
        $lines = array_map(fn ($e) => [$e['listing']->id, $e['listing']->revision, $e['listing']->price_cents, $e['quantity'], MakerShippingSetup::prepDays($e['listing'])], $entries);
        $settings = app(MarketplaceAccess::class)->settings()->readiness;

        return hash('sha256', json_encode([app(MarketplaceCheckout::class)->owner($request), $this->account(), $boxes, $lines,
            $settings['promotion_bps'] ?? 0, $settings['free_shipping_promotion'] ?? false, $settings['free_shipping_credit_per_maker_cents'] ?? null, $this->live()], JSON_THROW_ON_ERROR));
    }

    public function quote(Request $request, array $entries): void
    {
        $request->session()->forget(self::SESSION);
        $destination = $this->address($request);
        $boxes = $this->pack($entries);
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
            'buyer' => app(MarketplaceAccess::class)->identity($request)?->id,
            'owner' => app(MarketplaceCheckout::class)->owner($request),
            'expires' => now()->addMinutes(15)->timestamp, 'uuid' => (string) Str::uuid(),
        ], JSON_THROW_ON_ERROR)));
    }

    /** A previous rate may prefill a short-lived address. Only current() can authorize its use at checkout. */
    public function addressHint(Request $request): ?array
    {
        $quote = $this->savedQuote($request);

        return $quote['destination'] ?? null;
    }

    public function retireQuote(Request $request, \App\Models\Marketplace\Checkout $attempt): void
    {
        if (! isset($attempt->snapshot['carrier']) || ! $quote = $this->savedQuote($request)) {
            return;
        }
        if ($quote['uuid'] !== $attempt->uuid) {
            return;
        }
        if ($attempt->status === 'paid') {
            $request->session()->forget(self::SESSION);

            return;
        }

        // Keep the address briefly for editing without reusing the closed payment request.
        $quote['expires'] = min($quote['expires'], now()->timestamp);
        $request->session()->put(self::SESSION, Crypt::encryptString(json_encode($quote, JSON_THROW_ON_ERROR)));
    }

    private function savedQuote(Request $request): ?array
    {
        if (! $saved = $request->session()->get(self::SESSION)) {
            return null;
        }
        try {
            $quote = json_decode(Crypt::decryptString($saved), true);
        } catch (\Illuminate\Contracts\Encryption\DecryptException) {
            return null;
        }
        if (($quote['expires'] ?? 0) < now()->subMinutes(30)->timestamp
            || ($quote['buyer'] ?? null) !== app(MarketplaceAccess::class)->identity($request)?->id
            || ($quote['owner'] ?? null) !== app(MarketplaceCheckout::class)->owner($request)) {
            return null;
        }

        return $quote;
    }

    public function current(Request $request, array $entries): ?array
    {
        if (! $entries || ! $this->configured() || ! $quote = $this->savedQuote($request)) {
            return null;
        }
        try {
            $boxes = $this->pack($entries);
            if (($quote['expires'] ?? 0) > now()->timestamp
                && collect($boxes)->every(fn ($box) => $this->configured(MarketplaceCarrier::forBox($box)))
                && hash_equals($quote['terms'], $this->terms($request, $entries, $boxes))) {
                return $quote;
            }
        } catch (ValidationException) {
            // Require a new quote after changes to packaging or credentials.
        }

        return null;
    }

    public function selected(Request $request, array $entries, string $uuid): array
    {
        $quote = $this->current($request, $entries);
        $parcels = $quote['choices'][$request->string('speed')->toString()] ?? null;
        $this->ensure($parcels && $uuid === $quote['uuid'], 'Your delivery details changed or the rates expired. Check shipping again before paying.');

        return ['account' => $this->account(), 'destination' => $quote['destination'], 'parcels' => $parcels];
    }

    public function stripeAddress(array $address): array
    {
        return ['name' => $address['name'], 'phone' => $address['phone'], 'address' => array_filter([
            'line1' => $address['street1'], 'line2' => $address['street2'] ?? null,
            'city' => $address['city'], 'state' => $address['state'], 'postal_code' => $address['zip'], 'country' => 'US',
        ], 'filled')];
    }
}
