<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Maker;
use App\Models\ShopifyStore;
use App\Services\ManagedWebsite\WebsiteShippingSetupService;
use App\Services\ManagedWebsite\WebsiteStripeService;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

enum MarketplaceCarrier: string
{
    case Usps = 'USPS';
    case FedEx = 'FedEx';

    public static function forMaker(Maker $maker): self
    {
        if (! config('marketplace.usps.enabled') && config('marketplace.fedex.enabled')) {
            return self::FedEx;
        }

        return self::supportsUsps($maker) ? self::Usps : self::FedEx;
    }

    public static function supportsUsps(Maker $maker): bool
    {
        // A browse-only Retail store can exist without a sales channel installation.
        if ($maker->tenant_id && ShopifyStore::forTenantId($maker->tenant_id)->where('store_role', 'retail')
            ->whereNotNull('installed_at')->whereNotNull('access_token')->exists()) {
            return false;
        }

        return StoreOrderChannels::connections($maker)->isEmpty();
    }

    public static function forBox(array $box): self
    {
        // Original paid snapshots only supported FedEx.
        return self::from($box['carrier'] ?? self::FedEx->value);
    }

    public function config(string $field): mixed
    {
        return config('marketplace.'.strtolower($this->value).'.'.$field);
    }

    public function account(): string
    {
        $prefix = $this === self::Usps ? 'USPS|' : '';

        return hash('sha256', $prefix.$this->config('account').'|'.$this->config('key'));
    }

    public function testMode(): bool
    {
        return $this === self::Usps
            ? str_starts_with((string) $this->config('key'), 'EZTK')
            : ! app(WebsiteStripeService::class)->live();
    }

    public function configured(): bool
    {
        return $this->config('enabled') && filled($this->config('key'))
            && preg_match('/^ca_[a-zA-Z0-9]+$/D', (string) $this->config('account'))
            && ($this->testMode() || $this->config('live_verified'));
    }

    public function labelsReady(bool $test): bool
    {
        return $this->configured() && $this->config('labels')
            && ($test || $this->config('live_verified'))
            && ($this === self::FedEx || $test === $this->testMode());
    }

    public function checkoutReady(): bool
    {
        return $this->labelsReady(! app(WebsiteStripeService::class)->live())
            && (! app()->isProduction() || ! $this->testMode());
    }

    public function client(): PendingRequest
    {
        abort_unless(filled($this->config('key')) && filled($this->config('account')), 423);

        return Http::baseUrl('https://api.easypost.com/v2')->withBasicAuth($this->config('key'), '')
            ->withoutRedirecting()->asJson()->acceptJson()->timeout(8)->connectTimeout(3);
    }

    public function maxWeightOunces(): int
    {
        return $this === self::Usps ? 1120 : 2400;
    }

    public function acceptsSize(array $box, ?string $service = null): bool
    {
        if ($this !== self::Usps) {
            return true;
        }
        $sides = [$box['length'], $box['width'], $box['height']];

        return 2 * array_sum($sides) - max($sides) <= ($service === 'Priority' ? 108 : 130);
    }

    public function serviceName(string $service): string
    {
        return WebsiteShippingSetupService::SERVICE_LABELS[$this->value.':'.$service]
            ?? str_replace('Fedex', 'FedEx', ucwords(strtolower(str_replace('_', ' ', $service))));
    }

    public function operation(string $action): string
    {
        return strtolower($this->value).'_'.$action;
    }
}
