<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class MakerPlusBilling
{
    public const TABLE = 'maker_plus_subscriptions';

    public const CENTS = 500;

    public const TAX_CODE = 'txcd_10103001'; // Software as a service, business use.

    public function __construct(private MarketplaceStripePlatform $platform, private MakerPlusStripe $stripe) {}

    /** Eligibility uses the original verified receipt even if new enrollments or credentials are paused. */
    public function paid(): Builder
    {
        $query = DB::table(self::TABLE)->select('maker_id')
            ->where('status', 'active')->where('paid_through', '>', now())
            ->whereNotNull(['session_id', 'customer_id', 'subscription_id', 'invoice_id', 'charge_id'])
            ->where('account_id', $this->platform->accountId())->where('livemode', $this->platform->live())
            ->where('platform_fingerprint', $this->platform->fingerprint());
        if (! config('marketplace.stripe_platform.enabled') || config('marketplace.checkout_provider') !== 'everbranch'
            || ! preg_match('/^acct_[a-zA-Z0-9]+$/D', $this->platform->accountId())
            || $this->platform->accountId() === config('services.stripe.account_id')
            || ! ($this->platform->live() ? app()->isProduction() : app()->environment('testing', 'local'))) {
            $query->whereRaw('1 = 0');
        }

        return $query;
    }

    private function available(): bool
    {
        return config('maker_plus_billing.enabled') === true
            && preg_match('/^price_[A-Za-z0-9]+$/D', (string) config('maker_plus_billing.price'))
            && preg_match('/^prod_[A-Za-z0-9]+$/D', (string) config('maker_plus_billing.product'))
            && preg_match('/^bpc_[A-Za-z0-9]+$/D', (string) config('maker_plus_billing.portal'))
            && (! $this->platform->live() || (config('marketplace.stripe_live_verified') && config('maker_plus_billing.live_verified')))
            && $this->platform->webhookSecret() && $this->platform->enabled() && $this->platform->paymentVerified()
            && (! $this->platform->live() || app(MarketplaceCashControl::class)->status()['state'] === 'protected')
            && PilotPolicy::current()['plus_cents'] === self::CENTS;
    }

    private function attempts(int $makerId): Builder
    {
        return DB::table(self::TABLE)->where('maker_id', $makerId)->latest('id');
    }

    /** Keep any promised access intact. First-time shops can go straight to Stripe. */
    private function canBeginPaidAccess(int $makerId): bool
    {
        return ! DB::table('maker_plus_trials')->where('maker_id', $makerId)
            ->where(fn (Builder $query) => $query->where('ends_at', '>', now())
                ->orWhereColumn('started_at', '>=', 'ends_at'))->exists();
    }

    private function canResume(object $row, int $identityId): bool
    {
        return $row->status === 'checkout' && (int) $row->identity_id === $identityId
            && $row->platform_fingerprint === $this->platform->fingerprint()
            && $row->price_id === config('maker_plus_billing.price') && $row->product_id === config('maker_plus_billing.product')
            && ($row->session_id || now()->subHours(22)->lt($row->created_at));
    }

    private function canManage(object $row, int $identityId): bool
    {
        return $row->subscription_id && $row->customer_id && (int) $row->identity_id === $identityId
            && $row->platform_fingerprint === $this->platform->fingerprint()
            && ! in_array($row->status, ['expired', 'canceled'], true)
            && preg_match('/^bpc_[A-Za-z0-9]+$/D', (string) config('maker_plus_billing.portal'));
    }

    /** For the approved owner's workspace. Never expose provider references or portal links in the page. */
    public function summary(int $makerId, int $identityId): array
    {
        $row = $this->attempts($makerId)->first();
        $available = $this->available();

        return [
            'available' => $available,
            'can_checkout' => $available && $this->canBeginPaidAccess($makerId)
                && (! $row || in_array($row->status, ['expired', 'canceled'], true) || $this->canResume($row, $identityId)),
            'can_manage' => $row && $this->canManage($row, $identityId),
            'status' => $row?->status,
            'paid_through' => $row?->paid_through,
            'cancel_at_period_end' => (bool) $row?->cancel_at_period_end,
        ];
    }

    private function owner(int $makerId, int $identityId): void
    {
        $maker = Maker::where('status', 'approved')->lockForUpdate()->findOrFail($makerId);
        abort_unless(Identity::where('active', true)->lockForUpdate()->find($identityId)
            && $maker->memberships()->where('identity_id', $identityId)->where('active', true)
                ->where('role', 'owner')->lockForUpdate()->first(), 403);
    }

    private function workspace(int $makerId): string
    {
        return 'https://'.config('marketplace.host').route('marketplace.public.plus.workspace', $makerId, false);
    }

    private function context(): array
    {
        return [
            'account_id' => $this->platform->accountId(), 'livemode' => $this->platform->live(),
            'platform_fingerprint' => $this->platform->fingerprint(), 'api_version' => '2026-12-16.endive',
            'price_id' => config('maker_plus_billing.price'), 'product_id' => config('maker_plus_billing.product'),
        ];
    }

    private function existingCheckout(int $makerId, int $identityId): ?object
    {
        $this->owner($makerId, $identityId);
        abort_unless($this->available() && $this->canBeginPaidAccess($makerId), 409, 'Maker Plus checkout is unavailable.');
        $previous = $this->attempts($makerId)->lockForUpdate()->first();
        if ($previous && ! in_array($previous->status, ['expired', 'canceled'], true)) {
            abort_unless($this->canResume($previous, $identityId), 409, 'Check the existing subscription before starting another.');

            return $previous;
        }

        return null;
    }

    private function reserve(int $makerId, int $identityId): object
    {
        if ($row = $this->existingCheckout($makerId, $identityId)) {
            return $row;
        }
        $uuid = (string) Str::uuid();
        $metadata = ['maker_plus' => $uuid, 'maker_id' => (string) $makerId];
        $workspace = $this->workspace($makerId);
        $request = [
            'mode' => 'subscription', 'line_items' => [['price' => config('maker_plus_billing.price'), 'quantity' => 1]],
            'automatic_tax' => ['enabled' => 'true'], 'billing_address_collection' => 'required',
            'adaptive_pricing' => ['enabled' => 'false'],
            'success_url' => $workspace, 'cancel_url' => $workspace,
            'client_reference_id' => $uuid, 'metadata' => $metadata, 'subscription_data' => ['metadata' => $metadata],
            'integration_identifier' => 'maker_plus_'.Str::password(8, numbers: false, symbols: false),
        ];
        $id = DB::table(self::TABLE)->insertGetId([
            'maker_id' => $makerId, 'identity_id' => $identityId, 'uuid' => $uuid,
            ...$this->context(),
            'checkout_request' => json_encode($request, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now(),
        ]);
        Audit::create(['identity_id' => $identityId, 'action' => 'maker_plus.checkout_consent', 'subject_id' => $makerId,
            'details' => ['attempt' => $uuid, 'monthly_usd_cents' => self::CENTS, 'tax_behavior' => 'exclusive',
                'tax_code' => self::TAX_CODE, 'cancel' => 'period_end']]);

        return DB::table(self::TABLE)->find($id);
    }

    public function checkout(int $makerId, int $identityId): ?string
    {
        // Check the offer before it becomes a durable attempt. No locks span a Stripe call.
        $previous = DB::transaction(fn () => $this->existingCheckout($makerId, $identityId), 3);
        $client = $this->stripe->verifyOffer($previous ?? (object) $this->context());
        // Recheck ownership and commit consent and the idempotent request before any mutation.
        $row = DB::transaction(fn () => $this->reserve($makerId, $identityId), 3);
        $session = $this->stripe->checkout($client, $row);

        return DB::transaction(function () use ($row, $session, $makerId, $identityId) {
            $this->owner($makerId, $identityId);
            $current = DB::table(self::TABLE)->lockForUpdate()->find($row->id);
            if ($current->status !== 'checkout') {
                return null;
            }
            abort_if($current->session_id && $current->session_id !== $session['id'], 409);
            // A browser retry may observe expiry. It can never grant paid access.
            DB::table(self::TABLE)->where('id', $row->id)->update([
                'session_id' => $session['id'], 'updated_at' => now(),
                'status' => match ($session['status']) {
                    'expired' => 'expired', 'complete' => 'pending', default => 'checkout',
                },
            ]);

            return $session['status'] === 'open' ? $session['url'] : null;
        }, 3);
    }

    public function portal(int $makerId, int $identityId): string
    {
        $row = DB::transaction(function () use ($makerId, $identityId) {
            $this->owner($makerId, $identityId);
            $row = $this->attempts($makerId)->lockForUpdate()->first();
            abort_unless($row && $this->canManage($row, $identityId), 403);

            return $row;
        }, 3);
        $url = $this->stripe->portal($row, $this->workspace($makerId));
        DB::transaction(fn () => $this->owner($makerId, $identityId), 3);

        return $url;
    }
}
