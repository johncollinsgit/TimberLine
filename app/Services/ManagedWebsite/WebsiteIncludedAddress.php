<?php

namespace App\Services\ManagedWebsite;

use App\Models\Tenant;
use App\Models\TenantSite;
use App\Models\TenantSiteDomain;
use App\Models\User;
use App\Support\Tenancy\TenantHostBuilder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The original subdomain remains the workspace, account and checkout origin.
 * Only additional public names need a row in the unique site hostname registry.
 */
final class WebsiteIncludedAddress
{
    public const STATUSES = ['included', 'previous'];

    public function __construct(private readonly TenantHostBuilder $hosts) {}

    public function suggest(string $businessName): string
    {
        $base = rtrim(Str::limit(Str::slug($businessName), 48, ''), '-') ?: 'workspace';
        $label = $base;
        for ($i = 2; ! $this->available($label); $i++) {
            $label = $base.'-'.$i;
        }

        return $label;
    }

    public function allowed(string $label): bool
    {
        if (! preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/D', $label)
            || is_numeric($label) || str_starts_with($label, 'xn--')
            || in_array($label, ['www', 'app', 'admin', 'landlord', 'backstage', 'sites', 'mail', 'api', 'support', 'auth', 'login', 'checkout', 'status', 'cdn'], true)) {
            return false;
        }

        $reserved = [
            $this->hosts->canonicalLandlordHost(), $this->hosts->canonicalPublicHost(),
            (string) config('managed_website.custom_domain_target', ''),
            ...(array) config('tenancy.landlord.hosts', []),
            ...(array) config('tenancy.auth.flagship_hosts', []),
            ...(array) config('evergrove.hosts', []),
            ...(array) config('tenancy.domains.legacy.public_hosts', []),
            ...(array) config('tenancy.domains.legacy.landlord_hosts', []),
            ...array_keys((array) config('tenancy.auth.host_map', [])),
        ];

        return ! in_array($this->hostname($label), array_map(fn ($host) => strtolower(rtrim(trim((string) $host), '.')), $reserved), true);
    }

    public function hostname(string $label): string
    {
        return $label.'.'.$this->hosts->baseDomain();
    }

    public function reservedAlias(string $label): bool
    {
        return Schema::hasTable('tenant_site_domains') && TenantSiteDomain::query()
            ->where('hostname', $this->hostname($label))->whereIn('status', self::STATUSES)->lockForUpdate()->first(['id']) !== null;
    }

    public function available(string $label, ?TenantSite $site = null): bool
    {
        if (! $this->allowed($label)) {
            return false;
        }
        $tenant = Tenant::query()->where('slug', $label)->when(DB::transactionLevel() > 0, fn ($query) => $query->lockForUpdate())->first(['id']);
        if ($tenant && (int) $tenant->id !== $site?->tenant_id) {
            return false;
        }
        if (Schema::hasTable('tenant_sites') && TenantSite::query()->where('subdomain', $label)
            ->when($site, fn ($query) => $query->whereKeyNot($site->id))->exists()) {
            return false;
        }
        if (! Schema::hasTable('tenant_site_domains')) {
            return true;
        }
        $row = TenantSiteDomain::query()->where('hostname', $this->hostname($label))
            ->when(DB::transactionLevel() > 0, fn ($query) => $query->lockForUpdate())->first();

        return ! $row || ($site && $row->tenant_site_id === $site->id && in_array($row->status, self::STATUSES, true));
    }

    public function current(TenantSite $site): string
    {
        $included = $site->relationLoaded('domains')
            ? $site->domains->firstWhere('status', 'included')?->hostname
            : $site->domains()->where('status', 'included')->value('hostname');

        return $included ?: $this->hostname((string) $site->subdomain);
    }

    public function url(TenantSite $site): string
    {
        return (string) $this->hosts->urlForHostPath($this->current($site), '/');
    }

