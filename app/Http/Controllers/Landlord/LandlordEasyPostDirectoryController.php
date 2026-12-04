<?php

namespace App\Http\Controllers\Landlord;

use App\Http\Controllers\Controller;
use App\Models\IntegrationConnection;
use App\Models\Tenant;
use App\Services\ManagedWebsite\WebsiteCommerceShippingService;
use App\Services\ManagedWebsite\WebsiteEasyPostService;
use App\Services\Shipping\PlatformRateAccount;
use App\Support\Tenancy\TenantHostBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class LandlordEasyPostDirectoryController extends Controller
{
    public function __invoke(Request $request, WebsiteEasyPostService $accounts, WebsiteCommerceShippingService $shipping, TenantHostBuilder $hosts): Response
    {
        $search = trim($request->validate(['q' => ['nullable', 'string', 'max:120']])['q'] ?? '');
        $like = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        $tenants = Tenant::query()->select(['id', 'name', 'slug'])->withExists('managedSite')
            ->when($search !== '', fn ($query) => $query->whereRaw("(name LIKE ? ESCAPE '!' OR slug LIKE ? ESCAPE '!')", [$like, $like]))
            ->orderBy('name')->orderBy('id')->paginate(20)->appends(['q' => $search]);

        $tenants->through(function (Tenant $tenant) use ($request, $accounts, $shipping, $hosts): array {
            $connection = $accounts->latestCredentials($tenant->id, [
                'id', 'tenant_id', 'status', 'metadata',
                DB::raw("CASE WHEN access_token IS NOT NULL AND access_token <> '' AND external_account_secret IS NOT NULL AND external_account_secret <> '' THEN 1 ELSE 0 END AS credentials_present"),
            ]);
            $mode = data_get($connection?->metadata, 'native_shipping.mode');
            $setup = null;
            if ($accounts->canConfigure($tenant, $request->user())) {
                $setup = $hosts->urlForHostPath($hosts->hostForSlug($tenant->slug), route('workspace-settings.easypost', ['tenant' => $tenant->slug], false));
            }

            return [
                'id' => $tenant->id, 'name' => $tenant->name, 'slug' => $tenant->slug,
                'account' => match ($connection?->status) {
                    null => 'No account saved',
                    IntegrationConnection::STATUS_CONNECTED => $connection->credentials_present ? 'Credentials saved' : 'Incomplete credentials',
                    IntegrationConnection::STATUS_DISCONNECTED => 'Disconnected',
                    IntegrationConnection::STATUS_ERROR => 'Connection needs attention',
                    IntegrationConnection::STATUS_PENDING => 'Connection pending',
                    default => 'Review connection',
                },
                'mode' => match ($mode) {
                    'test' => 'Test', 'production' => 'Production', default => null,
                },
                'ownership_review' => $connection?->ownership_review !== null,
                'last_rate' => $this->lastRate($connection),
                'rollout' => ! $tenant->managed_site_exists ? 'No native website' : ($shipping->rolloutEnabledFor($tenant) ? 'Rollout enabled' : 'Rollout off'),
                'setup_url' => $setup,
            ];
        });

        return response()->view('landlord.tenants.easypost', ['tenants' => $tenants, 'search' => $search, 'platformRates' => app(PlatformRateAccount::class)->credentials() !== null])
            ->header('Cache-Control', 'private, no-store');
    }

    private function lastRate(?IntegrationConnection $connection): ?string
    {
        $verified = data_get($connection?->metadata, 'native_shipping.verified_at');
        $mode = data_get($connection?->metadata, 'native_shipping.verified_mode');
        if (! is_string($verified) || ! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/D', $verified)
            || ! in_array($mode, ['test', 'production'], true)) {
            return null;
        }
        try {
            $date = CarbonImmutable::parse($verified)->utc()->format('M j, Y');
        } catch (\Carbon\Exceptions\InvalidFormatException) {
            return null;
        }

        return ucfirst($mode).' · '.$date.' UTC';
    }
}
