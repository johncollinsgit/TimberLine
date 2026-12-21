<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Listing;
use App\Services\ManagedWebsite\WebsiteStripeService;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MarketplaceFedEx
{
    private const SESSION = 'marketplace_fedex_quote';

    // No silent switch to an estimated flat rate on a live store.
    public function required(): bool
    {
        return config('marketplace.checkout_provider') === 'everbranch'
            && (app()->isProduction() || (! app()->environment('testing') && app(WebsiteStripeService::class)->live()) || config('marketplace.fedex.enabled'));
    }

    public function configured(): bool
    {
        return filled(config('marketplace.fedex.key'))
            && preg_match('/^ca_[a-zA-Z0-9]+$/D', (string) config('marketplace.fedex.account'))
            && config('marketplace.fedex.enabled')
            && (! app(WebsiteStripeService::class)->live() || config('marketplace.fedex.live_verified'));
    }

    public function account(): string
    {
        return hash('sha256', config('marketplace.fedex.account').'|'.config('marketplace.fedex.key'));
    }

    public function client(): PendingRequest
    {
        abort_unless(filled(config('marketplace.fedex.key')) && filled(config('marketplace.fedex.account')), 423);

        return Http::baseUrl('https://api.easypost.com/v2')->withBasicAuth(config('marketplace.fedex.key'), '')
            ->withoutRedirecting()->asJson()->acceptJson()->timeout(8)->connectTimeout(3);
    }

    public function address(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'street1' => ['required', 'string', 'max:80', 'not_regex:/\bP\.?\s*O\.?\s*Box\b/i'],
            'street2' => ['nullable', 'string', 'max:50'],
            'city' => ['required', 'string', 'max:50'],
            'state' => ['required', 'regex:/^[A-Za-z]{2}$/D'],
            'zip' => ['required', 'regex:/^\d{5}(-\d{4})?$/D'],
            'phone' => ['required', 'string', 'regex:/^\+?[0-9 .()-]{10,22}$/D'],
        ], ['street1.not_regex' => 'Enter a street address where FedEx can deliver.']);
        $data['state'] = strtoupper($data['state']);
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
    public function pack(array $entries): array
    {
        $boxes = $setups = $open = [];
        foreach ($entries as $entry) {
            /** @var Listing $listing */
            $listing = $entry['listing'];
            $id = $listing->maker_id;
            $setup = $setups[$id] ??= MakerShippingSetup::forMaker($listing->maker);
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
                && $item['height'] <= $preset['height'] && $item['weight'] + $preset['weight'] <= 2400,
                'The maker needs to confirm the packaging for '.$listing->title.'.');
            $separate = ! empty($item['separate']) || ! empty($item['fragile']);
            for ($n = 0; $n < $entry['quantity']; $n++) {
                $slot = $open[$id][$key] ?? null;
                if ($separate || $slot === null || $boxes[$slot]['height_used'] + $item['height'] > $preset['height']
                    || array_sum($boxes[$slot]['items']) >= $preset['capacity'] || $boxes[$slot]['parcel']['weight'] + $item['weight'] > 2400) {
                    $slot = count($boxes);
                    $this->ensure($slot < 12, 'This delivery needs more than 12 boxes. Split it into smaller orders.');
                    $boxes[] = [
                        'maker_id' => $id, 'origin' => $setup['origin'], 'return' => ($setup['return'] ?? []) ?: $setup['origin'],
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

    private function rates(array $shipment): array
    {
        $rates = [];
        foreach ($shipment['rates'] ?? [] as $rate) {
            if (($rate['carrier_account_id'] ?? '') !== config('marketplace.fedex.account')
                || ($rate['carrier'] ?? '') !== 'FedEx' || ($rate['currency'] ?? '') !== 'USD'
                || ! preg_match('/^rate_[A-Za-z0-9]+$/D', $rate['id'] ?? '')
                || ! preg_match('/^(\d{1,5})(?:\.(\d{1,2}))?$/D', $rate['rate'] ?? '', $parts)) {
                continue;
            }
            $service = $rate['service'] ?? '';
            $kind = match (strtoupper(str_replace('_', '', $service))) {
                'FEDEXGROUND','GROUND','GROUNDHOMEDELIVERY','FEDEXHOMEDELIVERY','HOMEDELIVERY' => 'ground',
                'FEDEX2DAY','FEDEX2DAYAM','FEDEXEXPRESSSAVER','STANDARDOVERNIGHT','PRIORITYOVERNIGHT','FIRSTOVERNIGHT' => 'express',
                default => null,
            };
            $cents = (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
            if ($kind && $cents > 0) {
                $rates[$kind][] = ['rate_id' => $rate['id'], 'service' => $service, 'cents' => $cents, 'days' => (int) ($rate['delivery_days'] ?? 0)];
            }
        }
        $ground = collect($rates['ground'] ?? [])->sortBy('cents')->first();
        $this->ensure((bool) $ground, 'FedEx Ground is unavailable for this address. Check the address or choose an available pickup.');
        $fast = collect($rates['express'] ?? [])->filter(fn ($r) => $r['days'] > 0 && $r['days'] < $ground['days'])->sortBy('cents')->first();

        return array_filter(['ground' => $ground, 'express' => $fast]);
    }

    public function rate(array $boxes, array $destination): array
    {
        $this->ensure($this->configured(), 'FedEx rates are temporarily unavailable. Pickup orders can still be placed separately.');
        $choices = [];
        $seen = [];
        $failure = 'We couldn’t confirm FedEx rates. Please try again shortly.';
        foreach ($boxes as $box) {
            try {
                $response = $this->client()->post('shipments', ['shipment' => [
                    'carrier_accounts' => [config('marketplace.fedex.account')],
                    'from_address' => $box['origin'], 'to_address' => $destination, 'return_address' => $box['return'],
                    'parcel' => $box['parcel'], 'options' => ['label_format' => 'PDF', 'label_size' => '4x6'],
                ]]);
            } catch (\Illuminate\Http\Client\ConnectionException) {
                throw ValidationException::withMessages(['shipping' => $failure]);
            }
            $id = $response->json('id');
            $this->ensure($response->successful() && is_string($id) && preg_match('/^shp_[a-zA-Z0-9]+$/D', $id)
                && ! isset($seen[$id]) && $response->json('mode') === (app(WebsiteStripeService::class)->live() ? 'production' : 'test'), $failure);
            $seen[$id] = true;
            foreach ($this->rates($response->json()) as $kind => $rate) {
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
            $settings['promotion_bps'] ?? 0, ...(! empty($settings['maker_sale_bps']) ? [$settings['maker_sale_bps']] : []), $settings['free_shipping_promotion'] ?? false, $settings['free_shipping_credit_per_maker_cents'] ?? null, app(WebsiteStripeService::class)->live()], JSON_THROW_ON_ERROR));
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
            if (($quote['expires'] ?? 0) > now()->timestamp
                && hash_equals($quote['terms'], $this->terms($request, $entries, $this->pack($entries)))) {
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