    public function rename(TenantSite $site, User $actor, string $label, string $expected): string
    {
        $label = strtolower(trim($label));
        try {
            return DB::transaction(function () use ($site, $actor, $label, $expected): string {
                $site = TenantSite::query()->forTenantId($site->tenant_id)->whereKey($site->id)->lockForUpdate()->firstOrFail();
                abort_unless($actor->is_active && $actor->tenants()->whereKey($site->tenant_id)->wherePivot('membership_active', true)
                    ->wherePivotIn('role', ['owner', 'tenant_owner'])->lockForUpdate()->first(), 403);
                $websites = app(ManagedWebsiteService::class);
                abort_unless($websites->editorEnabledFor($site->tenant), 423);
                abort_if($site->public_enabled && ! $websites->publishingEnabled(), 423);
                abort_if(app(ConnectedWebsiteService::class)->connected($site), 423);
                if ($expected !== $this->current($site)) {
                    throw ValidationException::withMessages(['address' => 'This address changed in another tab. Check the current address and try again.']);
                }
                if (! $this->available($label, $site)) {
                    throw $this->unavailable();
                }
                $host = $this->hostname($label);
                if ($host === $expected) {
                    return $host;
                }

                $site->domains()->where('status', 'included')->update(['status' => 'previous', 'updated_by_user_id' => $actor->id]);
                if ($label !== $site->subdomain) {
                    $row = $site->domains()->firstOrNew(['hostname' => $host], [
                        'tenant_id' => $site->tenant_id, 'verification_token' => Str::random(48), 'created_by_user_id' => $actor->id,
                    ]);
                    $row->forceFill(['status' => 'included', 'is_primary' => false, 'updated_by_user_id' => $actor->id])->save();
                }
                $websites->recordEvent($site, null, $actor, 'domain.included_changed', ['from' => $expected, 'to' => $host]);

                return $host;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw $this->unavailable();
        }
    }

    private function unavailable(): ValidationException
    {
        return ValidationException::withMessages(['address' => 'That address is unavailable. Try a different name.']);
    }

    public function publishedAlias(string $hostname, string $label): ?TenantSiteDomain
    {
        if ($hostname !== $this->hostname($label) || ! $this->allowed($label)
            || ! config('managed_website.public_render_enabled') || ! Schema::hasTable('tenant_site_domains')) {
            return null;
        }

        $domain = TenantSiteDomain::query()->where('hostname', $hostname)->whereIn('status', self::STATUSES)
            ->with('site.tenant')->first();
        $site = $domain?->site;
        if (! $site || $site->tenant_id !== $domain->tenant_id || ! $site->public_enabled || $site->status !== 'published'
            || ! app(ManagedWebsiteSelfServicePolicy::class)->publicAccessAllowed($site->tenant)) {
            return null;
        }

        return $domain;
    }

    /** Redirect only public navigation, never submissions, identity or private links. */
    public function redirectFromPrevious(Request $request, Tenant $tenant): ?RedirectResponse
    {
        if (! in_array($request->method(), ['GET', 'HEAD'], true)
            || ! $request->routeIs('home', 'managed-website.public.fallback', 'managed-website.store.index', 'managed-website.store.products.show')
            || $request->hasAny(['signature', 'token', 'expires']) || $request->boolean('secure_shop')
            || ! config('managed_website.public_render_enabled') || ! Schema::hasTable('tenant_site_domains')) {
            return null;
        }
        $site = TenantSite::query()->forTenant($tenant)->where('status', 'published')->where('public_enabled', true)
            ->with('domains')->first();
        if (! $site || $this->current($site) === $request->getHost()
            || ($request->getHost() !== $this->hostname($site->subdomain) && ! $site->domains->contains(
                fn ($row) => $row->status === 'previous' && $row->hostname === $request->getHost()
            ))
            || ! app(ManagedWebsiteSelfServicePolicy::class)->publicAccessAllowed($tenant)) {
            return null;
        }
        $path = $request->getPathInfo();
        if (! preg_match('#^/(?:[a-z0-9_-]+/)*[a-z0-9_-]*$#iD', $path)) {
            return null;
        }
        if ($request->routeIs('managed-website.public.fallback') && ! app(ManagedWebsiteService::class)->publicPage($tenant, $path)) {
            // A catch-all route can include obsolete login or receipt links.
            // Only published pages and their known aliases should redirect.
            return null;
        }
        $params = array_filter($request->query->all(), fn ($value, $key) => is_string($value) && strlen($value) <= 160
            && in_array($key, ['variant', 'collection', 'category', 'q', 'page', 'sort'], true), ARRAY_FILTER_USE_BOTH)
            + WebsiteRedirects::campaign($request);
        $url = rtrim($this->url($site), '/').$path.($params ? '?'.http_build_query($params) : '');

        return redirect()->away($url, 301)->header('Cache-Control', 'no-store');
    }
}
