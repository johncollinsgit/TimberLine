<?php

namespace App\Http\Controllers;

use App\Mail\WebsiteQuoteReplyMail;
use App\Models\FormSubmission;
use App\Models\Tenant;
use App\Models\TenantSite;
use App\Services\ManagedWebsite\ConnectedWebsiteService;
use App\Services\ManagedWebsite\WebsiteCatalogService;
use App\Services\ManagedWebsite\WebsiteInbox;
use App\Services\ManagedWebsite\WebsiteQuoteAttributionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;

class WebsiteQuoteController extends Controller
{
    public function index(Request $request, WebsiteQuoteAttributionService $attribution): View
    {
        $tenant = $this->tenant($request);
        $attribution->synchronize($tenant);
        $quotes = FormSubmission::query()
            ->forTenant($tenant)
            ->where('source', 'managed_website_quote')
            ->latest('submitted_at')
            ->paginate(30);

        $connected = app(ConnectedWebsiteService::class)->connected(TenantSite::query()->forTenant($tenant)->first());

        $canUseInbox = app(WebsiteInbox::class)->enabled($tenant);

        return view('managed-website.commerce.quotes', compact('quotes', 'tenant', 'connected', 'canUseInbox'));
    }

    public function reply(Request $request, FormSubmission $submission): RedirectResponse
    {
        $tenant = $this->tenant($request);
        abort_unless((int) $submission->tenant_id === (int) $tenant->id && $submission->source === 'managed_website_quote', 404);
        $site = TenantSite::query()->forTenant($tenant)->firstOrFail();
        app(WebsiteCatalogService::class)->assertEditor($site, $request->user());
        if (! app(ConnectedWebsiteService::class)->connected($site)) {
            abort_unless(app(WebsiteInbox::class)->enabled($tenant), 403);

            return redirect()->route('managed-website.inbox.index', ['tenant' => $tenant->slug, 'kind' => 'quote', 'submission' => $submission->id]);
        }
        abort_unless(filter_var($submission->submitter_email, FILTER_VALIDATE_EMAIL), 422);
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:190', 'not_regex:/[\r\n]/'],
            'reply' => ['required', 'string', 'max:5000'],
        ]);

        Mail::to($submission->submitter_email)->send(new WebsiteQuoteReplyMail($data['subject'], $data['reply']));
        $metadata = (array) ($submission->metadata ?? []);
        $metadata['quote_response'] = [
            'subject' => $data['subject'],
            'reply' => $data['reply'],
            'responded_at' => now()->toIso8601String(),
            'responded_by_user_id' => $request->user()?->id,
        ];
        $submission->forceFill(['status' => 'responded', 'metadata' => $metadata])->save();

        return back()->with('status', 'Quote response sent and recorded.');
    }

    private function tenant(Request $request): Tenant
    {
        $tenant = $request->attributes->get('current_tenant');
        abort_unless($tenant instanceof Tenant, 403);

        return $tenant;
    }
}
