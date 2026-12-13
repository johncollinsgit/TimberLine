<?php

namespace App\Services\ManagedWebsite;

use App\Models\TenantSite;
use App\Models\TenantSiteVersion;
use App\Models\User;
use App\Models\WebsiteProduct;
use App\Services\Tenancy\TenantModuleAccessResolver;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** Versioned content for the separately hosted, existing Carolina Barrel renderer. */
class ConnectedWebsiteService
{
    public const SLUG = 'carolina-barrel-co';

    public const RENDERER = 'carolina_barrel_v1';

    public const ORIGIN = 'https://carolina-barrel-co.theeverbranch.com';

    public function manifest(): array
    {
        return json_decode(file_get_contents(resource_path('connected-sites/carolina-barrel.json')), true, 512, JSON_THROW_ON_ERROR);
    }

    public function connected(?TenantSite $site): bool
    {
        return $site && data_get($site->settings, 'connected_renderer') === self::RENDERER
            && $site->tenant?->slug === self::SLUG;
    }

    public function assertAvailable(TenantSite $site, bool $editor = false): void
    {
        abort_unless($this->connected($site), 404);
        $websites = app(ManagedWebsiteService::class);
        abort_unless(app(TenantModuleAccessResolver::class)->canAccess($site->tenant_id, 'managed_website'), 423);
        abort_unless(in_array($site->tenant_id, config('managed_website.editor_tenant_ids', []), true), 423);
        if ($editor) {
            abort_unless($websites->editorEnabledFor($site->tenant), 423);
        } else {
            abort_unless($websites->publicRenderingEnabled() && $site->public_enabled && $site->status === 'published', 423);
        }
    }

    public function publicCatalogAvailable(TenantSite $site): bool
    {
        $version = $site->publishedSiteVersion;
        $origin = 'https://'.$site->subdomain.'.'.config('tenancy.domains.canonical.base_domain');
        if ($origin !== self::ORIGIN || $version?->status !== 'published'
            || (int) $version->tenant_id !== $site->tenant_id || (int) $version->tenant_site_id !== $site->id
            || data_get($version->settings, 'connected_renderer') !== self::RENDERER) {
            return false;
        }
        try {
            $this->assertAvailable($site);
        } catch (HttpExceptionInterface) {
            return false;
        }

        return true;
    }

    public function assertEditor(TenantSite $site, ?User $actor, bool $publish = false): void
    {
        $this->assertAvailable($site, true);
        $membership = $actor?->tenants()->whereKey($site->tenant_id)->first();
        abort_unless($actor?->is_active && $membership && (bool) ($membership->pivot->membership_active ?? true)
            && in_array($membership->pivot->role, ['owner', 'tenant_owner', 'admin', 'manager', 'marketing_manager'], true), 403);
        if ($publish) {
            abort_unless(app(ManagedWebsiteAccessService::class)->canPublish($site->tenant, $actor), 403);
            abort_unless(app(ManagedWebsiteService::class)->publishingEnabled(), 423);
        }
    }

    public function content(TenantSite $site, int $versionId): array
    {
        $version = $site->siteVersions()->where('tenant_id', $site->tenant_id)->findOrFail($versionId);
        abort_unless(data_get($version->settings, 'connected_renderer') === self::RENDERER, 404);

        return $this->validateContent((array) data_get($version->settings, 'connected_content'));
    }

    public function validateContent(array $content): array
    {
        $content = array_map(fn ($value) => $value ?? '', $content);
        $fields = $this->manifest()['fields'];
        if (array_diff(array_keys($content), array_keys($fields)) || array_diff(array_keys($fields), array_keys($content))) {
            throw ValidationException::withMessages(['content' => 'The website field list changed. Reload before saving.']);
        }
        $rules = [];
        foreach ($fields as $key => $field) {
            $rules[$key] = ['present', 'string', 'max:8000'];
        }
        Validator::make($content, $rules)->validate();
        foreach ($fields as $key => $field) {
            $value = $content[$key];
            $valid = match ($field['type']) {
                'money' => preg_match('/^\d{1,7}(\.\d{1,2})?$/D', $value),
                'image' => preg_match('~^/(?!/)[a-zA-Z0-9/_.,@%+\-]+$~D', $value)
                    || (filter_var($value, FILTER_VALIDATE_URL) && str_starts_with($value, 'https://') && ! preg_match('/[\s"\'<>\\\\]/', $value)),
                'link' => preg_match('~^/(?!/)[a-zA-Z0-9/_.,@%+?=&\#\-]*$~D', $value)
                    || preg_match('~^(https://|mailto:|tel:)[^\s"\'<>\\\\]+$~D', $value),
                default => true,
            };
            if (! $valid) {
                throw ValidationException::withMessages(["content.$key" => $field['label'].': enter a valid '.$field['type'].'.']);
            }
        }

        return $content;
    }

