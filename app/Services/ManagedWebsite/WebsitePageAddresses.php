<?php

namespace App\Services\ManagedWebsite;

use App\Models\TenantSite;
use App\Models\TenantSitePage;
use App\Models\TenantSitePublishEvent;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;

/** The address book travels with the draft. Only publication moves a public URL. */
class WebsitePageAddresses
{
    public static function links(TenantSite $site, Request $request): LengthAwarePaginator
    {
        $page = max(1, min(1000000, $request->integer('redirect_page', 1)));
        $term = mb_strtolower(mb_substr(trim((string) $request->string('redirect_search')), 0, 160));
        $total = 0;
        $items = [];
        foreach (self::entries($site) as $link) {
            if ($term !== '' && ! str_contains(mb_strtolower($link['from'].' '.$link['to']), $term)) {
                continue;
            }
            if (intdiv($total++, 25) === $page - 1) {
                $items[] = $link;
            }
        }

        return (new LengthAwarePaginator($items, $total, 25, $page, [
            'path' => route('managed-website.index'), 'pageName' => 'redirect_page',
        ]))->appends(['tenant_id' => $site->tenant_id, 'redirect_search' => $term])->fragment('redirects');
    }

    private static function entries(TenantSite $site): \Generator
    {
        foreach ($site->draftSiteVersion?->settings['legacy_redirects'] ?? [] as $from => $to) {
            yield ['from' => $from, 'to' => $to, 'state' => 'Custom', 'edit' => '#edit-redirect'];
        }
        foreach ($site->pages as $page) {
            $current = self::slug($site, $page);
            foreach ($site->draftSiteVersion?->settings['page_addresses'][$page->id]['aliases'] ?? [] as $old) {
                yield ['from' => '/'.$old, 'to' => '/'.$current, 'edit' => '#address-'.$page->id,
                    'state' => self::hidden($site, $page) ? 'Removed in draft' : ($current === $page->slug ? 'Page' : 'After publishing')];
            }
        }
        if (app(ManagedWebsiteSelfServicePolicy::class)->unpaidTrial($site->tenant)) {
            return;
        }
        foreach ([[\App\Models\WebsiteProduct::class, 'service_details', '/products/', 'products', 'Product'],
            [\App\Models\WebsiteCollection::class, 'seo', '/shop?collection=', 'collections', 'Collection']] as [$model, $column, $prefix, $route, $label]) {
            $records = $model::query()->forTenantId($site->tenant_id)->where('tenant_site_id', $site->id)
                ->where('status', 'active')->whereNotNull($column.'->handle_history')->select(['id', 'handle', $column])->lazyById(200);
            foreach ($records as $record) {
                foreach ((array) ($record->{$column}['handle_history'] ?? []) as $old) {
                    if (is_string($old)) {
                        yield ['from' => $prefix.$old, 'to' => $prefix.$record->handle,
                            'edit' => route('managed-website.'.$route.'.edit', [$record->id, 'tenant' => $site->tenant->slug]).'#address', 'state' => $label];
                    }
                }
            }
        }
    }

    public static function slug(TenantSite $site, TenantSitePage $page): string
    {
        return $site->draftSiteVersion?->settings['page_addresses'][$page->id]['slug'] ?? $page->slug;
    }

    public static function hidden(TenantSite $site, TenantSitePage $page): bool
    {
        return (bool) ($site->draftSiteVersion?->settings['page_addresses'][$page->id]['removed'] ?? false);
    }

