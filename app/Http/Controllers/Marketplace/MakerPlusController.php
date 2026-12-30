<?php

namespace App\Http\Controllers\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Services\Marketplace\ApplicationForm;
use App\Services\Marketplace\MakerMarketNotes;
use App\Services\Marketplace\MakerPlus;
use App\Services\Marketplace\MakerPlusAccess;
use App\Services\Marketplace\MakerPlusBilling;
use App\Services\Marketplace\MakerPlusFilms;
use App\Services\Marketplace\MakerPlusPlanner;
use App\Services\Marketplace\MakerPlusPreview;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceAlertTransport;
use App\Services\Marketplace\MarketRoleTexts;
use App\Services\Marketplace\PilotPolicy;
use App\Services\Marketplace\ReminderChoices;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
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
        $reminderReady = $canLink && $transport->reminderSmsReady();
        $mutedDates = $connected ? ReminderChoices::mutedDates($member->id) : collect();
        $workDates = isset($phone['choices']['events'])
            ? Market::whereIn('id', app(MarketRoleTexts::class)->workDates($member->id))
                ->where('status', 'published')->whereNull('superseded_by_market_id')->where('starts_at', '>', now())
                ->orderBy('starts_at')->paginate(5, ['*'], 'work')->withQueryString()->fragment('work-dates') : null;
        $challenge = $request->session()->get('plus_code');
        if ($connected || ! $canLink || ! $challenge || ! DB::table('marketplace_alert_phones')->where('identity_id', $member->id)
            ->where('challenge_hash', hash('sha256', $challenge))->where('challenge_expires_at', '>', now())->exists()) {
            $challenge = null;
            $request->session()->forget('plus_code');
        }

        return response()->view('marketplace.plus.preferences', compact('events', 'subscriptions', 'connected', 'phone', 'smsReady', 'reminderReady', 'workDates', 'mutedDates', 'canLink', 'challenge'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function subscribe(Request $request, int $maker)
    {
        $member = $this->member($request);
        if ($request->isMethod('delete')) {
            ReminderChoices::digest($member->id, $maker, false);

            return back()->with('status', 'Market Monday emails for this maker are off.');
        }
        Maker::where('status', 'approved')->findOrFail($maker);
        ReminderChoices::digest($member->id, $maker, true);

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
        $data = $request->validate(['revision' => 'sometimes|string|size:64', 'text_reminder' => 'sometimes|boolean']);
        $this->plus->saveEvent($member, $event, $request->has('text_reminder') ? $request->boolean('text_reminder') : null, $data['revision'] ?? null);

        return back()->with('status', $request->has('text_reminder') ? 'Day-before text preference saved.' : 'Event saved.');
    }

    public function workReminder(Request $request, int $market, MarketRoleTexts $roles)
    {
        $member = $this->member($request);
        $data = $request->validate(['revision' => 'sometimes|string|size:64', 'mute' => 'required|boolean']);
        $mute = $request->boolean('mute');
        DB::transaction(function () use ($member, $market, $mute, $roles, $data) {
            $phone = $this->plus->lockForEventTexts($member->id, ! $mute, $data['revision'] ?? null);
            abort_unless($roles->workDates($member->id)->where('role.market_id', $market)->exists(), 403);
            Market::whereKey($market)->where('status', 'published')->whereNull('superseded_by_market_id')
                ->where('starts_at', '>', now())->firstOrFail();
            if (ReminderChoices::setMuted($member->id, $market, $mute)) {
                $this->plus->recordEventTexts($phone, $market, 'work_reminder', ! $mute);
            }
        }, 3);

        return back()->withFragment('work-date-'.$market)->with('status', $mute ? 'Day-before text muted for this date.' : 'Day-before text restored for this date.');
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

    public function workspace(Request $request, int $id, MakerPlusFilms $library, MakerPlusAccess $access, MakerPlusBilling $subscriptions)
    {
        abort_if($request->attributes->has('studio_maker'), 403);
        $owner = $this->member($request);
        $maker = $this->plus->workspaceShops($owner, includeBillingOnly: true)->findOrFail($id);
        $billing = $subscriptions->summary($id, $owner->id);
        if ($maker->status === 'suspended') {
            return response()->view('marketplace.plus.billing-only', compact('maker', 'billing'))
                ->header('Cache-Control', 'private, no-store');
        }
        $eligible = $access->planningActive($maker);
        $policy = PilotPolicy::current();
        $trial = DB::table('maker_plus_trials')->where('maker_id', $id)->first();
        $events = $this->plus->appearances()->where('maker.id', $id)->get();
        $featured = DB::table('maker_plus_appearances')->where('maker_id', $id)->pluck('market_id');
        $saves = DB::table('marketplace_saved_events')->whereIn('market_id', $events->pluck('market_id'))->groupBy('market_id')->selectRaw('market_id, count(*) as total')->pluck('total', 'market_id');
        $counts = DB::table('marketplace_alert_deliveries')->whereJsonContains('maker_ids', $id)->groupBy('state')->selectRaw('state, count(*) as total')->pluck('total', 'state');

        $activeTrial = $maker->status === 'approved' && $trial && now()->gte($trial->started_at) && now()->lt($trial->ends_at);
        $paid = $eligible && ! $activeTrial;
        $tool = in_array($request->query('tool'), ['tracker', 'booth', 'kit'], true) ? $request->query('tool') : 'markets';
        // A checkout return selects presentation only. Access always comes from the verified plan.
        $returning = $request->query('checkout') === 'return';
        $confirming = $returning && ! $eligible && in_array($billing['status'], ['checkout', 'pending'], true);
        $firstLook = $returning && $paid && $tool === 'markets' && $billing['status'] === 'active';
        $showOffer = ! $eligible && ! $confirming && ($billing['can_checkout']
            || (! $trial && in_array($billing['status'], [null, 'expired', 'canceled'], true)));
        $planner = $eligible && ! in_array($tool, ['booth', 'kit'], true)
            ? app(MakerPlusPlanner::class)->workspace($maker) : null;
        $preview = $showOffer || $firstLook ? app(MakerPlusPreview::class)->nearby($maker, $owner->id, $planner) : null;

        return response()->view('marketplace.plus.workspace', [
            ...compact('maker', 'trial', 'events', 'featured', 'saves', 'counts', 'eligible', 'billing', 'policy'),
            ...compact('planner', 'tool', 'activeTrial', 'paid', 'showOffer', 'confirming', 'firstLook'),
            'marketPreview' => $preview['picks'] ?? [],
            'previewArea' => $showOffer ? Arr::only($preview, ['town', 'radius', 'total']) : null,
            'applicationPreview' => $showOffer && config('marketplace.applications') && $billing['can_checkout']
                ? Arr::only(app(ApplicationForm::class)->defaults($maker, $owner->id), ['name', 'city', 'statement']) : [],
            'noteDates' => $planner ? app(MakerMarketNotes::class)->links($owner,
                $planner['tracking']->concat($planner['matches']->items())->pluck('market'), true) : [],
            'digestReady' => $this->plus->digestReady(),
            'hasFilms' => $maker->status === 'approved' && (bool) $library->catalog(),
            'requested' => ! $eligible && ! $trial && $this->plus->invitations()->where('shop.id', $id)->exists(),
        ])->header('Cache-Control', 'private, no-store')
            ->header('X-Maker-Plus-Ready', $firstLook ? '1' : '0');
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

    public function unsubscribe(Request $request, int $member)
    {
        $topic = $request->query('topic', 'all');
        abort_unless(in_array($topic, ['reminder', 'digest', 'all'], true), 404);
        if ($request->isMethod('post')) {
            DB::transaction(function () use ($member, $topic) {
                if ($topic !== 'reminder') {
                    ReminderChoices::unsubscribeDigest($member);
                }
                if ($topic !== 'digest') {
                    DB::table('marketplace_market_rsvps')->where('identity_id', $member)->update(['email_reminder' => false, 'email_reminder_hash' => null]);
                }
                if ($topic === 'all') {
                    DB::table('marketplace_saved_events')->where('identity_id', $member)->update(['email_change_watch' => null]);
                    DB::table('marketplace_application_alerts')->where('identity_id', $member)->update(['email_at' => null, 'email_hash' => null]);
                }
            });
        }

        return response()->view('marketplace.plus.unsubscribe', ['topic' => $topic, 'done' => $request->isMethod('post')])->header('Cache-Control', 'private, no-store');
    }
}
