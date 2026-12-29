<?php

namespace App\Http\Middleware;

use App\Support\Auth\TrajectoryApp;
use App\Support\Tenancy\HostTenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

class EnforceCanonicalRuntimeHost
{
    public function handle(Request $request, Closure $next): Response
    {
        $host = $this->normalizeHost((string) $request->getHost());
        if ($host === null) {
            abort(404);
        }

        if ($this->isConfiguredLegacyHost($host)) {
            abort(404);
        }

        if (TrajectoryApp::onHost($request)) {
            abort_unless(config('trajectory.enabled') && ($request->is('trajectory', 'trajectory/*') || $request->routeIs(
                'home', 'login', 'login.store', 'logout', 'password.request', 'password.email',
                'password.reset', 'password.update', 'two-factor.login', 'two-factor.login.store',
                'legal.privacy', 'legal.terms', 'legal.support', 'platform.contact',
            )), 404);
            config(['session.cookie' => 'trajectory-session', 'session.domain' => null, 'session.same_site' => 'lax', 'session.partitioned' => false]);
            app('session')->driver()->setName('trajectory-session');

            return $next($request);
        }

        // Agreement proposals live on Evergrove's public domain. The main
        // application session is deliberately shared only across
        // *.theeverbranch.com, which browsers will reject on this unrelated
        // host. This runs before StartSession and resets the setting on every
        // request, which matters for long-lived PHP workers.
        $defaults = config('session.platform_cookie_defaults');
        config([
            'session.cookie' => $defaults['cookie'],
            'session.domain' => $this->isEvergroveHost($host) ? null : $defaults['domain'],
            'session.same_site' => $defaults['same_site'],
            'session.partitioned' => $defaults['partitioned'],
        ]);

        // The field app opens login and password setup in Safari's in-app
        // browser. These first-party forms need a regular cookie: WebKit may
        // discard the partitioned cookie used by embedded Shopify surfaces,
        // leaving the POST without the session that issued its CSRF token.
        $canonicalBaseDomain = $this->normalizeHost((string) config('tenancy.domains.canonical.base_domain'));
        $canonicalAuthHost = $canonicalBaseDomain !== null
            && ($host === $canonicalBaseDomain || str_ends_with($host, '.'.$canonicalBaseDomain));
        $mobileAuthCookiePresent = $request->cookies->has('everbranch-mobile-auth-session');
        $mobileAuthRoute = $request->is('mobile/authorize')
            || $request->is('forgot-password', 'reset-password', 'reset-password/*')
            || $request->is('email/confirm/*')
            || ($request->is('login') && $request->boolean('mobile_email'))
            || ($mobileAuthCookiePresent && $request->is(
                'auth/google/redirect',
                'auth/google/callback',
                'logout',
                'two-factor-challenge',
                'email/verify*',
                'email/verification-notification',
            ));
        // A confirmation/reset link can leave this separate mobile cookie in
        // a normal browser. Explicit web sign-in must retire it before later
        // password, OAuth, two-factor and logout requests choose a session.
        // Do not copy either session or retire it on an explicit mobile form.
        if ($canonicalAuthHost && $mobileAuthCookiePresent && $request->isMethod('GET')
            && $request->is('login') && ! $request->boolean('mobile_email')) {
            $next = static function (Request $request) use ($next): Response {
                $response = $next($request);
                $response->headers->setCookie(Cookie::create('everbranch-mobile-auth-session')
                    ->withExpires(1)->withPath('/')->withSecure($request->isSecure())
                    ->withHttpOnly(true)->withSameSite(Cookie::SAMESITE_LAX));

                return $response;
            };
        }
        if ($canonicalAuthHost && $mobileAuthRoute) {
            config([
                'session.cookie' => 'everbranch-mobile-auth-session',
                'session.domain' => null,
                'session.same_site' => 'lax',
                'session.partitioned' => false,
            ]);
        }
        // SessionManager may already have resolved its Store in a worker or
        // an integration test; StartSession reads the cookie name from Store.
        app('session')->driver()->setName(config('session.cookie'));

        if (app(\App\Services\Marketplace\MarketplaceAccess::class)->publicHost($host)) {
            // A dedicated marketplace domain never inherits staff cookies or app routes.
            config(['session.cookie' => 'markets-and-makers-session', 'session.domain' => null, 'session.same_site' => 'lax', 'session.partitioned' => false]);
            app('session')->driver()->setName('markets-and-makers-session');
            abort_unless($request->routeIs('marketplace.public.*'), 404);

            return $next($request);
        }

        $context = $request->attributes->get('host_tenant_context');
        $alias = $request->attributes->get('website_included_alias');
        if ($context instanceof HostTenantContext && $context->tenant
            && (($context->strategy === 'subdomain_slug' && $host === $context->tenant->slug.'.'.$canonicalBaseDomain) || $alias === 'previous')) {
            $redirect = app(\App\Services\ManagedWebsite\WebsiteIncludedAddress::class)->redirectFromPrevious($request, $context->tenant);
            if ($redirect) {
                return $redirect;
            }
            abort_if($alias === 'previous', 404);
        }
        if ($context instanceof HostTenantContext && $context->strategy === 'managed_website_custom_domain') {
            // A custom customer domain is a public Website host, never an
            // alternative tenant-app/login origin. It cannot share the
            // platform cookie domain, and it accepts only public rendering and
            // the public Website contact form.
            config(['session.domain' => null]);
            if ($alias === 'included') {
                // A parent-domain dashboard cookie may also arrive here. Keep
                // storefront form state separate and scoped to this hostname.
                config(['session.cookie' => 'everbranch-included-site-session']);
                app('session')->driver()->setName('everbranch-included-site-session');
                abort_unless($request->routeIs(
                    'home', 'managed-website.public.fallback', 'managed-website.media.show',
                    'managed-website.catalog.media', 'managed-website.store.index',
                    'managed-website.store.products.show', 'managed-website.forms.submit',
                ), 404);
            }
            if (! $this->isManagedWebsitePublicRequest($request)) {
                abort(404);
            }
            if ($request->attributes->get('managed_website_relay')) {
                abort_unless($request->routeIs(
                    'home', 'managed-website.public.fallback',
                    'managed-website.media.show', 'managed-website.catalog.media',
                    'managed-website.store.index', 'managed-website.store.products.show', 'managed-website.store.cart',
                    'managed-website.forms.submit',
                ), 404);
                if ($request->routeIs('managed-website.forms.submit')) {
                    // The relay's public form may only target a published page
                    // belonging to this exact active domain's site.
                    abort_unless(\App\Models\TenantSitePage::query()
                        ->whereKey($request->route('page'))
                        ->where('tenant_id', $context->tenant->id)
                        ->whereNotNull('published_version_id')
                        ->whereHas('site.domains', fn ($query) => $query->where('hostname', $host)->where('status', 'active'))
                        ->exists(), 404);
                }
                if ($request->routeIs('managed-website.media.show', 'managed-website.catalog.media')) {
                    abort_unless(\App\Models\TenantSiteMedia::query()
                        ->whereKey($request->route('media'))
                        ->where('tenant_id', $context->tenant->id)
                        ->whereHas('site.domains', fn ($query) => $query->where('hostname', $host)->where('status', 'active'))
                        ->exists(), 404);
                }
            }
        }

        if ($this->allowLocalDevHost($host) || in_array($host, $this->allowedExactHosts(), true)) {
            return $next($request);
        }

        if ($context instanceof HostTenantContext && $context->resolved()) {
            return $next($request);
        }

        abort(404);
    }

