<?php

namespace App\Http\Controllers;

use App\Models\IntegrationConnection;
use App\Services\Automation\AutomationWorkflowException;
use App\Services\Automation\CommerceWorkflowConnectionService;
use App\Services\Automation\WorkflowProductService;
use App\Services\Integrations\ShopifyChannelAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class ShopifyChannelController extends Controller
{
    public function __construct(
        private ShopifyChannelAccess $access,
        private CommerceWorkflowConnectionService $commerce,
    ) {}

    public function index(Request $request): View
    {
        $tenantId = $this->tenantId($request);

        return view('integrations.shopify.channels', $this->access->overview($tenantId) + [
            'configured' => $this->commerce->configured('shopify')
                && parse_url((string) config('services.shopify.automation_redirect_uri'), PHP_URL_SCHEME) === 'https',
        ]);
    }

    public function connect(Request $request): RedirectResponse
    {
        $tenantId = $this->tenantId($request);
        $input = $request->validate(['shop_domain' => ['required', 'string', 'max:90']]);
        try {
            return redirect()->away($this->commerce->buildConnectUrl($tenantId, $request->user(), 'shopify', [
                'shop_domain' => $input['shop_domain'],
                'channel_setup' => true,
                'return_path' => route('shopify-channels.index', absolute: false),
            ]));
        } catch (AutomationWorkflowException $exception) {
            return to_route('shopify-channels.index')->withInput($input)->withErrors(['shop_domain' => $exception->getMessage()]);
        }
    }

    public function callback(Request $request): RedirectResponse
    {
        $this->tenantId($request);
        try {
            $this->commerce->handleCallback('shopify', $request);
        } catch (AutomationWorkflowException|ConnectionException) {
            // Keep provider error descriptions and callback parameters out of the session.
            return to_route('shopify-channels.index')->withErrors(['authorization' => 'Shopify connection failed. Check the store address and available space, then try again.']);
        }

        return to_route('shopify-channels.index')->with('channel_status', 'Shopify store connected.');
    }

    public function test(Request $request, int $connection): RedirectResponse
    {
        $row = IntegrationConnection::query()->forTenantId($this->tenantId($request))->where('provider', 'shopify')
            ->where('status', '!=', IntegrationConnection::STATUS_DISCONNECTED)->findOrFail($connection);
        try {
            $this->commerce->test($row);
        } catch (AutomationWorkflowException|ConnectionException) {
            return to_route('shopify-channels.index')->withErrors(['test' => 'This store could not be verified. Reconnect it and try again.']);
        }

        return to_route('shopify-channels.index')->with('channel_status', 'Shopify confirmed this store.');
    }

    public function disconnect(Request $request, int $connection, WorkflowProductService $workflows): RedirectResponse
    {
        $paused = $workflows->disconnectShopify($this->tenantId($request), $connection, $request->user());

        return to_route('shopify-channels.index')->with('channel_status', 'Store disconnected from Everbranch.'
            .($paused ? ' '.trans_choice('One workflow paused.|:count workflows paused.', $paused) : ''));
    }

    private function tenantId(Request $request): int
    {
        $tenantId = (int) $request->attributes->get('current_tenant_id');
        abort_unless($request->user() && $this->access->canManage($tenantId, $request->user()), 403);

        return $tenantId;
    }
}
