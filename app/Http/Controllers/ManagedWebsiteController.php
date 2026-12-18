<?php

namespace App\Http\Controllers;

use App\Models\FormSubmission;
use App\Models\Tenant;
use App\Models\TenantForm;
use App\Models\TenantSite;
use App\Models\TenantSiteDomain;
use App\Models\TenantSiteMedia;
use App\Models\TenantSitePage;
use App\Models\TenantSitePageVersion;
use App\Models\TenantSiteVersion;
use App\Models\WebsiteProduct;
use App\Services\ManagedWebsite\ManagedWebsiteAccessService;
use App\Services\ManagedWebsite\ManagedWebsiteDomainService;
use App\Services\ManagedWebsite\ManagedWebsiteService;
use App\Services\ManagedWebsite\WebsiteCommerceService;
use App\Services\ManagedWebsite\WebsitePageAddresses;
use App\Services\ManagedWebsite\WebsitePilotService;
use App\Services\ManagedWebsite\WebsiteRetailPublicationPilot;
use App\Services\ManagedWebsite\WebsiteStarterCatalog;
use App\Services\ManagedWebsite\WebsiteThemeLibrary;
use App\Services\Mobile\TenantMobileSupportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ManagedWebsiteController extends Controller
{
    public function index(Request $request, ManagedWebsiteService $websites, ManagedWebsiteDomainService $domains, WebsitePilotService $pilot, ManagedWebsiteAccessService $access): View
    {
        $tenant = $this->tenant($request);
        $site = TenantSite::query()->forTenant($tenant)->with(['pages.draftVersion', 'pages.publishedVersion', 'draftSiteVersion', 'publishedSiteVersion', 'domains', 'setup'])->first();
        $setup = $site?->setup;
        $checklist = $pilot->checklist($site, $setup);
        $policy = app(\App\Services\ManagedWebsite\ManagedWebsiteSelfServicePolicy::class);
        $presentation = app(\App\Services\ManagedWebsite\WebsiteStorefrontPresentation::class);
        $library = app(WebsiteThemeLibrary::class);
        $moves = app(\App\Services\ManagedWebsite\WebsiteDomainMove::class);
        $canEditAddress = $site && $websites->editorEnabledFor($tenant)
            && $moves->owns($request->user(), (int) $tenant->id)
            && ! app(\App\Services\ManagedWebsite\ConnectedWebsiteService::class)->connected($site);
        $customDomains = $site?->domains->whereIn('status', ['active', 'pending', 'verified', 'disabled']) ?? collect();
        $destinations = $canEditAddress && $customDomains->isNotEmpty() ? $moves->destinations($request->user(), $site) : collect();
        $retailPublicationPilot = app(WebsiteRetailPublicationPilot::class)->allows($tenant, $site);

        return view('managed-website.index', [
            'tenant' => $tenant,
            'site' => $site,
            'pages' => $site?->pages ?? collect(),
            'templates' => $this->templates(),
            'savedDesigns' => $site ? $library->saved($site)->get() : collect(),
            'designRevision' => $site ? $library->revision($site) : null,
            'addressLinks' => $site ? WebsitePageAddresses::links($site, $request) : [],
            'isEditorEnabled' => $websites->editorEnabledFor($tenant),
            'canViewDrafts' => $websites->draftViewingEnabledFor($tenant),
            'canPublishSite' => $websites->publishingEnabled() && $access->canPublish($tenant, $request->user())
                && (! $policy->registered($tenant) || $policy->eligible($tenant)),
            'trial' => $policy->trial($tenant),
            'isPublishingEnabled' => $websites->publishingEnabled(),
            'isPublicRenderEnabled' => $websites->publicRenderingEnabled(),
            'publishedHomeAvailable' => $site?->status === 'published' && $site->public_enabled
                && $websites->publicPage($tenant, '') !== null,
            'shippingRollout' => $site && app(\App\Services\ManagedWebsite\WebsiteCommerceShippingService::class)->rolloutEnabledFor($tenant),
            'isSelfServiceWebsite' => app(\App\Services\ManagedWebsite\ManagedWebsiteSelfServicePolicy::class)->eligible($tenant),
            'retailPublicationPilot' => $retailPublicationPilot,
            'themes' => $websites->themes($tenant),
            'recommendedThemeKey' => $retailPublicationPilot ? WebsiteRetailPublicationPilot::THEME : app(WebsiteStarterCatalog::class)->recommendedKey($tenant),
            'domainsEnabled' => $domains->enabledFor($tenant),
            'canEditAddress' => $canEditAddress,
            'moveTargets' => $destinations,
            'domainMoves' => $destinations->isNotEmpty()
                ? $customDomains->mapWithKeys(fn (TenantSiteDomain $domain) => [$domain->id => $moves->pending($domain, $request->user())])
                : collect(),
            'automaticDomains' => app(\App\Services\ManagedWebsite\ManagedWebsiteSelfServicePolicy::class)->eligible($tenant)
                && app(\App\Services\ManagedWebsite\CloudflareWebsiteDomains::class)->ready(),
            'domainTarget' => $domains->connectionTarget(),
            'domainConnectionRecords' => $customDomains->whereIn('status', ['pending', 'verified'])
                ->mapWithKeys(fn (TenantSiteDomain $domain): array => [$domain->id => $domains->connectionRecords($domain)]),
            'publicUrl' => $site ? $domains->publicUrl($site) : null,
            'platformUrl' => $site ? $domains->platformUrl($site) : null,
            'setup' => $setup,
            'checklist' => $checklist,
            'nextChecklistItem' => collect($checklist)->firstWhere('complete', false),
            'storefront' => $site ? $presentation->capabilities($site, $request, true) : [],
            'retailCards' => $site ? $presentation->cards($site, true) : [],
            'retailGuide' => $site ? $presentation->guide($site, $request) : null,
            'previewShopUrl' => $site ? route('managed-website.preview.shop', ['tenant' => $tenant->slug]) : null,
            'canPublish' => $access->canPublish($tenant, $request->user()),
        ]);
    }

    public function saveSetup(Request $request, ManagedWebsiteService $websites, WebsitePilotService $pilot, WebsiteCommerceService $commerce): RedirectResponse|JsonResponse
    {
        $tenant = $this->tenant($request);
        $this->requireEditor($tenant, $websites);
        $data = $request->validate([
            'theme_key' => ['required', 'string', 'max:80'],
            'new_site' => ['sometimes', 'accepted'],
            'site_version' => [Rule::requiredIf(fn (): bool => ! $request->boolean('new_site') && TenantSite::query()->forTenant($tenant)->exists()), 'nullable', 'integer', 'min:1'],
            'contact_name' => ['nullable', 'string', 'max:190'],
            'contact_email' => ['nullable', 'email:rfc,dns', 'max:190'],
            'contact_phone' => ['nullable', 'string', 'max:80'],
            'hours' => ['nullable', 'string', 'max:500'],
            'service_area' => ['nullable', 'string', 'max:500'],
            'service_title' => ['nullable', 'string', 'max:190'],
            'service_description' => ['nullable', 'string', 'max:8000'],
        ]);
        abort_if(app(\App\Services\ManagedWebsite\ManagedWebsiteSelfServicePolicy::class)->unpaidTrial($tenant)
            && filled($data['service_title'] ?? null), 423, 'Activate a plan before adding catalog offerings.');
        DB::transaction(function () use ($tenant, $request, $data, $websites, $pilot, $commerce): void {
            Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $existing = TenantSite::query()->forTenant($tenant)->lockForUpdate()->first();
            if (filled($data['service_title'] ?? null) && app(WebsiteRetailPublicationPilot::class)->allows($tenant, $existing)) {
                throw ValidationException::withMessages(['service_title' => 'Add products from your catalog.']);
            }
            abort_if(($existing && (! isset($data['site_version']) || isset($data['new_site']))) || (! $existing && isset($data['site_version'])),
                409, 'This website changed in another tab. Reopen it before saving.');
            $allowed = collect($websites->themes($tenant))->pluck('key')->all();
            $currentKey = (string) data_get($existing?->settings, 'theme_key', 'custom');
            if (! in_array($data['theme_key'], [...$allowed, ...($existing ? [$currentKey] : [])], true)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['theme_key' => 'Choose one of the available designs.']);
            }
            $site = $existing ?? $websites->createSite($tenant, $request->user());
            if (! $existing) {
                $websites->applyTheme($site, (string) $data['theme_key'], $request->user(), $data['contact_name'] ?? null);
            }
            // Reopening setup edits details only. Design replacement is explicit.
            $pilot->saveSetup($tenant, $site, $data, $request->user());
            if (filled($data['service_title'] ?? null)) {
                $commerce->saveProduct($site, [
                    'title' => $data['service_title'], 'description' => $data['service_description'] ?? '', 'product_type' => 'quote',
                    'status' => 'active', 'price' => '0', 'track_inventory' => false, 'is_available' => true,
                ]);
            }
        });

        $request->session()->flash('status', 'Website details saved.');

        return $request->expectsJson()
            ? response()->json(['location' => route('managed-website.index', ['tenant_id' => $tenant->id])])
            : redirect()->route('managed-website.index');
    }

    public function leads(Request $request): View
    {
        $tenant = $this->tenant($request);
        $submissions = FormSubmission::query()
            ->forTenant($tenant)
            ->whereIn('source', ['managed_website', 'managed_website_quote'])
            ->with('form')
            ->latest('submitted_at')
            ->paginate(30);

        return view('managed-website.leads', compact('tenant', 'submissions'));
    }

    public function markMobilePreviewed(Request $request, ManagedWebsiteService $websites, WebsitePilotService $pilot): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $this->requireEditor($tenant, $websites);
        $data = $request->validate(['reviewed' => 'accepted', 'preview_token' => 'required|string|size:64']);
        DB::transaction(function () use ($tenant, $request, $pilot, $data): void {
            $site = TenantSite::query()->forTenant($tenant)->lockForUpdate()->firstOrFail();
            $home = $site->pages()->where('tenant_id', $tenant->id)->where('slug', '/')->firstOrFail();
            if (! hash_equals($this->mobileReviewToken($request, $site, $home), $data['preview_token'])) {
                throw ValidationException::withMessages(['preview_token' => 'Reopen the mobile preview to review the latest draft.']);
            }
            $pilot->markMobilePreviewed($tenant, $request->user());
        });

        return back()->with('status', 'Mobile preview marked as checked.');
    }

    private function mobileReviewToken(Request $request, TenantSite $site, TenantSitePage $home): string
    {
        return hash_hmac('sha256', implode('|', [
            'mobile-review', $request->session()->getId(), $request->user()->id, $site->tenant_id,
            $site->id, $site->draft_site_version_id, $home->id, $home->draft_version_id,
        ]), config('app.key'));
    }

    public function editor(Request $request, TenantSitePage $page, ManagedWebsiteService $websites): View
    {
        $tenant = $this->tenant($request);
        $this->requireEditor($tenant, $websites);
        abort_unless((int) $page->tenant_id === (int) $tenant->id, 404);
        $site = TenantSite::query()->forTenant($tenant)->with(['pages.draftVersion', 'pages.publishedVersion', 'draftSiteVersion', 'publishedSiteVersion'])->findOrFail($page->tenant_site_id);

        return view('managed-website.editor', compact('tenant', 'site', 'page') + [
            'pages' => $site->pages->reject(fn ($item) => WebsitePageAddresses::hidden($site, $item)),
            'theme' => $websites->siteVersion($site, true),
            'isPublishingEnabled' => $websites->publishingEnabled(),
            'canPublishSite' => $websites->publishingEnabled()
                && app(ManagedWebsiteAccessService::class)->canPublish($tenant, $request->user())
                && (! app(\App\Services\ManagedWebsite\ManagedWebsiteSelfServicePolicy::class)->registered($tenant)
                    || app(\App\Services\ManagedWebsite\ManagedWebsiteSelfServicePolicy::class)->eligible($tenant)),
            'trial' => app(\App\Services\ManagedWebsite\ManagedWebsiteSelfServicePolicy::class)->trial($tenant),
            'relatedPhotos' => app(WebsiteStarterCatalog::class)->photos($tenant),
            'retailShopAvailable' => WebsiteProduct::query()->forTenant($tenant)->where('tenant_site_id', $site->id)->whereIn('status', ['draft', 'active'])->exists(),
        ]);
    }

    public function saveTheme(Request $request, ManagedWebsiteService $websites): JsonResponse
    {
        $tenant = $this->tenant($request);
        $this->requireEditor($tenant, $websites);
        $site = TenantSite::query()->forTenant($tenant)->firstOrFail();
        $data = $request->validate([
            'current_version_id' => ['required', 'integer', 'min:1'],
            'settings' => ['required', 'array'],
            'navigation' => ['required', 'array', 'max:10'],
            'seo' => ['nullable', 'array'],
        ]);
        $version = DB::transaction(function () use ($site, $data, $request, $websites): TenantSiteVersion {
            $site = TenantSite::query()->whereKey($site->id)->where('tenant_id', $site->tenant_id)->lockForUpdate()->firstOrFail();
            abort_unless((int) $site->draft_site_version_id === (int) $data['current_version_id'], 409, 'Website settings changed. Copy your changes, then reload to review them.');

            return $websites->saveSiteDraft($site, $data, $request->user());
        });

        return response()->json(['id' => $version->id, 'saved_at' => $version->created_at->toIso8601String(), 'version_number' => $version->version_number, 'settings' => $version->settings, 'navigation' => $version->navigation]);
    }

    public function preview(Request $request, TenantSitePage $page, ManagedWebsiteService $websites)
    {
        return $this->draftPreviewResponse($request, $page, $websites, false);
    }

    public function previewSite(Request $request, TenantSitePage $page, ManagedWebsiteService $websites)
    {
        return $this->draftPreviewResponse($request, $page, $websites, true);
    }

    protected function draftPreviewResponse(Request $request, TenantSitePage $page, ManagedWebsiteService $websites, bool $interactive)
    {
        $tenant = $this->tenant($request);
        abort_unless($websites->draftViewingEnabledFor($tenant), 423, 'Private preview is not available for this workspace.');
        abort_unless((int) $page->tenant_id === (int) $tenant->id, 404);
        $site = TenantSite::query()->forTenant($tenant)->with(['draftSiteVersion', 'pages'])->findOrFail($page->tenant_site_id);
        $payload = $websites->draftPage($site, $page);
        abort_unless($payload !== null, 404);

        $previewMode = ! $interactive && $request->boolean('overview')
            ? 'thumbnail'
            : ($interactive ? 'site' : 'editor');
        $mobileReviewToken = null;
        if (! $interactive && $request->boolean('mobile_review')) {
            $this->requireEditor($tenant, $websites);
            abort_unless($page->slug === '/' && $site->setup
                && ! app(\App\Services\ManagedWebsite\ManagedWebsiteSelfServicePolicy::class)->registered($tenant), 404);
            $previewMode = 'mobile';
            $mobileReviewToken = $this->mobileReviewToken($request, $site, $page);
        }

        $response = response()
            ->view('managed-website.public', $payload + [
                'tenant' => $tenant,
                'previewMode' => $previewMode,
                'mobileReviewToken' => $mobileReviewToken,
                'previewLinks' => $this->draftPreviewLinks($site),
                'storefront' => app(\App\Services\ManagedWebsite\WebsiteStorefrontPresentation::class)->capabilities($site, $request, true),
                'retailCards' => app(\App\Services\ManagedWebsite\WebsiteStorefrontPresentation::class)->cards($site, true),
                'editorUrl' => $websites->editorEnabledFor($tenant)
                    ? route('managed-website.editor', ['page' => $page])
                    : route('managed-website.index', ['tenant' => $tenant->slug]),
                'previewBackLabel' => $websites->editorEnabledFor($tenant) ? 'Back to editor' : 'Back to Website',
            ])
            ->header('Cache-Control', 'no-store, private')
            ->header('Referrer-Policy', 'same-origin');

        return $interactive
            ? $response->header('Content-Security-Policy', "frame-ancestors 'none'")->header('X-Frame-Options', 'DENY')
            : $response->header('Content-Security-Policy', "frame-ancestors 'self'")->header('X-Frame-Options', 'SAMEORIGIN');
    }

    public function thumbnailSource(TenantSiteVersion $siteVersion, TenantSitePageVersion $pageVersion)
    {
        abort_unless((int) $siteVersion->tenant_id === (int) $pageVersion->tenant_id && (int) $siteVersion->tenant_site_id === (int) $pageVersion->tenant_site_id, 404);
        $site = TenantSite::query()->findOrFail($siteVersion->tenant_site_id);
        $page = TenantSitePage::query()->findOrFail($pageVersion->tenant_site_page_id);
        abort_unless((int) $site->draft_site_version_id === (int) $siteVersion->id && (int) $page->draft_version_id === (int) $pageVersion->id, 404);

        return response()
            ->view('managed-website.public', [
                'tenant' => Tenant::query()->findOrFail($site->tenant_id),
                'site' => $site,
                'page' => $page,
                'version' => $pageVersion,
                'theme' => $siteVersion,
                'isDraftPreview' => true,
                'previewMode' => 'thumbnail',
            ])
            ->header('Cache-Control', 'no-store, private')
            ->header('Content-Security-Policy', "frame-ancestors 'none'")
            ->header('X-Frame-Options', 'DENY')
            ->header('Referrer-Policy', 'no-referrer');
    }

    public function showThumbnail(Request $request, TenantSiteVersion $siteVersion)
    {
        $tenant = $this->tenant($request);
        abort_unless((int) $siteVersion->tenant_id === (int) $tenant->id && filled($siteVersion->thumbnail_path), 404);
        abort_unless(Storage::disk('local')->exists((string) $siteVersion->thumbnail_path), 404);

        return Storage::disk('local')->response((string) $siteVersion->thumbnail_path, 'website-draft.png', ['Content-Type' => 'image/png', 'Cache-Control' => 'private, no-store']);
    }

    public function media(Request $request, ManagedWebsiteService $websites): JsonResponse
    {
        $tenant = $this->tenant($request);
        $this->requireEditor($tenant, $websites);
        $site = TenantSite::query()->forTenant($tenant)->firstOrFail();
        $media = $site->media()->latest()->get()->map(fn (TenantSiteMedia $item): array => $this->mediaPayload($item));

        return response()->json(['media' => $media]);
    }

    public function storeMedia(Request $request, ManagedWebsiteService $websites): JsonResponse
    {
        $tenant = $this->tenant($request);
        $this->requireEditor($tenant, $websites);
        $site = TenantSite::query()->forTenant($tenant)->firstOrFail();
        $maxKilobytes = max(1024, (int) ceil(((int) config('managed_website.media_max_bytes', 10485760)) / 1024));
        $data = $request->validate([
            'image' => \App\Services\ManagedWebsite\WebsiteCatalogRules::photoRules($maxKilobytes),
            'alt_text' => ['nullable', 'string', 'max:500'],
        ]);
        $file = $data['image'];
        $storedPath = null;
        try {
            return DB::transaction(function () use ($site, $tenant, $request, $websites, $file, $data, &$storedPath): JsonResponse {
                return $websites->withDraftWriteLock($site, function () use ($site, $tenant, $request, $websites, $file, $data, &$storedPath): JsonResponse {
                    $websites->assertTrialMediaCapacity($site, (int) $file->getSize());
                    abort_if(app(\App\Services\ManagedWebsite\ManagedWebsiteSelfServicePolicy::class)->unpaidTrial($tenant)
                        && config('filesystems.disks.local.driver') !== 'local', 503, 'Private trial storage is unavailable.');
                    $storedPath = 'tenant-site-media/'.$tenant->id.'/'.Str::uuid().'.'.strtolower($file->extension() ?: 'bin');
                    abort_unless(Storage::disk('local')->put($storedPath, file_get_contents($file->getRealPath())), 500, 'The image could not be stored. Try again.');
                    $media = TenantSiteMedia::query()->create([
                        'tenant_id' => $tenant->id, 'tenant_site_id' => $site->id, 'uploaded_by_user_id' => $request->user()?->id,
                        'storage_disk' => 'local', 'storage_path' => $storedPath, 'file_name' => basename($file->getClientOriginalName()),
                        'mime_type' => $file->getMimeType(), 'file_size' => $file->getSize(), 'checksum' => hash_file('sha256', $file->getRealPath()),
                        'kind' => 'image', 'source' => 'upload', 'alt_text' => strip_tags((string) ($data['alt_text'] ?? '')),
                    ]);
                    $websites->recordEvent($site, null, $request->user(), 'site.media_uploaded', ['media_id' => $media->id]);

                    return response()->json(['media' => $this->mediaPayload($media)], 201);
                });
            });
        } catch (\Throwable $exception) {
            if ($storedPath !== null) {
                Storage::disk('local')->delete($storedPath);
            }
            throw $exception;
        }
    }

    public function showMedia(Request $request, TenantSiteMedia $media, ManagedWebsiteService $websites)
    {
        $tenant = $request->attributes->get('current_tenant') ?? $request->attributes->get('host_tenant');
        $site = TenantSite::query()->forTenantId($media->tenant_id)->findOrFail($media->tenant_site_id);
        $member = $request->getHost() === config('tenancy.domains.canonical.landlord_host')
            && $request->user()?->is_active && $websites->draftViewingEnabledFor($site->tenant)
            && $request->user()->tenants()->whereKey($site->tenant_id)->wherePivot('membership_active', true)
                ->wherePivotIn('role', ['admin', 'owner', 'tenant_owner', 'manager', 'marketing_manager'])->exists();
        $public = $tenant instanceof Tenant && (int) $tenant->id === (int) $media->tenant_id
            && $site->public_enabled && $site->status === 'published' && $websites->publicRenderingEnabled()
            && $websites->publicHostAllowed($site, $request->getHost())
            && app(\App\Services\ManagedWebsite\ManagedWebsiteSelfServicePolicy::class)->publicAccessAllowed($site->tenant)
            && app(\App\Services\ManagedWebsite\WebsiteMediaUrls::class)->publishedPageReferences($site, $media);
        abort_unless($member || $public, 404);
        abort_unless(Storage::disk($media->storage_disk)->exists($media->storage_path), 404);

        return Storage::disk($media->storage_disk)->response($media->storage_path, $media->file_name, [
            'Content-Type' => $media->mime_type, 'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => $public ? 'public, max-age=86400' : 'private, no-store',
        ]);
    }

    public function saveEditor(Request $request, TenantSitePage $page, ManagedWebsiteService $websites): JsonResponse
    {
        $tenant = $this->tenant($request);
        $this->requireEditor($tenant, $websites);
        abort_unless((int) $page->tenant_id === (int) $tenant->id, 404);
        $site = TenantSite::query()->forTenant($tenant)->findOrFail($page->tenant_site_id);
        $data = $request->validate(['current_version_id' => ['required', 'integer', 'min:1'], 'title' => ['required', 'string', 'max:190'], 'blocks' => ['required', 'array', 'max:40'], 'seo' => ['nullable', 'array']]);
        $version = DB::transaction(function () use ($site, $page, $data, $request, $websites): TenantSitePageVersion {
            $site = TenantSite::query()->whereKey($site->id)->where('tenant_id', $site->tenant_id)->lockForUpdate()->firstOrFail();
            $page = TenantSitePage::query()->whereKey($page->id)->where('tenant_id', $site->tenant_id)->where('tenant_site_id', $site->id)->lockForUpdate()->firstOrFail();
            abort_unless((int) $page->draft_version_id === (int) $data['current_version_id'], 409, 'This page changed. Copy your changes, then reload to review them.');

            return $websites->saveDraft($site, $page, $data, $request->user());
        });

        return response()->json(['id' => $version->id, 'saved_at' => $version->created_at->toIso8601String(), 'version_number' => $version->version_number, 'blocks' => $version->blocks]);
    }

    public function applyTheme(Request $request, ManagedWebsiteService $websites): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $this->requireEditor($tenant, $websites);
        $site = TenantSite::query()->forTenant($tenant)->firstOrFail();
        $data = $request->validate([
            'theme_key' => ['required', 'string', Rule::in(collect($websites->themes($tenant))->pluck('key')->all())],
            'replace_confirmed' => ['accepted'],
            'revision' => ['sometimes', 'string', 'size:64'],
        ]);
        DB::transaction(function () use ($site, $websites, $data, $request): void {
            $site = TenantSite::query()->whereKey($site->id)->where('tenant_id', $site->tenant_id)->lockForUpdate()->firstOrFail();
            $library = app(WebsiteThemeLibrary::class);
            abort_if(isset($data['revision']) && ! hash_equals($library->revision($site), $data['revision']), 409, 'Your draft changed. Reload Website to review it.');
            $library->store($site, $request->user(), $library->snapshot($site), 'Before design change · '.now()->format('M j, H:i'));
            $websites->applyTheme($site, (string) $data['theme_key'], $request->user(), $site->setup?->contact_name);
        });

        return back()->with('status', 'Theme applied as a draft. Review it in the editor before publishing.');
    }

    public function requestDomain(Request $request, ManagedWebsiteService $websites, ManagedWebsiteDomainService $domains): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $this->requireEditor($tenant, $websites);
        abort_unless($domains->enabledFor($tenant), 423, 'Custom domains are not enabled for this website yet.');
        $site = TenantSite::query()->forTenant($tenant)->firstOrFail();
        $data = $request->validate(['domain' => ['required', 'string', 'max:300'], 'assistance' => ['nullable', 'boolean']]);
        $domain = $domains->request($site, (string) $data['domain'], $request->user());

        if ($request->boolean('assistance')) {
            app(TenantMobileSupportService::class)->create($tenant, $request->user(), [
                'subject' => 'Connect website domain: '.$domain->hostname,
                'category' => 'help',
                'priority' => 'normal',
                'body' => 'Please help connect '.$domain->hostname.' to this workspace website. The existing Everbranch address is '.$domains->platformUrl($site).'. Do not change email records or request registrar passwords.',
                'source_type' => 'website_domain_assistance',
                'dedupe_key' => 'website-domain:'.$tenant->id.':'.$site->id.':'.$domain->hostname,
                'metadata' => ['tenant_site_id' => $site->id, 'domain_id' => $domain->id, 'hostname' => $domain->hostname],
            ]);

            return back()->with('status', 'Domain help requested. Follow its progress in Help; your Everbranch address remains available.')->with('domain_wizard_id', $domain->id);
        }

        return back()->with('status', 'Domain saved. Add the records shown below in one DNS visit, then check the connection.')->with('domain_wizard_id', $domain->id);
    }

    public function verifyDomain(Request $request, TenantSiteDomain $domain, ManagedWebsiteService $websites, ManagedWebsiteDomainService $domains): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $this->requireEditor($tenant, $websites);
        abort_unless((int) $domain->tenant_id === (int) $tenant->id, 404);
        abort_unless($domains->enabledFor($tenant), 423, 'Custom domains are not enabled for this website yet.');
        $domain = $domains->verify($domain, $request->user());

        return back()->with('status', $domain->status === 'verified' ? ($domain->last_error ?: 'Ownership and security are ready. Activate the domain when your website is published.') : 'The verification record is not visible yet. Check the record name and try again shortly.')->with('domain_wizard_id', $domain->id);
    }

    public function domainStatus(Request $request, TenantSiteDomain $domain, ManagedWebsiteService $websites, ManagedWebsiteDomainService $domains): JsonResponse
    {
        $tenant = $this->tenant($request);
        $this->requireEditor($tenant, $websites);
        abort_unless((int) $domain->tenant_id === (int) $tenant->id, 404);
        abort_unless($domains->enabledFor($tenant), 423);

        return response()->json([
            'status' => $domain->status,
            'message' => $domain->status === 'active' ? 'Connected. Your website is live at this domain.' : ($domain->last_error ?: 'Checking DNS and the security certificate.'),
            'checked_at' => $domain->verification_checked_at?->toIso8601String(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function activateDomain(Request $request, TenantSiteDomain $domain, ManagedWebsiteService $websites, ManagedWebsiteDomainService $domains): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $this->requireEditor($tenant, $websites);
        abort_unless((int) $domain->tenant_id === (int) $tenant->id, 404);
        $domains->activate($domain, $request->user());

        return back()->with('status', $domain->hostname.' is now the live website address.')->with('domain_wizard_id', $domain->id);
    }

    public function deactivateDomain(Request $request, TenantSiteDomain $domain, ManagedWebsiteService $websites, ManagedWebsiteDomainService $domains): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $this->requireEditor($tenant, $websites);
        abort_unless((int) $domain->tenant_id === (int) $tenant->id, 404);
        $domains->deactivate($domain, $request->user());

        return back()->with('status', 'Custom domain disabled. The last published Everbranch subdomain remains unchanged.');
    }

    public function cancelDomain(Request $request, TenantSiteDomain $domain, ManagedWebsiteService $websites, ManagedWebsiteDomainService $domains): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $this->requireEditor($tenant, $websites);
        abort_unless((int) $domain->tenant_id === (int) $tenant->id, 404);
        abort_unless($domains->enabledFor($tenant), 423, 'Custom domains are not enabled for this website yet.');
        $domains->cancel($domain, $request->user());

        return back()->with('status', 'Domain setup removed. Enter the address you want to connect.');
    }

    public function create(Request $request, ManagedWebsiteService $websites): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $this->requireEditor($tenant, $websites);
        $websites->createSite($tenant, $request->user());

        return redirect()->route('managed-website.index')->with('status', 'Website draft created. Nothing is public until you publish.');
    }

    public function storePage(Request $request, ManagedWebsiteService $websites): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $this->requireEditor($tenant, $websites);
        $site = TenantSite::query()->forTenant($tenant)->firstOrFail();
        $data = $request->validate([
            'title' => ['required', 'string', 'max:190'],
            'slug' => ['required', 'string', 'max:160', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'page_type' => ['required', 'in:landing,services,about,contact,faq'],
        ]);
        $websites->withDraftWriteLock($site, function () use ($site, $tenant, $data, $request, $websites): void {
            $websites->assertTrialPageCapacity($site, 1);
            WebsitePageAddresses::assertFree($site, $data['slug']);
            $page = TenantSitePage::query()->create([
                'tenant_id' => $tenant->id, 'tenant_site_id' => $site->id, 'slug' => $data['slug'],
                'page_type' => $data['page_type'], 'title' => $data['title'], 'is_navigation_visible' => true,
            ]);
            $blocks = $this->templateBlocks($data['page_type'], $data['title']);
            $photo = app(WebsiteStarterCatalog::class)->photos($tenant)[0];
            $blocks[0] += ['image_url' => $photo['url'], 'image_alt' => $photo['alt_text']];
            $websites->saveDraft($site, $page, ['title' => $data['title'], 'blocks' => $blocks], $request->user());
        });

        return back()->with('status', 'Page draft added.');
    }

    public function destroyPage(Request $request, TenantSitePage $page, ManagedWebsiteService $websites): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $this->requireEditor($tenant, $websites);
        abort_unless((int) $page->tenant_id === (int) $tenant->id, 404);
        abort_if($page->slug === '/', 422, 'The Home page cannot be deleted.');
        $site = TenantSite::query()->forTenant($tenant)->findOrFail($page->tenant_site_id);
        $data = $request->validate(['site_version' => 'required|integer|min:1']);
        app(WebsitePageAddresses::class)->change($site, $page, $request->user(), null, true, (int) $data['site_version']);

        return back()->with('status', 'Page removed from your private draft. Publish to take it offline, or restore it from Pages.');
    }

    public function savePage(Request $request, TenantSitePage $page, ManagedWebsiteService $websites): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $this->requireEditor($tenant, $websites);
        abort_unless((int) $page->tenant_id === (int) $tenant->id, 404);
        $site = TenantSite::query()->forTenant($tenant)->findOrFail($page->tenant_site_id);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:190'],
            'blocks' => ['required', 'array', 'max:40'],
            'seo' => ['nullable', 'array'],
        ]);
        $websites->saveDraft($site, $page, $data, $request->user());

        return back()->with('status', 'Draft saved.');
    }

    public function publish(Request $request, ManagedWebsiteService $websites, ManagedWebsiteAccessService $access, WebsitePilotService $pilot): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $this->requireEditor($tenant, $websites);
        $this->requirePublisher($tenant, $request, $access);
        $site = TenantSite::query()->forTenant($tenant)->firstOrFail();
        abort_unless($pilot->readyToPublish($site, $site->setup), 422, 'Finish the Website checklist before publishing.');
        $websites->publish($site, $request->user());

        return back()->with('status', $websites->publicRenderingEnabled()
            ? 'Published. Your last approved snapshot is now live.'
            : 'Published safely. Public rendering is still disabled for this rollout.');
    }

    public function publishEditor(Request $request, ManagedWebsiteService $websites, ManagedWebsiteAccessService $access, WebsitePilotService $pilot): JsonResponse
    {
        $tenant = $this->tenant($request);
        $this->requireEditor($tenant, $websites);
        $this->requirePublisher($tenant, $request, $access);
        $site = TenantSite::query()->forTenant($tenant)->firstOrFail();
        abort_unless($pilot->readyToPublish($site, $site->setup), 422, 'Finish the Website checklist before publishing.');
        $websites->publish($site, $request->user());

        return response()->json(['status' => $websites->publicRenderingEnabled() ? 'published' : 'published_safely']);
    }

    public function rollback(Request $request, TenantSitePage $page, TenantSitePageVersion $version, ManagedWebsiteService $websites, ManagedWebsiteAccessService $access): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $this->requireEditor($tenant, $websites);
        $this->requirePublisher($tenant, $request, $access);
        $site = TenantSite::query()->forTenant($tenant)->findOrFail($page->tenant_site_id);
        abort_unless((int) $page->tenant_id === (int) $tenant->id && (int) $version->tenant_id === (int) $tenant->id, 404);
        $websites->rollback($site, $page, $version, $request->user());

        return back()->with('status', 'Published page restored from its immutable history.');
    }

    public function showPublic(Request $request, ?string $path, ManagedWebsiteService $websites): View
    {
        $tenant = $request->attributes->get('host_tenant');
        abort_unless($tenant instanceof Tenant, 404);
        $payload = $websites->publicPage($tenant, (string) $path);
        abort_unless($payload !== null, 404);
        abort_unless($websites->publicHostAllowed($payload['site'], $request->getHost()), 404);

        $presentation = app(\App\Services\ManagedWebsite\WebsiteStorefrontPresentation::class);

        return view('managed-website.public', $payload + ['tenant' => $tenant,
            'storefront' => $presentation->capabilities($payload['site'], $request),
            'retailCards' => $presentation->cards($payload['site']),
        ]);
    }

    /** @return array<string,mixed> */
    protected function mediaPayload(TenantSiteMedia $media): array
    {
        return ['id' => $media->id, 'name' => $media->file_name, 'url' => route('managed-website.media.show', ['media' => $media], false), 'catalog_url' => route('managed-website.catalog.media', ['media' => $media], false), 'alt_text' => $media->alt_text, 'mime_type' => $media->mime_type, 'size' => $media->file_size];
    }

    public function submitForm(Request $request, TenantSitePage $page, ManagedWebsiteService $websites): RedirectResponse
    {
        $tenant = $request->attributes->get('host_tenant');
        abort_unless($tenant instanceof Tenant && $page->tenant_id === $tenant->id && $page->published_version_id, 404);
        $public = $websites->publicPage($tenant, $page->slug);
        abort_unless(($public['page']->id ?? null) === $page->id && $public['site']->id === $page->tenant_site_id
            && $websites->publicHostAllowed($public['site'], $request->getHost()), 404);
        $site = $public['site'];
        $version = $page->publishedVersion()->where('tenant_id', $tenant->id)->where('tenant_site_id', $site->id)
            ->where('tenant_site_page_id', $page->id)->firstOrFail();
        abort_unless(collect($version->blocks)->contains(fn ($block) => data_get($block, 'type') === 'contact_form'
            && ! in_array(data_get($block, 'hidden'), ['true', true], true)), 404);
        $data = $request->validate([
            'attempt' => ['sometimes', 'uuid'],
            'name' => ['required', 'string', 'max:190'],
            'email' => ['required', 'email:rfc,dns', 'max:190'],
            'phone' => ['nullable', 'string', 'max:80'],
            'message' => ['required', 'string', 'max:4000'],
            'website' => ['nullable', 'max:0'],
        ]);
        $form = TenantForm::query()->firstOrCreate(
            ['tenant_id' => $site->tenant_id, 'slug' => 'managed-website-contact'],
            ['name' => 'Website contact', 'status' => 'active', 'channel' => 'website', 'schema' => ['name', 'email', 'phone', 'message'], 'settings' => ['managed_website' => true]]
        );
        abort_unless($form->status === 'active' && $form->channel === 'website', 404);
        // Older cached forms may lack the attempt field. Current retries share one tenant-scoped submission.
        $key = hash('sha256', implode(':', [$site->tenant_id, $site->id, $page->id, $data['attempt'] ?? Str::uuid()]));
        $submission = FormSubmission::query()->firstOrCreate([
            'tenant_id' => $site->tenant_id, 'tenant_form_id' => $form->id, 'source' => 'managed_website',
            'source_key' => 'managed-website-'.$key,
        ], [
            'status' => 'submitted', 'submitted_at' => now(), 'submitter_name' => $data['name'],
            'submitter_email' => $data['email'], 'submitter_phone' => $data['phone'] ?? null,
            'payload' => ['message' => $data['message']], 'normalized_payload' => ['page_id' => $page->id, 'tenant_site_id' => $site->id],
        ]);
        if (! $submission->wasRecentlyCreated && ($submission->submitter_name !== $data['name'] || $submission->submitter_email !== $data['email']
            || $submission->submitter_phone !== ($data['phone'] ?? null) || data_get($submission->payload, 'message') !== $data['message'])) {
            throw \Illuminate\Validation\ValidationException::withMessages(['message' => 'This form already sent a message. Reload to send a new one.']);
        }

        return back()->with('website_form_status', 'Thanks — your message was received.');
    }

    protected function tenant(Request $request): Tenant
    {
        $tenant = $request->attributes->get('current_tenant');
        abort_unless($tenant instanceof Tenant, 403);

        return $tenant;
    }

    /** @return array<string,string> */
    protected function draftPreviewLinks(TenantSite $site): array
    {
        $pages = $site->pages
            ->filter(fn (TenantSitePage $candidate): bool => (int) $candidate->tenant_id === (int) $site->tenant_id && ! WebsitePageAddresses::hidden($site, $candidate));
        $links = $pages
            ->mapWithKeys(function (TenantSitePage $candidate) use ($site): array {
                $path = trim('/'.trim(WebsitePageAddresses::slug($site, $candidate), '/'), '/');
                $path = $path === '' ? '/' : '/'.$path;

                return [$path => route('managed-website.editor.preview.site', ['page' => $candidate, 'tenant' => $site->tenant->slug])];
            })
            ->all();
        foreach (WebsitePageAddresses::currentPaths($site, $pages) as $previous => $slug) {
            $links['/'.$previous] = $links['/'.$slug];
        }
        $links['/shop'] = route('managed-website.preview.shop', ['tenant' => $site->tenant->slug]);

        return $links;
    }

    protected function requireEditor(Tenant $tenant, ManagedWebsiteService $websites): void
    {
        abort_unless($websites->editorEnabledFor($tenant), 423, 'Website editing is not enabled for this workspace yet.');
    }

    protected function requirePublisher(Tenant $tenant, Request $request, ManagedWebsiteAccessService $access): void
    {
        abort_unless($access->canPublish($tenant, $request->user()), 403, 'Only a workspace owner or admin can publish or restore a live website.');
    }

    /** @return array<int,array<string,string>> */
    protected function templates(): array
    {
        return [
            ['key' => 'services', 'label' => 'Services', 'description' => 'Explain what you do and where customers should start.'],
            ['key' => 'about', 'label' => 'About', 'description' => 'Tell the team and business story.'],
            ['key' => 'contact', 'label' => 'Contact', 'description' => 'Collect a clear, tenant-owned inquiry.'],
            ['key' => 'faq', 'label' => 'FAQ', 'description' => 'Answer common questions before customers ask.'],
            ['key' => 'landing', 'label' => 'Landing page', 'description' => 'Build a focused offer or campaign page.'],
        ];
    }

    /** @return array<int,array<string,string>> */
    protected function templateBlocks(string $type, string $title): array
    {
        return match ($type) {
            'contact' => [['type' => 'hero', 'heading' => $title, 'body' => 'Tell us how we can help.'], ['type' => 'contact_form', 'heading' => 'Send a message']],
            'faq' => [['type' => 'hero', 'heading' => $title, 'body' => 'Helpful answers, in one place.'], ['type' => 'faq_list', 'heading' => 'Questions', 'items' => [['heading' => 'How do I get started?', 'body' => 'Send us a message with a few details about what you need.']]]],
            default => [['type' => 'hero', 'heading' => $title, 'body' => 'Add your business story here.'], ['type' => 'text', 'heading' => 'What we do', 'body' => 'Use clear, customer-friendly language.']],
        };
    }
}
