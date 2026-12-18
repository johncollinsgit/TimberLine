<?php

namespace App\Services\ManagedWebsite;

use App\Models\TenantSite;
use App\Models\WebsiteCollection;
use App\Models\WebsiteProduct;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;

/** Imported paths belong to the store and go live with the next site publication. */
final class WebsiteRedirects
{
    public static function campaign(Request $request): array
    {
        return array_filter($request->query->all(), static fn ($value, $key) => is_string($value)
            && strlen($value) <= 256 && in_array($key, ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'], true), ARRAY_FILTER_USE_BOTH);
    }

    public static function url(Request $request, string $path, ?TenantSite $site = null): string
    {
        $query = self::campaign($request);
        if ($site && preg_match('#^/products/([a-z0-9-]+)$#D', $path, $product) && $request->query->has('variant')) {
            $id = $request->query('variant');
            abort_unless(is_string($id) && ctype_digit($id) && WebsiteProduct::query()
                ->forTenantId($site->tenant_id)->where('tenant_site_id', $site->id)
                ->where('handle', $product[1])->where('status', 'active')
                ->whereHas('variants', fn ($q) => $q->whereKey((int) $id)->where('tenant_id', $site->tenant_id))->exists(), 404);
            $query = ['variant' => (int) $id] + $query;
        }
        if (str_starts_with($path, '/shop?collection=')) {
            foreach (['q', 'category', 'page'] as $key) {
                $value = $request->query($key);
                if (is_string($value) && strlen($value) <= 100 && ($key !== 'page' || (ctype_digit($value) && (int) $value > 0 && (int) $value <= 10000))) {
                    $query[$key] = $value;
                }
            }
        }

        return $path.($query ? (str_contains($path, '?') ? '&' : '?').http_build_query($query) : '');
    }

    public function csv(UploadedFile $file): array
    {
        $rows = [];
        $stream = $file->openFile();
        while (! $stream->eof()) {
            $pair = $stream->fgetcsv(',', '"', '');
            if (! $pair || $pair === [null]) {
                continue;
            }
            $pair = array_map(fn ($value) => trim((string) $value), $pair);
            $pair[0] = preg_replace('/^\xEF\xBB\xBF/', '', $pair[0]);
            if ($rows === [] && in_array(array_map('strtolower', $pair), [['from', 'to'], ['redirect from', 'redirect to']], true)) {
                continue;
            }
            if (count($pair) !== 2 || count($rows) >= 200) {
                $this->invalid('Use two columns, From and To, with up to 200 redirects per file.');
            }
            $rows[] = ['from' => $pair[0], 'to' => $pair[1]];
        }
        if (! $rows) {
            $this->invalid('Choose a CSV with at least one redirect.');
        }

        return $rows;
    }

    public function validate(TenantSite $site, array $rows, bool $edit = false): array
    {
        $existing = $site->draftSiteVersion?->settings['legacy_redirects'] ?? [];
        $changes = [];
        foreach ($rows as $i => $row) {
            $source = $row['from'];
            $label = 'Row '.($i + 1).'. ';
            if (! preg_match('#^/[a-z0-9][a-z0-9_-]*(?:/[a-z0-9][a-z0-9_-]*)*$#D', $source) || strlen($source) > 255
                || preg_match('#^/(?:admin|api|account|cart|checkout|invoices|orders|login|logout|auth|webhooks|website|workspace|dashboard|payments|shop)(?:/|$)#', $source)) {
                $this->invalid($label.'Enter a public path such as /pages/our-story.');
            }
            if (isset($changes[$source]) || isset($existing[$source]) !== $edit || $this->taken($site, $source)) {
                $this->invalid($label.$source.' already has a destination or is unavailable.');
            }
            $target = $this->destination($site, $row['to'], true);
            if (! $target || $source === $target) {
                $this->invalid($label.'Choose an existing page, active product or collection in this store.');
            }
            $changes[$source] = $target;
        }

        return $changes;
    }

    private function taken(TenantSite $site, string $source): bool
    {
        if (preg_match('#^/products/([a-z0-9-]+)$#D', $source, $m)) {
            return WebsiteProduct::query()->forTenantId($site->tenant_id)->where('tenant_site_id', $site->id)
                ->where(fn ($q) => $q->where('handle', $m[1])->orWhereJsonContains('service_details->handle_history', $m[1]))->exists();
        }
        if (preg_match('#^/collections/([a-z0-9-]+)$#D', $source, $m)
            && WebsiteCollection::query()->forTenantId($site->tenant_id)->where('tenant_site_id', $site->id)
                ->where(fn ($q) => $q->where('handle', $m[1])->orWhereJsonContains('seo->handle_history', $m[1]))->exists()) {
            return true;
        }
        try {
            if (! app('router')->getRoutes()->match(Request::create($source))->isFallback) {
                return true;
            }
        } catch (MethodNotAllowedHttpException) {
            return true;
        }
        foreach ($site->pages as $page) {
            if (in_array(substr($source, 1), [$page->slug, WebsitePageAddresses::slug($site, $page),
                ...($site->draftSiteVersion?->settings['page_addresses'][$page->id]['aliases'] ?? [])], true)) {
                return true;
            }
        }

        return false;
    }

    public function published(TenantSite $site, string $source): ?string
    {
        $target = $site->publishedSiteVersion?->settings['legacy_redirects'][$source] ?? null;
        if (! $target && preg_match('#^/collections/([a-z0-9-]+)$#D', $source, $match)) {
            $target = '/shop?collection='.$match[1];
        }

        return is_string($target) ? $this->destination($site, $target, false) : null;
    }

    private function destination(TenantSite $site, string $path, bool $draft): ?string
    {
        if (in_array($path, ['/', '/shop'], true)) {
            return $path;
        }
        if (preg_match('#^/(products/|collections/|shop\?collection=)([a-z0-9-]+)$#D', $path, $match)) {
            $product = $match[1] === 'products/';
            $history = $product ? 'service_details->handle_history' : 'seo->handle_history';
            $query = $product ? WebsiteProduct::query() : WebsiteCollection::query();
            $row = $query->forTenantId($site->tenant_id)->where('tenant_site_id', $site->id)->where('status', 'active')
                ->when($product && data_get($site->publishedSiteVersion?->settings, 'domain_choice') === 'everbranch_subdomain', fn ($q) => $q->where('product_type', 'quote'))
                ->where(fn ($q) => $q->where('handle', $match[2])->orWhereJsonContains($history, $match[2]))->first(['handle']);

            return $row ? ($product ? '/products/' : '/shop?collection=').$row->handle : null;
        }
        if (! preg_match('#^/([a-z0-9-]+)$#D', $path, $match)) {
            return null;
        }
        $book = ($draft ? $site->draftSiteVersion : $site->publishedSiteVersion)?->settings['page_addresses'] ?? [];
        foreach ($site->pages as $page) {
            $address = $book[$page->id] ?? [];
            if (($address['removed'] ?? false) || (! $draft && ! $page->published_version_id)) {
                continue;
            }
            $current = $address['slug'] ?? $page->slug;
            if (in_array($match[1], [$current, $page->slug, ...($address['aliases'] ?? [])], true)) {
                return '/'.$current;
            }
        }

        return null;
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['redirects' => $message]);
    }
}