    public function theme(TenantSite $site, int $versionId): string
    {
        $version = $site->siteVersions()->where('tenant_id', $site->tenant_id)->findOrFail($versionId);
        abort_unless(data_get($version->settings, 'connected_renderer') === self::RENDERER, 404);

        return data_get($version->settings, 'connected_theme') === 'heritage' ? 'heritage' : 'original';
    }

    public function savedThemes(TenantSite $site)
    {
        return $site->siteVersions()->where('tenant_id', $site->tenant_id)->where('status', 'saved_theme')->orderByDesc('id')->get();
    }

    public function heritageContent(array $content): array
    {
        return array_replace($content, [
            'home_001' => '/images/heritage-lift-barrel.webp', 'home_002' => 'Carolina Barrel Co. · A family business',
            'shared_038' => 'A second life.', 'shared_039' => 'A beautiful purpose.',
            'home_003' => 'Wine barrels with a story, transformed into furniture worth gathering around. Discover handcrafted bars, storage, and pieces for your home.',
            'home_004' => '/products', 'home_005' => 'Explore our pieces',
            'home_006' => '/images/heritage-sink.webp', 'home_007' => 'Oak, copper & craftsmanship',
            'shared_040' => 'Character in', 'shared_041' => 'every detail.',
            'home_008' => 'Warm oak, original barrel hoops, and a copper basin. Thoughtful pieces that give familiar spaces a little more soul.',
            'home_009' => '/products/barrel-sink-vanity', 'home_010' => 'Discover the sink barrel',
            'home_011' => '/images/heritage-arcade.webp', 'home_012' => 'Made for good company',
            'shared_042' => 'Stay a little.', 'shared_043' => 'Play a little.',
            'home_013' => 'A wine barrel with a playful second act. Explore our cocktail arcade table and find a new reason to spend time together.',
            'home_014' => '/products/barrel-cocktail-arcade-table', 'home_015' => 'Explore the arcade table',
            'shared_015' => 'A family business transforming wine barrels into distinctive furniture and features for your home.',
            'shared_037' => 'A new chapter for every barrel.',
            'home_032' => 'Find your piece', 'home_033' => 'Made to be lived with.',
            'home_034' => 'From a quiet corner to a room full of friends, find a piece with character, craft, and a purpose of its own.',
        ]);
    }

    /** Preserve the complete current draft before changing its presentation. */
    public function applyTheme(TenantSite $site, string $key, User $actor, int $expected): TenantSiteVersion
    {
        $this->assertEditor($site, $actor);

        return DB::transaction(function () use ($site, $key, $actor, $expected) {
            $site = TenantSite::query()->lockForUpdate()->findOrFail($site->id);
            abort_unless($site->draft_site_version_id === $expected, 409, 'The draft changed. Reload before selecting a theme.');
            $content = $this->content($site, $expected);
            $style = $this->theme($site, $expected);
            $target = null;
            if (preg_match('/^saved-(\d+)$/D', $key, $match)) {
                $target = $site->siteVersions()->where('tenant_id', $site->tenant_id)->where('status', 'saved_theme')->findOrFail((int) $match[1]);
                $targetContent = $this->content($site, $target->id);
                $targetStyle = $this->theme($site, $target->id);
            } else {
                abort_unless(in_array($key, ['original', 'heritage'], true), 422, 'Choose an available website theme.');
                $targetContent = $key === 'heritage' ? $this->heritageContent($content) : $content;
                $targetStyle = $key;
            }
            if (! $this->savedThemes($site)->contains(fn ($saved) => $this->theme($site, $saved->id) === $style && $this->content($site, $saved->id) === $content)) {
                $saved = $this->version($site, $content, $actor, 'saved_theme', $style);
                $saved->update(['settings' => $saved->settings + ['theme_name' => ($style === 'heritage' ? 'Carolina Heritage' : 'Carolina Original').' · '.now()->format('M j, Y g:i A')]]);
                app(ManagedWebsiteService::class)->recordEvent($site, null, $actor, 'connected.theme_saved', ['version_id' => $saved->id, 'source_version_id' => $expected]);
            }
            $version = $this->version($site, $targetContent, $actor, 'draft', $targetStyle);
            $site->update(['draft_site_version_id' => $version->id, 'updated_by_user_id' => $actor->id]);
            app(ManagedWebsiteService::class)->recordEvent($site, null, $actor, 'connected.theme_applied', ['theme' => $targetStyle, 'saved_version_id' => $target?->id, 'previous_version_id' => $expected, 'version_id' => $version->id]);

            return $version;
        });
    }

