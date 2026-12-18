<?php

namespace App\Services\ManagedWebsite;

use App\Models\TenantSite;
use App\Models\TenantSiteDomain;
use App\Models\TenantSitePublishEvent;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A move request lives in the site's append-only publication journal. The latest
 * request wins. DNS proof is unique to the request, origin and destination.
 */
final class WebsiteDomainMove
{
    public function __construct(
        private readonly ManagedWebsiteDomainService $domains,
        private readonly ManagedWebsiteService $websites,
        private readonly WebsiteIncludedAddress $addresses,
    ) {}

    public function owns(User $actor, int $tenantId, bool $lock = false): bool
    {
        return $actor->is_active && $actor->hasVerifiedEmail() && (bool) $actor->tenants()
            ->whereKey($tenantId)->wherePivotIn('role', ['owner', 'tenant_owner'])->wherePivot('membership_active', true)
            ->when($lock, fn ($query) => $query->lockForUpdate())->first();
    }

    public function destinations(User $actor, TenantSite $source): Collection
    {
        if (! $this->owns($actor, $source->tenant_id) || ! $this->domains->activationEnabledFor($source->tenant)) {
            return collect();
        }
        $owned = $actor->tenants()->wherePivot('membership_active', true)->wherePivotIn('role', ['owner', 'tenant_owner'])->pluck('tenants.id');

        return TenantSite::query()->whereIn('tenant_id', $owned)->whereKeyNot($source->id)
            ->where('status', 'published')->where('public_enabled', true)->with(['tenant', 'domains'])->get()
            ->filter(fn (TenantSite $site) => $this->domains->activationEnabledFor($site->tenant)
                && $this->websites->editorEnabledFor($site->tenant) && ! app(ConnectedWebsiteService::class)->connected($site))
            ->mapWithKeys(fn (TenantSite $site) => [$site->id => $site->tenant->name.' · '.$this->addresses->current($site)]);
    }

    public function begin(TenantSiteDomain $domain, int $destination, User $actor): void
    {
        DB::transaction(function () use ($domain, $destination, $actor): void {
            [$source, $target, $current] = $this->pair($domain, $destination, $actor, true);
            $this->websites->recordEvent($source, null, $actor, 'domain.move_requested', [
                'domain_id' => $current->id, 'hostname' => $current->hostname,
                'destination' => $target->id, 'revision' => $this->revision($current, $target),
            ]);
        }, 3);
    }

    public function pending(TenantSiteDomain $domain, User $actor): ?array
    {
        $event = $this->latest($domain);
        if (! $event || $event->event_type !== 'domain.move_requested' || $event->actor_user_id !== $actor->id
            || $event->created_at->addDay()->isPast() || ! $this->owns($actor, $domain->tenant_id)) {
            return null;
        }
        $target = TenantSite::query()->find($event->context['destination']);
        if (! $target || ! $this->owns($actor, $target->tenant_id) || $event->context['revision'] !== $this->revision($domain, $target)) {
            return null;
        }

        return [
            'id' => $event->id, 'destination' => $target->id,
            'name' => $this->domains->verificationRecordName($domain->hostname),
            'value' => 'everbranch-site='.$this->proof($event, $domain),
            'routing' => $this->domains->connectionTarget(),
        ];
    }

    public function cancel(TenantSiteDomain $domain, int $id, User $actor): void
    {
        DB::transaction(function () use ($domain, $id, $actor): void {
            $current = TenantSiteDomain::query()->forTenantId($domain->tenant_id)->whereKey($domain->id)->lockForUpdate()->firstOrFail();
            abort_unless($this->owns($actor, $current->tenant_id, true), 403);
            abort_unless($this->latest($current)?->id === $id, 409);
            $this->websites->recordEvent($current->site, null, $actor, 'domain.move_canceled', ['domain_id' => $domain->id]);
        });
    }

