<?php

namespace App\Services\ManagedWebsite;

use App\Models\TenantSite;
use App\Models\TenantSiteVersion;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class WebsiteThemeLibrary
{
    private const STYLE = ['theme_palette', 'typography', 'corners', 'content_width', 'logo_url', 'logo_alt', 'announcement', 'footer', 'social_links'];

    public function __construct(private readonly ManagedWebsiteService $websites) {}

    public function revision(TenantSite $site): string
    {
        return hash('sha256', json_encode([$site->id, $site->draft_site_version_id,
            $site->pages()->orderBy('id')->pluck('draft_version_id', 'id')], JSON_THROW_ON_ERROR));
    }

    public function saved(TenantSite $site)
    {
        return $site->siteVersions()->where('tenant_id', $site->tenant_id)->where('status', 'saved_theme')
            ->whereNotNull('settings->theme_bundle')->orderByDesc('id');
    }

    public function snapshot(TenantSite $site): array
    {
        $draft = $site->draftSiteVersion;
        abort_unless($draft, 409);
        $pages = [];
        foreach ($site->pages()->where('tenant_id', $site->tenant_id)->with('draftVersion')->orderBy('id')->get() as $page) {
            if (! $page->draftVersion || WebsitePageAddresses::hidden($site, $page)) {
                continue;
            }
            $pages[] = ['slug' => WebsitePageAddresses::slug($site, $page), 'page_type' => $page->page_type,
                'title' => $page->draftVersion->title, 'blocks' => $page->draftVersion->blocks, 'seo' => $page->draftVersion->seo ?? []];
        }

        return ['format' => 'everbranch.theme', 'version' => 1, 'name' => ($draft->settings['theme_name'] ?? '') ?: 'Website',
            'settings' => Arr::only($draft->settings, self::STYLE), 'pages' => $pages, 'navigation' => $draft->navigation ?? [], 'seo' => $draft->seo ?? []];
    }

    public function assertCompatible(array $manifest): void
    {
        if (($manifest['format'] ?? null) !== 'everbranch.theme' || ($manifest['version'] ?? null) !== 1) {
            throw ValidationException::withMessages(['theme' => 'This design needs Everbranch theme format version 1.']);
        }
        // Saved copies can predate import validation. Keep non-design settings out of downloads too.
        if (! is_array($manifest['settings'] ?? null) || array_diff(array_keys($manifest['settings']), self::STYLE)) {
            throw ValidationException::withMessages(['theme' => 'This design contains unsupported settings. Save a new copy from the editor.']);
        }
        // Bound the shape before the validator expands nested wildcard rules.
        if (count($manifest, COUNT_RECURSIVE) > 24000 || strlen(json_encode($manifest, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) > 2097152) {
            throw ValidationException::withMessages(['theme' => 'This design is too complex. Import fewer sections at a time.']);
        }
    }

    public function validate(array $manifest): array
    {
        $this->assertCompatible($manifest);
        $this->validateFields($manifest);
        Validator::make($manifest, [
            'name' => 'required|string|max:120',
            'source' => 'sometimes|in:shopify-json',
            'pages' => 'required|array|list|min:1|max:50',
            'pages.*' => 'array:slug,page_type,title,blocks,seo',
            'pages.*.slug' => ['required', 'string', 'distinct:strict', 'max:160', 'regex:#^(?:/|[a-z0-9]+(?:-[a-z0-9]+)*)$#D'],
            'pages.*.page_type' => 'required|string|max:40',
            'pages.*.title' => 'required|string|max:190',
            'pages.*.blocks' => 'required|array|list|min:1|max:40',
            'pages.*.blocks.*' => 'array:type,id,heading,body,label,image_alt,cta_label,question,answer,hidden,visible,layout,image_position,cta_url,image_url,items',
            'pages.*.blocks.*.type' => 'required|string|in:'.implode(',', config('managed_website.allowed_blocks')),
            'pages.*.blocks.*.items' => 'sometimes|array|list|max:12',
            'pages.*.blocks.*.items.*' => 'array:heading,body,label,image_alt,url,image_url',
            'pages.*.seo' => 'sometimes|array:title,description,social_image,social_image_alt',
            'seo' => 'sometimes|array:title,description,social_image,social_image_alt',
            'settings' => 'present|array:'.implode(',', self::STYLE),
            'settings.announcement' => 'sometimes|array:enabled,text,url',
            'settings.footer' => 'sometimes|array:copyright,tagline',
            'settings.theme_palette' => 'sometimes|array:ink,brand,surface,soft,accent',
            'settings.theme_palette.*' => ['string', 'regex:/^#[a-f0-9]{6}$/iD'],
            'settings.social_links' => 'sometimes|array|list|max:6',
            'settings.social_links.*' => 'string|max:2000',
            'settings.typography' => 'sometimes|in:serif,sans,system',
            'navigation' => 'sometimes|array|list|max:10',
            'navigation.*' => 'array:label,url,type',
            'navigation.*.label' => 'required|string|max:120',
            'navigation.*.url' => 'required|string|max:2000',
            'report' => 'sometimes|array|list|max:2050',
            'report.*' => 'string|max:3400',
        ])->validate();
        if (($manifest['source'] ?? null) === 'shopify-json' && array_key_exists('navigation', $manifest)) {
            throw ValidationException::withMessages(['theme' => 'Converted page templates keep the current menu. Remove navigation from this package.']);
        }
        if (($manifest['source'] ?? null) !== 'shopify-json' && ! in_array('/', array_column($manifest['pages'], 'slug'), true)) {
            throw ValidationException::withMessages(['theme' => 'The design needs a Home page at /.']);
        }

        return Arr::only($manifest, ['format', 'version', 'name', 'source', 'settings', 'pages', 'navigation', 'seo', 'report']);
    }

    private function validateFields(array $fields, string $parent = ''): void
    {
        foreach ($fields as $key => $value) {
            if (is_array($value)) {
                if (! is_int($key) && ! in_array($key, ['pages', 'navigation', 'seo', 'blocks', 'settings', 'items', 'footer', 'report', 'announcement', 'theme_palette', 'social_links'], true)) {
                    throw ValidationException::withMessages(['theme' => 'Use text values for section content.']);
                }
                $this->validateFields($value, (string) $key);

                continue;
            }
            if ((in_array($key, ['url', 'cta_url'], true) || $parent === 'social_links') && $value !== '') {
                if (! is_string($value) || ! preg_match('#^(?:/(?!/)|https?://|mailto:|tel:|\#)#i', $value) || preg_match('/[\x00-\x20\\\\]/', $value)) {
                    throw ValidationException::withMessages(['theme' => 'Use an internal path, HTTPS, email or phone link.']);
                }
            }
        }
    }

    /** Caller holds the tenant site row lock. Copies never become public. */
    public function store(TenantSite $site, User $actor, array $manifest, string $name): TenantSiteVersion
    {
        $this->assertCompatible($manifest);
        if ($this->saved($site)->count() >= 12) {
            throw ValidationException::withMessages(['theme' => 'Your library has 12 designs. Remove a saved copy before adding another.']);
        }
        $manifest['name'] = trim(mb_substr(strip_tags($name), 0, 120)) ?: 'My design';
        $saved = $site->siteVersions()->create(['tenant_id' => $site->tenant_id, 'status' => 'saved_theme',
            'version_number' => (int) $site->siteVersions()->max('version_number') + 1,
            'settings' => ['theme_name' => $manifest['name'], 'theme_bundle' => $manifest],
            'navigation' => [], 'seo' => [], 'source_manifest' => [], 'created_by_user_id' => $actor->id]);
        $this->websites->recordEvent($site, null, $actor, 'site.theme_saved', ['version_id' => $saved->id]);

        return $saved;
    }

    public function apply(TenantSite $site, User $actor, TenantSiteVersion $saved, ?array $selectedPages = null): void
    {
        abort_unless($saved->status === 'saved_theme' && (int) $saved->tenant_site_id === (int) $site->id
            && (int) $saved->tenant_id === (int) $site->tenant_id, 404);
        $manifest = $saved->settings['theme_bundle'];
        $this->assertCompatible($manifest);
        if ($selectedPages !== null) {
            $pages = array_filter($manifest['pages'], fn ($page) => in_array($page['slug'], $selectedPages, true));
            if (($manifest['source'] ?? null) !== 'shopify-json' || ! $pages || count($pages) !== count($selectedPages)) {
                throw ValidationException::withMessages(['theme' => 'Choose pages from this converted design.']);
            }
            $manifest['pages'] = array_values($pages);
        }
        $existing = $site->pages()->where('tenant_id', $site->tenant_id)->lockForUpdate()->get()
            ->keyBy(fn ($page) => WebsitePageAddresses::slug($site, $page));
        $manifest = WebsitePageAddresses::retarget($manifest, WebsitePageAddresses::currentPaths($site, $existing));
        $this->websites->assertTrialPageCapacity($site, count(array_diff(array_column($manifest['pages'], 'slug'), $existing->keys()->all())));
        $this->store($site, $actor, $this->snapshot($site), 'Before '.$manifest['name'].' · '.now()->format('M j, H:i'));
        foreach ($manifest['pages'] as $definition) {
            $slug = $definition['slug'];
            $page = $existing->get($slug);
            if (! $page) {
                WebsitePageAddresses::assertFree($site, $slug);
                $page = $site->pages()->create(['tenant_id' => $site->tenant_id, 'slug' => $slug,
                    'title' => $definition['title'], 'page_type' => in_array($definition['page_type'], ['landing', 'services', 'about', 'contact', 'faq'], true) ? $definition['page_type'] : 'landing',
                    'is_navigation_visible' => true]);
            } elseif (WebsitePageAddresses::hidden($site, $page)) {
                throw ValidationException::withMessages(['theme' => 'Restore the archived page at /'.$slug.' before using this design.']);
            }
            if (($manifest['source'] ?? null) === 'shopify-json' && $page->draftVersion) {
                $definition['seo'] ??= $page->draftVersion->seo ?? [];
            }
            $this->websites->saveDraft($site, $page, $definition, $actor);
        }
        $settings = Arr::only($manifest['settings'], self::STYLE);
        if (($manifest['source'] ?? null) === 'shopify-json' && isset($settings['theme_palette'])) {
            $settings['theme_palette'] += $site->draftSiteVersion->settings['theme_palette'] ?? [];
        }
        // The design label can be private (including automatic checkpoint names).
        // The site name appears in the public header, footer and storefront.
        $this->websites->saveSiteDraft($site, ['settings' => $settings,
            'navigation' => $manifest['navigation'] ?? $site->draftSiteVersion->navigation, 'seo' => $manifest['seo'] ?? []], $actor);
        $this->websites->recordEvent($site, null, $actor, 'site.theme_applied', ['saved_version_id' => $saved->id]);
    }
}
