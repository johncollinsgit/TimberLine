<?php

namespace App\Http\Controllers\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Services\Marketplace\MakerPlus;
use App\Services\Marketplace\MakerPlusAccess;
use App\Services\Marketplace\MakerPlusBilling;
use App\Services\Marketplace\MakerPlusFilms;
use App\Services\Marketplace\MakerPlusPlanner;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceAlertTransport;
use App\Services\Marketplace\PilotPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class MakerPlusController
{
    public function __construct(private MarketplaceAccess $access, private MakerPlus $plus) {}

    private function member(Request $request): Identity
    {
        $member = $this->access->identity($request);
        abort_unless($member, 403);

        return $member;
    }

    private function canLink(MarketplaceAlertTransport $transport): bool
    {
        [$account, $token] = $transport->credentials();

        return config('marketplace.enabled') && preg_match('/^AC[0-9a-f]{32}$/iD', $account)
            && filled($token) && preg_match('/^\+[1-9]\d{7,14}$/D', (string) config('marketplace.support_phone'))
            && $this->access->store()?->tenant_id > 0;
    }

    public function preferences(Request $request, MarketplaceAlertTransport $transport)
    {
        $member = $this->access->identity($request);
        if (! $member) {
            return redirect()->route('marketplace.public.account', ['role' => 'customer']);
        }
        $subscriptions = Maker::whereIn('id', DB::table('marketplace_alert_subscriptions')->select('maker_id')->where('identity_id', $member->id))->orderBy('name')->get();
        $events = Market::join('marketplace_saved_events as saves', 'saves.market_id', '=', 'marketplace_markets.id')
            ->where('saves.identity_id', $member->id)->select('marketplace_markets.*', 'saves.text_reminder', 'saves.email_change_watch', 'saves.sms_change_watch')->orderByDesc('starts_at')->paginate(25);
        $phone = $this->plus->textSettings($member->id);
        $connected = (bool) $phone;
        $canLink = $this->canLink($transport);
        $smsReady = $canLink && $transport->smsReady();
        $challenge = $request->session()->get('plus_code');
        if ($connected || ! $canLink || ! $challenge || ! DB::table('marketplace_alert_phones')->where('identity_id', $member->id)
            ->where('challenge_hash', hash('sha256', $challenge))->where('challenge_expires_at', '>', now())->exists()) {
            $challenge = null;
            $request->session()->forget('plus_code');
        }

        return response()->view('marketplace.plus.preferences', compact('events', 'subscriptions', 'connected', 'phone', 'smsReady', 'canLink', 'challenge'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function subscribe(Request $request, int $maker)
    {
        $member = $this->member($request);
        $key = ['identity_id' => $member->id, 'maker_id' => $maker];
        if ($request->isMethod('delete')) {
            DB::table('marketplace_alert_subscriptions')->where($key)->delete();

            return back()->with('status', 'Market Monday emails for this maker are off.');
        }
        Maker::where('status', 'approved')->findOrFail($maker);
        DB::table('marketplace_alert_subscriptions')->insertOrIgnore([...$key, 'subscribed_at' => now()]);

        return back()->with('status', $this->plus->digestReady() ? 'You’ll get Market Monday when this maker has a featured market coming up.' : 'Preference saved. Market Monday emails will start when the pilot opens.');
    }

    public function event(Request $request, int $market)
    {
        $member = $this->member($request);
        if ($request->isMethod('delete')) {
            $this->plus->removeEvent($member->id, $market);

            return back()->with('status', 'Event removed. Its reminder is off.');
        }
        $event = Market::where('status', 'published')->whereNull('superseded_by_market_id')->where('ends_at', '>', now())->findOrFail($market);
        $data = $request->validate(['revision' => 'sometimes|string|size:64']);
        $this->plus->saveEvent($member, $event, $request->boolean('text_reminder'), $data['revision'] ?? null);

        return back()->with('status', $request->boolean('text_reminder') ? 'Day-before text preference saved.' : 'Event saved. Text reminder is off.');
    }

    public function changes(Request $request, int $market, \App\Services\Marketplace\MarketChangeAlerts $alerts)
    {
        $data = $request->validate(['channel' => 'required|in:email,sms', 'enabled' => 'required|boolean', 'revision' => 'sometimes|string|size:64']);
        $alerts->preference($this->member($request), $market, $data['channel'], (bool) $data['enabled'], $data['revision'] ?? null);

        return back()->with('status', 'Your event update preference was saved.');
    }

    public function phone(Request $request, MarketplaceAlertTransport $transport)
    {
        $member = $this->member($request);
        if ($request->isMethod('delete')) {
            $this->plus->disconnectPhone($member->id);
            $request->session()->forget('plus_code');

            return back()->with('status', 'Phone disconnected. All text alerts are off.');
        }
        abort_unless($this->canLink($transport), 422, 'Phone verification is unavailable right now.');
        if ($this->plus->textSettings($member->id)) {
            return back()->with('status', 'Disconnect your current phone before connecting another one.');
        }
        $request->session()->put('plus_code', $this->plus->phoneCode($member->id));

        return redirect()->route('marketplace.public.plus.preferences');
    }

    public function texts(Request $request)
    {
        $member = $this->member($request);
        $data = $request->validate([
            'revision' => ['required', 'string', 'size:64'],
            'choices' => ['sometimes', 'array', 'list', 'max:'.count(MakerPlus::TEXT_TOPICS)],
            'choices.*' => ['string', 'distinct', Rule::in(array_keys(MakerPlus::TEXT_TOPICS))],
        ]);
        $this->plus->updateTexts($member->id, $data['revision'], $data['choices'] ?? []);

        return back()->with('status', 'Text preferences saved.');
    }

    public function invite(Request $request, int $id)
    {
        $status = $this->plus->requestInvitation($this->member($request), $id);

        return (match ($request->input('source')) {
            'dashboard' => redirect()->route('marketplace.public.maker.dashboard', ['id' => $id, 'tab' => 'more']),
            'films' => redirect()->route('marketplace.public.plus.films'),
            default => redirect()->route('marketplace.public.plus.workspace', $id),
        })->with('status', $status);
    }

    public function start(Request $request, int $id, MakerPlusAccess $access)
    {
        abort_if($request->attributes->has('studio_maker'), 403);
        $owner = $this->member($request);
        $request->validate(['days' => 'required|integer|min:1', 'price' => 'required|integer|min:1']);
        $started = $access->start($owner, $id, $request->integer('days'), $request->integer('price'));

        return to_route('marketplace.public.plus.workspace', $id)->with('plus_started', $started);
    }

    public function workspace(Request $request, int $id, MakerPlusFilms $library, MakerPlusAccess $access, MakerPlusBilling $subscriptions)
    {
        abort_if($request->attributes->has('studio_maker'), 403);
        $owner = $this->member($request);
        $maker = $this->plus->ownedShops($owner)->findOrFail($id);
        $billing = $subscriptions->summary($id, $owner->id);
        $eligible = $access->active($id);
        $policy = PilotPolicy::current();
        $trial = DB::table('maker_plus_trials')->where('maker_id', $id)->first();
        $events = $this->plus->appearances()->where('maker.id', $id)->get();
        $featured = DB::table('maker_plus_appearances')->where('maker_id', $id)->pluck('market_id');
        $saves = DB::table('marketplace_saved_events')->whereIn('market_id', $events->pluck('market_id'))->groupBy('market_id')->selectRaw('market_id, count(*) as total')->pluck('total', 'market_id');
        $counts = DB::table('marketplace_alert_deliveries')->whereJsonContains('maker_ids', $id)->groupBy('state')->selectRaw('state, count(*) as total')->pluck('total', 'state');

        return response()->view('marketplace.plus.workspace', [
            ...compact('maker', 'trial', 'events', 'featured', 'saves', 'counts', 'eligible', 'billing', 'policy'),
            'planner' => $eligible && ! in_array($request->query('tool'), ['booth', 'kit'], true) ? app(MakerPlusPlanner::class)->workspace($maker) : null,
            'digestReady' => $this->plus->digestReady(),
            'activeTrial' => $trial && now()->gte($trial->started_at) && now()->lt($trial->ends_at),
            'hasFilms' => (bool) $library->catalog(),
            'requested' => ! $trial && $this->plus->invitations()->where('shop.id', $id)->exists(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function feature(Request $request, int $id, int $market)
    {
        abort_unless($this->plus->ownedShops($this->member($request))->whereKey($id)->exists(), 403);
        $key = ['maker_id' => $id, 'market_id' => $market];
        if ($request->isMethod('delete')) {
            DB::table('maker_plus_appearances')->where($key)->delete();

            return back()->with('status', 'Appearance removed from Market Monday.');
        }
        abort_unless(app(MakerPlusAccess::class)->active($id), 403);
        if (! $this->plus->digestReady()) {
            return back()->with('status', 'Market Monday delivery is paused. Your booth kit is available.');
        }
        abort_unless($this->plus->appearances()->where('maker.id', $id)->where('event.id', $market)->exists(), 404);
        DB::table('maker_plus_appearances')->insertOrIgnore($key);

        return back()->with('status', 'Appearance selected for the next eligible Market Monday email.');
    }

    public function grant(Request $request, int $id)
    {
        $request->validate(['digest_confirmed' => 'accepted']);
        $started = DB::transaction(function () use ($request, $id) {
            Maker::where('status', 'approved')->lockForUpdate()->findOrFail($id);
            if ($this->plus->grant($id)) {
                Audit::create(['actor_user_id' => $request->user()->id, 'action' => 'maker_plus.trial_started', 'subject_id' => $id, 'details' => ['days' => 30, 'charge' => 0]]);

                return true;
            }

            return false;
        });

        return back()->with('status', $started ? 'Founding trial started. No card or automatic charge.' : 'This shop has already received its one trial.');
    }

    public function unsubscribe(Request $request, int $member)
    {
        if ($request->isMethod('post')) {
            DB::transaction(function () use ($member) {
                DB::table('marketplace_alert_subscriptions')->where('identity_id', $member)->delete();
                DB::table('marketplace_saved_events')->where('identity_id', $member)->update(['email_change_watch' => null]);
                DB::table('marketplace_market_rsvps')->where('identity_id', $member)->update(['email_reminder' => false, 'email_reminder_hash' => null]);
                DB::table('marketplace_application_alerts')->where('identity_id', $member)->update(['email_at' => null, 'email_hash' => null]);
            });
        }

        return response()->view('marketplace.plus.unsubscribe', ['done' => $request->isMethod('post')])->header('Cache-Control', 'private, no-store');
    }
}