    public function complete(TenantSiteDomain $domain, int $id, User $actor): TenantSiteDomain
    {
        $request = $this->pending($domain, $actor);
        abort_unless($request && $request['id'] === $id, 409, 'This move changed or expired. Start a new move.');
        $this->pair($domain, $request['destination'], $actor, false);
        // No network I/O inside the transaction. Re-read all state and both
        // memberships after propagation and provider checks have finished.
        $this->domains->checkProof($domain, $request['value'], true);

        return DB::transaction(function () use ($domain, $id, $actor, $request): TenantSiteDomain {
            [$source, $target, $current] = $this->pair($domain, $request['destination'], $actor, true);
            $pending = $this->pending($current, $actor);
            abort_unless($pending && $pending['id'] === $id && hash_equals($pending['value'], $request['value']), 409);
            $target->domains()->where('is_primary', true)->update(['is_primary' => false]);
            $current->forceFill([
                'tenant_id' => $target->tenant_id, 'tenant_site_id' => $target->id,
                'verification_token' => substr($pending['value'], strlen('everbranch-site=')),
                'status' => 'active', 'is_primary' => true, 'updated_by_user_id' => $actor->id,
                'verified_at' => now(), 'activated_at' => now(), 'verification_checked_at' => now(), 'last_error' => null,
            ])->save();

            // Re-resolve through the public request path before commit. Any
            // failure here rolls back BOTH sites and the original DNS binding.
            if ($this->domains->tenantForActiveHost($current->hostname)?->id !== $target->tenant_id
                || ! $this->websites->publicHostAllowed($target, $current->hostname)
                || $this->websites->publicHostAllowed($source, $current->hostname)
                || ! $this->websites->publicHostAllowed($source, $this->addresses->current($source))) {
                throw ValidationException::withMessages(['domain' => 'The website could not be reached. Your existing connection was kept.']);
            }

            $context = ['domain_id' => $current->id, 'hostname' => $current->hostname, 'request_id' => $id];
            $this->websites->recordEvent($source, null, $actor, 'domain.moved_out', $context);
            $this->websites->recordEvent($target, null, $actor, 'domain.moved_in', $context);

            return $current->fresh();
        }, 3);
    }

    /** @return array{TenantSite,TenantSite,TenantSiteDomain} */
    private function pair(TenantSiteDomain $domain, int $destination, User $actor, bool $lock): array
    {
        abort_if($destination === $domain->tenant_site_id || $this->domains->isPlatformHost($domain->hostname), 422);
        $sites = TenantSite::query()->whereKey([$domain->tenant_site_id, $destination])->orderBy('id')
            ->when($lock, fn ($query) => $query->lockForUpdate())->get()->keyBy('id');
        $source = $sites->get($domain->tenant_site_id);
        $target = $sites->get($destination);
        abort_unless($source && $target && $source->tenant_id === $domain->tenant_id, 404);
        abort_unless($this->websites->publishingEnabled() && $this->websites->publicRenderingEnabled(), 423);
        foreach ($sites as $site) {
            abort_unless($this->owns($actor, $site->tenant_id, $lock), 403);
            abort_unless($this->domains->activationEnabledFor($site->tenant) && $this->websites->editorEnabledFor($site->tenant), 423);
            abort_if(app(ConnectedWebsiteService::class)->connected($site), 423);
        }
        if ($target->status !== 'published' || ! $target->public_enabled || ! $this->websites->publicPage($target->tenant, '')) {
            throw ValidationException::withMessages(['domain' => 'Publish the destination website before moving this domain.']);
        }
        if ($domain->status === 'active' && ! $this->websites->publicPage($source->tenant, '')) {
            throw ValidationException::withMessages(['domain' => 'Check that the original site is available at its included address first.']);
        }
        $current = TenantSiteDomain::query()->forTenantId($source->tenant_id)->where('tenant_site_id', $source->id)
            ->whereKey($domain->id)->when($lock, fn ($query) => $query->lockForUpdate())->firstOrFail();
        abort_unless($current->hostname === $domain->hostname && in_array($current->status, ['active', 'disabled', 'pending', 'verified'], true), 409);

        return [$source, $target, $current];
    }

    private function latest(TenantSiteDomain $domain): ?TenantSitePublishEvent
    {
        return TenantSitePublishEvent::query()->forTenantId($domain->tenant_id)->where('tenant_site_id', $domain->tenant_site_id)
            ->whereIn('event_type', ['domain.move_requested', 'domain.move_canceled', 'domain.moved_in', 'domain.moved_out'])
            ->where('context->domain_id', $domain->id)->latest('id')->first();
    }

    private function revision(TenantSiteDomain $domain, TenantSite $target): string
    {
        return hash('sha256', implode('|', [$domain->tenant_site_id, $domain->tenant_id, $domain->id, $domain->hostname,
            $domain->status, $domain->verification_token, $target->tenant_id, $target->id, $target->published_site_version_id]));
    }

    private function proof(TenantSitePublishEvent $event, TenantSiteDomain $domain): string
    {
        return hash_hmac('sha256', $event->id.'|'.$event->context['revision'], (string) $domain->verification_token);
    }
}
