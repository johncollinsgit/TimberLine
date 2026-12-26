<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerApplication;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketCall;
use App\Models\Marketplace\VendorAccount;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// Every writer holds the event row lock first. A hosted offer counts once, even before a pivot exists.
class VendorRoster
{
    public function account(int $marketId, int $makerId): ?VendorAccount
    {
        return VendorAccount::where('market_id', $marketId)->where('maker_id', $makerId)->lockForUpdate()->first();
    }

    public function checkBooth(Market $market, ?int $makerId, ?string $booth, ?int $exceptId = null): void
    {
        if (blank($booth)) {
            return;
        }
        $match = [mb_strtolower(trim($booth))];
        $mapped = MarketCall::find($market->id)?->details['layout_labels'] ?? null;
        abort_if($mapped !== null && ! in_array($match[0], array_map('mb_strtolower', $mapped), true),
            409, 'Choose a booth on the saved map or add it in Booth map first.');
        $occupied = DB::table('marketplace_market_makers')->where('market_id', $market->id)
            ->when($makerId, fn ($q) => $q->where('maker_id', '!=', $makerId))
            ->whereIn('status', ['approved', 'invited'])->whereRaw('LOWER(TRIM(booth)) = ?', $match)->exists();
        $held = VendorAccount::where('market_id', $market->id)->whereIn('status', VendorAccount::ACTIVE)
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->when($makerId, fn ($q) => $q->where(fn ($q) => $q->whereNull('maker_id')->orWhere('maker_id', '!=', $makerId)))
            ->whereRaw('LOWER(TRIM(booth)) = ?', $match)->exists();
        abort_if($occupied || $held, 409, 'That booth is already reserved. Choose another space.');
    }

    public function place(Market $market, VendorAccount $vendor, ?string $booth): void
    {
        $this->checkBooth($market, $vendor->maker_id, $booth, $vendor->id);
        $vendor->booth = $booth;
        if ($vendor->maker_id) {
            app(EventBoothChanges::class)->changing($market, $vendor->maker_id, $booth);
            $this->pivot($vendor)->whereIn('status', ['approved', 'invited'])->update(['booth' => $booth, 'updated_at' => now()]);
        }
    }

    // Keep the existing dashboard, staff roster editor and public booth map in sync.
    public function legacyChange(Market $market, Maker $maker, string $status, ?string $booth): void
    {
        if ($status !== 'approved') {
            app(MarketLayout::class)->clearArrival($market->id, 'm'.$maker->id);
        } else {
            app(EventBoothChanges::class)->changing($market, $maker->id, $booth);
        }
        $vendor = $this->account($market->id, $maker->id);
        if (! $vendor) {
            return;
        }
        if ($status === 'approved') {
            abort_if($vendor->status === 'invited', 409, 'Review the offer in the vendor desk before confirming this space.');
        }
        if ($vendor->active()) {
            if (! in_array($status, ['approved', 'invited'], true)) {
                $this->closeAccount($vendor, 'declined');

                return;
            }
            abort_if($vendor->status === 'confirmed' && $status !== 'approved', 409);
            if ($vendor->booth !== $booth) {
                app(BoothInvoices::class)->assertChangeAllowed($vendor);
                $vendor->update(['booth' => $booth, 'revision' => $vendor->revision + 1]);
            }
        } elseif (in_array($status, ['approved', 'invited'], true)) {
            $this->reopen($market, $vendor, $booth, $status === 'approved');
        }
    }

    public function applicationChange(Market $market, MakerApplication $entry, string $action): void
    {
        $vendor = $this->account($market->id, $entry->maker_id);
        if (! $vendor) {
            return;
        }
        if ($action === 'offer' && ! $vendor->active()) {
            $this->reopen($market, $vendor, null);
        } elseif ($action === 'confirm' && $vendor->active()) {
            abort(409, 'Review the fee and accept through your private booth offer.');
        } elseif ($entry->status === 'offered' && in_array($action, ['decline', 'revision', 'withdraw'], true)) {
            $this->closeAccount($vendor, 'declined');
        }
    }

    private function pivot(VendorAccount $vendor): \Illuminate\Database\Query\Builder
    {
        return DB::table('marketplace_market_makers')->where(['market_id' => $vendor->market_id, 'maker_id' => $vendor->maker_id]);
    }

    private function application(VendorAccount $vendor): ?MakerApplication
    {
        return MakerApplication::lockForUpdate()->find(MakerApplication::keyFor($vendor->market_id, $vendor->maker_id));
    }

