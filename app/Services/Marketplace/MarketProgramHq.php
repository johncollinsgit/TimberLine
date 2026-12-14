<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\BoothInvoice;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\VendorAccount;
use App\Models\Tenant;
use App\Services\Inventory\StockLedger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class MarketProgramHq
{
    public const LINK = 'mm_pos_market_link';

    /** Current outstanding balances and lifetime program activity, independent of the direct-sales date picker. */
    public function snapshot(): array
    {
        $vendors = VendorAccount::query()->selectRaw("SUM(paid_cents) AS volume,
            SUM(CASE WHEN status IN ('invited','confirmed') AND fee_cents > paid_cents THEN fee_cents-paid_cents ELSE 0 END) AS outstanding,
            SUM(CASE WHEN status = 'invited' AND hold_until <= ? AND fee_cents > paid_cents THEN 1 ELSE 0 END) AS overdue", [now()])->first();
        $pilotEstimate = $paidBooths = $enrollments = $vendorCredits = $organizerCredits = $review = 0;
        $plans = Operation::where('kind', 'event_pilot')->where('status', 'enrolled');
        foreach ($plans->lazyById(50)->chunk(50) as $batch) {
            $ids = $batch->pluck('subject_id')->all();
            $confirmed = BoothFees::paidBooths()->whereIn('market_id', $ids)->get()->groupBy('market_id');
            $closed = Operation::where(['kind' => 'booth_fee_closeout', 'status' => 'estimated'])
                ->whereIn('subject_id', $ids)->get()->keyBy('subject_id');
            foreach ($batch as $plan) {
                $estimate = BoothFees::estimate($plan->payload, $confirmed[$plan->subject_id] ?? []);
                $paidBooths += $estimate['paid'];
                $pilotEstimate += $estimate['cents'];
                $vendorCredits += $estimate['vendor_credit'];
                $organizerCredits += $estimate['organizer_credit'];
                if (isset($closed[$plan->subject_id]) && $closed[$plan->subject_id]->result !== $estimate) {
                    $review++;
                }
                $enrollments++;
            }
        }
        $desk = [];
        $due = $checks = $snapChecks = $unreported = 0;
        $seen = [];
        $records = Operation::where('kind', 'mm_closeout_organizer')->where('status', 'closed')->latest('id');
        foreach ($records->lazyByIdDesc(100)->chunk(100) as $batch) {
            $authors = Audit::whereIn('action', ['market.closeout_saved', 'market.closeout_revised'])
                ->whereIn('subject_id', $batch->pluck('id')->all())->pluck('identity_id', 'subject_id');
            foreach ($batch as $entry) {
                $organizer = $authors[$entry->id] ?? 0;
                $desk[$organizer] ??= ['days' => 0, 'cash' => 0, 'snap' => 0, 'unreported' => 0, 'due' => 0];
                $desk[$organizer]['days']++;
                $values = $entry->result;
                $cash = ($values['variance'] ?? 0) !== 0;
                $snap = ($values['terminal_variance'] ?? 0) !== 0;
                $missing = ! isset($values['terminal_variance']) && (! empty($values['snap_issued']) || ! empty($values['snap_returned']));
                $desk[$organizer]['cash'] += (int) $cash;
                $desk[$organizer]['snap'] += (int) $snap;
                $desk[$organizer]['unreported'] += (int) $missing;
                $checks += (int) ($cash || $snap);
                $snapChecks += (int) $snap;
                $unreported += (int) $missing;
                // Carried debts appear on multiple days. Only use the latest day of each market.
                if (! isset($seen[$entry->subject_id])) {
                    $seen[$entry->subject_id] = true;
                    $desk[$organizer]['due'] += $values['due'];
                    $due += $values['due'];
                }
            }
        }
        $claims = DB::table('marketplace_perk_claims')->selectRaw('count(*) AS issued, count(redeemed_at) AS redeemed')->first();

        return [
            'volume' => (int) $vendors->volume, 'outstanding' => (int) $vendors->outstanding, 'overdue' => (int) $vendors->overdue,
            'open_invoices' => BoothInvoice::whereNotNull('open_vendor')->count(),
            'invoice_review' => BoothInvoice::whereNotNull('open_vendor')->where('state', 'review')->count(),
            'paid_booths' => $paidBooths, 'pilot_estimate' => $pilotEstimate, 'enrollments' => $enrollments,
            'pilot_vendor_credits' => $vendorCredits, 'pilot_organizer_credits' => $organizerCredits, 'pilot_review' => $review,
            // Enrollment and booth receipts are not evidence of a payment to the platform.
            'pilot_collected' => null,
            'reimbursements' => $due, 'checks' => $checks, 'snap_checks' => $snapChecks, 'unreported' => $unreported, 'organizers' => $desk,
            'stamps' => DB::table('marketplace_passport_stamps')->whereNull('voided_at')->count(),
            'claims' => (int) $claims->issued, 'redeemed' => (int) $claims->redeemed,
            'connections' => Operation::where('kind', self::LINK)->where('status', 'approved')->count(),
        ];
    }

    public static function validDates(array $meta): bool
    {
        foreach (['start_on', 'end_on'] as $field) {
            $date = $meta[$field] ?? null;
            if (! is_string($date) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts)
                || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
                return false;
            }
        }

        return $meta['start_on'] <= $meta['end_on'];
    }

    public function events(Market $market, Maker $maker, bool $lock = false): array
    {
        $ledger = app(StockLedger::class);
        $tenant = (int) $maker->tenant_id;
        $pools = $ledger->rows('pools', $tenant)->whereNotNull('event_key')->where('reviewed_by', '>', 0)
            ->when($lock, fn ($q) => $q->lockForUpdate())->pluck('event_key')->flip();
        $events = [];
        $references = $ledger->rows('event_links', $tenant)->where('reviewed_by', '>', 0)->latest('id')
            ->when($lock, fn ($q) => $q->lockForUpdate())->get(['event_id', 'metadata']);
        foreach ($references as $row) {
            if (! isset($pools['event:'.$row->event_id]) || isset($events[$row->event_id])) {
                continue;
            }
            $meta = json_decode((string) $row->metadata, true);
            if (! is_array($meta) || ! is_string($meta['name'] ?? null) || ! self::validDates($meta)) {
                continue;
            }
            $zone = $meta['timezone'] ?? $market->timezone;
            if (! in_array($zone, \DateTimeZone::listIdentifiers(), true)
                || $meta['start_on'] > $market->ends_at->copy()->setTimezone($zone)->toDateString()
                || $meta['end_on'] < $market->starts_at->copy()->setTimezone($zone)->toDateString()) {
                continue;
            }
            $events[(int) $row->event_id] = $meta['name'].' · '.$meta['start_on'].' – '.$meta['end_on'];
        }

        return $events;
    }

    public function link(int $actor, int $marketId, int $makerId, int $tenantId, int $eventId): void
    {
        DB::transaction(function () use ($actor, $marketId, $makerId, $tenantId, $eventId) {
            $market = Market::where('status', 'published')->whereNull('superseded_by_market_id')->lockForUpdate()->findOrFail($marketId);
            $maker = $market->makers()->wherePivot('status', 'approved')->where('marketplace_makers.status', 'approved')
                ->where('marketplace_makers.tenant_id', $tenantId)->lockForUpdate()->findOrFail($makerId);
            Tenant::lockForUpdate()->findOrFail($tenantId);
            abort_unless(isset($this->events($market, $maker, true)[$eventId]), 409, 'Choose a reviewed event from this workspace that overlaps the market.');
            $prior = Operation::where('kind', self::LINK)->where('status', 'approved')->lockForUpdate()->get();
            foreach ($prior as $link) {
                $map = $link->payload;
                $sameEvent = $map['tenant_id'] === $tenantId && $map['event_id'] === $eventId;
                $sameMaker = (int) $link->subject_id === $marketId && $map['maker_id'] === $makerId;
                if ($sameEvent && $sameMaker) {
                    return;
                }
                abort_if($sameEvent || $sameMaker, 409, 'This event or maker date already has a link. Review it before replacing it.');
            }
            $link = Operation::create(['uuid' => (string) Str::uuid(), 'kind' => self::LINK, 'subject_id' => $marketId,
                'actor_user_id' => $actor, 'status' => 'approved',
                'payload' => ['tenant_id' => $tenantId, 'maker_id' => $makerId, 'event_id' => $eventId]]);
            Audit::create(['actor_user_id' => $actor, 'action' => 'market.pay_event_linked', 'subject_id' => $link->id]);
        }, 3);
    }

    public function revoke(int $actor, int $id): void
    {
        DB::transaction(function () use ($actor, $id) {
            $link = Operation::where('kind', self::LINK)->where('status', 'approved')->lockForUpdate()->findOrFail($id);
            $link->update(['status' => 'revoked']);
            Audit::create(['actor_user_id' => $actor, 'action' => 'market.pay_event_revoked', 'subject_id' => $id]);
        }, 3);
    }
}
