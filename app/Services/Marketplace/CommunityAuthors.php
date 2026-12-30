<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Membership;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CommunityAuthors
{
    /** One lookup per viewer, even when Watch renders several comment panels. */
    public function commentName(Identity $viewer): string
    {
        $attributes = request()->attributes;
        $key = 'marketplace.comment_name.'.$viewer->id;
        if (! $attributes->has($key)) {
            $attributes->set($key, (string) app(MakerCommunity::class)->names('person', [$viewer->id])->get($viewer->id));
        }

        return $attributes->get($key);
    }

    /** Resolve one page of published bylines without exposing a profile record on the entry. */
    public function attachProfiles(Collection $entries, ?Identity $viewer): void
    {
        $personal = $entries->filter(fn ($entry) => $entry instanceof CommunityEntry && $entry->actor_kind === 'customer'
            && ! $entry->maker_id && ! $entry->market_id && filled($entry->public_name) && $entry->public_name !== 'Market member');
        if ($personal->isEmpty()) {
            return;
        }

        $posts = $personal->whereNull('parent_id')->whereNull('video_id');
        $profiles = app(MakerCommunity::class)->discoverablePeople($viewer)
            ->whereIn('p.identity_id', $personal->pluck('identity_id')->unique())
            ->get(['p.identity_id', 'p.public_name', ...($posts->isEmpty() ? [] : ['p.showcase', 'p.spotlight_id', 'p.public_portrait'])])->keyBy('identity_id');
        $circlePosts = $posts->isEmpty() || $profiles->isEmpty() ? collect() : DB::table('marketplace_circle_posts as post')
            ->join('marketplace_community_entries as entry', 'entry.id', '=', 'post.entry_id')
            ->join('marketplace_circle_members as seat', 'seat.circle_id', '=', 'post.circle_id')
            ->where('seat.actor_kind', 'person')->where('seat.status', 'member')->whereColumn('seat.actor_id', 'entry.identity_id')
            ->whereIn('post.entry_id', $posts->pluck('id'))->pluck('post.entry_id')->flip();

        foreach ($personal as $entry) {
            $profile = $profiles->get($entry->identity_id);
            // Comments use a chosen byline. Ordinary posts also have a separate Show on profile choice.
            $entry->linksToProfile = $profile && $profile->public_name === $entry->public_name
                && ($entry->parent_id || $entry->video_id || $circlePosts->has($entry->id)
                    || in_array($entry->id, ShopperShowcase::postIds($profile), true));
            $entry->authorPortrait = $entry->linksToProfile && ! $entry->parent_id && ! $entry->video_id ? $profile->public_portrait : null;
        }
    }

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
