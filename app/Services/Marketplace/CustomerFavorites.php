<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\CustomerTopEight;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\MakerVideoTag;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CustomerFavorites
{
    public const TOP_EIGHT_LIMIT = 8;

    // The preference key includes kind. Referral IDs and native listing IDs have independent namespaces.
    private const REFERRAL = 'referral';

    public const SAVED_KINDS = ['saved', 'selection', 'video_tag', self::REFERRAL];

    public function savedReferralIds(?Identity $identity): Collection
    {
        return $identity ? DB::table('marketplace_product_preferences')
            ->where(['identity_id' => $identity->id, 'kind' => self::REFERRAL])
            ->orderByDesc('created_at')->orderByDesc('listing_id')->pluck('listing_id')->map(fn ($id) => (int) $id) : collect();
    }

    public function saveReferral(Identity $identity, int $preferenceId, bool $selected): void
    {
        $this->setProductKey($identity, $preferenceId, self::REFERRAL, $selected);
    }

    public function productPreferences(Identity $identity, Listing $listing): Collection
    {
        return DB::table('marketplace_product_preferences')
            ->where(['identity_id' => $identity->id, 'listing_id' => $listing->id])->pluck('kind');
    }

    public function setPreference(Identity $identity, Listing $listing, string $kind, bool $selected): void
    {
        $this->setProductKey($identity, $listing->id, $kind, $selected);
    }

    public function saveSelection(Identity $identity, int $selection, bool $selected): void
    {
        DB::transaction(function () use ($identity, $selection, $selected) {
            $this->setProductKey($identity, $selection, 'selection', $selected);
            // Older Shorts saved a tag instead. Clear its aliases only on an explicit shopper action.
            $aliases = $this->savedTagSelections($identity)->filter(fn ($id) => $id === $selection)->keys();
            if ($aliases->isNotEmpty()) {
                DB::table('marketplace_product_preferences')->where(['identity_id' => $identity->id, 'kind' => 'video_tag'])
                    ->whereIn('listing_id', $aliases)->delete();
            }
        });
    }

    public function saveTag(Identity $identity, int $tag, bool $selected): void
    {
        $this->setProductKey($identity, $tag, 'video_tag', $selected);
    }

    public function savedTags(Identity $identity)
    {
        return $this->publicTags()
            ->whereIn('id', DB::table('marketplace_product_preferences')->where(['identity_id' => $identity->id, 'kind' => 'video_tag'])->select('listing_id'));
    }

    private function publicTags()
    {
        return MakerVideoTag::where('active', true)
            ->whereIn('video_id', MakerVideo::published()->select('marketplace_videos.id'));
    }

    public function savedTagSelections(Identity $identity): Collection
    {
        return TaggedStoreOptions::forTags($this->savedTags($identity)->where('product_key', 'like', 'shopify:%')
            ->get(['id', 'video_id', 'product_key']));
    }

    public function savedSelections(Identity $identity, ?Collection $aliases = null)
    {
        $legacy = $aliases ?? $this->savedTagSelections($identity);

        return ChannelVariant::publiclyVisible()->with('maker')
            ->where(fn ($query) => $query->whereIn('id', DB::table('marketplace_product_preferences')
                ->where(['identity_id' => $identity->id, 'kind' => 'selection'])->select('listing_id'))
                ->orWhereIn('id', $legacy->values()));
    }

    public function unavailableSaves(Identity $identity, Collection $publicReferrals): LengthAwarePaginator
    {
        $public = [
            'saved' => Listing::publiclyVisible()->select('marketplace_listings.id'),
            'selection' => ChannelVariant::publiclyVisible()->select('marketplace_channel_variants.id'),
            'video_tag' => $this->publicTags()->select('id'),
            self::REFERRAL => $publicReferrals->all(),
        ];

        // Read only the shopper's preference. Never fill a hidden card with the maker's draft data.
        return DB::table('marketplace_product_preferences')->where('identity_id', $identity->id)
            ->where(function ($query) use ($public) {
                foreach ($public as $kind => $ids) {
                    $query->orWhere(fn ($items) => $items->where('kind', $kind)->whereNotIn('listing_id', $ids));
                }
            })
            ->latest('created_at')->orderBy('kind')->orderByDesc('listing_id')
            ->paginate(8, ['kind', 'listing_id'], 'unavailable')->withQueryString()->fragment('unavailable-saves');
    }

    public function removeSave(Identity $identity, string $kind, int $id): void
    {
        if ($kind === 'selection') {
            $this->saveSelection($identity, $id, false);
        } else {
            $this->setProductKey($identity, $id, $kind, false);
        }
    }

    private function setProductKey(Identity $identity, int $id, string $kind, bool $selected): void
    {
        $key = ['identity_id' => $identity->id, 'listing_id' => $id, 'kind' => $kind];
        if ($selected) {
            DB::table('marketplace_product_preferences')->insertOrIgnore([...$key, 'created_at' => now()]);
        } else {
            DB::table('marketplace_product_preferences')->where($key)->delete();
        }
    }

    public function products(Identity $identity, string $kind): LengthAwarePaginator
    {
        return $this->productQuery($identity, $kind)
            ->paginate(8, ['marketplace_listings.*'], $kind)->withQueryString();
    }

    /** Product links based on the current local catalog. The item page rechecks buying options. */
    public function forEmptyBag(Identity $identity): Collection
    {
        $native = $this->productQuery($identity, 'saved')->where('stock_quantity', '>', 0)
            ->limit(2)->get(['marketplace_listings.*'])->map(fn (Listing $listing) => [
                'title' => $listing->title,
                'option' => $listing->variant_label,
                'maker' => $listing->maker->name,
                'price' => $listing->price_cents,
                'photo' => $listing->images[0] ?? null,
                'url' => route('marketplace.public.product', $listing->slug),
            ])->toBase();
        $store = $this->savedSelections($identity)->where('snapshot->available', true)->latest('id')->limit(2)
            ->get()->map(fn ($selection) => [
                'title' => $selection->title,
                'option' => ($selection->snapshot['option'] ?? null) === 'Default Title' ? null : ($selection->snapshot['option'] ?? null),
                'maker' => $selection->maker->name,
                'price' => $selection->snapshot['price_cents'] ?? null,
                'photo' => $selection->snapshot['photo'] ?? null,
                'url' => route('marketplace.public.selected-catalog.visit', $selection->id),
            ]);

        return $native->concat($store)->take(3);
    }

    private function productQuery(Identity $identity, string $kind): Builder
    {
        return Listing::publiclyVisible()->with('maker')
            ->join('marketplace_product_preferences as preference', 'preference.listing_id', '=', 'marketplace_listings.id')
            ->where('preference.identity_id', $identity->id)->where('preference.kind', $kind)
            ->orderByDesc('preference.created_at')->orderByDesc('preference.listing_id');
    }

    public function makers(?CustomerTopEight $list): Collection
    {
        $ids = collect($list?->maker_ids ?? []);
        if ($ids->isEmpty()) {
            return collect();
        }
        $approved = Maker::where('status', 'approved')->whereKey($ids)->get()->keyBy('id');

        return $ids->map(fn (int $id) => $approved->get($id))->filter()->values();
    }

    // Legacy link-only lists never gain a named audience just because the profile UI changed.
    public static function profileChoice(?object $person, ?CustomerTopEight $list): bool
    {
        return ShopperShowcase::choices($person)['share_top_eight'] ?? (bool) ($person?->share_passport && $list?->share_key);
    }

    public function onProfile(Identity $identity, ?CustomerTopEight $list): bool
    {
        if (! ShopperShowcase::enabled()) {
            return false;
        }
        $profile = DB::table('marketplace_social_people')->where('identity_id', $identity->id)
            ->where('discoverable', true)->first(['share_passport', 'showcase']);

        return $profile && self::profileChoice($profile, $list);
    }

    public function changeMaker(Identity $identity, Maker $maker, string $action, ?int $position, bool $shared = false, bool $onProfile = false): void
    {
        DB::transaction(function () use ($identity, $maker, $action, $position, $shared, $onProfile): void {
            $list = $this->lockedList($identity);
            $ids = $this->makers($list)->pluck('id')->all();
            $current = array_search($maker->id, $ids, true);

            if ($action === 'add' && $current === false) {
                if ($shared !== ($list->share_key !== null) || $onProfile !== $this->onProfile($identity, $list)) {
                    throw ValidationException::withMessages(['maker' => 'Your sharing setting changed. Check Your Top 8 before adding this maker.']);
                }
                if (count($ids) >= self::TOP_EIGHT_LIMIT) {
                    throw ValidationException::withMessages(['maker' => 'Your Top 8 is full. Remove a maker before adding another.']);
                }
                $ids[] = $maker->id;
                app(MarketplaceNotifications::class)->topEight($identity, $maker, $list->share_key !== null);
            } elseif ($action === 'remove' && $current !== false) {
                array_splice($ids, $current, 1);
            } elseif ($action === 'rank') {
                if ($current === false || $position > count($ids)) {
                    throw ValidationException::withMessages(['position' => 'Your Top 8 has changed. Choose a current maker and position.']);
                }
                array_splice($ids, $current, 1);
                array_splice($ids, $position - 1, 0, [$maker->id]);
            }

            $list->maker_ids = $ids;
            if ($ids === []) {
                $list->share_key = null;
            }
            $list->save();
        }, 3);
    }

    public function share(Identity $identity, bool $enabled): void
    {
        DB::transaction(function () use ($identity, $enabled): void {
            $list = $this->lockedList($identity);
            if ($enabled && $list->share_key === null) {
                $makers = $this->makers($list);
                if ($makers->isEmpty()) {
                    throw ValidationException::withMessages(['sharing' => 'Add a maker before sharing your Top 8.']);
                }
                foreach ($makers as $maker) {
                    app(MarketplaceNotifications::class)->topEight($identity, $maker, true);
                }
            }
            $list->share_key = $enabled ? ($list->share_key ?? (string) Str::uuid()) : null;
            $list->save();
        }, 3);
    }

    private function lockedList(Identity $identity): CustomerTopEight
    {
        // The identity row also serializes concurrent changes to a shopper's first list.
        Identity::whereKey($identity->id)->where('active', true)->lockForUpdate()->firstOrFail();

        return CustomerTopEight::firstOrNew(['identity_id' => $identity->id], ['maker_ids' => []]);
    }
}
