<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\TenantSite;
use App\Models\WebsiteCustomer;
use App\Models\WebsiteOrder;
use App\Models\WebsiteProduct;
use App\Services\ManagedWebsite\ManagedWebsiteService;
use App\Services\ManagedWebsite\StoreReadiness;
use App\Services\ManagedWebsite\WebsiteShopperIdentity;
use App\Services\ManagedWebsite\WebsiteStorefrontPresentation;
use App\Services\ManagedWebsite\WebsiteWishlist;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\View\View;

class WebsiteShopperAccountController extends Controller
{
    public function index(Request $request, ManagedWebsiteService $websites): View
    {
        [$tenant, $site] = $this->publicSite($request, $websites);
        $returnToProduct = $request->integer('product') > 0 && app(StoreReadiness::class)->isStore($tenant);
        $customer = $this->sessionCustomer($request, $tenant, $site);
        $orders = $customer ? WebsiteOrder::query()->withoutPosSimulation()->forTenant($tenant)
            ->where('tenant_site_id', $site->id)->where('website_customer_id', $customer->id)
            ->with('lines', 'shipments')->latest()->paginate(10) : null;
        $customerCommerce = $customer ? app(\App\Services\Marketing\CustomerCommerceSnapshotService::class)
            ->forWebsiteCustomer($customer, (int) $tenant->id) : null;
        $rewardsLabel = app(\App\Services\Tenancy\TenantDisplayLabelResolver::class)->label((int) $tenant->id, 'rewards_label', 'Rewards');

        $savedProducts = $customer ? app(WebsiteWishlist::class)->forAccount($request, $site) : null;

        return view('managed-website.account', compact('site', 'customer', 'orders', 'customerCommerce', 'rewardsLabel', 'savedProducts', 'returnToProduct'));
    }

    public function requestLink(Request $request, ManagedWebsiteService $websites): RedirectResponse
    {
        [$tenant, $site] = $this->publicSite($request, $websites);
        $input = $request->validate(['email' => ['required', 'email:rfc', 'max:190'], 'product' => ['nullable', 'integer', 'min:1']]);
        $email = strtolower(trim((string) $input['email']));
        $unavailable = ['email' => 'Sign-in email is temporarily unavailable. Please try again later.'];
        if (config('mail.driver') || ! $this->canSendLink((string) config('mail.default'))) {
            return back()->withErrors($unavailable);
        }
        $token = Str::random(64);
        $key = $this->tokenKey($token);
        $stored = Cache::put($key, ['tenant_id' => $tenant->id, 'site_id' => $site->id, 'email' => $email, 'product' => $input['product'] ?? null], now()->addMinutes(15));
        if (! $stored) {
            return back()->withErrors($unavailable);
        }
        $url = $request->getSchemeAndHttpHost().route('managed-website.store.account.verify', ['token' => $token], false);
        $brand = $tenant->brandProfile?->display_name ?: $tenant->name;
        $purpose = ! empty($input['product']) ? 'return to your product' : 'view your order history';
        try {
            $sent = Mail::raw("Sign in to your {$brand} account and {$purpose}:\n\n{$url}\n\nThis link expires in 15 minutes. If you didn't request it, you can ignore this email.", function ($message) use ($email, $brand): void {
                $message->to($email)->subject('Your '.$brand.' sign-in link');
            });
        } catch (\Throwable) {
            $sent = null;
        }
        if (! $sent) {
            Cache::forget($key);

            return back()->withErrors($unavailable);
        }

        return back()->with('account_status', 'Check your email for a sign-in link. It expires in 15 minutes.');
    }

    /** A sign-in credential cannot be logged or redirected, even by a fallback mailer. */
    private function canSendLink(string $name, array $seen = []): bool
    {
        $mailer = (array) config('mail.mailers.'.$name, []);
        $override = data_get($mailer, 'to', config('mail.to'));
        if (! $mailer || isset($override['address']) || isset($seen[$name])) {
            return false;
        }
        $transport = $mailer['transport'] ?? null;
        if (! in_array($transport, ['failover', 'roundrobin'], true)) {
            return $transport && $transport !== 'log' && ($transport !== 'array' || app()->environment('testing'));
        }
        $seen[$name] = true;
        foreach ((array) ($mailer['mailers'] ?? []) as $child) {
            if (! is_string($child) || ! $this->canSendLink($child, $seen)) {
                return false;
            }
        }

        return ! empty($mailer['mailers']);
    }

    public function verify(Request $request, string $token, ManagedWebsiteService $websites): Response
    {
        [$tenant, $site] = $this->publicSite($request, $websites);
        $payload = Cache::get($this->tokenKey($token));
        abort_unless(is_array($payload) && (int) ($payload['tenant_id'] ?? 0) === (int) $tenant->id && (int) ($payload['site_id'] ?? 0) === (int) $site->id, 404);

        return response()->view('managed-website.account-verify', compact('site', 'token'), 200, [
            'Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer', 'X-Robots-Tag' => 'noindex',
        ]);
    }

