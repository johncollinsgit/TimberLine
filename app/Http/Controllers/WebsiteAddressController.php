<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\TenantSite;
use App\Models\TenantSiteDomain;
use App\Services\ManagedWebsite\ManagedWebsiteDomainService;
use App\Services\ManagedWebsite\ManagedWebsiteService;
use App\Services\ManagedWebsite\WebsiteDomainMove;
use App\Services\ManagedWebsite\WebsiteIncludedAddress;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class WebsiteAddressController extends Controller
{
    public function __construct(
        private readonly WebsiteIncludedAddress $addresses,
        private readonly WebsiteDomainMove $moves,
        private readonly ManagedWebsiteDomainService $domains,
        private readonly ManagedWebsiteService $websites,
    ) {}

    public function availability(Request $request): JsonResponse
    {
        $site = $this->site($request);
        $fields = $request->validate(['address' => ['required', 'string', 'max:63']]);
        $label = strtolower(trim($fields['address']));

        return response()->json([
            'address' => $label,
            'available' => $this->addresses->available($label, $site),
            'url' => 'https://'.$this->addresses->hostname($label),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function rename(Request $request): RedirectResponse
    {
        $site = $this->site($request);
        $data = $request->validate([
            'address' => ['required', 'string', 'max:63'],
            'current_address' => ['required', 'string', 'max:253'],
        ]);
        $host = $this->addresses->rename($site, $request->user(), $data['address'], $data['current_address']);

        return $this->result($site, 'Your included address is '.$host.'.');
    }

    public function move(Request $request, TenantSiteDomain $domain): RedirectResponse
    {
        $site = $this->site($request, $domain);
        $data = $request->validate([
            'action' => ['required', 'in:start,complete,cancel'],
            'destination' => ['required_if:action,start', 'integer', 'min:1'],
            'move_id' => ['required_unless:action,start', 'integer', 'min:1'],
        ]);
        if ($data['action'] === 'start') {
            $this->moves->begin($domain, (int) $data['destination'], $request->user());

            return $this->result($site, 'Verify your domain to finish moving it.', $domain->id);
        }
        if ($data['action'] === 'cancel') {
            $this->moves->cancel($domain, (int) $data['move_id'], $request->user());

            return $this->result($site, 'Move canceled. Your addresses are unchanged.');
        }
        $moved = $this->moves->complete($domain, (int) $data['move_id'], $request->user());

        return $this->result($site, $domain->hostname.' now opens '.$moved->site->tenant->name.'.');
    }

    public function primary(Request $request): RedirectResponse
    {
        $site = $this->site($request);
        $id = $request->validate(['domain_id' => ['required', 'integer', 'min:0']])['domain_id'];
        DB::transaction(function () use ($site, $id, $request): void {
            $site = TenantSite::query()->forTenantId($site->tenant_id)->whereKey($site->id)->lockForUpdate()->firstOrFail();
            abort_unless($this->moves->owns($request->user(), $site->tenant_id, true), 403);
            abort_unless($this->websites->publishingEnabled() && $this->domains->activationEnabledFor($site->tenant), 423);
            $domain = $id ? $site->domains()->forTenantId($site->tenant_id)->whereKey($id)->where('status', 'active')->lockForUpdate()->firstOrFail() : null;
            $site->domains()->where('is_primary', true)->update(['is_primary' => false]);
            $domain?->forceFill(['is_primary' => true])->save();
            $this->websites->recordEvent($site, null, $request->user(), 'domain.primary_changed', ['domain_id' => $domain?->id]);
        });

        return $this->result($site, 'Primary address updated.');
    }

    private function site(Request $request, ?TenantSiteDomain $domain = null): TenantSite
    {
        $tenant = $request->attributes->get('current_tenant');
        abort_unless($tenant instanceof Tenant && $this->moves->owns($request->user(), $tenant->id), 403);
        abort_unless($this->websites->editorEnabledFor($tenant), 423);
        $site = TenantSite::query()->forTenant($tenant)->firstOrFail();
        if ($domain) {
            abort_unless($domain->tenant_id === $tenant->id && $domain->tenant_site_id === $site->id, 404);
            abort_unless($this->domains->enabledFor($tenant), 423);
        }

        return $site;
    }

    private function result(TenantSite $site, string $message, int $domain = 0): RedirectResponse
    {
        return redirect()->to(route('managed-website.index', ['tenant' => $site->tenant_id]).'#website-domains')
            ->with('domain_wizard_id', $domain ?: 'addresses')->with('status', $message);
    }
}
