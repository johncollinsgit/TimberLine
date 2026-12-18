<?php

namespace App\Services\ManagedWebsite;

use App\Jobs\GenerateTenantSiteThumbnail;
use App\Models\Tenant;
use App\Models\TenantModuleEntitlement;
use App\Models\TenantSite;
use App\Models\TenantSitePage;
use App\Models\TenantSitePageVersion;
use App\Models\TenantSitePublishEvent;
use App\Models\TenantSiteVersion;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ManagedWebsiteService
{
    public function __construct(private readonly WebsiteThemeCatalog $themeCatalog, private readonly WebsiteStarterCatalog $starters) {}

    /** @return array<int,array<string,mixed>> */
    public function themes(?Tenant $tenant = null): array
    {
        if ($tenant && app(ManagedWebsiteSelfServicePolicy::class)->registered($tenant)) {
            $themes = $this->starters->all($tenant);
            // An existing customer's explicitly chosen design remains editable.
            $current = TenantSite::query()->forTenant($tenant)->with('draftSiteVersion')->first();
            $key = (string) data_get($current?->draftSiteVersion?->settings ?? $current?->settings, 'theme_key');
            $saved = $this->themeCatalog->find($key);
            if ($saved) {
                $themes[] = $saved;
            }

            return $themes;
        }

        $pilot = app(WebsiteRetailPublicationPilot::class);
        if ($tenant && $pilot->targets($tenant)
            && $pilot->allows($tenant, TenantSite::query()->forTenant($tenant)->first())) {
            $theme = $this->starters->find($tenant, WebsiteRetailPublicationPilot::THEME);

            if ($theme) {
                return [$theme, ...$this->themeCatalog->all()];
            }
        }

        return $this->themeCatalog->all();
    }

    public function applyTheme(TenantSite $site, string $themeKey, ?User $actor, ?string $businessName = null): TenantSite
    {
        return $this->withDraftWriteLock($site, fn (): TenantSite => $this->applyThemeDraft($site, $themeKey, $actor, $businessName));
    }

    protected function applyThemeDraft(TenantSite $site, string $themeKey, ?User $actor, ?string $businessName = null): TenantSite
    {
        $theme = $this->starters->find($site->tenant, $themeKey, $businessName) ?? $this->themeCatalog->find($themeKey);
        abort_unless(is_array($theme), 422, 'That website theme is not available.');

        return DB::transaction(function () use ($site, $theme, $actor): TenantSite {
            $existing = $site->pages()->where('tenant_id', $site->tenant_id)->lockForUpdate()->get()
                ->keyBy(fn ($page) => WebsitePageAddresses::slug($site, $page));
            $theme = WebsitePageAddresses::retarget($theme, WebsitePageAddresses::currentPaths($site, $existing));
            $additional = count(array_diff(array_unique(array_column((array) $theme['pages'], 'slug')), $existing->keys()->all()));
            $this->assertTrialPageCapacity($site, $additional);
            $navigation = [];
            foreach ((array) $theme['pages'] as $definition) {
                $page = $existing->get($definition['slug']);
                if ($page && WebsitePageAddresses::hidden($site, $page)) {
                    throw ValidationException::withMessages(['theme' => 'Restore the archived page at /'.$definition['slug'].' before using this design.']);
                }
                $page ??= $site->pages()->create([
                    'tenant_id' => $site->tenant_id, 'slug' => $definition['slug'], 'page_type' => $definition['page_type'],
                    'title' => $definition['title'], 'is_navigation_visible' => true,
                ]);
                $page->forceFill(['title' => $definition['title'], 'page_type' => $definition['page_type'], 'is_navigation_visible' => true])->save();
                $this->saveDraft($site, $page, ['title' => $definition['title'], 'blocks' => $definition['blocks'], 'seo' => $definition['seo']], $actor);
                $navigation[] = ['label' => $definition['title'], 'url' => $definition['slug'] === '/' ? '/' : '/'.ltrim($definition['slug'], '/'), 'type' => 'page'];
            }
            $navigation = (array) ($theme['navigation'] ?? $navigation);
            $settings = (array) $theme['settings'];
            // A design's sample promotion cannot change an active merchant's shipping prices.
            if (isset($settings['free_shipping_threshold_cents']) && data_get($site->fresh()->settings, 'shipping') !== null) {
                unset($settings['free_shipping_threshold_cents']);
            }
            $settings['theme_thumbnail'] = $theme['thumbnail'] ?? null;
            $this->saveSiteDraft($site, ['settings' => $settings, 'navigation' => $navigation, 'source_manifest' => $theme['source_manifest'] ?? []], $actor);
            $this->event($site, null, $actor, 'site.theme_applied', ['theme_key' => $theme['key'], 'page_count' => count($navigation)]);

            return $site->fresh(['pages.draftVersion', 'pages.publishedVersion', 'draftSiteVersion', 'publishedSiteVersion']);
        });
    }

    public function editorEnabledFor(Tenant $tenant): bool
    {
        if (! (bool) config('managed_website.editor_enabled', false)) {
            return false;
        }
        $policy = app(ManagedWebsiteSelfServicePolicy::class);
        if ($policy->registered($tenant)) {
            return $policy->draftEditable($tenant);
        }
        if ($policy->eligible($tenant)) {
            return true;
        }
        if (! in_array((int) $tenant->id, (array) config('managed_website.editor_tenant_ids', []), true)) {
            return false;
        }

        return TenantModuleEntitlement::query()
            ->forTenant($tenant)
            ->where('module_key', 'managed_website')
            ->where('enabled_status', 'enabled')
            ->whereIn('billing_status', ['add_on_paid', 'add_on_comped', 'custom_contract', 'trial'])
            ->exists();
    }

    public function draftViewingEnabledFor(Tenant $tenant): bool
    {
        if (! (bool) config('managed_website.editor_enabled', false)) {
            return false;
        }
        $policy = app(ManagedWebsiteSelfServicePolicy::class);

        return $policy->registered($tenant) ? $policy->draftViewable($tenant) : $this->editorEnabledFor($tenant);
    }

    /** Serialize draft and shipping changes. Recheck the trial clock after waiting. */
    public function withDraftWriteLock(TenantSite $site, callable $write): mixed
    {
        $policy = app(ManagedWebsiteSelfServicePolicy::class);
        $registered = $policy->registered($site->tenant);

        return DB::transaction(function () use ($site, $write, $registered): mixed {
            TenantSite::query()->whereKey($site->id)->where('tenant_id', $site->tenant_id)->lockForUpdate()->firstOrFail();
            abort_unless(! $registered || $this->editorEnabledFor($site->tenant), 423, 'Private editing is paused. Your saved draft is available to preview. Activate a plan to continue.');

            return $write();
        });
    }

    /** Must run inside withDraftWriteLock before creating any page rows. */
    public function assertTrialPageCapacity(TenantSite $site, int $additional): void
    {
        $policy = app(ManagedWebsiteSelfServicePolicy::class);
        if (! $policy->unpaidTrial($site->tenant)) {
            return;
        }
        $limit = (int) data_get($policy->trial($site->tenant), 'limits.website_pages', 0);
        if ($site->pages()->count() + max(0, $additional) > $limit) {
            throw ValidationException::withMessages(['title' => 'Your private trial includes '.$limit.' pages. Activate a plan to add more.']);
        }
    }

    /** Must run inside withDraftWriteLock before writing the uploaded file. */
    public function assertTrialMediaCapacity(TenantSite $site, int $bytes): void
    {
        $policy = app(ManagedWebsiteSelfServicePolicy::class);
        if (! $policy->unpaidTrial($site->tenant)) {
            return;
        }
        $trial = $policy->trial($site->tenant);
        $photos = (int) data_get($trial, 'limits.website_photos', 0);
        $storage = (int) data_get($trial, 'limits.website_media_bytes', 0);
        if ($site->media()->count() >= $photos || (int) $site->media()->sum('file_size') + max(0, $bytes) > $storage) {
            throw ValidationException::withMessages(['image' => 'Your private trial includes '.$photos.' photos and 50 MB of uploads. Activate a plan for more.']);
        }
    }

    public function publishingEnabled(): bool
    {
        return (bool) config('managed_website.publishing_enabled', false);
    }

    public function publicRenderingEnabled(): bool
    {
        return (bool) config('managed_website.public_render_enabled', false);
    }

    public function publicHostAllowed(TenantSite $site, string $host): bool
    {
        $host = strtolower(trim(explode(':', $host)[0]));
        $baseDomain = strtolower(trim((string) config('tenancy.domains.canonical.base_domain', 'theeverbranch.com')));
        $includedHost = $site->subdomain.'.'.$baseDomain;

        return $host !== '' && ($baseDomain !== '' && hash_equals($includedHost, $host)
            || $site->domains()->whereIn('status', ['active', 'included'])->where('hostname', $host)->exists());
    }

    public function createSite(Tenant $tenant, ?User $actor): TenantSite
    {
        return DB::transaction(function () use ($tenant, $actor): TenantSite {
            if (app(ManagedWebsiteSelfServicePolicy::class)->registered($tenant)) {
                Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
                abort_unless($this->editorEnabledFor($tenant), 423, 'Private editing is paused. Your saved draft is safe.');
            }
            $site = TenantSite::query()->firstOrCreate(
                ['tenant_id' => (int) $tenant->id],
                [
                    'status' => 'draft',
                    'public_enabled' => false,
                    'subdomain' => (string) $tenant->slug,
                    'settings' => ['navigation_label' => 'Home'],
                    'created_by_user_id' => $actor?->id,
                    'updated_by_user_id' => $actor?->id,
                ]
            );

            if (! $site->pages()->exists()) {
                $photo = $this->starters->photos($tenant)[0];
                $page = TenantSitePage::query()->create([
                    'tenant_id' => $tenant->id,
                    'tenant_site_id' => $site->id,
                    'slug' => '/',
                    'page_type' => 'home',
                    'title' => $tenant->name,
                    'is_navigation_visible' => true,
                ]);
                $this->saveDraft($site, $page, [
                    'title' => $tenant->name,
                    'blocks' => [[
                        'type' => 'hero',
                        'heading' => $tenant->name,
                        'body' => 'A clearer online home for your business.',
                        'cta_label' => 'Get in touch',
                        'cta_url' => '#contact',
                        'image_url' => $photo['url'],
                        'image_alt' => $photo['alt_text'],
                    ]],
                    'seo' => ['title' => $tenant->name, 'description' => 'Learn more about '.$tenant->name.'.'],
                ], $actor);
            }

            if (! $site->draft_site_version_id) {
                $home = $site->pages()->where('slug', '/')->first();
                $this->saveSiteDraft($site, [
                    'settings' => ['theme_name' => $tenant->brandProfile?->display_name ?: $tenant->name, 'theme_palette' => ['ink' => '#142327', 'brand' => '#1e5a63', 'surface' => '#ffffff']],
                    'navigation' => $home ? [['label' => $home->title, 'url' => '/', 'type' => 'page']] : [],
                ], $actor);
            }

            $this->event($site, null, $actor, 'site.created');

            return $site->fresh(['pages.draftVersion', 'pages.publishedVersion', 'draftSiteVersion', 'publishedSiteVersion']);
        });
    }

    /** @param array<string,mixed> $input */
    public function saveSiteDraft(TenantSite $site, array $input, ?User $actor, ?array $pageAddresses = null, ?array $redirects = null): TenantSiteVersion
    {
        return $this->withDraftWriteLock($site, fn (): TenantSiteVersion => $this->writeSiteDraft($site, $input, $actor, $pageAddresses, $redirects));
    }

    protected function writeSiteDraft(TenantSite $site, array $input, ?User $actor, ?array $pageAddresses, ?array $redirects): TenantSiteVersion
    {
        // A cached relationship can predate another save, including earlier edits in this request.
        $trustedSite = TenantSite::query()->whereKey($site->id)->where('tenant_id', $site->tenant_id)->lockForUpdate()->firstOrFail();
        $current = $this->siteVersion($trustedSite, true);
        $settings = $this->sanitizeSettings(array_replace((array) ($current?->settings ?? $trustedSite->settings ?? []), (array) ($input['settings'] ?? [])));
        // Only address management can set these. Editor and imported settings cannot.
        $redirects ??= $trustedSite->settings['legacy_redirects'] ?? [];
        if ($redirects !== []) {
            $settings['legacy_redirects'] = $redirects;
        }
        $pageAddresses ??= $trustedSite->settings['page_addresses'] ?? [];
        if ($pageAddresses !== []) {
            $settings['page_addresses'] = $pageAddresses;
        }
        $quoteOnly = data_get($trustedSite->settings, 'domain_choice') === 'everbranch_subdomain'
            || TenantSiteVersion::query()->where('tenant_id', $site->tenant_id)->where('tenant_site_id', $site->id)
                ->whereIn('id', array_filter([$trustedSite->draft_site_version_id, $trustedSite->published_site_version_id]))
                ->where('settings->domain_choice', 'everbranch_subdomain')->exists();
        if ($quoteOnly) {
            $settings['domain_choice'] = 'everbranch_subdomain';
        }
        $settings['logo_url'] = app(WebsiteMediaUrls::class)->validatedImage($site, (string) ($settings['logo_url'] ?? ''), 'settings.logo_url');
        $navigation = $this->sanitizeNavigation((array) ($input['navigation'] ?? $current?->navigation ?? []));
        $seo = $this->sanitizeSeo(array_replace((array) ($current?->seo ?? []), (array) ($input['seo'] ?? [])));
        $seo['social_image'] = app(WebsiteMediaUrls::class)->validatedImage($site, $seo['social_image'], 'seo.social_image');
        $sourceManifest = $this->sanitizeSourceManifest((array) ($input['source_manifest'] ?? $current?->source_manifest ?? []));

        $version = TenantSiteVersion::query()->create([
            'tenant_id' => $site->tenant_id,
            'tenant_site_id' => $site->id,
            'version_number' => ((int) $site->siteVersions()->max('version_number')) + 1,
            'status' => 'draft',
            'settings' => $settings,
            'navigation' => $navigation,
            'seo' => $seo,
            'thumbnail_path' => $current?->thumbnail_path,
            'source_manifest' => $sourceManifest,
            'created_by_user_id' => $actor?->id,
        ]);
        $site->forceFill([
            'draft_site_version_id' => $version->id,
            // Retain server-owned settings from the locked site, never an editor or theme version.
            'settings' => Arr::only((array) $trustedSite->settings, ['shipping', 'connected_renderer', 'catalog_initialized']) + $settings,
            'updated_by_user_id' => $actor?->id,
        ])->save();
        $site->setRelation('draftSiteVersion', $version);
        $this->event($site, null, $actor, 'site.draft_saved', ['site_version_id' => $version->id]);
        app(ManagedWebsiteDraftHistory::class)->pruneSite($site);
        if ((bool) config('managed_website.screenshot_enabled', false)) {
            DB::afterCommit(fn () => GenerateTenantSiteThumbnail::dispatch((int) $version->id));
        }

        return $version;
    }

    public function siteVersion(TenantSite $site, bool $draft = true): ?TenantSiteVersion
    {
        $relation = $draft ? 'draftSiteVersion' : 'publishedSiteVersion';
        if ($site->relationLoaded($relation)) {
            return $site->getRelation($relation);
        }

        return $draft ? $site->draftSiteVersion()->first() : $site->publishedSiteVersion()->first();
    }

    /** @param array<string,mixed> $input */
    public function saveDraft(TenantSite $site, TenantSitePage $page, array $input, ?User $actor): TenantSitePageVersion
    {
        return $this->withDraftWriteLock($site, fn (): TenantSitePageVersion => $this->writeDraft($site, $page, $input, $actor));
    }

    protected function writeDraft(TenantSite $site, TenantSitePage $page, array $input, ?User $actor): TenantSitePageVersion
    {
        $blocks = $this->sanitizeBlocks((array) ($input['blocks'] ?? []));
        if ($blocks === []) {
            throw ValidationException::withMessages(['blocks' => 'Add at least one approved website section.']);
        }

        $seo = $this->sanitizeSeo((array) ($input['seo'] ?? []));
        $seo['social_image'] = app(WebsiteMediaUrls::class)->validatedImage($site, $seo['social_image'], 'seo.social_image');

        return DB::transaction(function () use ($site, $page, $input, $actor, $blocks, $seo): TenantSitePageVersion {
            $next = ((int) $page->versions()->max('version_number')) + 1;
            $version = TenantSitePageVersion::query()->create([
                'tenant_id' => $site->tenant_id,
                'tenant_site_id' => $site->id,
                'tenant_site_page_id' => $page->id,
                'version_number' => $next,
                'status' => 'draft',
                'title' => trim((string) ($input['title'] ?? $page->title)),
                'blocks' => $blocks,
                'seo' => $seo,
                'created_by_user_id' => $actor?->id,
            ]);
            $page->forceFill([
                'title' => $version->title,
                'draft_version_id' => $version->id,
            ])->save();
            $site->forceFill(['updated_by_user_id' => $actor?->id])->save();
            $this->event($site, $page, $actor, 'page.draft_saved', ['version_id' => $version->id]);
            app(ManagedWebsiteDraftHistory::class)->prunePage($site, $page);

            return $version;
        });
    }

    public function publish(TenantSite $site, ?User $actor): void
    {
        if (! $this->publishingEnabled()) {
            abort(423, 'Website publishing is temporarily frozen. Your draft is safe.');
        }
        $policy = app(ManagedWebsiteSelfServicePolicy::class);
        abort_if($policy->registered($site->tenant) && ! $policy->eligible($site->tenant), 423, 'An active paid plan is required to publish. Your saved content is safe.');

        DB::transaction(function () use ($site, $actor): void {
            $registered = app(ManagedWebsiteSelfServicePolicy::class)->registered($site->tenant);
            if ($registered || app(WebsiteRetailPublicationPilot::class)->targets($site->tenant)) {
                $site = TenantSite::query()->whereKey($site->id)->where('tenant_id', $site->tenant_id)->lockForUpdate()->firstOrFail();
                abort_unless(app(WebsitePilotService::class)->readyToPublish($site, $site->setup), 422,
                    $registered ? 'Add your business name and email before publishing.' : 'Finish the Website checklist before publishing.');
            }
            $pages = $site->pages()->with('draftVersion')->get();
            abort_if($pages->isEmpty() || $pages->firstWhere('slug', '/') === null, 422, 'A Home page is required before publishing.');
            $siteDraft = $this->siteVersion($site, true);
            abort_unless($siteDraft instanceof TenantSiteVersion, 422, 'Save your website theme before publishing.');

            foreach ($pages as $page) {
                if (! WebsitePageAddresses::publish($site, $page, $siteDraft->settings['page_addresses'] ?? [])) {
                    continue;
                }
                $draft = $page->draftVersion;
                if (! $draft) {
                    continue;
                }
                $published = TenantSitePageVersion::query()->create([
                    'tenant_id' => $site->tenant_id,
                    'tenant_site_id' => $site->id,
                    'tenant_site_page_id' => $page->id,
                    'version_number' => ((int) $page->versions()->max('version_number')) + 1,
                    'status' => 'published',
                    'title' => $draft->title,
                    'blocks' => $draft->blocks,
                    'seo' => $draft->seo,
                    'created_by_user_id' => $actor?->id,
                    'published_at' => now(),
                ]);
                $page->forceFill(['published_version_id' => $published->id])->save();
            }

            $publishedSiteVersion = TenantSiteVersion::query()->create([
                'tenant_id' => $site->tenant_id,
                'tenant_site_id' => $site->id,
                'version_number' => ((int) $site->siteVersions()->max('version_number')) + 1,
                'status' => 'published',
                'settings' => $siteDraft->settings,
                'navigation' => $siteDraft->navigation,
                'seo' => $siteDraft->seo,
                'thumbnail_path' => $siteDraft->thumbnail_path,
                'source_manifest' => $siteDraft->source_manifest,
                'created_by_user_id' => $actor?->id,
                'published_at' => now(),
            ]);

            $site->forceFill([
                'status' => 'published',
                'public_enabled' => true,
                'published_site_version_id' => $publishedSiteVersion->id,
                'published_at' => now(),
                'updated_by_user_id' => $actor?->id,
            ])->save();
            $this->event($site, null, $actor, 'site.published', ['site_version_id' => $publishedSiteVersion->id]);
            $this->forgetPublicCache($site);
        });
    }

    public function rollback(TenantSite $site, TenantSitePage $page, TenantSitePageVersion $source, ?User $actor): void
    {
        abort_unless($this->publishingEnabled(), 423, 'Website publishing is temporarily frozen. Your published snapshot is unchanged.');
        $policy = app(ManagedWebsiteSelfServicePolicy::class);
        abort_if($policy->registered($site->tenant) && ! $policy->eligible($site->tenant), 423, 'An active paid plan is required to publish. Your saved content is safe.');
        abort_unless($source->tenant_site_page_id === $page->id && $source->status === 'published', 404);

        DB::transaction(function () use ($site, $page, $source, $actor): void {
            $restored = TenantSitePageVersion::query()->create([
                'tenant_id' => $site->tenant_id,
                'tenant_site_id' => $site->id,
                'tenant_site_page_id' => $page->id,
                'version_number' => ((int) $page->versions()->max('version_number')) + 1,
                'status' => 'published',
                'title' => $source->title,
                'blocks' => $source->blocks,
                'seo' => $source->seo,
                'created_by_user_id' => $actor?->id,
                'published_at' => now(),
            ]);
            $page->forceFill(['published_version_id' => $restored->id])->save();
            $this->event($site, $page, $actor, 'page.rolled_back', ['source_version_id' => $source->id, 'version_id' => $restored->id]);
            $this->forgetPublicCache($site);
        });
    }

    /** @return array<string,mixed>|null */
    public function publicPage(Tenant $tenant, string $path): ?array
    {
        if (! $this->publicRenderingEnabled() || ! app(ManagedWebsiteSelfServicePolicy::class)->publicAccessAllowed($tenant)) {
            return null;
        }
        $site = TenantSite::query()->forTenant($tenant)->where('status', 'published')->where('public_enabled', true)->with('publishedSiteVersion')->first();
        if (! $site || app(ConnectedWebsiteService::class)->connected($site)) {
            return null;
        }
        $slug = trim('/'.trim($path, '/'), '/');
        $slug = $slug === '' ? '/' : $slug;
        foreach ($site->publishedSiteVersion?->settings['page_addresses'] ?? [] as $id => $entry) {
            if (! $entry['removed'] && in_array($slug, $entry['aliases'], true)
                && $site->pages()->whereKey($id)->where('tenant_id', $site->tenant_id)->where('slug', $entry['slug'])->whereNotNull('published_version_id')->exists()) {
                return ['site' => $site, 'redirect' => '/'.$entry['slug']];
            }
        }
        if ($slug !== '/' && ($target = app(WebsiteRedirects::class)->published($site, '/'.$slug))) {
            return ['site' => $site, 'redirect' => $target];
        }
        $cacheKey = 'managed-website:public:'.$site->id.':'.sha1($slug);

        return Cache::remember($cacheKey, (int) config('managed_website.cache_seconds', 300), function () use ($site, $slug): ?array {
            $page = TenantSitePage::query()->forTenantId($site->tenant_id)
                ->where('tenant_site_id', $site->id)
                ->where('slug', $slug)
                ->with('publishedVersion')
                ->first();
            if (! $page?->publishedVersion) {
                return null;
            }

            return ['site' => $site, 'page' => $page, 'version' => $page->publishedVersion, 'theme' => $this->siteVersion($site, false)];
        });
    }

    /** @return array<string,mixed>|null */
    public function draftPage(TenantSite $site, TenantSitePage $page): ?array
    {
        $page->loadMissing('draftVersion');
        $theme = $this->siteVersion($site, true);

        if (! $page->draftVersion || ! $theme) {
            return null;
        }

        return ['site' => $site, 'page' => $page, 'version' => $page->draftVersion, 'theme' => $theme, 'isDraftPreview' => true];
    }

    /** @param array<int,mixed> $blocks @return array<int,array<string,mixed>> */
    public function sanitizeBlocks(array $blocks): array
    {
        $allowed = (array) config('managed_website.allowed_blocks', []);
        $safe = [];
        foreach (array_slice($blocks, 0, 40) as $block) {
            if (! is_array($block) || ! in_array((string) ($block['type'] ?? ''), $allowed, true)) {
                continue;
            }
            $row = ['type' => (string) $block['type']];
            $id = preg_replace('/[^a-z0-9_-]/i', '', (string) ($block['id'] ?? ''));
            if ($id !== '') {
                $row['id'] = $id;
            }
            foreach (['heading', 'body', 'label', 'image_alt', 'cta_label', 'question', 'answer', 'hidden', 'visible', 'layout', 'image_position'] as $key) {
                if (isset($block[$key])) {
                    $row[$key] = in_array($key, ['hidden', 'visible'], true)
                        ? ((string) $block[$key] === 'true' ? 'true' : 'false')
                        : strip_tags(mb_substr(trim((string) $block[$key]), 0, 3000));
                }
            }
            foreach (['cta_url', 'image_url'] as $key) {
                if (isset($block[$key]) && $this->safeUrl((string) $block[$key])) {
                    $row[$key] = trim((string) $block[$key]);
                }
            }
            if (isset($block['items']) && is_array($block['items'])) {
                $row['items'] = collect($block['items'])->take(12)->filter(fn (mixed $item): bool => is_array($item))->map(function (array $item): array {
                    $safe = [];
                    foreach (['heading', 'body', 'label', 'image_alt'] as $key) {
                        if (isset($item[$key])) {
                            $safe[$key] = strip_tags(mb_substr(trim((string) $item[$key]), 0, 1000));
                        }
                    }
                    foreach (['url', 'image_url'] as $key) {
                        if (isset($item[$key]) && $this->safeUrl((string) $item[$key])) {
                            $safe[$key] = trim((string) $item[$key]);
                        }
                    }

                    return $safe;
                })->filter()->values()->all();
            }
            $safe[] = $row;
        }

        return $safe;
    }

    /** @param array<string,mixed> $seo @return array<string,string> */
    protected function sanitizeSeo(array $seo): array
    {
        return [
            'title' => strip_tags(mb_substr(trim((string) ($seo['title'] ?? '')), 0, 190)),
            'description' => strip_tags(mb_substr(trim((string) ($seo['description'] ?? '')), 0, 320)),
            'social_image' => $this->safeUrl((string) ($seo['social_image'] ?? '')) ? trim((string) $seo['social_image']) : '',
            'social_image_alt' => strip_tags(mb_substr(trim((string) ($seo['social_image_alt'] ?? '')), 0, 500)),
        ];
    }

    protected function safeUrl(string $value): bool
    {
        $value = trim($value);

        if ($value === '' || strlen($value) > 2000 || preg_match('/[\x00-\x1F\x7F\s"\'\\\\]/', $value) === 1) {
            return false;
        }

        return (str_starts_with($value, '/') && ! str_starts_with($value, '//'))
            || str_starts_with($value, '#') || preg_match('/^(tel|mailto):/i', $value) === 1
            || (preg_match('#^https?://#i', $value) === 1 && filter_var($value, FILTER_VALIDATE_URL));
    }

    /** @param array<string,mixed> $settings @return array<string,mixed> */
    protected function sanitizeSettings(array $settings): array
    {
        $palette = (array) ($settings['theme_palette'] ?? []);
        $safePalette = [];
        foreach (['ink', 'brand', 'surface', 'soft', 'accent'] as $key) {
            $value = trim((string) ($palette[$key] ?? ''));
            if (preg_match('/^#[0-9a-fA-F]{6}$/', $value) === 1) {
                $safePalette[$key] = $value;
            }
        }
        $announcement = (array) ($settings['announcement'] ?? []);
        $footer = (array) ($settings['footer'] ?? []);
        $contact = (array) ($settings['business_contact'] ?? []);
        $email = trim((string) ($contact['email'] ?? ''));

        return [
            'theme_key' => preg_replace('/[^a-z0-9_-]/i', '', (string) ($settings['theme_key'] ?? 'custom')) ?: 'custom',
            'theme_name' => strip_tags(mb_substr(trim((string) ($settings['theme_name'] ?? 'Website')), 0, 120)),
            'logo_url' => $this->safeUrl((string) ($settings['logo_url'] ?? '')) ? trim((string) $settings['logo_url']) : '',
            'logo_alt' => strip_tags(mb_substr(trim((string) ($settings['logo_alt'] ?? '')), 0, 500)),
            'business_contact' => [
                'name' => strip_tags(mb_substr(trim((string) ($contact['name'] ?? '')), 0, 120)),
                'email' => filter_var($email, FILTER_VALIDATE_EMAIL) ? strtolower($email) : '',
                'phone' => strip_tags(mb_substr(trim((string) ($contact['phone'] ?? '')), 0, 80)),
                'hours' => strip_tags(mb_substr(trim((string) ($contact['hours'] ?? '')), 0, 500)),
                'service_area' => strip_tags(mb_substr(trim((string) ($contact['service_area'] ?? '')), 0, 500)),
            ],
            'theme_palette' => $safePalette,
            'typography' => in_array((string) ($settings['typography'] ?? 'sans'), ['sans', 'serif', 'system'], true) ? (string) ($settings['typography'] ?? 'sans') : 'sans',
            'corners' => in_array((string) ($settings['corners'] ?? 'soft'), ['square', 'soft', 'rounded'], true) ? (string) ($settings['corners'] ?? 'soft') : 'soft',
            'content_width' => in_array((string) ($settings['content_width'] ?? 'wide'), ['standard', 'wide'], true) ? (string) ($settings['content_width'] ?? 'wide') : 'wide',
            'announcement' => ['enabled' => (bool) ($announcement['enabled'] ?? false), 'text' => strip_tags(mb_substr(trim((string) ($announcement['text'] ?? '')), 0, 300)), 'url' => $this->safeUrl((string) ($announcement['url'] ?? '')) ? trim((string) $announcement['url']) : ''],
            'footer' => ['copyright' => strip_tags(mb_substr(trim((string) ($footer['copyright'] ?? '')), 0, 300)), 'tagline' => strip_tags(mb_substr(trim((string) ($footer['tagline'] ?? '')), 0, 500))],
            'social_links' => collect((array) ($settings['social_links'] ?? []))->filter(fn (mixed $url): bool => is_string($url) && $this->safeUrl($url))->take(6)->values()->all(),
            'theme_thumbnail' => $this->safeUrl((string) ($settings['theme_thumbnail'] ?? '')) ? trim((string) $settings['theme_thumbnail']) : '',
            'free_shipping_threshold_cents' => max(0, min(1000000, (int) ($settings['free_shipping_threshold_cents'] ?? 0))),
        ];
    }

    /** @param array<int,mixed> $navigation @return array<int,array<string,string>> */
    protected function sanitizeNavigation(array $navigation): array
    {
        return collect($navigation)->take(10)->filter(fn (mixed $item): bool => is_array($item))->map(function (array $item): ?array {
            $label = strip_tags(mb_substr(trim((string) ($item['label'] ?? '')), 0, 80));
            $url = trim((string) ($item['url'] ?? ''));

            return $label !== '' && $this->safeUrl($url) ? ['label' => $label, 'url' => $url, 'type' => ($item['type'] ?? 'link') === 'page' ? 'page' : 'link'] : null;
        })->filter()->values()->all();
    }

    /** @param array<int,mixed> $sources @return array<int,array<string,string>> */
    protected function sanitizeSourceManifest(array $sources): array
    {
        return collect($sources)->take(20)->filter(fn (mixed $source): bool => is_array($source))->map(function (array $source): ?array {
            $url = trim((string) ($source['url'] ?? ''));

            return filter_var($url, FILTER_VALIDATE_URL) ? ['url' => $url, 'retrieved_on' => preg_replace('/[^0-9-]/', '', (string) ($source['retrieved_on'] ?? '')), 'use' => strip_tags(mb_substr(trim((string) ($source['use'] ?? '')), 0, 300))] : null;
        })->filter()->values()->all();
    }

    protected function forgetPublicCache(TenantSite $site): void
    {
        foreach ($site->pages()->pluck('slug') as $slug) {
            Cache::forget('managed-website:public:'.$site->id.':'.sha1((string) $slug));
        }
    }

    /** @param array<string,mixed> $context */
    protected function event(TenantSite $site, ?TenantSitePage $page, ?User $actor, string $type, array $context = []): void
    {
        TenantSitePublishEvent::query()->create([
            'tenant_id' => $site->tenant_id, 'tenant_site_id' => $site->id, 'tenant_site_page_id' => $page?->id,
            'actor_user_id' => $actor?->id, 'event_type' => $type, 'context' => $context,
        ]);
    }

    /** @param array<string,mixed> $context */
    public function recordEvent(TenantSite $site, ?TenantSitePage $page, ?User $actor, string $type, array $context = []): void
    {
        $this->event($site, $page, $actor, $type, $context);
    }
}
