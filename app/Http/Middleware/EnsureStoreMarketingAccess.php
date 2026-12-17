<?php

namespace App\Http\Middleware;

use App\Services\Marketing\MarketingTenantOwnershipService;
use App\Services\Marketing\StoreMarketingAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureStoreMarketingAccess
{
    public function __construct(
        private MarketingTenantOwnershipService $ownership,
        private StoreMarketingAccess $access,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->routeIs(
            'marketing.messages', 'marketing.messages.*', 'marketing.message-templates*',
            'marketing.campaigns*', 'marketing.recommendations*', 'marketing.segments*',
            'marketing.send.all-opted-in*', 'marketing.groups.send*',
            'marketing.wishlist.prepare-outreach', 'marketing.wishlist.send-outreach',
        )) {
            return $next($request);
        }

        $tenantId = $this->ownership->resolveTenantId($request, true);
        $permissions = $this->access->permissions($tenantId);
        if ($permissions['store']) {
            abort_unless($request->user()?->tenants()->whereKey($tenantId)->wherePivot('membership_active', true)->exists(), 403);
            abort_unless($this->allowed($request, $permissions), 403);
        }

        return $next($request);
    }

    private function allowed(Request $request, array $permissions): bool
    {
        $sms = $permissions['sms'];
        $email = $permissions['email'];
        $channelAllowed = static fn ($channel): bool => match ($channel) {
            'sms' => $sms,
            'email' => $email,
            'both' => $sms && $email,
            default => false,
        };

        if ($request->routeIs('marketing.messages', 'marketing.messages.*')) {
            return $sms;
        }
        if ($request->routeIs('marketing.message-templates*')) {
            $template = $request->route('template');
            if ($template && ! $channelAllowed(data_get($template, 'channel'))) {
                return false;
            }

            return match (true) {
                $request->routeIs('marketing.message-templates') => $sms || $email,
                $request->routeIs('marketing.message-templates.create') => $channelAllowed($request->query('channel', 'sms')),
                $request->isMethod('GET'), $request->isMethod('HEAD') => $template !== null,
                default => $channelAllowed($request->input('channel')),
            };
        }

        return $permissions['campaigns'] && match (true) {
            $request->routeIs('marketing.campaigns.*-sms') => $sms,
            $request->routeIs('marketing.campaigns.*-email') => $email,
            $request->routeIs('marketing.send.all-opted-in', 'marketing.groups.send') => $sms || $email,
            $request->routeIs('marketing.send.all-opted-in.submit', 'marketing.groups.send.execute', 'marketing.wishlist.prepare-outreach') => $channelAllowed($request->input('channel')),
            $request->routeIs('marketing.wishlist.send-outreach') => $channelAllowed(data_get($request->route('queue'), 'channel')),
            default => true,
        };
    }
}
