<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Membership;
use Illuminate\Support\Collection;

class CommunityAuthors
{
    public function postChoices(Identity $identity): Collection
    {
        return $this->choices($identity)->filter(fn ($actor) => $actor['kind'] !== 'customer' || config('marketplace.customer_posts'));
    }

    public function choices(Identity $identity): Collection
    {
        $choices = collect(['customer' => ['kind' => 'customer', 'name' => 'Yourself', 'maker_id' => null, 'market_id' => null]]);
        $makers = Maker::where('status', 'approved')->whereIn('id', Membership::select('maker_id')
            ->where('identity_id', $identity->id)->where('role', 'owner')->where('active', true))->orderBy('name')->get(['id', 'name']);
        foreach ($makers as $maker) {
            $choices->put('maker:'.$maker->id, ['kind' => 'maker', 'name' => $maker->name, 'maker_id' => $maker->id, 'market_id' => null]);
        }

        $markets = Market::where('status', 'published')->whereNull('superseded_by_market_id')->whereIn('id', MarketOrganizer::select('market_id')
            ->where('identity_id', $identity->id)->where('status', 'approved'))->orderBy('name')->orderBy('starts_at')->get(['id', 'name', 'timezone', 'starts_at', 'ends_at']);
        foreach ($markets as $market) {
            $start = $market->starts_at->copy()->timezone($market->timezone);
            $end = $market->ends_at->copy()->timezone($market->timezone);
            $day = $start->format($start->year === now($market->timezone)->year ? 'M j' : 'M j, Y');
            $time = $start->format($start->minute ? 'g:i a T' : 'g a T');
            $date = $market->dateLabel();
            $choices->put('market:'.$market->id, ['kind' => 'market', 'name' => $market->name, 'date' => $date,
                'short_date' => $start->isSameDay($end) ? "$day · $time" : $date, 'maker_id' => null, 'market_id' => $market->id]);
        }

        return $choices;
    }
}
