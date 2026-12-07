<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Membership;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CommunityAuthors
{
    public function choices(Identity $identity): Collection
    {
        $choices = collect(['customer' => ['kind' => 'customer', 'name' => 'Yourself', 'maker_id' => null, 'market_id' => null]]);
        $makers = Maker::where('status', 'approved')->whereIn('id', Membership::select('maker_id')
            ->where('identity_id', $identity->id)->where('role', 'owner')->where('active', true))->orderBy('name')->get(['id', 'name']);
        foreach ($makers as $maker) {
            $choices->put('maker:'.$maker->id, ['kind' => 'maker', 'name' => $maker->name, 'maker_id' => $maker->id, 'market_id' => null]);
        }

        if (Schema::hasTable('marketplace_market_organizers')) {
            $markets = Market::where('status', 'published')->whereIn('id', DB::table('marketplace_market_organizers')->select('market_id')
                ->where('identity_id', $identity->id)->where('status', 'approved'))->orderBy('name')->get(['id', 'name']);
            foreach ($markets as $market) {
                $choices->put('market:'.$market->id, ['kind' => 'market', 'name' => $market->name, 'maker_id' => null, 'market_id' => $market->id]);
            }
        }

        return $choices;
    }
}