    /**
     * @return array<int,string>
     */
    protected function allowedExactHosts(): array
    {
        $hosts = [];

        $candidates = [
            config('tenancy.domains.canonical.public_host'),
            config('tenancy.domains.canonical.landlord_host'),
            config('tenancy.landlord.primary_host'),
        ];

        foreach ($candidates as $candidate) {
            $normalized = $this->normalizeHost((string) $candidate);
            if ($normalized !== null) {
                $hosts[] = $normalized;
            }
        }

        foreach ((array) config('tenancy.landlord.hosts', []) as $candidate) {
            $normalized = $this->normalizeHost((string) $candidate);
            if ($normalized !== null) {
                $hosts[] = $normalized;
            }
        }

        foreach ((array) config('tenancy.auth.flagship_hosts', []) as $candidate) {
            $normalized = $this->normalizeHost((string) $candidate);
            if ($normalized !== null) {
                $hosts[] = $normalized;
            }
        }

        foreach ((array) config('evergrove.hosts', []) as $candidate) {
            $normalized = $this->normalizeHost((string) $candidate);
            if ($normalized !== null) {
                $hosts[] = $normalized;
            }
        }

        $evergroveCanonicalHost = $this->normalizeHost((string) config('evergrove.canonical_host', ''));
        if ($evergroveCanonicalHost !== null) {
            $hosts[] = $evergroveCanonicalHost;
        }

        foreach (array_keys((array) config('tenancy.auth.host_map', [])) as $candidate) {
            $normalized = $this->normalizeHost((string) $candidate);
            if ($normalized !== null) {
                $hosts[] = $normalized;
            }
        }

        return array_values(array_unique($hosts));
    }

