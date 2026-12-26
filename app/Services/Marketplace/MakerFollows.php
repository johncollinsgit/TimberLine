<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use Illuminate\Support\Facades\DB;

class MakerFollows
{
    public function counts(array $makers): array
    {
        return DB::table('marketplace_maker_follows as follows')
            ->join('marketplace_identities as members', 'members.id', '=', 'follows.identity_id')
            ->where('members.active', true)->whereIn('follows.maker_id', $makers)
            ->groupBy('follows.maker_id')->selectRaw('follows.maker_id, count(*) as total')
            ->pluck('total', 'maker_id')->all();
    }

    public function unfollow(Identity $identity, Maker $maker): void
    {
        DB::transaction(function () use ($identity, $maker): void {
            $conversations = app(MakerConversations::class);
            // stop() locks the shopper first, in the same order as profile edits and follows.
            $conversations->stop($identity->id, $maker->id);
            $profile = $this->lockedProfile($identity->id);
            $conversations->follow($identity->id, $maker->id)->delete();
            $this->updateProfile($profile, $maker->id, false);
        }, 3);
    }

    public function follow(Identity $identity, Maker $maker): void
    {
        DB::transaction(function () use ($identity, $maker): void {
            Identity::where('active', true)->lockForUpdate()->findOrFail($identity->id, ['id']);
            $profile = $this->lockedProfile($identity->id);
            if (DB::table('marketplace_maker_follows')->insertOrIgnore(['identity_id' => $identity->id, 'maker_id' => $maker->id])) {
                $this->updateProfile($profile, $maker->id, true);
                app(MarketplaceNotifications::class)->followed($identity, $maker);
            }
        }, 3);
    }

    public static function publicIds(mixed $ids): array
    {
        return is_array($ids) && array_is_list($ids)
            ? array_values(array_filter($ids, fn ($id) => is_int($id) && $id > 0))
            : [];
    }

    private function lockedProfile(int $identity): ?object
    {
        return DB::table('marketplace_social_people')->where('identity_id', $identity)->lockForUpdate()
            ->first(['identity_id', 'discoverable', 'showcase', 'profile_revision']);
    }

    /** Only new follows inherit the current preference. Unfollowing always clears the old choice. */
    private function updateProfile(?object $profile, int $maker, bool $following): void
    {
        if (! $profile) {
            return;
        }
        $choices = ShopperShowcase::choices($profile);
        $publish = $following && $profile->discoverable && ($choices['share_following'] ?? false) === true && ShopperShowcase::enabled();
        $ids = self::publicIds($choices['public_follow_ids'] ?? []);
        if ($publish === in_array($maker, $ids, true)) {
            return;
        }
        $choices['public_follow_ids'] = $publish ? [...$ids, $maker] : array_values(array_diff($ids, [$maker]));
        DB::table('marketplace_social_people')->where('identity_id', $profile->identity_id)->update([
            'showcase' => json_encode($choices, JSON_THROW_ON_ERROR),
            'profile_revision' => $profile->profile_revision + 1,
        ]);
    }
}
