<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerApplication;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketCall;
use App\Models\Marketplace\VendorAccount;
use App\Services\Marketplace\ApplicationDetails;
use App\Services\Marketplace\ApplicationHandoff;
use App\Services\Marketplace\MarketApplicationAlerts;
use App\Services\Marketplace\MarketApplications;
use App\Services\Marketplace\MarketNotices;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketPlan;
use App\Services\Marketplace\MarketQuestions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class ApplicationsController extends Controller
{
    public const QUEUES = ['review' => 'To review', 'follow-up' => 'Follow-up', 'all' => 'All'];

    public function __construct(private MarketplaceAccess $access, private MarketApplications $applications) {}

    private function identity(Request $request): Identity
    {
        return $this->access->identity($request) ?? abort(403);
    }

    public function details(Request $request, int $id, ApplicationDetails $details)
    {
        $maker = $this->access->maker($request, $id);
        abort_unless($this->access->canPlanMarketDates($request, $maker), 403);
        $defaults = $details->forShop($maker, $this->identity($request)->id);

        return response()->view('marketplace.applications.details', compact('maker', 'defaults'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function saveDetails(Request $request, int $id, ApplicationDetails $details)
    {
        $owner = $this->identity($request)->id;
        abort_unless($this->access->canPlanMarketDates($request, $this->access->maker($request, $id)), 403);
        $input = $request->validate([
            'revision' => 'required|string|size:64',
            'category' => 'nullable|string|max:120',
            'statement' => 'nullable|string|max:2500',
            'portfolio' => ['nullable', 'url:https', 'max:1000', $this->publicUrl(...)],
            'answers' => 'nullable|array:'.implode(',', array_keys(MarketQuestions::reusable())),
            'answers.*' => 'nullable|string|max:1500',
        ]);
        DB::transaction(function () use ($id, $owner, $details, $input) {
            $maker = Maker::whereIn('status', ['pending', 'approved'])->lockForUpdate()->findOrFail($id);
            abort_unless($maker->memberships()->where('identity_id', $owner)->where('role', 'owner')
                ->where('active', true)->lockForUpdate()->first(), 403);
            $details->save($maker, $owner, $input);
        }, 3);

        return redirect()->route('marketplace.public.maker.dashboard', ['id' => $id, 'tab' => 'markets'])
            ->with('status', 'Details saved for new applications.');
    }

    public function signIn(Request $request, int $marketId)
    {
        abort_unless(MarketApplications::previewEnabled(), 404);
        $market = Market::where('status', 'published')->whereNull('superseded_by_market_id')
            ->where('starts_at', '>', now())->findOrFail($marketId);
        if ($owner = $this->access->identity($request)) {
            if (! $owner->memberships()->where('active', true)->where('role', 'owner')->exists()) {
                app(ApplicationHandoff::class)->begin($request, $owner, $market);

                return redirect()->route('marketplace.public.sell');
            }

            return redirect()->route('marketplace.public.applications.apply', $marketId);
        }
        app(MarketNotices::class)->attach($market->newCollection([$market]));
        abort_if($market->hasCancellationNotice, 409);
        $request->session()->put('mm_application_return', ['market' => $marketId, 'expires' => now()->addMinutes(20)->timestamp]);

        return $request->boolean('signup')
            ? redirect()->route('marketplace.public.join.path', ['path' => 'maker', 'market' => $marketId])
            : redirect()->route('marketplace.public.account', ['role' => 'maker', 'market' => $marketId]);
    }

    public function apply(Request $request, int $marketId, ApplicationDetails $details)
    {
        $market = Market::where('status', 'published')->whereNull('superseded_by_market_id')->findOrFail($marketId);
        app(MarketNotices::class)->attach($market->newCollection([$market]));
        $call = $market->hasCancellationNotice ? null : $this->applications->availableCalls(collect([$marketId]))->get($marketId);
        $identity = $this->access->identity($request);
        $shops = $identity?->memberships()->where('active', true)->where('role', 'owner')->with('maker')->get()->pluck('maker')->filter() ?? collect();
        $makerId = $request->integer('maker');
        $maker = $makerId && $identity ? $shops->firstWhere('id', $makerId) : ($shops->count() === 1 ? $shops->first() : null);
        abort_if($identity && $makerId && ! $maker, 403);
        $popup = $request->query('popup') === '1';
        abort_if($popup && (! $maker || ! $identity || ($request->has('maker') && ! $makerId)), 403);
        $entry = $maker ? MakerApplication::find(MakerApplication::keyFor($marketId, $maker->id)) : null;
        $vendor = $maker ? VendorAccount::where('market_id', $marketId)->where('maker_id', $maker->id)->whereIn('status', VendorAccount::ACTIVE)->first() : null;
        $participation = $maker ? $market->makers()->whereKey($maker->id)->first()?->pivot : null;
        $editable = $call && $market->starts_at->isFuture() && ! in_array($participation?->status, ['invited', 'applied', 'approved'], true)
            && ($entry?->status === 'revision' || ($call->accepting($market) && in_array($entry?->status, [null, 'draft', 'withdrawn'], true)));

        $defaults = $editable && $maker && $identity && ! $entry ? $details->forShop($maker, $identity->id, $call) : [];
        $reuse = $defaults['answers'] ?? [];

        $saved = $popup && $entry && $request->session()->get('application_saved') === [$identity->id, $entry->id, $entry->revision];
        $alerts = MarketApplications::previewEnabled() && $maker?->status === 'approved' && ! $saved
            && ! $market->hasCancellationNotice && $market->starts_at->isFuture()
            ? app(MarketApplicationAlerts::class)->settings($identity, $marketId, $maker->id) : null;
        $response = response()->view('marketplace.applications.apply', compact('vendor', 'defaults', 'reuse', 'market', 'call', 'identity', 'shops', 'maker', 'entry', 'participation', 'editable', 'popup', 'saved', 'alerts'))
            ->header('Cache-Control', 'private, no-store');

        return $popup ? $response->withHeaders([
            'Content-Security-Policy' => "frame-ancestors 'self'; form-action 'self'; base-uri 'none'; object-src 'none'",
            'X-Frame-Options' => 'SAMEORIGIN',
        ]) : $response;
    }

    public function submit(Request $request, int $marketId, int $makerId)
    {
        $identity = $this->identity($request);
        $popup = $request->query('popup') === '1';
        $target = ['marketId' => $marketId, 'maker' => $makerId];
        if ($popup) {
            $target['popup'] = 1;
        }
        try {
            $data = $this->applicationData($request);
            $entry = $this->applications->submit($marketId, $makerId, $identity, $data);
        } catch (ValidationException $exception) {
            if ($popup) {
                $exception->redirectTo(route('marketplace.public.applications.apply', $target));
            }
            throw $exception;
        }

        $redirect = redirect()->route('marketplace.public.applications.apply', $target);
        if ($popup && in_array($data['action'], ['draft', 'submit'], true)) {
            return $redirect->with('application_saved', [$identity->id, $entry->id, $entry->revision]);
        }

        return $redirect->with('status', match ($entry->status) {
            'submitted' => 'Sent to the organizer. Follow your application here.',
            'confirmed' => 'You’re on the market roster.',
            'withdrawn' => 'Your application has been withdrawn.',
            default => 'Private draft saved.',
        });
    }

    public function alerts(Request $request, int $marketId, int $makerId, MarketApplicationAlerts $alerts)
    {
        abort_unless(MarketApplications::previewEnabled(), 404);
        $identity = $this->identity($request);
        $data = $request->validate(['alert_revision' => 'required|string|size:64', 'alert_email' => 'sometimes|boolean', 'alert_text' => 'sometimes|boolean']);
        DB::transaction(function () use ($identity, $marketId, $makerId, $alerts, $data) {
            $market = Market::where('status', 'published')->whereNull('superseded_by_market_id')->lockForUpdate()->findOrFail($marketId);
            abort_unless($identity->memberships()->where('active', true)->where('role', 'owner')->where('maker_id', $makerId)
                ->whereHas('maker', fn ($q) => $q->where('status', 'approved'))->lockForUpdate()->first(), 403);
            $entry = MakerApplication::findOrFail(MakerApplication::keyFor($marketId, $makerId));
            app(MarketNotices::class)->attach($market->newCollection([$market]));
            abort_if(! $entry->submitted_at || $market->hasCancellationNotice || ! $market->starts_at->isFuture(), 409);
            $alerts->save($identity, $entry, $data);
        }, 3);

        return redirect()->route('marketplace.public.applications.apply', ['marketId' => $marketId, 'maker' => $makerId])
            ->with('status', 'Application alerts saved.');
    }

    private function applicationData(Request $request): array
    {
        return $request->validate([
            'action' => 'required|in:draft,submit,withdraw,confirm', 'revision' => 'required|integer|min:0',
            'call_revision' => 'required_if:action,draft,submit|integer|min:1',
            'event_version' => 'required_if:action,draft,submit|string|size:64',
            'category' => 'required_if:action,submit|nullable|string|max:120',
            'statement' => 'required_if:action,submit|nullable|string|max:2500',
            'booth_needs' => 'nullable|string|max:1000', 'answer' => 'nullable|string|max:1500',
            'portfolio' => ['nullable', 'url:https', 'max:1000', $this->publicUrl(...)],
            'photos' => 'nullable|array|max:5', 'photos.*' => 'uuid|distinct',
            'answers' => 'nullable|array|max:20', 'answers.*' => 'nullable|string|max:1500',
            'extra_answers' => 'nullable|array|max:5', 'extra_answers.*' => 'nullable|string|max:1500',
            'jury_photos' => 'nullable|array:'.implode(',', MarketQuestions::SLOTS),
            'jury_photos.*' => 'nullable|uuid',
            'agree' => 'accepted_if:action,submit',
            'alert_revision' => 'sometimes|string|size:64', 'alert_email' => 'sometimes|boolean', 'alert_text' => 'sometimes|boolean',
        ]);
    }

    public function manage(Request $request, int $marketId)
    {
        $identity = $this->identity($request);
        $market = $this->applications->managed($marketId, $identity);
        app(MarketNotices::class)->attach($market->newCollection([$market]));
        $call = $this->applications->settings($marketId);
        $entries = MakerApplication::where('market_id', $marketId)->whereNotNull('submitted_at')
            ->with('maker')->oldest('submitted_at')->get()->sortByDesc(fn ($entry) => $entry->score() ?? 0);
        $owned = $identity->memberships()->where('active', true)->pluck('maker_id');
        $roster = $market->makers()->wherePivotIn('status', ['approved', 'invited'])->orderBy('name')->get();
        $held = VendorAccount::where('market_id', $marketId)->whereIn('status', VendorAccount::ACTIVE)->whereNotNull('booth')->get();
        $reserved = $this->applications->reserved($marketId);
        $estimate = app(MarketPlan::class)->quote($marketId, $identity->id);
        $editable = ! $market->hasCancellationNotice && in_array($market->status, ['draft', 'published'], true) && $market->ends_at->isFuture();
        $personal = $entries->filter(fn ($entry) => $owned->contains($entry->maker_id) || ($entry->submission['identity_id'] ?? null) === $identity->id)
            ->pluck('maker_id');
        $queue = $request->query('queue');
        $queue = ! $market->hasCancellationNotice && is_string($queue) && isset(self::QUEUES[$queue]) ? $queue : 'all';
        $groups = [
            'review' => $editable && $market->starts_at->isFuture()
                ? $entries->where('status', 'submitted')->whereNotIn('maker_id', $personal) : collect(),
            'follow-up' => $entries->whereIn('status', ['offered', 'revision', 'waitlisted']),
            'all' => $entries,
        ];
        $focused = $entries->firstWhere('maker_id', $request->integer('application'));
        $visible = $groups[$queue]->values();
        $nextApplication = null;
        if ($focused && ! $visible->contains('maker_id', $focused->maker_id)) {
            if ($queue === 'review') {
                $nextApplication = $visible->first()?->maker_id;
            }
            $visible->prepend($focused);
        }
        $queueCounts = array_map(fn ($group) => $group->count(), $groups);

        return response()->view('marketplace.applications.manage', compact('held', 'market', 'identity', 'call', 'entries', 'personal',
            'roster', 'reserved', 'estimate', 'editable', 'queue', 'queueCounts', 'visible', 'nextApplication'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function configure(Request $request, int $marketId)
    {
        $identity = $this->identity($request);
        $data = $request->validate([
            'revision' => 'required|integer|min:0', 'mode' => ['required', Rule::in(array_keys(MarketCall::MODES))],
            'url' => ['exclude_unless:mode,external', 'required', 'url:https', 'max:1000', $this->publicUrl(...)],
            'closes_at' => 'nullable|date_format:Y-m-d\TH:i',
            'capacity' => 'nullable|integer|min:1|max:10000',
            'terms' => 'nullable|string|max:4000', 'categories' => 'nullable|string|max:500',
            'requirements' => 'nullable|array:'.implode(',', array_keys(MarketQuestions::fields())),
            'requirements.*' => 'required|in:off,optional,required',
            'extra_questions' => 'nullable|array|list|max:5',
            'extra_questions.*' => 'nullable|string|max:500',
            'question' => 'nullable|string|max:500', 'fee' => 'nullable|string|max:180',
            'rows' => 'nullable|integer|min:1|max:26', 'columns' => 'nullable|integer|min:1|max:30',
        ]);
        $this->applications->configure($marketId, $identity, $data);

        return back()->with('status', 'Saved for this date. Existing applications and offers are still available.');
    }

    public function review(Request $request, int $marketId, int $makerId)
    {
        $identity = $this->identity($request);
        $queue = $request->input('queue');
        $target = route('marketplace.public.applications.manage', ['marketId' => $marketId, 'application' => $makerId,
            'queue' => is_string($queue) && isset(self::QUEUES[$queue]) && $queue !== 'all' ? $queue : null]).'#application-'.$makerId;
        try {
            $data = $request->validate([
                'revision' => 'required|integer|min:1', 'action' => 'required|in:score,offer,revision,waitlist,decline',
                'score' => 'required_if:action,score|nullable|integer|min:1|max:5', 'note' => 'nullable|string|max:1200',
                'feedback' => 'required_if:action,revision|nullable|string|max:1200',
            ]);
            $this->applications->review($marketId, $makerId, $identity, $data);
        } catch (ValidationException $error) {
            throw $error->redirectTo($target);
        }

        return redirect()->to($target)
            ->with('status', $data['action'] === 'score' ? 'Private review saved.' : 'Decision saved. The maker has an update in their inbox.');
    }

    public function assign(Request $request, int $marketId)
    {
        $identity = $this->identity($request);
        $makerId = filter_var($request->input('maker_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
        $target = route('marketplace.public.applications.manage', ['marketId' => $marketId, 'booth_maker' => $makerId])
            .($makerId ? '#booth-maker-'.$makerId : '#booths');
        try {
            $data = $request->validate(['maker_id' => 'required|integer|min:1', 'revision' => 'required|integer|min:0',
                'booth' => 'nullable|string|max:100', 'previous' => 'nullable|string|max:100']);
            $this->applications->assign($marketId, $identity, $data);
        } catch (ValidationException $error) {
            throw $error->errorBag('boothAssignment')->redirectTo($target);
        } catch (HttpExceptionInterface $error) {
            if ($request->expectsJson() || ! in_array($error->getStatusCode(), [409, 422], true)) {
                throw $error;
            }
            $message = $error->getMessage() ?: 'Choose a booth from the current map.';

            return redirect()->to($target)->withErrors(['booth' => $message], 'boothAssignment');
        }

        return redirect()->to($target)->with('booth_saved', [$marketId, $makerId]);
    }

    private function publicUrl(string $field, mixed $value, \Closure $fail): void
    {
        if (is_string($value) && (parse_url($value, PHP_URL_USER) !== null || parse_url($value, PHP_URL_PASS) !== null || str_contains($value, '\\'))) {
            $fail('Use a public HTTPS link without login details.');
        }
    }
}
