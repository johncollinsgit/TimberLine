<?php

namespace App\Models\Marketplace;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VendorAccount extends Model
{
    protected $table = 'marketplace_vendor_accounts';

    protected $guarded = [];

    protected $hidden = ['contact_email', 'contact_name', 'contact_hash', 'invite_token', 'details', 'ledger'];

    public const ACTIVE = ['invited', 'confirmed'];

    public const FORMS = ['agreement' => 'Vendor agreement', 'license' => 'Business license', 'insurance' => 'Insurance certificate',
        'permit' => 'Food permit', 'event' => 'Event form'];

    public const STATES = ['off' => 'Off', 'needed' => 'Needed', 'received' => 'Received', 'update' => 'Needs update'];

    protected function casts(): array
    {
        return [
            'maker_id' => 'integer', 'market_id' => 'integer', 'revision' => 'integer',
            'contact_email' => 'encrypted', 'contact_name' => 'encrypted', 'invite_token' => 'encrypted',
            'details' => 'encrypted:array', 'ledger' => 'encrypted:array',
            'fee_cents' => 'integer', 'paid_cents' => 'integer', 'due_on' => 'date',
            'accepted_at' => 'datetime', 'hold_until' => 'datetime', 'last_notice_at' => 'datetime',
        ];
    }

    public function maker(): BelongsTo
    {
        return $this->belongsTo(Maker::class);
    }

    public function market(): BelongsTo
    {
        return $this->belongsTo(Market::class);
    }

    public function billingEmail(): ?string
    {
        if (! $this->maker_id) {
            return $this->contact_email;
        }

        return Identity::where('active', true)->whereHas('memberships', fn ($q) => $q->where('maker_id', $this->maker_id)
            ->where('active', true)->where('role', 'owner')->whereHas('maker', fn ($q) => $q->where('status', 'approved')))
            ->oldest('id')->value('email');
    }

    public function balanceCents(): int
    {
        return max(0, (int) $this->fee_cents - (int) $this->paid_cents);
    }

    public function needsBoothAgreement(): bool
    {
        return filled($this->details['booth_policy'] ?? null) && empty($this->details['booth_agreement']);
    }

    public function boothCreditCents(): int
    {
        return collect($this->ledger)->filter(fn ($line) => $line['kind'] === 'credit' && ! isset($line['returned_at']))->sum('cents');
    }

    public function paymentStatus(): string
    {
        return match (true) {
            $this->fee_cents === null => 'Not set',
            $this->fee_cents === 0 && $this->boothCreditCents() > 0 => 'Credited',
            $this->fee_cents === 0 => 'Waived',
            ! $this->balanceCents() => 'Paid',
            $this->paid_cents > 0 => 'Part paid',
            default => 'Unpaid',
        };
    }

    public function rosterStatus(): string
    {
        return match (true) {
            $this->status === 'invited' && $this->accepted_at !== null => 'Held for payment',
            default => ucfirst($this->status),
        };
    }

    public function active(): bool
    {
        return in_array($this->status, self::ACTIVE, true);
    }

    public function outstanding(): array
    {
        $items = $this->balanceCents() ? ['balance' => '$'.number_format($this->balanceCents() / 100, 2).' booth balance'] : [];
        foreach (self::FORMS as $key => $label) {
            $state = $this->details['forms'][$key] ?? 'off';
            if (in_array($state, ['needed', 'update'], true)) {
                $items[$key] = $label.($state === 'update' ? ' update' : '');
            }
        }

        return $items;
    }

    public function privateUrl(): string
    {
        return route('marketplace.public.vendor.show', ['vendorId' => $this->id, 'key' => $this->maker_id ? null : $this->invite_token]);
    }
}