    public function consume(Request $request, string $token, ManagedWebsiteService $websites): RedirectResponse
    {
        [$tenant, $site] = $this->publicSite($request, $websites);
        $payload = Cache::get($this->tokenKey($token));
        abort_unless(is_array($payload) && (int) ($payload['tenant_id'] ?? 0) === (int) $tenant->id && (int) ($payload['site_id'] ?? 0) === (int) $site->id, 404);
        // Cache::pull reads and then deletes. Only one POST may claim a valid link.
        $key = $this->tokenKey($token);
        abort_unless(Cache::add($key.':claimed', true, now()->addMinutes(15)), 404);
        $payload = Cache::pull($key);
        abort_unless(is_array($payload) && (int) ($payload['tenant_id'] ?? 0) === (int) $tenant->id && (int) ($payload['site_id'] ?? 0) === (int) $site->id, 404);
        $email = (string) ($payload['email'] ?? '');
        abort_unless(filter_var($email, FILTER_VALIDATE_EMAIL), 404);
        $customer = WebsiteCustomer::query()->firstOrCreate(['tenant_id' => $tenant->id, 'email' => $email], ['status' => 'active']);
        abort_unless($customer->status === 'active', 403);
        $request->session()->regenerate();
        $request->session()->put($this->sessionKey($site), (int) $customer->id);
        app(WebsiteShopperIdentity::class)->verified($request->session(), $site, $customer, $email);

        if (! empty($payload['product']) && app(StoreReadiness::class)->isStore($tenant)
            && app(WebsiteStorefrontPresentation::class)->capabilities($site, $request)['can_account']) {
            $product = WebsiteProduct::query()->forTenant($tenant)->where('tenant_site_id', $site->id)
                ->where('status', 'active')->where('product_type', 'physical')->find($payload['product']);
            if ($product) {
                return redirect()->route('managed-website.store.products.show', ['handle' => $product->handle]);
            }
        }

        return redirect()->route('managed-website.store.account')->with('account_status', 'Welcome back.');
    }

    public function logout(Request $request, ManagedWebsiteService $websites): RedirectResponse
    {
        [, $site] = $this->publicSite($request, $websites);
        $request->session()->forget($this->sessionKey($site));
        app(WebsiteShopperIdentity::class)->forget($request->session(), $site);
        $request->session()->regenerateToken();

        return redirect()->route('managed-website.store.account');
    }

    public function updateProfile(Request $request, ManagedWebsiteService $websites): RedirectResponse
    {
        [$tenant, $site] = $this->publicSite($request, $websites);
        $customer = $this->sessionCustomer($request, $tenant, $site);
        abort_unless($customer, 403);
        $data = $request->validate([
            'first_name' => ['nullable', 'string', 'max:120'],
            'last_name' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:80'],
        ]);
        $customer->forceFill([
            'first_name' => trim((string) ($data['first_name'] ?? '')),
            'last_name' => trim((string) ($data['last_name'] ?? '')),
            'phone' => trim((string) ($data['phone'] ?? '')),
        ])->save();

        return redirect()->route('managed-website.store.account')->with('account_status', 'Contact details saved.');
    }

    public function order(Request $request, string $number, ManagedWebsiteService $websites): View
    {
        [$tenant, $site] = $this->publicSite($request, $websites);
        $customer = $this->sessionCustomer($request, $tenant, $site);
        abort_unless($customer, 403);
        $order = WebsiteOrder::query()->withoutPosSimulation()->forTenant($tenant)
            ->where('tenant_site_id', $site->id)->where('website_customer_id', $customer->id)
            ->where('number', $number)->with('lines', 'shipments')->firstOrFail();

        return view('managed-website.account-order', compact('site', 'customer', 'order'));
    }

    /** @return array{Tenant,TenantSite} */
    private function publicSite(Request $request, ManagedWebsiteService $websites): array
    {
        $tenant = $request->attributes->get('host_tenant');
        abort_unless($tenant instanceof Tenant, 404);
        $payload = $websites->publicPage($tenant, '');
        abort_unless($payload !== null && $websites->publicHostAllowed($payload['site'], $request->getHost()), 404);

        return [$tenant, $payload['site']];
    }

    private function sessionCustomer(Request $request, Tenant $tenant, TenantSite $site): ?WebsiteCustomer
    {
        if (app(StoreReadiness::class)->isStore($tenant)) {
            return app(WebsiteShopperIdentity::class)->shopper($request, $site);
        }
        $id = (int) $request->session()->get($this->sessionKey($site), 0);

        return $id > 0 ? WebsiteCustomer::query()->forTenant($tenant)->whereKey($id)->where('status', 'active')->first() : null;
    }

    private function sessionKey(TenantSite $site): string
    {
        return 'website_shopper_'.$site->id;
    }

    private function tokenKey(string $token): string
    {
        return 'website-shopper-link:'.hash('sha256', $token);
    }
}
