<?php

namespace App\Services\ManagedWebsite;

use App\Models\IntegrationConnection;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WebsiteOrder;
use App\Models\WebsiteShipment;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** Original tenant credentials remain the authority for an existing shipment. */
class WebsiteEasyPostService
{
    public function latestCredentials(int $tenantId, array $columns = ['*']): ?IntegrationConnection
    {
        // Select the latest set before checking its status. A paused set must
        // never cause older credentials to resume quoting for this workspace.
        return IntegrationConnection::query()->forTenantId($tenantId)->where('provider', 'easypost')
            ->select($columns)->selectSub(DB::table('workspace_carrier_key_reviews')->select('reason')
            ->whereColumn('connection_id', 'integration_connections.id'), 'ownership_review')->latest('id')->first();
    }

    public function currentForRates(int $tenantId): ?IntegrationConnection
    {
        $connection = $this->latestCredentials($tenantId);

        return $connection && $this->canUseForNewPostage($connection) ? $connection : null;
    }

    public function canUseForNewPostage(IntegrationConnection $connection): bool
    {
        if (! $connection->isConnected() || $connection->provider !== 'easypost') {
            return false;
        }
        $review = array_key_exists('ownership_review', $connection->getAttributes())
            ? $connection->ownership_review
            : DB::table('workspace_carrier_key_reviews')->where('connection_id', $connection->id)->value('reason');

        if ($review !== null) {
            return false;
        }
        try {
            return filled($connection->access_token);
        } catch (DecryptException) {
            return false;
        }
    }

    public function canConfigure(Tenant $tenant, User $user): bool
    {
        return $user->is_active && $user->email_verified_at
            && $user->tenants()->whereKey($tenant->id)->wherePivot('membership_active', true)
                ->wherePivotIn('role', ['owner', 'tenant_owner', 'admin', 'manager'])->exists();
    }

    public function connection(WebsiteShipment $shipment): IntegrationConnection
    {
        WebsiteOrder::query()->forTenantId($shipment->tenant_id)->findOrFail($shipment->website_order_id)->assertNotPosSimulation();
        abort_unless($shipment->provider === 'easypost' && data_get($shipment->parcel, '_native.version') === 1, 422, 'This shipment requires a separate provider review.');
        $connection = IntegrationConnection::query()->forTenantId($shipment->tenant_id)->where('provider', 'easypost')
            ->findOrFail((int) data_get($shipment->parcel, '_native.connection_id'));
        abort_unless(filled($connection->access_token)
            && hash_equals((string) data_get($shipment->parcel, '_native.account_fingerprint'), app(WebsiteShippingPlanService::class)->accountFingerprint($connection)), 423, 'The original carrier credentials changed. Review this shipment before continuing.');

        return $connection;
    }

    public function client(WebsiteShipment $shipment): PendingRequest
    {
        $connection = $this->connection($shipment);

        return Http::baseUrl((string) config('managed_website.easypost_api_base'))->withBasicAuth($connection->access_token, '')
            ->withoutRedirecting()->acceptJson()->asJson()->timeout(20);
    }

    public function retrieve(WebsiteShipment $shipment): array
    {
        abort_unless(preg_match('/^shp_[A-Za-z0-9_]+$/', (string) $shipment->provider_shipment_id), 422);
        $response = $this->client($shipment)->get('/shipments/'.$shipment->provider_shipment_id);
        abort_unless($response->successful() && is_array($response->json()) && $response->json('id') === $shipment->provider_shipment_id, 502, 'Carrier verification is unavailable. This shipment remains unresolved.');

        return $response->json();
    }

    /** Validate the untouched request body. Invalid v2 must never downgrade to legacy. */
    public function validSignature(string $body, array $headers, string $method, string $path, string $secret): bool
    {
        $headers = array_change_key_case($headers, CASE_LOWER);
        $get = fn ($key) => is_array($headers[$key] ?? null)
            ? (count($headers[$key]) === 1 ? ($headers[$key][0] ?? '') : '')
            : ($headers[$key] ?? '');
        if ($secret === '') {
            return false;
        }
        if (class_exists(\Normalizer::class)) {
            $secret = \Normalizer::normalize($secret, \Normalizer::FORM_KD) ?: '';
        } elseif (preg_match('/[^\x00-\x7f]/', $secret)) {
            return false;
        }
        if ($secret === '') {
            return false;
        }
        if (array_key_exists('x-hmac-signature-v2', $headers)) {
            $timestamp = $get('x-timestamp');
            $signedPath = $get('x-path');
            if (! is_string($timestamp) || strlen($timestamp) > 80 || ! is_string($signedPath) || $signedPath !== $path
                || ! preg_match('/^(?:Mon|Tue|Wed|Thu|Fri|Sat|Sun), \d{1,2} [A-Z][a-z]{2} \d{4} \d{2}:\d{2}:\d{2} [+-]\d{4}$/', $timestamp)) {
                return false;
            }
            $date = \DateTimeImmutable::createFromFormat('D, d M Y H:i:s O', $timestamp);
            $errors = \DateTimeImmutable::getLastErrors();
            if (! $date || ($errors !== false && ($errors['warning_count'] || $errors['error_count']))
                || now()->timestamp - $date->getTimestamp() > 60 || $date->getTimestamp() - now()->timestamp > 30) {
                return false;
            }
            $signature = $get('x-hmac-signature-v2');
            $expected = 'hmac-sha256-hex='.hash_hmac('sha256', $timestamp.strtoupper($method).$signedPath.$body, $secret);

            return is_string($signature) && hash_equals($expected, strtolower($signature));
        }
        $signature = $get('x-hmac-signature');

        return is_string($signature) && hash_equals('hmac-sha256-hex='.hash_hmac('sha256', $body, $secret), $signature);
    }

    public function cents(mixed $value): int
    {
        abort_unless(is_scalar($value) && ! is_bool($value) && preg_match('/^\d{1,7}(?:\.\d{1,6})?$/D', (string) $value), 502, 'Carrier amount is invalid.');
        [$whole, $fraction] = array_pad(explode('.', (string) $value, 2), 2, '');

        return (int) $whole * 100 + (int) str_pad(substr($fraction, 0, 2), 2, '0') + ((int) ($fraction[2] ?? 0) >= 5 ? 1 : 0);
    }
}
