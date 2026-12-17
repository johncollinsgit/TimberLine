<?php

namespace App\Http\Controllers;

use App\Models\MarketingProfile;
use App\Models\Tenant;
use App\Models\TenantSite;
use App\Models\WebsiteCustomer;
use App\Services\ManagedWebsite\WebsiteCatalogService;
use App\Services\ManagedWebsite\WebsiteInbox;
use App\Services\ManagedWebsite\WebsiteShippingAccessService;
use App\Services\Marketing\CustomerCommerceLinkService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WebsiteInboxController extends Controller
{
    private function site(Request $request, bool $writing = false): TenantSite
    {
        $tenant = $request->attributes->get('current_tenant');
        abort_unless($tenant instanceof Tenant, 403);
        if ($request->routeIs('managed-website.inbox.*')) {
            abort_unless(app(WebsiteInbox::class)->enabled($tenant), 403);
        }
        $site = TenantSite::query()->forTenant($tenant)->firstOrFail();
        if ($writing) {
            app(WebsiteCatalogService::class)->assertEditor($site, $request->user());
        }

        return $site;
    }

    public function index(Request $request, WebsiteInbox $inbox): View
    {
        $site = $this->site($request);
        $filters = $request->validate(['q' => 'nullable|string|max:150', 'kind' => 'nullable|in:all,inquiry,quote,order',
            'submission' => 'nullable|integer|min:1', 'customer' => 'nullable|integer|min:1', 'view' => 'nullable|in:all,mine,unread,unassigned']);
        $canViewOrders = app(WebsiteShippingAccessService::class)->canManage($site->tenant, $request->user());
        $members = $inbox->staff($site, false)->get(['users.id', 'users.name']);
        $contact = null;
        if (isset($filters['customer'])) {
            abort_unless(app(\App\Services\ManagedWebsite\StoreReadiness::class)->isStore($site->tenant)
                && app(\App\Services\Tenancy\TenantModuleAccessResolver::class)->canAccess($site->tenant_id, 'customers')
                && $request->user()->canAccessMarketing(), 403);
            $contact = MarketingProfile::query()->forTenantId($site->tenant_id)
                ->whereNull('merged_into_profile_id')->findOrFail($filters['customer']);
        }

        return view('managed-website.inbox', compact('site', 'filters', 'members', 'canViewOrders') + [
            'contact' => $contact,
            'items' => $inbox->items($site, $request->user(), $filters, $contact),
            'canReply' => $inbox->ready($site),
            'canReview' => $inbox->canReview($site, $request->user()),
            'canEdit' => app(\App\Services\ManagedWebsite\ManagedWebsiteService::class)->editorEnabledFor($site->tenant),
            'connected' => app(\App\Services\ManagedWebsite\ConnectedWebsiteService::class)->connected($site),
        ]);
    }

    public function update(Request $request, string $source, int $id, WebsiteInbox $inbox): RedirectResponse
    {
        $data = $request->validate(['read' => 'sometimes|boolean', 'assigned_to' => 'sometimes|nullable|integer|min:1']);
        abort_if(empty($data), 422);
        $inbox->update($this->site($request, true), $request->user(), $source, $id, $data);

        return back()->with('status', 'Inbox updated.');
    }

    public function reply(Request $request, int $submission, WebsiteInbox $inbox): RedirectResponse
    {
        $site = $this->site($request, true);
        $request->merge(['reply_target' => $site->id.'-'.$submission]);
        $data = $request->validate(['subject' => ['required', 'string', 'max:190', 'not_regex:/[\r\n]/'],
            'reply' => 'required|string|max:5000', 'attempt' => 'required|uuid', 'confirmed' => 'accepted']);
        $inbox->reply($site, $request->user(), $submission, $data);

        return back()->with('status', 'Reply accepted by the email service.');
    }

    public function review(Request $request, int $submission, WebsiteInbox $inbox): RedirectResponse
    {
        $site = $this->site($request, true);
        $data = $request->validate(['attempt' => 'required|uuid', 'outcome' => 'required|in:accepted,confirmed_not_accepted',
            'evidence' => 'required|string|min:10|max:500', 'confirmed' => 'accepted']);
        $inbox->review($site, $request->user(), $submission, $data);

        return back()->with('status', 'Delivery review saved. No email was sent.');
    }

    public function link(Request $request, WebsiteCustomer $customer, CustomerCommerceLinkService $links): RedirectResponse
    {
        $site = $this->site($request, true);
        abort_unless($customer->tenant_id === $site->tenant_id, 404);
        abort_unless($links->canLink($request->user(), $site->tenant_id), 403);
        $data = $request->validate(['profile_id' => 'required|integer|min:1', 'reason' => 'required|string|min:8|max:1000', 'confirmed' => 'accepted']);
        $profile = MarketingProfile::query()->forTenantId($site->tenant_id)->whereNull('merged_into_profile_id')->findOrFail($data['profile_id']);
        $links->link($request->user(), $site->tenant_id, $profile, 'website_customer', (string) $customer->id, $data['reason']);

        return back()->with('status', 'Customer history linked. Message permissions are unchanged.');
    }
}