    /** A saved layout can predate several address changes. Never create a second page on a reserved alias. */
    public static function currentPaths(TenantSite $site, iterable $pages): array
    {
        $book = $site->draftSiteVersion?->settings['page_addresses'] ?? [];
        $paths = [];
        $currentByPage = [];
        foreach ($pages as $page) {
            $current = self::slug($site, $page);
            $currentByPage[$page->id] = $current;
            foreach ([$page->slug, ...($book[$page->id]['aliases'] ?? [])] as $previous) {
                if ($previous !== $current) {
                    $paths[$previous] = $current;
                }
            }
        }

        // A checkpoint may refer to an intermediate, never-published address.
        // Read the site's change history only for restores. Do not add public redirects
        // for private paths or replace an address now used by a different page.
        $claimed = array_flip($currentByPage);
        $changes = TenantSitePublishEvent::query()->where('tenant_id', $site->tenant_id)
            ->where('tenant_site_id', $site->id)->where('event_type', 'page.address_saved')
            ->whereIn('tenant_site_page_id', array_keys($currentByPage))->latest('id')
            ->select(['tenant_site_page_id', 'context'])->cursor();
        foreach ($changes as $change) {
            $from = $change->context['from'] ?? null;
            if (is_string($from) && ! isset($claimed[$from])) {
                $paths[$from] ??= $currentByPage[$change->tenant_site_page_id];
            }
        }

        return $paths;
    }

    /** Preserve current addresses while restoring local links in menus, announcements and sections. */
    public static function retarget(array $content, array $paths): array
    {
        if (! $paths) {
            return $content;
        }
        $seen = [];
        foreach ($content['pages'] ?? [] as $index => $page) {
            $slug = $paths[$page['slug']] ?? $page['slug'];
            if (isset($seen[$slug])) {
                throw ValidationException::withMessages(['theme' => 'Two layouts point to /'.$slug.'. Keep only one before restoring.']);
            }
            $seen[$slug] = true;
            $content['pages'][$index]['slug'] = $slug;
        }
        array_walk_recursive($content, static function (&$value, $key) use ($paths) {
            if (in_array($key, ['url', 'cta_url'], true) && is_string($value)
                && preg_match('#^/([a-z0-9-]+)(/?(?:[?\#].*)?)$#D', $value, $parts) && isset($paths[$parts[1]])) {
                $value = '/'.$paths[$parts[1]].$parts[2];
            }
        });

        return $content;
    }

