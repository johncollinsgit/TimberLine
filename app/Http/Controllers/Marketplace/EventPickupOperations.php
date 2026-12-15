<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Audit;
use App\Models\Marketplace\EventPickupLine;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\OrderLine;
use App\Models\Marketplace\OrganizerPickupStatement;
use App\Models\Marketplace\PickupProgram;
use App\Models\Marketplace\Setting;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceOrders;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class EventPickupOperations extends Controller
{
    public function index()
    {
        $pending = DB::table('marketplace_pickup_organizer_entries')->select('identity_id')->selectRaw('SUM(amount_cents) AS amount_cents')
            ->whereNull('statement_id')->groupBy('identity_id')->get();
        $statements = OrganizerPickupStatement::with('identity')->orderByDesc('week_ending')->orderByDesc('id')->paginate(20);
        $claims = MarketOrganizer::with('identity', 'market')->where('status', 'approved')->whereHas('identity', fn ($q) => $q->where('active', true))
            ->whereHas('market', fn ($q) => $q->where('status', 'published')->where('ends_at', '>', now())->whereNotNull('pickup_location_id'))->get();
        $reviews = EventPickupLine::with('line.order')->where(fn ($q) => $q->whereIn('status', ['refund_due', 'refund_review', 'maker_review', 'shipping_requested', 'shipping_invoice_review', 'shipping_payment_review', 'alternative_requested'])
            ->orWhere(fn ($held) => $held->whereIn('status', ['alternative_confirmed', 'shipping_offered'])
                ->whereHas('line.order', fn ($order) => $order->where('review_required', true)->whereIn('review_reason', \App\Models\Marketplace\Order::PICKUP_HOLDS))))
            ->latest('updated_at')->orderBy('order_line_id')->paginate(50, ['*'], 'resolutions')->fragment('resolutions');

        $handoffs = EventPickupLine::with('line.order')->whereNotNull('collected_at')->orderByDesc('collected_at')->limit(20)->get();

        return view('marketplace.pickup.operations', compact('pending', 'statements', 'claims', 'reviews', 'handoffs'));
    }

    public function designate(Request $request)
    {
        $data = $request->validate(['assignment_id' => 'required|integer', 'enabled' => 'required|boolean']);
        DB::transaction(function () use ($data): void {
            $claim = MarketOrganizer::where('status', 'approved')->whereHas('identity', fn ($q) => $q->where('active', true))->findOrFail($data['assignment_id']);
            $event = Market::where('status', 'published')->where('ends_at', '>', now())->whereNotNull('pickup_location_id')->lockForUpdate()->findOrFail($claim->market_id);
            PickupProgram::updateOrCreate(['market_id' => $event->id], ['organizer_assignment_id' => $claim->id, 'active' => (bool) $data['enabled']]);
        });

        return back()->with('status', 'Pickup organizer designation saved.');
    }

    public function approve(Request $request)
    {
        $data = $request->validate(['identity_id' => 'required|integer', 'week_ending' => 'required|date_format:Y-m-d']);
        $end = Carbon::createFromFormat('!Y-m-d', $data['week_ending'], 'America/New_York')->endOfDay();
        abort_unless($end->isSunday() && $end->isPast(), 422, 'Choose a completed week ending on Sunday.');
        DB::transaction(function () use ($data, $end, $request): void {
            $identity = Identity::where('active', true)->lockForUpdate()->findOrFail($data['identity_id']);
            $period = $end->toDateString();
            if (OrganizerPickupStatement::where('identity_id', $identity->id)->where('week_ending', $period)->exists()) {
                return;
            }
            abort_if(OrganizerPickupStatement::where('identity_id', $identity->id)->where('status', 'approved')->exists(), 409, 'Settle the previous approved statement first.');
            abort_if(OrganizerPickupStatement::where('identity_id', $identity->id)->where('week_ending', '>', $period)->exists(), 409, 'This organizer has a later approved statement.');
            $entries = DB::table('marketplace_pickup_organizer_entries')->where('identity_id', $identity->id)->whereNull('statement_id')
                ->where('created_at', '<=', $end->copy()->utc())->lockForUpdate()->get();
            $total = (int) $entries->sum('amount_cents');
            abort_unless($total > 0, 422, 'No positive organizer balance is payable for this week. Credits and reversals carry forward.');
            $this->verifyLines($entries, $identity->id);
            $statement = OrganizerPickupStatement::create(['identity_id' => $identity->id, 'week_ending' => $period, 'amount_cents' => $total,
                'status' => 'approved', 'reviewed_by' => $request->user()->id]);
            DB::table('marketplace_pickup_organizer_entries')->whereIn('id', $entries->pluck('id'))->update(['statement_id' => $statement->id]);
        }, 3);

        return back()->with('status', 'Weekly organizer statement approved.');
    }

    public function refresh(Request $request, int $statementId)
    {
        DB::transaction(function () use ($request, $statementId): void {
            $statement = OrganizerPickupStatement::where('status', 'approved')->lockForUpdate()->findOrFail($statementId);
            $entries = DB::table('marketplace_pickup_organizer_entries')->where('statement_id', $statement->id)->lockForUpdate()->get();
            $reversals = $this->pendingReversals($statement);
            $this->verifyLines($entries->concat($reversals), $statement->identity_id);
            abort_unless((int) $entries->sum('amount_cents') === $statement->amount_cents, 409, 'Reconcile the original statement entries first.');
            if ($reversals->isEmpty()) {
                return;
            }
            $amount = $statement->amount_cents + $reversals->sum('amount_cents');
            DB::table('marketplace_pickup_organizer_entries')->whereIn('id', $reversals->pluck('id'))->update(['statement_id' => $statement->id]);
            if ($amount < 0) {
                // Carry the complete signed balance into the next week.
                DB::table('marketplace_pickup_organizer_entries')->where('statement_id', $statement->id)->update(['statement_id' => null]);
            }
            $statement->update(['amount_cents' => max(0, $amount), 'status' => $amount > 0 ? 'approved' : ($amount === 0 ? 'offset' : 'carried'), 'reviewed_by' => $request->user()->id]);
        }, 3);

        return back()->with('status', 'Organizer statement reviewed against current returns.');
    }

    private function pendingReversals(OrganizerPickupStatement $statement)
    {
        return DB::table('marketplace_pickup_organizer_entries')->where('identity_id', $statement->identity_id)
            ->whereNull('statement_id')->where('amount_cents', '<', 0)->lockForUpdate()->get();
    }

    public function paid(Request $request, int $statementId)
    {
        $data = $request->validate(['reference' => 'required|string|max:180', 'amount_cents' => 'required|integer|min:1']);
        $data['reference'] = trim($data['reference']);
        app(MarketplaceAccess::class)->settings();
        DB::transaction(function () use ($request, $statementId, $data): void {
            Setting::whereKey(1)->lockForUpdate()->firstOrFail();
            $statement = OrganizerPickupStatement::lockForUpdate()->findOrFail($statementId);
            abort_unless((int) $data['amount_cents'] === (int) $statement->amount_cents, 409, 'Review the updated statement amount before recording payment.');
            if ($statement->status === 'paid') {
                abort_unless(hash_equals($statement->payment_reference, $data['reference']), 409);

                return;
            }
            app(MarketplaceOrders::class)->assertUnusedTransfer($data['reference']);
            $entries = DB::table('marketplace_pickup_organizer_entries')->where('statement_id', $statementId)->lockForUpdate()->get();
            $this->verifyLines($entries, $statement->identity_id);
            abort_if($this->pendingReversals($statement)->isNotEmpty(), 409, 'Apply new returns and review the revised statement before payment.');
            abort_unless($statement->status === 'approved' && $statement->amount_cents > 0 && $entries->sum('amount_cents') === $statement->amount_cents, 409);
            $statement->update(['status' => 'paid', 'paid_at' => now(), 'paid_by' => $request->user()->id, 'payment_reference' => $data['reference']]);
            Audit::create(['actor_user_id' => $request->user()->id, 'action' => 'pickup.payment_recorded',
                'subject_id' => $statement->id, 'details' => ['amount_cents' => $statement->amount_cents]]);
        }, 3);

        return back()->with('status', 'Organizer payment recorded.');
    }

    private function verifyLines($entries, int $organizer): void
    {
        $ids = $entries->pluck('order_line_id')->unique()->values();
        $lines = OrderLine::with('order')->whereKey($ids->all())->lockForUpdate()->get();
        abort_unless($entries->isNotEmpty() && $lines->count() === $ids->count()
            && $entries->every(fn ($entry) => $entry->identity_id === $organizer), 409, 'Reconcile the statement with the original organizer entries.');
        foreach ($lines as $line) {
            $record = EventPickupLine::whereKey($line->id)->lockForUpdate()->firstOrFail();
            abort_unless($record->organizer_identity_id === $organizer && $record->collected_at && $line->fulfilled_at, 409, 'Verify the original handoff for this organizer.');
            abort_if($line->order->test_mode || app(MarketplaceOrders::class)->financialReviewPending($line->order), 409, 'Resolve the original payment review before paying the organizer.');
            abort_unless(MarketOrganizer::whereKey($record->organizer_assignment_id)->where('market_id', $record->market_id)
                ->where('identity_id', $record->organizer_identity_id)->where('status', 'approved')->whereHas('identity', fn ($q) => $q->where('active', true))->exists(), 409, 'Reverify the organizer’s event assignment.');
        }
    }
}