    private function version(TenantSite $site, array $content, User $actor, string $status, string $style = 'original'): TenantSiteVersion
    {
        return $site->siteVersions()->create([
            'tenant_id' => $site->tenant_id,
            'version_number' => ((int) $site->siteVersions()->max('version_number')) + 1,
            'status' => $status,
            'settings' => ['connected_renderer' => self::RENDERER, 'connected_content' => $content, 'connected_theme' => $style],
            'navigation' => [], 'seo' => [],
            'source_manifest' => ['renderer' => self::RENDERER, 'origin' => self::ORIGIN],
            'created_by_user_id' => $actor->id,
            'published_at' => $status === 'published' ? now() : null,
        ]);
    }

    public function save(TenantSite $site, array $content, User $actor, int $expected): TenantSiteVersion
    {
        $this->assertEditor($site, $actor);
        $content = $this->validateContent($content);

        return DB::transaction(function () use ($site, $content, $actor, $expected) {
            $site = TenantSite::query()->lockForUpdate()->findOrFail($site->id);
            abort_unless($site->draft_site_version_id === $expected, 409, 'Someone saved a newer draft. Reload before saving.');
            $version = $this->version($site, $content, $actor, 'draft', $this->theme($site, $expected));
            $site->update(['draft_site_version_id' => $version->id, 'updated_by_user_id' => $actor->id]);
            app(ManagedWebsiteService::class)->recordEvent($site, null, $actor, 'connected.draft_saved', ['previous_version_id' => $expected, 'version_id' => $version->id]);

            return $version;
        });
    }

    public function publish(TenantSite $site, User $actor, int $expected): TenantSiteVersion
    {
        $this->assertEditor($site, $actor, true);

        return DB::transaction(function () use ($site, $actor, $expected) {
            $site = TenantSite::query()->lockForUpdate()->findOrFail($site->id);
            abort_unless($site->draft_site_version_id === $expected, 409, 'The draft changed. Reload and review it before publishing.');
            $content = $this->content($site, $expected);
            $version = $this->version($site, $content, $actor, 'published', $this->theme($site, $expected));
            $before = $site->published_site_version_id;
            $site->update(['published_site_version_id' => $version->id, 'status' => 'published', 'public_enabled' => true, 'published_at' => now(), 'updated_by_user_id' => $actor->id]);
            app(ManagedWebsiteService::class)->recordEvent($site, null, $actor, 'connected.published', ['previous_version_id' => $before, 'version_id' => $version->id, 'draft_version_id' => $expected]);

            return $version;
        });
    }

    public function previewUrl(TenantSite $site, User $actor): string
    {
        $this->assertEditor($site, $actor);
        $token = Crypt::encryptString(json_encode(['site' => $site->id, 'tenant' => $site->tenant_id, 'version' => $site->draft_site_version_id, 'actor' => $actor->id, 'expires' => now()->addMinutes(15)->timestamp], JSON_THROW_ON_ERROR));

        return self::ORIGIN.'/?__preview='.rawurlencode($token);
    }

    public function previewContent(TenantSite $site, string $token): array
    {
        return $this->content($site, $this->previewVersionId($site, $token));
    }

