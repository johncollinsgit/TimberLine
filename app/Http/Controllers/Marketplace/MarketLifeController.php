<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\LocalCampaign;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Services\Marketplace\MakerFollows;
use App\Services\Marketplace\MakerPlus;
use App\Services\Marketplace\MarketApplications;
use App\Services\Marketplace\MarketConnections;
use App\Services\Marketplace\MarketMondays;
use App\Services\Marketplace\MarketNotices;
use App\Services\Marketplace\MarketPerks;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketReminders;
use App\Services\Marketplace\PaidMarketAttendance;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\HttpException;

class MarketLifeController extends Controller
{
    public function __construct(private MarketplaceAccess $access) {}

    private function member(Request $request): Identity
    {
        $identity = $this->access->identity($request);
        abort_unless($identity, 403);

        return $identity;
    }

    public function index(Request $request, MarketConnections $connections, MarketPerks $perks, MarketMondays $mondays)
    {
        $identity = $this->access->identity($request);
        if (! $identity) {
            return redirect()->route('marketplace.public.account', ['role' => 'customer'])
                ->with('status', 'Sign in to open My Markets from your account.');
        }

        $member = $identity->id;
        $preferences = DB::table('marketplace_market_preferences')->where('identity_id', $member)->first();
        $areas = MarketMondays::AREAS;
        $delivery = $mondays->deliveryEnabled();
        $saved = Market::whereIn('id', DB::table('marketplace_saved_events')->where('identity_id', $member)->select('market_id'))
            ->where('status', 'published')->whereNull('superseded_by_market_id')->where('ends_at', '>', now())
            ->orderBy('starts_at')->limit(6)->get();
        $purchases = $preferences?->passport_at ? $perks->purchases($member) : [];
        $choices = $connections->choices($identity, null, $purchases);
        $counts = $preferences?->passport_at ? $perks->counts($member) : [];
        $markets = Market::where('status', 'published')->whereNull('superseded_by_market_id')
            ->whereIn('id', [...array_column($purchases, 'market_id'), ...array_keys($counts)])->pluck('name', 'id');
        $makers = $choices['makers']->pluck('name', 'id');
        $stamps = collect($purchases)->reject(fn ($row) => $row['stamped'] || ! isset($markets[$row['market_id']]))
            ->map(fn ($row) => [
                'market' => $markets[$row['market_id']], 'maker' => $makers[$row['maker_id']] ?? 'Market purchase',
                'kind' => $row['source_kind'] === 'pickup' ? 'Pickup' : 'At the booth',
                'receipt' => Crypt::encryptString(json_encode(['member' => $member] + $row, JSON_THROW_ON_ERROR)),
            ]);

        // Already claimed codes stay available if the customer later stops collecting stamps.
        $claims = DB::table('marketplace_perk_claims')->where('identity_id', $member)->get()->keyBy('campaign_id');
        $offers = LocalCampaign::active()->with('market')->where('kind', 'perk')->where('cost_cents', '>', 0)
            ->where('threshold', '>', 0)->whereNotNull('reference_hash')->whereNotNull('funding_reference')
            ->where(fn ($query) => $query->whereIn('id', $claims->keys())->orWhereIn('market_id', array_keys($counts)))
            ->orderBy('ends_at')->get();
        $reserved = DB::table('marketplace_perk_claims')->whereIn('campaign_id', $offers->modelKeys())
            ->groupBy('campaign_id')->selectRaw('campaign_id, sum(cost_cents) as reserved')->pluck('reserved', 'campaign_id');
        $offers = $offers->filter(fn ($offer) => isset($claims[$offer->id])
            || $offer->funded_cents >= $offer->cost_cents + ($reserved[$offer->id] ?? 0));
        $claims = $claims->only($offers->modelKeys());
        foreach ($offers as $offer) {
            $claim = $claims->get($offer->id);
            if ($claim && ! $perks->showCode($claim, $offer, (int) ($reserved[$offer->id] ?? 0))) {
                $claim->code = null;
            }
        }

        $plans = app(\App\Services\Marketplace\ShopperActivity::class)->plans($identity);
        app(MarketNotices::class)->attach($plans->concat($saved));

        return response()->view('marketplace.market-life', compact('identity', 'plans', 'preferences', 'areas', 'delivery', 'saved',
            'choices', 'counts', 'markets', 'stamps', 'claims', 'offers'))
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function going(Request $request, int $marketId)
    {
        $member = $this->member($request);
        $data = $request->validate([
            'going' => 'required|boolean', 'email_reminder' => 'sometimes|boolean', 'text_reminder' => 'sometimes|boolean',
            'share_name' => 'sometimes|boolean', 'share_friends' => 'sometimes|boolean', 'revision' => 'nullable|string|size:64',
        ]);
        $key = ['identity_id' => $member->id, 'market_id' => $marketId];
        if ($request->boolean('going')) {
            $market = Market::where('status', 'published')->whereNull('superseded_by_market_id')
                ->where('ends_at', '>', now())->findOrFail($marketId);
            app(MarketNotices::class)->attach($market->newCollection([$market]));
            if ($market->hasCancellationNotice) {
                return back()->with('status', 'This date is cancelled. Choose another market date.');
            }
            app(MarketReminders::class)->attend($member, $marketId, $data);
        } else {
            DB::transaction(function () use ($member, $marketId, $key) {
                Identity::whereKey($member->id)->lockForUpdate()->firstOrFail();
                \App\Services\Marketplace\CommunityDates::share($member->id, $marketId, false);
                DB::table('marketplace_market_rsvps')->where($key)->delete();
            }, 3);
            if (config('marketplace.market_reminders') && app(PaidMarketAttendance::class)->hasPickup($member->id, $marketId)) {
                return back()->with('status', 'Your RSVP was removed. Your paid pickup is still in My Markets.');
            }
        }

        return back()->with('status', $request->boolean('going') ? 'Added to My Markets.' : 'Removed from your plans.');
    }

    public function preferences(Request $request)
    {
        $member = $this->member($request);
        $request->validate([
            'section' => 'required|in:roundup,passport',
            'area' => ['required_if:section,roundup', Rule::in(array_keys(MarketMondays::AREAS))],
            'mondays' => 'sometimes|boolean', 'sponsors' => 'sometimes|boolean', 'passport' => 'sometimes|boolean',
        ]);
        $roundup = $request->input('section') === 'roundup';
        DB::transaction(function () use ($member, $request, $roundup) {
            Identity::where('active', true)->lockForUpdate()->findOrFail($member->id);
            $prefs = DB::table('marketplace_market_preferences')->where('identity_id', $member->id);
            $before = $prefs->lockForUpdate()->first();
            $values = ['area' => $roundup ? $request->input('area') : ($before->area ?? 'ALL')];
            $changes = ['area' => $values['area']];
            foreach ($roundup ? ['mondays', 'sponsors'] : ['passport'] as $flag) {
                $enabled = $request->boolean($flag);
                $column = $flag.'_at';
                $values[$column] = $enabled ? ($before->$column ?? now()) : null;
                $changes[$flag] = $enabled;
            }
            if ($before) {
                $prefs->update($values + ['updated_at' => now()]);
            } else {
                $prefs->insert($values + ['identity_id' => $member->id, 'created_at' => now(), 'updated_at' => now()]);
            }
            Audit::create(['identity_id' => $member->id, 'action' => 'market.preferences.'.$request->input('section'), 'details' => $changes]);
        }, 3);

        return $this->home($roundup ? 'Your Market Mondays choices are saved.' : 'Your private passport choice is saved.');
    }

    public function save(Request $request, int $marketId, MakerPlus $plus)
    {
        $member = $this->member($request);
        $market = Market::where('status', 'published')->whereNull('superseded_by_market_id')->where('ends_at', '>', now())->findOrFail($marketId);
        app(MarketNotices::class)->attach($market->newCollection([$market]));
        abort_if($market->hasCancellationNotice, 410);
        DB::transaction(function () use ($member, $market, $plus) {
            // Saving again from a receipt must leave any existing reminders untouched.
            if (! DB::table('marketplace_saved_events')->where(['identity_id' => $member->id, 'market_id' => $market->id])->lockForUpdate()->first()) {
                $plus->saveEvent($member, $market, false);
            }
        }, 3);

        return $request->expectsJson()
            ? response()->json(['selected' => true])->header('Cache-Control', 'private, no-store')
            : $this->home('Saved '.$market->name.'.');
    }

    public function follow(Request $request, int $makerId, MakerFollows $follows)
    {
        $member = $this->member($request);
        $maker = Maker::where('status', 'approved')->findOrFail($makerId);
        $follows->follow($member, $maker);

        return $this->home('You’re following '.$maker->name.'.');
    }

    public function stamp(Request $request, MarketPerks $perks)
    {
        $member = $this->member($request);
        $data = $request->validate(['receipt' => 'required|string|max:4096']);
        try {
            $receipt = json_decode(Crypt::decryptString($data['receipt']), true);
        } catch (DecryptException) {
            $receipt = null;
        }
        abort_unless(($receipt['member'] ?? null) === $member->id && isset($receipt['market_id'], $receipt['maker_id'], $receipt['source_kind'], $receipt['source_id']), 403);
        $perks->stamp($member->id, $receipt['market_id'], $receipt['maker_id'], $receipt['source_kind'], $receipt['source_id']);

        return $this->home('Stamp collected. One stamp per verified purchase.')->withFragment('stamp-'.$receipt['market_id']);
    }

    public function claim(Request $request, int $campaignId, MarketPerks $perks)
    {
        $member = $this->member($request);
        $claim = $perks->claim($member->id, $campaignId);
        if ($claim->redeemed_at) {
            return $this->home('This perk has already been redeemed.')->withFragment('perk-'.$campaignId);
        }

        return $this->home('Your perk is reserved. Show the private code to the market organizer.')->withFragment('perk-'.$campaignId);
    }

    public function redeem(Request $request, int $marketId, MarketApplications $applications, MarketPerks $perks)
    {
        $member = $this->member($request);
        $applications->managed($marketId, $member);
        $code = $request->post('code');
        // A failed attempt must never put the customer's bearer code into flashed form input.
        $request->request->remove('code');
        $back = redirect()->route('marketplace.public.organizer.payments', $marketId);
        if (! is_string($code) || strlen($code) > 48) {
            return $back->withErrors(['perk' => 'Enter the private code shown on the customer’s phone.']);
        }
        $code = strtoupper(str_replace([' ', '-'], '', trim($code)));
        try {
            $redeemed = $perks->redeem($member->id, $marketId, $code);
        } catch (ModelNotFoundException|HttpException $e) {
            if ($e instanceof HttpException && ! in_array($e->getStatusCode(), [404, 409], true)) {
                throw $e;
            }

            return $back->withErrors(['perk' => 'This code isn’t valid for an active perk at this market.']);
        }
        if (! $redeemed) {
            return $back->withErrors(['perk' => 'Already redeemed. Do not issue another perk.']);
        }
        $title = LocalCampaign::where('market_id', $marketId)->whereIn('id', DB::table('marketplace_perk_claims')
            ->where('code', $code)->where('redeemed_by', $member->id)->select('campaign_id'))->value('title');

        return $back->with('status', 'Redeemed. Give the customer '.$title.'.');
    }

    private function home(string $message)
    {
        return redirect()->route('marketplace.public.market-life')->with('status', $message);
    }
}
