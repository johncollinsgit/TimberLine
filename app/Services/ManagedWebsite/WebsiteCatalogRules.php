<?php

namespace App\Services\ManagedWebsite;

use App\Models\TenantSite;
use App\Models\User;
use App\Models\WebsiteCollection;
use App\Models\WebsiteProduct;
use Illuminate\Validation\ValidationException;

class WebsiteCatalogRules
{
    public const PRODUCTS = 25;

    public const COLLECTIONS = 5;

    public const ADDRESS_MESSAGES = [
        'handle.unique' => 'That address is taken. Try a different ending.',
        'handle.regex' => 'Use lowercase letters, numbers and single hyphens.',
        'handle.required' => 'Enter the address ending.',
        'handle.max' => 'Use at most 160 characters for the address ending.',
    ];

    /** Inspect the uploaded bytes even when a file picker sends no Content-Type. */
    public static function photoRules(int $maxKilobytes): array
    {
        return ['bail', 'required', 'file', 'max:'.$maxKilobytes, 'mimetypes:image/jpeg,image/png,image/webp,image/avif', 'dimensions:min_width=1,min_height=1'];
    }

    /** Called after the site lock. Trial limits are independent of the immutable clock. */
    public function checkTrial(TenantSite $site, User $actor, WebsiteCollection|WebsiteProduct $record, string $status, array $photos): void
    {
        $policy = app(ManagedWebsiteSelfServicePolicy::class);
        if (! $policy->unpaidTrial($site->tenant)) {
            return;
        }

        abort_unless($actor->hasVerifiedEmail() && $actor->tenants()->whereKey($site->tenant_id)
            ->wherePivot('role', 'owner')->wherePivot('membership_active', true)->exists(), 403);
        abort_unless($policy->draftEditable($site->tenant) && $status === 'draft'
            && (! $record->exists || $record->status === 'draft'), 423, 'Your trial saves private drafts only.');
        $products = $record instanceof WebsiteProduct;
        $limit = $products ? self::PRODUCTS : self::COLLECTIONS;
        if (! $record->exists && $record->newQuery()->forTenantId($site->tenant_id)->where('tenant_site_id', $site->id)->count() >= $limit) {
            throw ValidationException::withMessages(['title' => 'Your private trial includes '.$limit.($products ? ' products.' : ' collections.').' Edit a draft or activate your plan to add more.']);
        }
        foreach (array_filter($photos) as $photo) {
            if (! str_starts_with($photo, '/website-catalog-media/')
                && ! in_array($photo, app(WebsiteStarterCatalog::class)->approvedPhotoPaths(), true)) {
                throw ValidationException::withMessages(['image' => 'Use a photo from your website library during the trial.']);
            }
        }
    }

    /** Keep earlier URLs reserved to the same record, including after an archive. */
    public function aliases(TenantSite $site, WebsiteCollection|WebsiteProduct $record, string $handle): array
    {
        $path = ($record instanceof WebsiteProduct ? '/products/' : '/collections/').$handle;
        if (isset($site->draftSiteVersion?->settings['legacy_redirects'][$path]) || isset($site->publishedSiteVersion?->settings['legacy_redirects'][$path])) {
            throw ValidationException::withMessages(['handle' => 'This address already redirects. Remove the redirect and publish before using it.']);
        }
        $source = $record instanceof WebsiteProduct ? 'service_details' : 'seo';
        $previous = data_get($record->{$source}, 'handle_history', []);
        if ($record->handle === $handle) {
            return $previous;
        }
        if ($record->newQuery()->forTenantId($site->tenant_id)->where('tenant_site_id', $site->id)
            ->when($record->exists, fn ($query) => $query->whereKeyNot($record->getKey()))
            ->whereJsonContains($source.'->handle_history', $handle)->exists()) {
            throw ValidationException::withMessages(['handle' => 'Another item uses this address for a redirect. Choose a new address.']);
        }

        return array_values(array_diff(array_unique(array_filter([...$previous, $record->handle], 'filled')), [$handle]));
    }

    public function matches(WebsiteProduct $product, array $rule): bool
    {
        $field = $rule['field'];
        $text = (string) data_get($product->service_details, $field);
        $values = $field === 'tags' ? explode(',', $text) : [$text];

        return $product->status !== 'archived' && collect($values)->contains(fn (string $value) => mb_strtolower(trim($value)) === mb_strtolower(trim($rule['value'])));
    }

    /** Manual selection cannot override an automatic collection. */
    public function membership(TenantSite $site, WebsiteProduct $product, array $selection): array
    {
        $groups = WebsiteCollection::query()->forTenantId($site->tenant_id)->where('tenant_site_id', $site->id)
            ->whereNotNull('seo->membership_rule')->get();
        foreach ($groups as $group) {
            $selection = array_diff($selection, [$group->id]);
            if ($this->matches($product, $group->seo['membership_rule'])) {
                $selection[] = $group->id;
            }
        }

        return array_values(array_unique($selection));
    }
}
