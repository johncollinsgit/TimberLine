<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerApplication;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\VendorAccount;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

class VendorDesk
{
    public const SETTINGS = 'mm_vendor_settings';

    public const METHODS = ['cash' => 'Cash', 'check' => 'Check', 'external' => 'Other external payment'];

    public function __construct(private MarketApplications $applications, private VendorRoster $roster, private VendorNotices $notices) {}

    private function settingsId(int $marketId): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'mm:vendor-settings:'.$marketId)->toString();
    }

    public function settings(int $marketId): array
    {
        $settings = Operation::where('uuid', $this->settingsId($marketId))->where('kind', self::SETTINGS)->first();

        return $settings?->payload ?? ['revision' => 0, 'confirmation' => 'payment', 'hold_hours' => 72, 'overdue' => 'manual',
            'channels' => [], 'schedule' => [], 'links' => [], 'forms' => [], 'fee_cents' => null];
    }

    /** Only the default for new offers changes. Existing agreements, invoices and schedules stay intact. */
    public function seriesFee(int $marketId, ?string $amount): void
    {
        $settings = $this->settings($marketId);
        $settings['revision']++;
        $settings['fee_cents'] = self::cents($amount);
        Operation::updateOrCreate(['uuid' => $this->settingsId($marketId)], [
            'kind' => self::SETTINGS, 'subject_id' => $marketId, 'status' => $settings['schedule'] ? 'scheduled' : 'saved', 'payload' => $settings,
        ]);
    }

    public function configure(int $marketId, Identity $identity, array $input): void
    {
        DB::transaction(function () use ($marketId, $identity, $input) {
            $this->applications->managed($marketId, $identity, true);
            $existing = $this->settings($marketId);
            $this->revision($existing['revision'], $input['revision']);
            $schedule = $input['schedule'] ?? [];
            $channels = $input['channels'] ?? [];
            if ($schedule && ! $channels) {
                throw ValidationException::withMessages(['channels' => 'Choose a delivery method for your schedule.']);
            }
            if ($schedule && in_array('email', $channels, true)) {
                $this->notices->requireEmail();
            }
            $settings = ['revision' => $existing['revision'] + 1, 'owner' => $identity->id,
                'confirmation' => $input['confirmation'], 'hold_hours' => (int) $input['hold_hours'], 'overdue' => $input['overdue'],
                'channels' => $schedule ? $channels : [], 'schedule' => $schedule, 'links' => array_filter($input['links'] ?? []),
                'forms' => array_fill_keys($input['forms'] ?? [], 'needed'), 'fee_cents' => self::cents($input['fee'] ?? null)];
            Operation::updateOrCreate(['uuid' => $this->settingsId($marketId)], [
                'kind' => self::SETTINGS, 'subject_id' => $marketId, 'status' => $schedule ? 'scheduled' : 'saved', 'payload' => $settings,
            ]);
            if ($settings['fee_cents'] !== $existing['fee_cents']) {
                app(MarketSeries::class)->preserve($marketId, 'fee', $settings['fee_cents'] === null ? null : number_format($settings['fee_cents'] / 100, 2, '.', ''));
            }
            Audit::create(['identity_id' => $identity->id, 'action' => 'market.vendor_settings', 'subject_id' => $marketId,
                'details' => ['revision' => $settings['revision'], 'schedule' => $schedule, 'channels' => $settings['channels']]]);
        }, 3);
    }

    public function invite(int $marketId, Identity $identity, array $data): VendorAccount
    {
        return DB::transaction(function () use ($marketId, $identity, $data) {
            $market = $this->applications->managed($marketId, $identity, true);
            abort_if(app(MarketNotices::class)->cancelled($market), 409, 'This date was canceled.');
            $settings = $this->settings($marketId);
            $this->revision($settings['revision'], $data['revision']);
            $pivot = null;
            $vendor = new VendorAccount(['market_id' => $marketId, 'paid_cents' => 0, 'status' => 'invited', 'revision' => 1]);
            if (! empty($data['maker_id'])) {
                $maker = Maker::where('status', 'approved')->lockForUpdate()->findOrFail($data['maker_id']);
                abort_if($this->roster->account($marketId, $maker->id), 409, 'This maker already has a vendor record.');
                $pivot = $market->makers()->whereKey($maker->id)->wherePivotIn('status', ['approved', 'invited'])->first()?->pivot;
                $offered = MakerApplication::where('market_id', $marketId)->where('maker_id', $maker->id)->where('status', 'offered')->exists();
                abort_unless($pivot || $offered, 409, 'Invite this maker or offer them a place first.');
                $vendor->fill(['name' => $maker->name, 'maker_id' => $maker->id]);
                if ($pivot?->status === 'approved') {
                    $vendor->fill(['status' => 'confirmed', 'accepted_at' => now()]);
                }
            } else {
                $this->roomForGuest($market);
                $email = strtolower(trim($data['contact_email']));
                $hash = hash_hmac('sha256', $marketId.'|'.$email, config('app.key'));
                if (VendorAccount::where('market_id', $marketId)->where('contact_hash', $hash)->exists()) {
                    throw ValidationException::withMessages(['contact_email' => 'This contact is already on the desk. Open their record to resend or renew.']);
                }
                $vendor->fill(['name' => $data['name'], 'contact_email' => $email, 'contact_name' => $data['contact_name'] ?? null,
                    'contact_hash' => $hash, 'invite_token' => Str::random(64)]);
            }
            $offer = $vendor->maker_id ? MakerApplication::where('market_id', $marketId)->where('maker_id', $vendor->maker_id)
                ->whereIn('status', ['offered', 'confirmed'])->first() : null;
            $policy = $offer?->submission ?? app(MarketSeries::class)->settings($market);
            $vendor->details = [...array_filter(array_intersect_key($policy, array_flip(['booth_policy', 'setup'])), 'filled'),
                'issuer' => app(BoothCancellation::class)->issuer($marketId, $identity->id),
                'confirmation' => $settings['confirmation'], 'hold_hours' => $settings['hold_hours'],
                'overdue' => $settings['overdue'], 'policy_owner' => $identity->id, 'event' => $this->applications->eventVersion($market), 'forms' => $settings['forms']];
            $vendor->due_on = $data['due_on'] ?? null;
            $this->fee($vendor, array_key_exists('fee', $data) ? self::cents($data['fee']) : $settings['fee_cents'], $identity);
            $this->roster->place($market, $vendor, $data['booth'] ?? $pivot?->booth ?? null);
            $vendor->save();
            $this->audit($vendor, $identity, 'opened');
            if (! empty($data['channels'])) {
                $this->notices->send($market, $vendor, $data['channels'], [], $identity->id, 'offer');
            }

            return $vendor;
        }, 3);
    }

    private function roomForGuest(Market $market): void
    {
        $capacity = $this->applications->settings($market->id)->capacity;
        abort_if($market->starts_at->isPast() || ($capacity && $this->applications->reserved($market->id) >= $capacity),
            409, 'The market has started or all places are reserved.');
    }

    public function update(int $marketId, int $vendorId, Identity $identity, array $input): void
    {
        DB::transaction(function () use ($marketId, $vendorId, $identity, $input) {
            $market = $this->applications->managed($marketId, $identity, true);
            $vendor = VendorAccount::where('market_id', $marketId)->lockForUpdate()->findOrFail($vendorId);
            $this->revision($vendor->revision, $input['revision']);
            $action = $input['action'];
            abort_unless($vendor->active() || in_array($action, ['renew', 'refund'], true), 409);

            if ($action === 'save') {
                $fee = array_key_exists('fee', $input) ? self::cents($input['fee']) : $vendor->fee_cents;
                $booth = array_key_exists('booth', $input) ? $input['booth'] : $vendor->booth;
                if ($vendor->booth !== $booth) {
                    $this->applications->requireScheduledDate($market);
                }
                $due = array_key_exists('due_on', $input) ? $input['due_on'] : $vendor->due_on?->toDateString();
                if ($vendor->fee_cents !== $fee || $vendor->booth !== $booth || $vendor->due_on?->toDateString() !== $due) {
                    abort_if($vendor->fee_cents !== $fee && (isset($vendor->details['booth_agreement']) || $vendor->boothCreditCents()), 409, 'The vendor accepted this fee. Resolve the existing agreement first.');
                    app(BoothInvoices::class)->assertChangeAllowed($vendor);
                    abort_if($vendor->accepted_at && $vendor->status === 'invited' && $fee > $vendor->fee_cents, 409, 'The maker already accepted the lower fee.');
                    $this->fee($vendor, $fee, $identity);
                    $this->roster->place($market, $vendor, $booth);
                    $vendor->due_on = $due;
                }
                $details = $vendor->details;
                $details['forms'] = array_replace($details['forms'] ?? [], $input['forms'] ?? []);
                if (! $vendor->accepted_at) {
                    $details['event'] = $this->applications->eventVersion($market);
                    $details['confirmation'] = $input['confirmation'] ?? $details['confirmation'];
                    $details['hold_hours'] = (int) ($input['hold_hours'] ?? $details['hold_hours']);
                    $details['policy_owner'] = $identity->id;
                    $details['overdue'] = $input['overdue'] ?? $details['overdue'];
                }
                $vendor->details = $details;
                $this->roster->confirmIfReady($market, $vendor);
            } elseif (in_array($action, ['payment', 'refund'], true)) {
                abort_if($action === 'payment' && $vendor->needsBoothAgreement(), 409, 'The vendor must accept the booth terms first.');
                app(BoothInvoices::class)->assertChangeAllowed($vendor);
                $this->payment($market, $vendor, $input['method'], self::cents($input['amount']), $action === 'refund', $identity);
            } elseif (in_array($action, ['offer', 'remind'], true)) {
                $this->notices->send($market, $vendor, $input['channels'], $input['items'] ?? [], $identity->id, $action);

                return;
            } elseif ($action === 'extend') {
                abort_unless($vendor->status === 'invited' && $vendor->hold_until && $vendor->balanceCents() && $market->starts_at->isFuture(), 409);
                app(BoothInvoices::class)->assertChangeAllowed($vendor);
                $vendor->hold_until = now()->max($vendor->hold_until)->addHours($vendor->details['hold_hours'])->min($market->starts_at);
            } elseif ($action === 'renew') {
                abort_if($vendor->maker_id || $vendor->active(), 409);
                abort_if(app(MarketNotices::class)->cancelled($market), 409, 'This date was canceled.');
                $this->roomForGuest($market);
                $this->roster->reopen($market, $vendor, null);
            } elseif ($action === 'rotate') {
                abort_if($vendor->maker_id, 409);
                $vendor->invite_token = Str::random(64);
            } elseif (in_array($action, ['release', 'waitlist'], true)) {
                $this->roster->release($vendor, $action === 'waitlist' ? 'waitlisted' : 'expired');
            }
            if ($vendor->isDirty()) {
                $vendor->revision++;
                $vendor->save();
            }
            $this->audit($vendor, $identity, $action);
        }, 3);
    }

    public function respond(VendorAccount $account, ?Identity $identity, ?string $key, array $data): void
    {
        DB::transaction(function () use ($account, $identity, $key, $data) {
            $market = Market::whereNull('superseded_by_market_id')->where('status', 'published')->where('ends_at', '>', now())
                ->lockForUpdate()->findOrFail($account->market_id);
            $vendor = VendorAccount::where('market_id', $market->id)->lockForUpdate()->findOrFail($account->id);
            $this->authorizeVendor($vendor, $identity, $key);
            $this->revision($vendor->revision, $data['revision']);
            if (in_array($data['action'], ['accept', 'accept-policy'], true)) {
                if ($data['action'] === 'accept') {
                    $this->roster->accept($market, $vendor);
                } else {
                    abort_unless($vendor->accepted_at && $vendor->needsBoothAgreement() && ! app(MarketNotices::class)->cancelled($market), 409);
                }
                if ($vendor->needsBoothAgreement()) {
                    abort_unless(filter_var($data['agreement'] ?? false, FILTER_VALIDATE_BOOLEAN), 422);
                    app(BoothCancellation::class)->accept($vendor, $identity);
                }
                $vendor->revision++;
                $vendor->save();
            } else {
                $this->roster->release($vendor, 'declined');
            }
            $this->audit($vendor, $vendor->maker_id ? $identity : null, $data['action']);
        }, 3);
    }

    public function authorizeVendor(VendorAccount $vendor, ?Identity $identity, ?string $key): void
    {
        abort_unless($vendor->active() && $vendor->market && $vendor->market->status === 'published'
            && ! $vendor->market->superseded_by_market_id && $vendor->market->ends_at->isFuture()
            && $vendor->market->organizers()->where('status', 'approved')->whereHas('identity', fn ($q) => $q->where('active', true))->exists(), 404);
        $this->authorizeOwner($vendor, $identity, $key);
    }

    public function authorizeOwner(VendorAccount $vendor, ?Identity $identity, ?string $key): void
    {
        if ($vendor->maker_id) {
            abort_unless($identity && $vendor->maker?->status === 'approved'
                && $identity->memberships()->where('maker_id', $vendor->maker_id)->where('role', 'owner')->where('active', true)->exists(), 404);
        } else {
            abort_unless(filled($vendor->invite_token) && $key && hash_equals($vendor->invite_token, $key), 404);
        }
    }

    // Called only after the invoice service verifies the provider, invoice and currency.
    public function recordSquarePayment(VendorAccount $vendor, string $paymentId, int $amountCents, bool $refund = false): void
    {
        DB::transaction(function () use ($vendor, $paymentId, $amountCents, $refund) {
            $market = Market::lockForUpdate()->findOrFail($vendor->market_id);
            $account = VendorAccount::where('market_id', $market->id)->lockForUpdate()->findOrFail($vendor->id);
            abort_if(blank($paymentId), 422);
            foreach ($account->ledger ?? [] as $line) {
                if (($line['reference'] ?? null) === $paymentId && $line['kind'] === ($refund ? 'refund' : 'payment')) {
                    abort_unless($line['cents'] === $amountCents, 409);

                    return;
                }
            }
            $this->payment($market, $account, 'square', $amountCents, $refund, null, $paymentId);
            $account->revision++;
            $account->save();
            app(BoothCancellation::class)->reconcile($market, $account, $amountCents, $refund);
            $this->audit($account, null, $refund ? 'square_refund' : 'square_payment');
        }, 3);
        $vendor->refresh();
    }

    /** Record an external refund already made. Never initiate a provider payment from this form. */
    public function recordBoothRefund(int $marketId, int $vendorId, Identity $identity, int $revision, string $method, string $reference): void
    {
        DB::transaction(function () use ($marketId, $vendorId, $identity, $revision, $method, $reference) {
            $market = Market::where('status', 'cancelled')->lockForUpdate()->findOrFail($marketId);
            $market->organizers()->where('identity_id', $identity->id)->where('status', 'approved')->lockForUpdate()->firstOrFail();
            $vendor = VendorAccount::where('market_id', $market->id)->lockForUpdate()->findOrFail($vendorId);
            $this->revision($vendor->revision, $revision);
            $row = Operation::where('kind', BoothCancellation::KIND)->where('subject_id', $vendor->id)->whereIn('status', ['refund', 'review'])->lockForUpdate()->firstOrFail();
            abort_unless(isset(self::METHODS[$method]) && $row->payload['used'] === 0, 409);
            $amount = collect($vendor->ledger)->where('method', $method)->sum(fn ($entry) => ($entry['kind'] === 'payment' ? 1 : -1) * $entry['cents']);
            abort_unless($amount > 0 && $amount <= $row->payload['remaining'], 409);
            $this->payment($market, $vendor, $method, $amount, true, $identity, $reference);
            $vendor->revision++;
            $vendor->save();
            app(BoothCancellation::class)->reconcile($market, $vendor, $amount, true);
            $this->audit($vendor, $identity, 'external_refund');
        }, 3);
    }

    private function payment(Market $market, VendorAccount $vendor, string $method, int $cents, bool $refund, ?Identity $identity, ?string $reference = null): void
    {
        $available = $vendor->balanceCents();
        if ($refund) {
            $available = collect($vendor->ledger)->where('method', $method)->sum(fn ($line) => ($line['kind'] === 'payment' ? 1 : -1) * $line['cents']);
        }
        if ($cents <= 0 || $cents > $available) {
            throw ValidationException::withMessages(['amount' => $refund ? 'The amount must fit the total collected by that method.' : 'Enter a positive amount within the remaining balance.']);
        }
        $vendor->paid_cents += $refund ? -$cents : $cents;
        $this->line($vendor, $refund ? 'refund' : 'payment', $cents, $identity, $method, $reference);
        if (! $refund) {
            $this->roster->confirmIfReady($market, $vendor);
        }
    }

    private function fee(VendorAccount $vendor, ?int $cents, Identity $identity): void
    {
        if ($vendor->fee_cents === $cents) {
            return;
        }
        if ($vendor->paid_cents > (int) $cents) {
            throw ValidationException::withMessages(['fee' => 'Record the refund before reducing the fee below the amount paid.']);
        }
        $vendor->fee_cents = $cents;
        $this->line($vendor, $cents === 0 ? 'waiver' : 'fee', $cents, $identity);
    }

    private function line(VendorAccount $vendor, string $kind, ?int $cents, ?Identity $identity, ?string $method = null, ?string $reference = null): void
    {
        $vendor->ledger = [...($vendor->ledger ?? []), ['kind' => $kind, 'cents' => $cents, 'method' => $method, 'reference' => $reference,
            'identity_id' => $identity?->id, 'at' => now()->toIso8601String()]];
    }

    private static function cents(?string $dollars): ?int
    {
        if ($dollars === null) {
            return null;
        }
        [$whole, $fraction] = array_pad(explode('.', $dollars, 2), 2, '');

        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }

    private function audit(VendorAccount $vendor, ?Identity $identity, string $action): void
    {
        Audit::create(['identity_id' => $identity?->id, 'action' => 'market.vendor_'.$action, 'subject_id' => $vendor->market_id,
            'details' => ['vendor_id' => $vendor->id, 'revision' => $vendor->revision, 'status' => $vendor->status]]);
    }

    private function revision(int $actual, int $expected): void
    {
        abort_if($actual !== $expected, 409, 'This offer changed. Refresh and review the latest details.');
    }
}
