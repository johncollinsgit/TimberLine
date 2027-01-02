<?php

namespace App\Http\Controllers;

use App\Models\IntegrationConnection;
use App\Models\Tenant;
use App\Models\TenantSite;
use App\Services\ManagedWebsite\ManagedWebsiteService;
use App\Services\ManagedWebsite\StoreReadiness;
use App\Services\ManagedWebsite\WebsiteCatalogService;
use App\Services\ManagedWebsite\WebsiteCommerceService;
use App\Services\ManagedWebsite\WebsiteCommerceShippingService;
use App\Services\ManagedWebsite\WebsiteEasyPostService;
use App\Services\ManagedWebsite\WebsiteShippingAccessService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpException;

class WebsiteCarrierSetupController extends Controller
{
    public function workspace(Request $request, WebsiteEasyPostService $accounts): View
    {
        $tenant = $this->workspaceTenant($request);
        $connection = $accounts->latestCredentials($tenant->id, ['id', 'external_account_label', 'status', 'metadata']);
        $nativeSetup = app(WebsiteShippingAccessService::class)->canManage($tenant, $request->user())
            && app(ManagedWebsiteService::class)->editorEnabledFor($tenant)
            && TenantSite::query()->forTenant($tenant)->exists();
        $rolloutEnabled = $nativeSetup && app(WebsiteCommerceShippingService::class)->rolloutEnabledFor($tenant);

        return view('workspace-settings.easypost', compact('tenant', 'connection', 'nativeSetup', 'rolloutEnabled'));
    }

    public function saveWorkspace(Request $request): RedirectResponse
    {
        $tenant = $this->workspaceTenant($request);

        return $this->saveCredentials($request, $tenant);
    }

    public function store(Request $request): RedirectResponse
    {
        $tenant = $this->workspaceTenant($request);
        app(WebsiteShippingAccessService::class)->assertCanManage($tenant, $request->user());
        $site = TenantSite::query()->forTenant($tenant)->firstOrFail();
        app(WebsiteCatalogService::class)->assertEditor($site, $request->user());

        return $this->saveCredentials($request, $tenant);
    }

    public function verifyRates(Request $request, StoreReadiness $launch, WebsiteCommerceService $commerce, WebsiteCommerceShippingService $shipping): RedirectResponse
    {
        $tenant = $this->workspaceTenant($request);
        $site = TenantSite::query()->forTenant($tenant)->firstOrFail();
        app(WebsiteCatalogService::class)->assertEditor($site, $request->user());
        abort_unless($launch->canVerifyRates($site, $request->user()), 403);
        $return = fn () => redirect()->route('managed-website.commerce.shipping', ['tenant' => $tenant->slug]);
        $validator = Validator::make($request->all(), [
            'variant_id' => 'required|integer|min:1',
            'expected_mode' => 'required|in:test,production',
            'destination' => 'required|array:name,street1,street2,city,state,zip,phone,residential',
            'destination.name' => 'required|string|max:190',
            'destination.street1' => 'required|string|max:190',
            'destination.street2' => 'nullable|string|max:190',
            'destination.city' => 'required|string|max:120',
            'destination.state' => 'required|string|size:2',
            'destination.zip' => 'required|string|max:10',
            'destination.phone' => 'nullable|string|max:40',
            'destination.residential' => 'required|boolean',
        ]);
        if ($validator->fails()) {
            return $return()->withErrors($validator);
        }
        $data = $validator->validated();
        if ($data['expected_mode'] !== data_get($site->settings, 'shipping.mode')) {
            return $return()->withErrors(['rates' => 'Your carrier mode changed. Review it before checking rates.']);
        }
        $variant = $launch->stockedVariants($site)->findOrFail($data['variant_id']);

        // Never attach a rehearsal to a shopper session. The private cart owns the
        // temporary items and address-bearing quotes, both deleted by FK cascade.
        $cart = $commerce->cartFor($site, null);
        try {
            $itemCart = $commerce->addToCart($cart, $variant, 1);
            $rate = $shipping->quote($itemCart, $data['destination'] + ['country' => 'US'], $data['expected_mode'])[0];
        } catch (ValidationException $e) {
            return $return()->withErrors($e->errors());
        } catch (ConnectionException) {
            return $return()->withErrors(['rates' => 'The carrier did not respond. Try again.']);
        } catch (HttpException $e) {
            if (! in_array($e->getStatusCode(), [422, 423, 502], true)) {
                throw $e;
            }

            return $return()->withErrors(['rates' => $e->getMessage()]);
        } finally {
            $cart->delete();
        }

        return $return()->with('status', sprintf('%s rate verified. %s %s $%s. No postage purchased.',
            ucfirst(data_get($rate->parcel, '_shipping_plan.mode')), $rate->carrier, $rate->service, number_format($rate->amount_cents / 100, 2)));
    }

    private function workspaceTenant(Request $request): Tenant
    {
        $tenant = $request->attributes->get('current_tenant');
        abort_unless($tenant instanceof Tenant && app(WebsiteEasyPostService::class)->canConfigure($tenant, $request->user()), 403);
        abort_if($request->has('tenant_id') && (string) $request->input('tenant_id') !== (string) $tenant->id, 403);

        return $tenant;
    }

    private function saveCredentials(Request $request, Tenant $tenant): RedirectResponse
    {
        $validator = Validator::make($request->only('api_key', 'webhook_secret', 'mode', 'label'), [
            'api_key' => ['required', 'string', 'min:16', 'max:255', 'regex:/^[A-Za-z0-9_-]+$/D'],
            'webhook_secret' => ['required', 'string', 'min:16', 'max:255', 'not_regex:/[\r\n]/'],
            'mode' => ['required', 'in:test,production'], 'label' => ['required', 'string', 'max:190'],
        ]);
        $back = fn () => back()->withInput($request->only('mode', 'label'));
        if ($validator->fails()) {
            return $back()->withErrors($validator);
        }
        $data = $validator->validated();
        $saved = DB::transaction(function () use ($tenant, $request, $data): bool {
            Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $digest = hash('sha256', $data['api_key']);
            $owners = DB::table('workspace_carrier_key_owners');
            $owners->insertOrIgnore(['key_digest' => $digest, 'tenant_id' => $tenant->id]);
            if ((int) $owners->where('key_digest', $digest)->lockForUpdate()->value('tenant_id') !== $tenant->id) {
                return false;
            }
            $connection = IntegrationConnection::query()->create([
                'tenant_id' => $tenant->id, 'provider' => 'easypost', 'external_account_id' => 'native:'.Str::uuid(),
                'external_account_label' => $data['label'], 'status' => IntegrationConnection::STATUS_CONNECTED,
                'access_token' => $data['api_key'], 'external_account_secret' => $data['webhook_secret'],
                'connected_by_user_id' => $request->user()->id, 'connected_at' => now(),
                'metadata' => ['native_shipping' => ['version' => 1, 'mode' => $data['mode'], 'verified_at' => null]],
            ]);
            if ($site = TenantSite::query()->forTenant($tenant)->first()) {
                app(ManagedWebsiteService::class)->recordEvent($site, null, $request->user(), 'shipping.credentials_saved', [
                    'connection_id' => $connection->id, 'mode' => $data['mode'],
                ]);
            }

            return true;
        });
        if (! $saved) {
            return $back()->withErrors(['api_key' => 'Use a key issued for this workspace’s own EasyPost account.']);
        }

        return back()->with('status', 'Carrier credentials saved. Configure the matching EasyPost webhook and verify test rates before launch.');
    }
}