    protected function isConfiguredLegacyHost(string $host): bool
    {
        $legacyPublicHosts = (array) config('tenancy.domains.legacy.public_hosts', []);
        $legacyLandlordHosts = (array) config('tenancy.domains.legacy.landlord_hosts', []);
        $legacyBaseDomains = (array) config('tenancy.domains.legacy.base_domains', []);

        $legacyHosts = array_merge($legacyPublicHosts, $legacyLandlordHosts);

        foreach ($legacyHosts as $candidate) {
            $normalized = $this->normalizeHost((string) $candidate);
            if ($normalized !== null && hash_equals($normalized, $host)) {
                return true;
            }
        }

        foreach ($legacyBaseDomains as $candidate) {
            $normalized = $this->normalizeHost((string) $candidate);
            if ($normalized === null) {
                continue;
            }

            if (hash_equals($normalized, $host) || str_ends_with($host, '.'.$normalized)) {
                return true;
            }
        }

        return false;
    }

    protected function isEvergroveHost(string $host): bool
    {
        return in_array($host, array_filter([
            $this->normalizeHost((string) config('evergrove.canonical_host', '')),
            ...array_map(fn (mixed $candidate): ?string => $this->normalizeHost((string) $candidate), (array) config('evergrove.hosts', [])),
        ]), true);
    }

    protected function allowLocalDevHost(string $host): bool
    {
        if (! app()->environment(['local', 'testing'])) {
            return false;
        }

        if (in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
            return true;
        }

        return str_ends_with($host, '.test') || str_ends_with($host, '.localhost');
    }

    protected function isManagedWebsitePublicRequest(Request $request): bool
    {
        if ($request->isMethod('POST')) {
            return $request->is('website/forms/*');
        }

        if (! $request->isMethod('GET') && ! $request->isMethod('HEAD')) {
            return false;
        }

        // These are platform/app namespaces and cannot be claimed as a
        // customer page on an external Website host. Other GET paths are
        // intentionally left to the published-site resolver, which fails
        // closed when the page does not exist.
        return ! $request->is([
            'login', 'logout', 'register', 'password/*', 'two-factor*',
            'dashboard', 'website', 'website/*', 'landlord', 'landlord/*',
            'workspaces', 'workspaces/*', 'workspace/*', 'settings', 'settings/*',
            'workflows', 'workflows/*', 'shopify', 'shopify/*', 'api', 'api/*',
            'mobile', 'mobile/*', 'webhooks/*', 'up', 'ready',
        ]);
    }

    protected function normalizeHost(?string $value): ?string
    {
        $host = strtolower(trim((string) $value));
        if ($host === '') {
            return null;
        }

        $host = preg_replace('#^https?://#', '', $host);
        $host = explode('/', (string) $host)[0] ?? '';
        $host = explode(':', (string) $host)[0] ?? '';
        $host = trim((string) $host, '.');

        return $host !== '' ? $host : null;
    }
}
