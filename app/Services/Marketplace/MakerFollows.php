<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use Illuminate\Support\Facades\DB;

class MakerFollows
{
    public function unfollow(Identity $identity, Maker $maker): void
    {
        DB::transaction(function () use ($identity, $maker): void {
            $conversations = app(MakerConversations::class);
            $conversations->stop($identity->id, $maker->id);
            $conversations->follow($identity->id, $maker->id)->delete();
        }, 3);
    }

    public function follow(Identity $identity, Maker $maker): void
    {
        DB::transaction(function () use ($identity, $maker): void {
            if (DB::table('marketplace_maker_follows')->insertOrIgnore(['identity_id' => $identity->id, 'maker_id' => $maker->id])) {
                app(MarketplaceNotifications::class)->followed($identity, $maker);
            }
        });
    }
}
