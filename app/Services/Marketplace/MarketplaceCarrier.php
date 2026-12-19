<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Maker;
use App\Models\ShopifyStore;
use App\Services\ManagedWebsite\WebsiteShippingSetupService;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

enum MarketplaceCarrier: string
{
    case FedEx = 'FedEx';
    case Usps = 'USPS';

    public static function forMaker(Maker $maker): self
    {
        if (! self::Usps->config('enabled') || StoreOrderChannels::connections($maker)->isNotEmpty()) {
            return self::FedEx;
        }
        // A browse-only Retail shop may not have a sales-channel installation.
        $retail = $maker->tenant_id && ShopifyStore::forTenantId($maker->tenant_id)->where('store_role', 'retail')
            ->whereNotNull('installed_at')->whereNotNull('access_token')->exists();

        return $retail ? self::FedEx : self::Usps;
    }

    public static function forBox(array $box): self
    {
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

    public function frozenAccount(array $group, array $box): ?string
    {
        return $box['account'] ?? ($this === self::FedEx ? $group['account'] : null);
    }

    public function configured(bool $live): bool
    {
        $key = (string) $this->config('key');

        return $this->config('enabled') && $key !== ''
            && preg_match('/^ca_[A-Za-z0-9]+$/D', (string) $this->config('account'))
            && (! $live || $this->config('live_verified'))
            && ($this !== self::Usps || str_starts_with($key, 'EZTK') !== $live);
    }

    public function labelsReady(bool $test): bool
    {
        return $this->configured(! $test) && $this->config('labels');
    }

    public function client(): PendingRequest
    {
        abort_unless(filled($this->config('key')) && filled($this->config('account')), 423);

        return Http::baseUrl('https://api.easypost.com/v2')->withBasicAuth($this->config('key'), '')
            ->withoutRedirecting()->asJson()->acceptJson()->timeout(8)->connectTimeout(3);
    }

    public function matches(mixed $carrier): bool
    {
        return $carrier === $this->value || ($this === self::FedEx && $carrier === 'FedExDefault');
    }

    public function speed(string $service): ?string
    {
        if ($this === self::Usps) {
            return match ($service) {
                'GroundAdvantage' => 'ground',
                'Priority' => 'express',
                default => null,
            };
        }

        return match (strtoupper(str_replace('_', '', $service))) {
            'FEDEXGROUND', 'GROUND', 'GROUNDHOMEDELIVERY', 'FEDEXHOMEDELIVERY', 'HOMEDELIVERY' => 'ground',
            'FEDEX2DAY', 'FEDEX2DAYAM', 'FEDEXEXPRESSSAVER', 'STANDARDOVERNIGHT', 'PRIORITYOVERNIGHT', 'FIRSTOVERNIGHT' => 'express',
            default => null,
        };
    }

    public function maxOunces(): int
    {
        return $this === self::Usps ? 1120 : 2400;
    }

    public function maxLength(): int
    {
        return $this === self::Usps ? 130 : 108;
    }

    public function maxGirth(?string $service = null): int
    {
        return match (true) {
            $this === self::FedEx => 165,
            $service === 'Priority' => 108,
            default => 130,
        };
    }

    public function serviceName(string $service): string
    {
        return WebsiteShippingSetupService::SERVICE_LABELS[$this->value.':'.$service] ?? match ($service) {
            'GroundAdvantage' => 'USPS Ground Advantage',
            'Priority' => 'USPS Priority Mail',
            default => str_replace('_', ' ', $service),
        };
    }

    public function trackingUrl(string $code): string
    {
        $number = rawurlencode($code);

        return $this === self::Usps
            ? 'https://tools.usps.com/go/TrackConfirmAction?tLabels='.$number
            : 'https://www.fedex.com/fedextrack/?trknbr='.$number;
    }

    public function voidDays(): int
    {
        return $this === self::Usps ? 30 : 90;
    }
}