    public function accept(Market $market, VendorAccount $vendor): void
    {
        abort_if($vendor->status !== 'invited' || $vendor->accepted_at || ! $market->starts_at->isFuture(), 409);
        app(MarketNotices::class)->attach($market->newCollection([$market]));
        abort_if($market->hasCancellationNotice, 409, 'The organizer cancelled this date.');
        $applications = app(MarketApplications::class);
        abort_unless(($vendor->details['event'] ?? null) === $applications->eventVersion($market), 409,
            'The date or location changed. Ask the organizer for an updated offer.');
        if ($vendor->maker_id) {
            $entry = $this->application($vendor);
            abort_unless($entry?->status === 'offered' || $this->pivot($vendor)->where('status', 'invited')->exists(), 409);
            if ($entry?->status === 'offered') {
                $applications->checkEvent($entry, $market);
            }
        }
        $vendor->accepted_at = now();
        $vendor->hold_until = now()->addHours($vendor->details['hold_hours'] ?? 72)->min($market->starts_at);
        $this->confirmIfReady($market, $vendor);
    }

    public function confirmIfReady(Market $market, VendorAccount $vendor): void
    {
        if ($vendor->status !== 'invited' || ! $vendor->accepted_at
            || ($vendor->balanceCents() > 0 && ($vendor->details['confirmation'] ?? 'payment') === 'payment')) {
            return;
        }
        if ($market->status !== 'published' || $market->superseded_by_market_id || $market->ends_at->isPast()
            || ($vendor->details['event'] ?? null) !== app(MarketApplications::class)->eventVersion($market)
            || app(MarketNotices::class)->cancelled($market)) {
            return;
        }
        if ($vendor->maker_id) {
            $before = $this->pivot($vendor)->lockForUpdate()->first();
            $entry = $this->application($vendor);
            if (($entry?->status !== 'offered' && $before?->status !== 'invited')
                || ! Maker::whereKey($vendor->maker_id)->where('status', 'approved')->lockForUpdate()->first()) {
                return;
            }
            $this->checkBooth($market, $vendor->maker_id, $vendor->booth);
            DB::table('marketplace_market_makers')->updateOrInsert(['market_id' => $vendor->market_id, 'maker_id' => $vendor->maker_id],
                ['status' => 'approved', 'booth' => $vendor->booth, 'approved_by' => null,
                    'created_at' => $before?->created_at ?? now(), 'updated_at' => now()]);
            if ($entry?->status === 'offered') {
                $entry->update(['status' => 'confirmed', 'confirmed_at' => now(), 'revision' => $entry->revision + 1]);
            }
        }
        $vendor->status = 'confirmed';
        $vendor->hold_until = null;
    }

    public function release(VendorAccount $vendor, string $status): void
    {
        $privateCancellation = ! $vendor->maker_id && $vendor->status === 'confirmed' && $status === 'expired' && ! $vendor->paid_cents;
        abort_unless($vendor->status === 'invited' || $privateCancellation, 409);
        if ($vendor->maker_id) {
            $this->pivot($vendor)->where('status', 'invited')->update(['status' => 'declined', 'booth' => null, 'updated_at' => now()]);
            $entry = $this->application($vendor);
            if ($entry?->status === 'offered') {
                $entry->update(['status' => $status === 'waitlisted' ? 'waitlisted' : 'declined', 'revision' => $entry->revision + 1]);
            }
        }
        $this->closeAccount($vendor, $status);
    }

    private function closeAccount(VendorAccount $vendor, string $status): void
    {
        app(BoothInvoices::class)->assertChangeAllowed($vendor);
        abort_if($vendor->paid_cents > 0 && $vendor->status !== 'confirmed', 409, 'Review and refund the payment before releasing this place.');
        app(BoothCancellation::class)->restore($vendor);
        if (! $vendor->maker_id) {
            app(MarketLayout::class)->clearArrival($vendor->market_id, 'v'.$vendor->id);
        }
        $vendor->update(['status' => $status, 'booth' => null, 'hold_until' => null, 'invite_token' => null, 'revision' => $vendor->revision + 1]);
    }

    public function reopen(Market $market, VendorAccount $vendor, ?string $booth, bool $confirmed = false): void
    {
        app(BoothInvoices::class)->assertChangeAllowed($vendor);
        abort_if($vendor->active() || $vendor->paid_cents > 0, 409);
        $details = [...$vendor->details, 'event' => app(MarketApplications::class)->eventVersion($market)];
        unset($details['sent'], $details['booth_agreement']);
        $vendor->update(['status' => $confirmed ? 'confirmed' : 'invited', 'booth' => $booth,
            'accepted_at' => $confirmed ? now() : null, 'hold_until' => null, 'details' => $details,
            'invite_token' => $vendor->maker_id ? null : Str::random(64), 'revision' => $vendor->revision + 1]);
    }
}