    public function previewVersionId(TenantSite $site, string $token): int
    {
        try {
            $claims = json_decode(Crypt::decryptString($token), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            abort(403, 'This preview link is invalid.');
        }
        abort_unless(($claims['site'] ?? null) === $site->id && ($claims['tenant'] ?? null) === $site->tenant_id && ($claims['expires'] ?? 0) > now()->timestamp, 403, 'This preview link expired. Open a new preview from Website.');
        $this->assertEditor($site, User::query()->find($claims['actor'] ?? 0));

        $versionId = (int) ($claims['version'] ?? 0);
        $this->content($site, $versionId);

        return $versionId;
    }

    /** Import the currently live baseline once; preserves all previous native snapshots. */
    public function connect(TenantSite $site, User $actor): void
    {
        abort_unless($site->tenant->slug === self::SLUG, 404);
        if ($this->connected($site)) {
            return;
        }
        DB::transaction(function () use ($site, $actor) {
            $site = TenantSite::query()->lockForUpdate()->findOrFail($site->id);
            if ($this->connected($site)) {
                return;
            }
            $before = ['settings' => $site->settings, 'draft' => $site->draft_site_version_id, 'published' => $site->published_site_version_id, 'public_enabled' => $site->public_enabled];
            $site->update(['settings' => array_merge($site->settings ?? [], ['connected_renderer' => self::RENDERER])]);
            $this->assertEditor($site, $actor, true);
            $version = $this->version($site, $this->validateContent($this->manifest()['defaults']), $actor, 'draft');
            $site->update(['draft_site_version_id' => $version->id]);
            $this->syncProducts($site, $this->manifest()['defaults']);
            $this->publish($site->fresh(), $actor, $version->id);
            app(ManagedWebsiteService::class)->recordEvent($site, null, $actor, 'connected.imported', ['before' => $before, 'version_id' => $version->id]);
        });
    }

    /** Backfill existing catalog organization once, without overwriting product edits. */
    public function initializeCatalog(TenantSite $site, User $actor): void
    {
        $this->assertEditor($site, $actor);
        DB::transaction(function () use ($site, $actor) {
            $site = TenantSite::query()->lockForUpdate()->findOrFail($site->id);
            if (data_get($site->settings, 'catalog_initialized')) {
                return;
            }
            $content = $this->content($site, $site->published_site_version_id);
            foreach ($this->manifest()['products'] as $definition) {
                $product = WebsiteProduct::query()->forTenantId($site->tenant_id)->where('tenant_site_id', $site->id)->where('handle', $definition['slug'])->first();
                if (! $product) {
                    continue;
                }
                $prefix = $definition['prefix'];
                $details = $product->service_details ?? [];
                $details += ['details' => $content[$prefix.'details'], 'image_alt' => $content[$prefix.'alt']];
                $product->update(['service_details' => $details]);
                $title = $content[$prefix.'collection'];
                $collection = \App\Models\WebsiteCollection::query()->firstOrCreate(
                    ['tenant_id' => $site->tenant_id, 'tenant_site_id' => $site->id, 'handle' => \Illuminate\Support\Str::slug($title)],
                    ['title' => $title, 'status' => 'active', 'image_url' => $product->media[0] ?? null]
                );
                $product->collections()->syncWithoutDetaching([$collection->id => ['tenant_id' => $site->tenant_id]]);
            }
            $site->update(['settings' => array_merge($site->settings, ['catalog_initialized' => true])]);
            app(ManagedWebsiteService::class)->recordEvent($site, null, $actor, 'catalog.connected_initialized', ['source_version_id' => $site->published_site_version_id]);
        });
    }

    private function syncProducts(TenantSite $site, array $content): void
    {
        foreach ($this->manifest()['products'] as $definition) {
            $prefix = $definition['prefix'];
            $product = WebsiteProduct::query()->forTenantId($site->tenant_id)->where('tenant_site_id', $site->id)->where('handle', $definition['slug'])->first();
            app(WebsiteCommerceService::class)->saveProduct($site, array_filter(['id' => $product?->id], fn ($value) => $value !== null) + [
                'handle' => $definition['slug'], 'title' => $content[$prefix.'name'], 'description' => $content[$prefix.'summary'],
                'product_type' => 'quote', 'status' => 'active', 'price' => $content[$prefix.'retail'], 'track_inventory' => false, 'is_available' => true,
                'media' => [str_starts_with($content[$prefix.'image'], '/') ? self::ORIGIN.$content[$prefix.'image'] : $content[$prefix.'image']],
            ]);
        }
    }
}
