<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerApplication;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketCall;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\VendorAccount;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MarketApplications
{
    public function __construct(private MarketplaceNotifications $notifications) {}

    public static function previewEnabled(): bool
    {
        return config('marketplace.enabled') && MarketplaceBrand::basket();
    }

    public function managed(int $marketId, Identity $identity, bool $writing = false): Market
    {
        MarketOrganizer::where('identity_id', $identity->id)->where('market_id', $marketId)->where('status', 'approved')
            ->when($writing, fn ($query) => $query->lockForUpdate())->firstOrFail();
        $market = Market::whereNull('superseded_by_market_id')->when($writing, fn ($query) => $query->lockForUpdate())->findOrFail($marketId);
        abort_if($writing && ($market->ends_at->isPast() || ! in_array($market->status, ['draft', 'published'], true)), 409, 'This event is closed.');

        return $market;
    }

    public function availableCalls(Collection $marketIds): Collection
    {
        return MarketCall::whereIn('market_id', $marketIds)->whereIn('market_id',
            MarketOrganizer::select('market_id')->where('status', 'approved')->whereHas('identity', fn ($query) => $query->where('active', true))
        )->get()->keyBy('market_id');
    }

    public function settings(int $marketId): MarketCall
    {
        return MarketCall::find($marketId) ?? new MarketCall(['market_id' => $marketId, 'mode' => 'listing', 'revision' => 0, 'details' => []]);
    }

    /** Only upcoming, editable dates supplied by the organizer dashboard. */
    public function reviewCounts(Identity $identity, Collection $marketIds): Collection
    {
        // Submission ownership is encrypted and survives a change of shop membership.
        return MakerApplication::whereIn('market_id', $marketIds)->where('status', 'submitted')->whereNotNull('submitted_at')
            ->whereNotIn('maker_id', $identity->memberships()->where('active', true)->select('maker_id'))
            ->select(['market_id', 'submission'])->cursor()
            ->reject(fn ($entry) => ($entry->submission['identity_id'] ?? null) === $identity->id)
            ->countBy('market_id')->collect();
    }

    public function requireScheduledDate(Market $market): void
    {
        if (app(MarketNotices::class)->cancelled($market)) {
            throw ValidationException::withMessages(['market' => 'This date was canceled. You can still view its applications and booths.']);
        }
    }

    public function configure(int $marketId, Identity $identity, array $data): void
    {
        DB::transaction(function () use ($marketId, $identity, $data) {
            $market = $this->managed($marketId, $identity, true);
            $this->requireScheduledDate($market);
            $call = $this->settings($marketId);
            $this->checkRevision($call->revision, $data['revision']);
            $close = empty($data['closes_at']) ? null : Carbon::createFromFormat('!Y-m-d\TH:i', $data['closes_at'], $market->timezone)->utc();
            if ($close && ($close->gte($market->starts_at) || $close->copy()->timezone($market->timezone)->format('Y-m-d\TH:i') !== $data['closes_at'])) {
                throw ValidationException::withMessages(['closes_at' => 'Choose a valid local deadline before the market starts.']);
            }
            if (! empty($data['capacity']) && $this->reserved($marketId) > $data['capacity']) {
                throw ValidationException::withMessages(['capacity' => 'Capacity must cover existing offers, invitations and confirmed makers.']);
            }
            $previous = $call->details ?? [];
            $call->fill(['mode' => $data['mode'], 'capacity' => $data['capacity'] ?? null,
                'closes_at' => $close, 'revision' => $call->revision + 1,
                'owner_id' => $call->owner_id ?? $identity->id,
                'details' => MarketQuestions::details($call, $data)]);
            $call->save();
            if (($previous['fee'] ?? null) !== ($call->details['fee'] ?? null)) {
                // Free-text fee descriptions are date-specific and must never replace a numeric booth fee.
                $fee = app(VendorDesk::class)->settings($marketId)['fee_cents'];
                app(MarketSeries::class)->preserve($marketId, 'fee', $fee === null ? null : number_format($fee / 100, 2, '.', ''));
            }
            $prompts = static fn (array $details) => implode("\n", array_filter([$details['question'] ?? null, ...($details['extra_questions'] ?? [])], 'filled'));
            if ($prompts($previous) !== $prompts($call->details)) {
                app(MarketSeries::class)->preserve($marketId, 'questions', $prompts($call->details) ?: null);
            }
            Audit::create(['identity_id' => $identity->id, 'action' => 'market.application_settings', 'subject_id' => $marketId,
                'details' => ['mode' => $call->mode, 'revision' => $call->revision]]);
        }, 3);
    }

    public function submit(int $marketId, int $makerId, Identity $identity, array $data): MakerApplication
    {
        return DB::transaction(function () use ($marketId, $makerId, $identity, $data) {
            $market = Market::whereNull('superseded_by_market_id')->where('status', 'published')->lockForUpdate()->findOrFail($marketId);
            $maker = Maker::lockForUpdate()->findOrFail($makerId);
            abort_unless(Membership::where('identity_id', $identity->id)->where('maker_id', $makerId)
                ->where('role', 'owner')->where('active', true)->lockForUpdate()->first(), 403);
            $entry = MakerApplication::firstOrNew(['id' => MakerApplication::keyFor($marketId, $makerId)],
                ['market_id' => $marketId, 'maker_id' => $makerId, 'status' => 'draft', 'revision' => 0]);
            $this->checkRevision($entry->revision, $data['revision']);
            $action = $data['action'];
            $pair = ['market_id' => $marketId, 'maker_id' => $makerId];
            $roster = DB::table('marketplace_market_makers')->where($pair)->lockForUpdate()->first();
            abort_if($market->starts_at->isPast(), 409, 'This market has already started.');
            // A cancellation notice leaves the listing published and the form revision intact.
            abort_if($action !== 'withdraw' && app(MarketNotices::class)->cancelled($market), 409, 'The organizer cancelled this date.');
            app(VendorRoster::class)->applicationChange($market, $entry, $action);
            if ($action === 'withdraw') {
                abort_unless($entry->exists && in_array($entry->status, ['draft', 'submitted', 'revision', 'waitlisted', 'offered'], true), 409);
                $entry->status = 'withdrawn';
            } else {
                $call = $this->availableCalls(collect([$marketId]))->get($marketId);
                abort_unless($call, 409, 'This market is no longer accepting applications.');
                abort_if(in_array($roster?->status, ['approved', 'invited', 'applied'], true), 409, 'Check your existing place or invitation in your maker dashboard.');
                if ($action === 'confirm') {
                    abort_unless($entry->status === 'offered' && $maker->status === 'approved', 409, 'Check your offer and shop approval.');
                    $this->checkEvent($entry, $market);
                    $this->checkRoom($call, $makerId);
                    DB::table('marketplace_market_makers')->updateOrInsert($pair, ['status' => 'approved',
                        'booth' => null, 'approved_by' => null, 'created_at' => $roster?->created_at ?? now(), 'updated_at' => now()]);
                    $entry->status = 'confirmed';
                    $entry->confirmed_at = now();
                } else {
                    $this->checkRevision($call->revision, $data['call_revision']);
                    abort_unless(hash_equals($this->eventVersion($market), $data['event_version']), 409,
                        'The date or venue changed. Refresh the application and review the new event details.');
                    $photos = app(MakerProfile::class)->photos($maker);
                    if (array_diff($data['photos'] ?? [], array_keys($photos))) {
                        throw ValidationException::withMessages(['photos' => 'Choose current photos from your own gallery.']);
                    }
                    abort_unless(in_array($entry->status, ['draft', 'revision', 'withdrawn'], true), 409, 'This application is already with the organizer.');
                    abort_unless($call->accepting($market) || $entry->status === 'revision', 409, 'Applications are closed.');
                    if ($action === 'submit') {
                        abort_unless($maker->status === 'approved', 409, 'Your shop needs approval before you submit.');
                        if ($call->categories() && ! in_array($data['category'], $call->categories(), true)) {
                            throw ValidationException::withMessages(['category' => 'Choose one of this event’s categories.']);
                        }
                        if (filled($call->details['question'] ?? null) && blank($data['answer'] ?? null)) {
                            throw ValidationException::withMessages(['answer' => 'Please answer the organizer’s question.']);
                        }
                    }
                    $entry->submission = [
                        'terms' => $call->details['terms'] ?? null, 'fee' => $call->details['fee'] ?? null,
                        ...array_intersect_key($call->details, array_flip(['booth_policy', 'setup'])),
                        'question' => $call->details['question'] ?? null, 'call_revision' => $call->revision,
                        'event' => $this->eventDetails($market), 'identity_id' => $identity->id,
                        ...MarketQuestions::snapshot($call, $data, $photos),
                        ...array_intersect_key($data, array_flip(['statement', 'category', 'portfolio', 'booth_needs', 'answer'])),
                    ];
                    // A private revision draft must remain eligible for resubmission after the public deadline.
                    $revisionDraft = $action === 'draft' && $entry->status === 'revision';
                    $entry->status = $revisionDraft ? 'revision' : ($action === 'draft' ? 'draft' : 'submitted');
                    $entry->reviews = null;
                    $entry->feedback = $revisionDraft ? $entry->feedback : null;
                    $entry->submitted_at = $action === 'draft' ? null : now();
                }
            }
            $entry->revision++;
            $entry->save();
            if ($action === 'submit' && isset($data['alert_revision']) && self::previewEnabled()) {
                app(MarketApplicationAlerts::class)->save($identity, $entry, $data);
            }
            $audit = $this->audit($entry, $identity, $action);
            if ($entry->submitted_at) {
                $this->notifications->applicationChanged($market, $maker, $entry->status, $audit->id);
            }

            return $entry;
        }, 3);
    }

    public function review(int $marketId, int $makerId, Identity $identity, array $data): void
    {
        DB::transaction(function () use ($marketId, $makerId, $identity, $data) {
            $market = $this->managed($marketId, $identity, true);
            $this->requireScheduledDate($market);
            abort_if($market->starts_at->isPast(), 409);
            $entry = MakerApplication::findOrFail(MakerApplication::keyFor($marketId, $makerId));
            $this->checkRevision($entry->revision, $data['revision']);
            $maker = Maker::lockForUpdate()->findOrFail($makerId);
            abort_if($maker->memberships()->where('identity_id', $identity->id)->where('active', true)->exists()
                || $entry->submission['identity_id'] === $identity->id, 403, 'A different organizer must review your shop.');
            $action = $data['action'];
            abort_unless(in_array($entry->status, MakerApplication::REVIEWABLE, true) ||
                ($entry->status === 'offered' && in_array($action, ['revision', 'decline'], true)), 409, 'This application cannot be reviewed.');
            if ($action === 'score') {
                $entry->reviews = array_replace($entry->reviews ?? [], [$identity->id => ['score' => (int) $data['score'], 'note' => $data['note'] ?? null]]);
            } else {
                if ($action === 'offer') {
                    abort_unless($maker->status === 'approved', 409, 'The shop must be approved before a place is offered.');
                    $this->checkEvent($entry, $market);
                    $this->checkRoom($this->settings($marketId), $makerId);
                }
                app(VendorRoster::class)->applicationChange($market, $entry, $action);
                $entry->status = match ($action) {
                    'offer' => 'offered', 'waitlist' => 'waitlisted', 'decline' => 'declined', 'revision' => 'revision',
                };
                $entry->feedback = $data['feedback'] ?? null;
            }
            $entry->revision++;
            $entry->save();
            $audit = $this->audit($entry, $identity, $action);
            if ($action !== 'score') {
                $this->notifications->applicationDecision($maker, $market, MakerApplication::STATES[$entry->status], $audit->id);
            }
        }, 3);
    }

    public function assign(int $marketId, Identity $identity, array $data): void
    {
        DB::transaction(function () use ($marketId, $identity, $data) {
            $market = $this->managed($marketId, $identity, true);
            $call = $this->settings($marketId);
            abort_if($call->revision !== (int) $data['revision'], 409, 'The booth map changed. Choose from the current map.');
            $maker = Maker::where('status', 'approved')->findOrFail($data['maker_id']);
            $query = DB::table('marketplace_market_makers')->where('market_id', $marketId)->where('maker_id', $maker->id)->where('status', 'approved');
            $current = (clone $query)->lockForUpdate()->first();
            abort_unless($current && (string) $current->booth === (string) ($data['previous'] ?? null), 409, 'The roster changed. Review the current booth before saving.');
            $booth = $data['booth'] ?? null;
            if ($booth === $current->booth) {
                return;
            }
            abort_if($booth !== null && ! in_array($booth, $call->booths(), true), 422);
            $this->changingRoster($market, $maker, 'approved', $booth);
            $query->update(['booth' => $booth, 'updated_at' => now()]);
            Audit::create(['identity_id' => $identity->id, 'action' => 'market.booth_assigned', 'subject_id' => $marketId,
                'details' => ['maker_id' => $maker->id, 'booth' => $booth]]);
        }, 3);
    }

    // All roster writers hold the market row lock, including legacy invitations and operator changes.
    public function changingRoster(Market $market, Maker $maker, string $status, ?string $booth): void
    {
        $entry = MakerApplication::find(MakerApplication::keyFor($market->id, $maker->id));
        if (in_array($status, ['invited', 'approved', 'applied'], true)) {
            $this->requireScheduledDate($market);
            abort_if($entry && in_array($entry->status, ['submitted', 'waitlisted', 'offered', 'revision'], true),
                409, 'Review this maker in Applications & booths first.');
            if ($status !== 'applied') {
                $this->checkRoom($this->settings($market->id), $maker->id);
                app(VendorRoster::class)->checkBooth($market, $maker->id, $booth);
            }
        }
        app(VendorRoster::class)->legacyChange($market, $maker, $status, $booth);
        if ($entry?->status === 'confirmed' && $status !== 'approved') {
            $entry->update(['status' => $status === 'withdrawn' ? 'withdrawn' : 'declined',
                'revision' => $entry->revision + 1, 'confirmed_at' => null, 'feedback' => null]);
        }
    }

    public function reserved(int $marketId, ?int $except = null): int
    {
        $roster = DB::table('marketplace_market_makers')->where('market_id', $marketId)
            ->whereIn('status', ['approved', 'invited'])->when($except, fn ($q) => $q->where('maker_id', '!=', $except))->count();
        $offered = MakerApplication::where('market_id', $marketId)->where('status', 'offered')
            ->when($except, fn ($q) => $q->where('maker_id', '!=', $except))->count();

        $outside = VendorAccount::where('market_id', $marketId)->whereNull('maker_id')->whereIn('status', VendorAccount::ACTIVE)->count();

        return $roster + $offered + $outside;
    }

    private function checkRoom(MarketCall $call, int $makerId): void
    {
        abort_if($call->capacity && $this->reserved($call->market_id, $makerId) >= $call->capacity,
            409, 'All spaces are reserved. Use the waitlist or increase capacity.');
    }

    private function checkRevision(int $revision, int $expected): void
    {
        abort_if($revision !== $expected, 409, 'Another change was saved. Refresh this page to continue.');
    }

    public function eventVersion(Market $market): string
    {
        return hash('sha256', json_encode($this->eventDetails($market), JSON_THROW_ON_ERROR));
    }

    private function eventDetails(Market $market): array
    {
        return [$market->starts_at->timestamp, $market->ends_at->timestamp, $market->timezone, $market->address];
    }

    public function checkEvent(MakerApplication $entry, Market $market): void
    {
        abort_unless(($entry->submission['event'] ?? null) === $this->eventDetails($market), 409,
            'The event details changed. Ask for a revision so the maker can agree to the new date or location.');
    }

    private function audit(MakerApplication $entry, Identity $identity, string $action): Audit
    {
        $audit = Audit::create(['identity_id' => $identity->id, 'action' => 'market.application_'.$action, 'subject_id' => $entry->market_id,
            'details' => ['maker_id' => $entry->maker_id, 'revision' => $entry->revision, 'status' => $entry->status]]);
        if ($action !== 'score' && $entry->submitted_at && self::previewEnabled()) {
            app(MarketApplicationAlerts::class)->changed($entry, $audit);
        }

        return $audit;
    }
}
