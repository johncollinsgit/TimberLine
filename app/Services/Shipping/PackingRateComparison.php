<?php

namespace App\Services\Shipping;

use App\Models\Tenant;
use App\Services\ManagedWebsite\WebsiteEasyPostService;
use App\Services\ManagedWebsite\WebsiteShippingPlanService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class PackingRateComparison
{
    private const PROVIDERS = ['easypost', 'shopify', 'pirate_ship'];

    private const QUOTE_SECONDS = 900;

    public function __construct(
        private readonly WebsiteEasyPostService $easyPost,
        private readonly WebsiteShippingPlanService $plans,
    ) {}

    public function board(Tenant $tenant, string $orderKey): array
    {
        $state = Cache::get($this->key($tenant, $orderKey), []);
        $account = $this->account($tenant);
        $fingerprint = $account['fingerprint'] ?? null;
        $sources = array_fill_keys(self::PROVIDERS, 'unquoted');
        $rows = [];
        $notes = [];
        foreach ($state['sources'] ?? [] as $provider => $capture) {
            if ($provider === 'easypost' && $fingerprint !== $capture['account']) {
                continue;
            }
            if ($capture['expires'] <= now()->timestamp) {
                continue;
            }
            $sources[$provider] = $capture['status'];
            $expiresAt = Carbon::createFromTimestampUTC($capture['expires'])->toIso8601String();
            foreach ($capture['rows'] as $row) {
                $rows[] = PackingRateGroups::describe($row + [
                    'expires_at' => $expiresAt,
                    'account_scope' => $provider === 'easypost' ? $account['scope'] ?? null : null,
                    'account_label' => $provider === 'easypost' ? $account['label'] ?? null : null,
                ]);
            }
            if (filled($capture['note'] ?? null)) {
                $notes[] = $capture['note'];
            }
        }
        usort($rows, fn ($a, $b) => [$a['total_cents'], $a['provider'], $a['service']] <=> [$b['total_cents'], $b['provider'], $b['service']]);

        return ['parcel' => $state['parcel'] ?? null, 'rows' => $rows, 'sources' => $sources,
            'service_groups' => PackingRateGroups::forRows($rows),
            'easy_ready' => $account !== null, 'easy_scope' => $account['scope'] ?? null,
            'easy_account_label' => $account['label'] ?? null, 'note' => $notes ? implode(' ', $notes) : null];
    }

    /** Called with an authorized, order-scoped key and validated parcel and capture inputs. */
    public function update(Tenant $tenant, string $orderKey, array $validated): array
    {
        $provider = $validated['provider'];
        abort_unless(in_array($provider, self::PROVIDERS, true), 422);
        $parcel = $this->parcel($validated['parcel'] ?? $validated);
        $key = $this->key($tenant, $orderKey);
        $account = $provider === 'easypost' ? $this->account($tenant) : null;
        $attempt = (string) Str::uuid();
        $capture = ['attempt' => $attempt, 'status' => 'checking', 'rows' => [], 'note' => null,
            'expires' => now()->addSeconds(30)->timestamp, 'account' => $account['fingerprint'] ?? null];

        Cache::lock($key.':lock', 10)->block(3, function () use ($key, $parcel, $provider, $capture): void {
            $state = Cache::get($key, []);
            if (($state['parcel'] ?? null) !== $parcel) {
                $state = ['parcel' => $parcel, 'sources' => []];
            }
            // Invalidate the previous quote immediately. Do not hold the lock across the provider request.
            $state['sources'][$provider] = $capture;
            Cache::put($key, $state, self::QUOTE_SECONDS);
        });

        [$rates, $partial, $note] = $provider === 'easypost'
            ? $this->easyRates($tenant, $account, $parcel)
            : [$validated['rates'] ?? [], false, null];
        $rows = $this->rows($provider, $rates);
        $capture['status'] = $rows ? ($partial ? 'partial' : 'ready') : 'unavailable';
        $capture['note'] = $note;
        $capture['rows'] = $rows;
        $capture['expires'] = now()->addSeconds(self::QUOTE_SECONDS)->timestamp;

        Cache::lock($key.':lock', 10)->block(3, function () use ($key, $provider, $capture, $attempt): void {
            $state = Cache::get($key, []);
            if (($state['sources'][$provider]['attempt'] ?? null) !== $attempt) {
                return;
            }
            $state['sources'][$provider] = $capture;
            Cache::put($key, $state, self::QUOTE_SECONDS);
        });

        return $this->board($tenant, $orderKey);
    }

    private function key(Tenant $tenant, string $orderKey): string
    {
        return 'shipping:rate-comparison:'.$tenant->getKey().':'.hash('sha256', $orderKey);
    }

    private function parcel(array $input): array
    {
        $parcel = ['from_zip' => (string) $input['from_zip'], 'to_zip' => (string) $input['to_zip']];
        foreach (['length', 'width', 'height', 'weight_lb'] as $measurement) {
            $parcel[$measurement] = rtrim(rtrim(number_format((float) $input[$measurement], 6, '.', ''), '0'), '.');
        }
        $parcel['ship_date'] = $input['ship_date'];
        $parcel['delivery_type'] = $input['delivery_type'] ?? 'unspecified';

        return $parcel;
    }

    /** Credentials live only within the current request. A workspace record takes precedence in every state. */
    private function account(Tenant $tenant): ?array
    {
        $connection = $this->easyPost->latestCredentials((int) $tenant->id);
        if ($connection) {
            if (! $this->easyPost->canUseForNewPostage($connection) || data_get($connection->metadata, 'native_shipping.mode') !== 'production') {
                return null;
            }

            return ['scope' => 'workspace', 'key' => $connection->access_token,
                'label' => $connection->external_account_label ?: $tenant->name,
                'fingerprint' => 'workspace:'.$this->plans->accountFingerprint($connection)];
        }
        $platform = app(PlatformRateAccount::class)->credentials();

        return $platform === null ? null : ['scope' => 'platform', 'key' => $platform['key'],
            'label' => $platform['label'], 'fingerprint' => 'platform:'.$platform['fingerprint']];
    }

    private function easyRates(Tenant $tenant, ?array $account, array $parcel): array
    {
        if ($account === null) {
            return [[], false, 'Connect a production EasyPost account for this workspace to pull its rates.'];
        }
        if ($parcel['ship_date'] !== today()->toDateString()) {
            return [[], false, 'EasyPost can compare rates for today’s ship date.'];
        }

        $to = ['zip' => $parcel['to_zip'], 'country' => 'US'];
        if ($parcel['delivery_type'] !== 'unspecified') {
            $to['residential'] = $parcel['delivery_type'] === 'residential';
        }
        try {
            $response = Http::acceptJson()->asJson()->withBasicAuth($account['key'], '')
                ->withoutRedirecting()->connectTimeout(3)->timeout(8)
                ->post('https://api.easypost.com/beta/rates', ['shipment' => [
                    'from_address' => ['zip' => $parcel['from_zip'], 'country' => 'US'],
                    'to_address' => $to,
                    'parcel' => ['length' => $parcel['length'], 'width' => $parcel['width'], 'height' => $parcel['height'],
                        'weight' => round((float) $parcel['weight_lb'] * 16, 6)],
                ]]);
        } catch (ConnectionException) {
            return [[], false, 'EasyPost could not be reached. Try the rate request again.'];
        }

        $rates = $response->json('rates');
        if (! $response->successful() || ! is_array($rates) || ! array_is_list($rates)) {
            return [[], false, 'EasyPost did not return a usable rate for these parcel details.'];
        }
        $rows = [];
        foreach (array_slice($rates, 0, 256) as $rate) {
            if (! is_array($rate) || ($rate['mode'] ?? null) !== 'production' || ($rate['currency'] ?? null) !== 'USD'
                || ! is_string($rate['carrier'] ?? null) || ! is_string($rate['service'] ?? null)
                || trim($rate['carrier']) === '' || trim($rate['service']) === '' || $this->cents($rate['rate'] ?? null) === null) {
                continue;
            }
            $carrierAccount = $rate['carrier_account_id'] ?? null;
            $accountRef = is_string($carrierAccount) && preg_match('/^ca_[A-Za-z0-9_]{1,100}$/D', $carrierAccount)
                ? hash_hmac('sha256', $tenant->id.'|'.$account['fingerprint'].'|'.$carrierAccount, (string) config('app.key')) : null;
            $rows[] = ['service' => trim($rate['carrier']).' '.Str::headline($rate['service']),
                'source_service' => trim($rate['carrier']).' '.trim($rate['service']),
                'carrier_account_ref' => $accountRef,
                'postage' => $rate['rate'],
                'days' => $rate['delivery_days'] ?? $rate['est_delivery_days'] ?? null];
        }

        $partial = count($rows) < count($rates) || ! empty($response->json('messages'));

        return [$rows, $partial, $rows ? null : 'EasyPost returned no production USD rates for this parcel.'];
    }

    private function rows(string $provider, array $rates): array
    {
        $rows = [];
        $checked = now()->utc()->toIso8601String();
        foreach ($rates as $rate) {
            $service = Str::squish((string) ($rate['service'] ?? ''));
            $postage = $this->cents($rate['postage'] ?? null);
            $fees = $this->cents($rate['fees'] ?? null);
            if ($service === '' || mb_strlen($service) > 120 || $postage === null
                || (isset($rate['fees']) && $rate['fees'] !== '' && $fees === null)) {
                continue;
            }
            $sourceService = $rate['source_service'] ?? $service;
            $carrierAccount = $rate['carrier_account_ref'] ?? null;
            $name = Str::lower($sourceService).'|'.$carrierAccount;
            $total = $postage + ($fees ?? 0);
            if (isset($rows[$name]) && $rows[$name]['total_cents'] <= $total) {
                continue;
            }
            $days = filter_var($rate['days'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 365]]);
            $rows[$name] = ['provider' => $provider, 'service' => $service, 'source_service' => $sourceService,
                'carrier_account_ref' => $carrierAccount, 'postage_cents' => $postage,
                'fees_cents' => $fees, 'total_cents' => $total, 'days' => $days === false ? null : $days, 'checked_at' => $checked];
        }
        $rows = array_values($rows);
        usort($rows, fn ($a, $b) => [$a['total_cents'], $a['service']] <=> [$b['total_cents'], $b['service']]);

        return array_slice($rows, 0, 40);
    }

    private function cents(mixed $value): ?int
    {
        return is_scalar($value) && ! is_bool($value) && preg_match('/^\d{1,7}(?:\.\d{1,6})?$/D', (string) $value)
            ? $this->easyPost->cents($value) : null;
    }
}