    public static function assertFree(TenantSite $site, string $slug, ?int $except = null): void
    {
        if (! preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug) || strlen($slug) > 160) {
            throw ValidationException::withMessages(['slug' => 'Use lower-case letters, numbers and single hyphens.']);
        }
        $taken = isset($site->draftSiteVersion?->settings['legacy_redirects']['/'.$slug])
            || $site->pages()->where('slug', $slug)->when($except, fn ($q) => $q->whereKeyNot($except))->exists();
        foreach ($site->draftSiteVersion?->settings['page_addresses'] ?? [] as $id => $entry) {
            $taken = $taken || ((int) $id !== $except && ($entry['slug'] === $slug || in_array($slug, $entry['aliases'], true)));
        }
        try {
            $probe = Request::create('https://'.$site->subdomain.'.'.config('tenancy.domains.canonical.base_domain').'/'.$slug);
            $taken = $taken || ! app('router')->getRoutes()->match($probe)->isFallback;
        } catch (MethodNotAllowedHttpException) {
            $taken = true;
        }
        if ($taken || in_array($slug, ['products', 'collections', 'checkout', 'website', 'webhooks', 'api', 'admin'], true)) {
            throw ValidationException::withMessages(['slug' => 'This address is reserved or already in use. Try another page address.']);
        }
    }

    /** Match just this local path, leaving query strings, fragments and trailing slashes intact. */
    private static function linkSuffix(mixed $url, string $slug): ?string
    {
        if (! is_string($url) || ! str_starts_with($url, '/'.$slug)) {
            return null;
        }
        $suffix = substr($url, strlen($slug) + 1);

        return preg_match('/^\/?(?:[?#].*)?$/D', $suffix) ? $suffix : null;
    }

    public function change(TenantSite $site, TenantSitePage $page, User $actor, ?string $slug, bool $remove, int $expected): void
    {
        $websites = app(ManagedWebsiteService::class);
        DB::transaction(function () use ($site, $page, $actor, $slug, $remove, $expected, $websites) {
            $site = TenantSite::query()->whereKey($site->id)->where('tenant_id', $site->tenant_id)->lockForUpdate()->firstOrFail();
            app(ManagedWebsiteDraftHistory::class)->assertActor($site, $actor);
            abort_unless($websites->editorEnabledFor($site->tenant), 423);
            abort_if(app(ConnectedWebsiteService::class)->connected($site), 409);
            $page = $site->pages()->where('tenant_id', $site->tenant_id)->whereKey($page->id)->lockForUpdate()->firstOrFail();
            abort_if($page->slug === '/', 422, 'The Home page must stay at its original address.');
            abort_unless($site->draft_site_version_id === $expected, 409, 'The draft changed. Reload Website before changing addresses.');
            $version = $site->draftSiteVersion;
            $book = $version->settings['page_addresses'] ?? [];
            $old = self::slug($site, $page);
            $next = $slug ?? $old;
            if ($slug !== null) {
                self::assertFree($site, $slug, $page->id);
            }
            $aliases = $book[$page->id]['aliases'] ?? [];
            if ($page->published_version_id && $page->slug !== $next) {
                $aliases[] = $page->slug;
            }
            $book[$page->id] = ['slug' => $next, 'removed' => $remove, 'aliases' => array_values(array_unique(array_diff($aliases, [$next])))];
            $previous = $version->settings['page_addresses'][$page->id] ?? [];
            $nav = [];
            foreach ($version->navigation ?? [] as $position => $item) {
                $suffix = self::linkSuffix($item['url'], $old);
                if ($suffix !== null) {
                    if ($remove) {
                        $book[$page->id]['menu_links'][] = ['label' => $item['label'], 'type' => $item['type'] ?? 'page',
                            'position' => $position, 'suffix' => $suffix];

                        continue;
                    }
                    $item['url'] = '/'.$next.$suffix;
                }
                $nav[] = $item;
            }
            if (! $remove && ! empty($previous['menu_label']) && count($nav) < 10) {
                $nav[] = ['type' => 'page', 'url' => '/'.$next, 'label' => $previous['menu_label']];
            }
            if (! $remove) {
                foreach ($previous['menu_links'] ?? [] as $link) {
                    if (count($nav) >= 10) {
                        break;
                    }
                    array_splice($nav, $link['position'], 0, [['type' => $link['type'], 'label' => $link['label'], 'url' => '/'.$next.$link['suffix']]]);
                }
            }
            $updates = ['navigation' => $nav];
            if ($old !== $next) {
                $announcement = $version->settings['announcement'] ?? [];
                $suffix = self::linkSuffix($announcement['url'] ?? null, $old);
                if ($suffix !== null) {
                    $updates['settings']['announcement'] = array_replace($announcement, ['url' => '/'.$next.$suffix]);
                }
                foreach ($site->pages()->with('draftVersion')->lockForUpdate()->get() as $other) {
                    if (! $draft = $other->draftVersion) {
                        continue;
                    }
                    $blocks = self::retarget($draft->blocks, [$old => $next]);
                    if ($blocks !== $draft->blocks) {
                        $websites->saveDraft($site, $other, ['title' => $draft->title, 'blocks' => $blocks, 'seo' => $draft->seo], $actor);
                    }
                }
            }
            $redirects = $version->settings['legacy_redirects'] ?? [];
            if ($old !== $next) {
                $redirects = array_map(fn ($to) => $to === '/'.$old ? '/'.$next : $to, $redirects);
            }
            $websites->saveSiteDraft($site, $updates, $actor, $book, $redirects);
            $websites->recordEvent($site, $page, $actor, $remove ? 'page.removal_staged' : 'page.address_saved', ['from' => $old, 'to' => $next]);
        });
    }

    public static function publish(TenantSite $site, TenantSitePage $page, array $book): bool
    {
        if (! isset($book[$page->id]) || $page->slug === '/') {
            return true;
        }
        $entry = $book[$page->id];
        Cache::forget('managed-website:public:'.$site->id.':'.sha1($page->slug));
        if ($entry['removed']) {
            $page->forceFill(['published_version_id' => null])->save();

            return false;
        }
        if ($page->slug !== $entry['slug']) {
            self::assertFree($site, $entry['slug'], $page->id);
            $page->forceFill(['slug' => $entry['slug']])->save();
        }

        return true;
    }
}
