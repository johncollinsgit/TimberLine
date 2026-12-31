<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Operation;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

class ShopIntake
{
    public function preview(Identity $owner, array $source): string
    {
        $token = (string) Str::uuid();
        $content = Crypt::encrypt($source);
        // Keep short-lived previews bounded even on cache backends with small value limits.
        if (strlen($content) > 800000) {
            throw ValidationException::withMessages(['shop_preview' => 'This preview is too large. Try a smaller collection or split your product file.']);
        }
        if (! Cache::put($this->key($owner, $token), $content, now()->addMinutes(20))) {
            throw ValidationException::withMessages(['shop_preview' => 'Preview unavailable. Try again or enter your details by hand.']);
        }

        return $token;
    }

    public function read(Identity $owner, mixed $token): ?array
    {
        if (! is_string($token) || ! Str::isUuid($token)) {
            return null;
        }
        $value = Cache::get($this->key($owner, $token));

        return $value ? Crypt::decrypt($value) : null;
    }

    public function forget(Identity $owner, string $token): void
    {
        Cache::forget($this->key($owner, $token));
    }

    private function key(Identity $owner, string $token): string
    {
        return 'mm-intake:'.$owner->id.':'.$token;
    }

    public function draft(Maker $maker): Operation
    {
        return Operation::firstOrNew(['uuid' => (string) Uuid::uuid5(Uuid::NAMESPACE_URL, 'markets-and-makers/bring/'.$maker->id),
            'subject_id' => $maker->id, 'kind' => 'mm_bring_draft']);
    }

    public function stage(Operation $draft, array $source, Maker $maker, ?array $sharing = null): void
    {
        $selected = $this->sharedKeys($source, $sharing);
        $future = (bool) ($sharing['future'] ?? false);
        $before = $draft->payload;
        $binding = match ($source['type']) {
            'shopify' => ['type', 'install_id', 'installed_at', 'label'],
            'everbranch' => ['type', 'tenant_id', 'site_id', 'collection_id'],
            default => [],
        };
        if ($before && $binding && Arr::only($before, $binding) === Arr::only($source, $binding)) {
            // Keep deliberate checks and unchecks when refreshing the same private preview.
            $oldKeys = array_column($before['items'], 'key');
            $saved = array_intersect($draft->result['selected'] ?? [], array_column($source['items'], 'key'));
            $selected = array_values(array_unique([...$saved, ...array_diff($selected, $oldKeys)]));
            $future = (bool) ($draft->result['future'] ?? false);
        }
        $draft->fill(['status' => 'draft', 'payload' => $this->defaults($source, $maker), 'result' => [
            'revision' => (string) Str::uuid(), 'selected' => $selected, 'future' => $future,
        ]])->save();
    }

    public function sharedKeys(array $source, ?array $sharing): array
    {
        $keys = array_column($source['items'], 'key');

        return array_values(($sharing['future'] ?? false)
            ? array_diff($keys, $sharing['exclude'] ?? [])
            : array_intersect($keys, $sharing['include'] ?? []));
    }

    private function defaults(array $source, Maker $maker): array
    {
        $category = $maker->private_details['bring_category'] ?? null;
        if ($category && in_array($source['type'], ['website', 'csv'], true)) {
            foreach ($source['items'] as $index => $item) {
                if ($item['category'] === 'Locally made') {
                    $source['items'][$index]['category'] = $category;
                }
            }
        }

        return $source;
    }

    /** Site and CSV previews can only create private drafts, never connected inventory. */
    public function createDrafts(Maker $maker, array $source, array $selected): int
    {
        abort_unless(in_array($source['type'], ['website', 'csv'], true), 422);
        $source = $this->defaults($source, $maker);
        $id = $maker->id;
        $slugFor = fn ($key) => 'brought-'.hash('sha256', $id.'|'.$source['label'].'|'.$key);
        $legacy = $maker->listings()->whereIn('slug', array_map($slugFor, array_column($source['items'], 'previous_key')))
            ->get(['slug', 'title', 'variant_label'])->keyBy('slug');
        $added = 0;
        $measures = $references = [];
        $families = [];
        if (! empty($source['galleries'])) {
            // Later selections from the same store can join an earlier private
            // family without renaming or overwriting the maker's existing options.
            $products = [];
            foreach ($source['items'] as $item) {
                $products[$slugFor($item['key'])] = $item['product'];
            }
            foreach ($maker->listings()->whereIn('slug', array_keys($products))->whereNotNull('variant_family_id')->get(['slug', 'variant_family_id']) as $existing) {
                $families[$products[$existing->slug]] = $existing->variant_family_id;
            }
        }
        foreach ($source['items'] as $item) {
            if (! in_array($item['key'], $selected, true)) {
                continue;
            }
            $prior = isset($item['previous_key']) ? $legacy->get($slugFor($item['previous_key'])) : null;
            if ($prior && $prior->title === $item['title'] && (string) $prior->variant_label === $item['option']) {
                continue;
            }
            $slug = $slugFor($item['key']);
            $gallery = $source['galleries'][$item['product']] ?? [];
            $images = array_values(array_unique(array_filter([$item['photo'], ...$gallery])));
            $listing = $maker->listings()->firstOrCreate(['slug' => $slug], [
                'title' => $item['title'], 'variant_label' => filled($item['option']) ? $item['option'] : null, 'description' => $item['description'],
                'category' => $item['category'], 'images' => $images, 'price_cents' => $item['price'],
                'shipping' => false, 'status' => 'pending',
            ]);
            if ($listing->wasRecentlyCreated && isset($source['galleries'][$item['product']]) && filled($item['option'])) {
                $families[$item['product']] ??= $listing->id;
                $listing->update(['variant_family_id' => $families[$item['product']]]);
            }
            $added += (int) $listing->wasRecentlyCreated;
            if ($listing->wasRecentlyCreated && ! empty($item['reference'])) {
                $references[$listing->id] = $item['reference'];
            }
            $physical = array_filter(['weight' => $item['weight_oz'] ?? null, ...Arr::only($item, ['length', 'width', 'height'])]);
            if ($listing->wasRecentlyCreated && $physical) {
                $measures[$listing->id] = $physical;
            }
        }
        if ($measures || $references) {
            $details = $maker->private_details ?? [];
            $details['import_measures'] = $measures + ($details['import_measures'] ?? []);
            $details['import_references'] = $references + ($details['import_references'] ?? []);
            $maker->update(['private_details' => $details]);
        }

        return $added;
    }
}
