<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\RateAcceptance;
use App\Models\Marketplace\RateAgreement;
use App\Models\Marketplace\Setting;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** A receipt records exactly what an owner saw. Checkout still uses the original rate ID. */
final class MakerAgreement
{
    /** Bump when publishing a new agreement that requires fresh owner consent. */
    public const VERSION = 1;

    public const ACTION = 'maker.agreement_accepted';

    public const SALE_VERSION = 1;

    public const SALE_MAX_BPS = 1000;

    private const SALE_CLAUSE = 'Markets & Makers may discount your eligible items by up to 10% for a marketplace sale. You cover the discount. We calculate commission on the discounted merchandise price, excluding tax and shipping. Discounts do not stack. Larger discounts and paid ads each need separate approval.';

    public function __construct(private MarketplaceRates $rates, private SellerLaunch $launch) {}

    /** Include the effective default even before the first listing, plus any item overrides. */
    private function current(Maker $maker, bool $readOnly = false): Collection
    {
        $titles = $maker->listings()->pluck('title', 'id');
        $shop = 'maker:'.$maker->id;
        $scopes = $titles->keys()->map(fn ($id) => 'listing:'.$id)->push($shop);
        $overrides = RateAgreement::whereIn('scope_key', $scopes)->latest('version')->get()->unique('scope_key');
        $default = $overrides->firstWhere('scope_key', $shop) ?? ($readOnly ? $this->rates->publishedGlobal() : $this->rates->global());
        if (! $default) {
            return collect();
        }

        return $overrides->reject(fn ($rate) => $rate->is($default))->prepend($default)
            ->mapWithKeys(fn ($rate) => [$rate->id => [
                'rate' => $rate,
                'scope' => $rate->is($default) ? 'Shop rate' : $titles[(int) substr($rate->scope_key, 8)],
            ]]);
    }

    /** Background reminders must never create a rate or accept an agreement. */
    public function requiresReview(Maker $maker): bool
    {
        $ids = $this->current($maker, true)->keys();
        [$signed] = self::signatures($maker->id);

        return $ids->isEmpty() || $ids->diff($signed->keys())->isNotEmpty();
    }

    public function pending(Maker $maker): int
    {
        $ids = $this->current($maker)->keys();
        [$signed] = self::signatures($maker->id);

        return $ids->diff($signed->keys())->count();
    }

    public static function accepted(int $makerId, int $rateId): bool
    {
        [$signed] = self::signatures($makerId, $rateId);

        return $signed->has($rateId);
    }

    /** Rate rows are unique per shop and price schedule. Multiple immutable signatures may share one row. */
    private static function signatures(int $makerId, ?int $rateId = null): array
    {
        $rows = RateAcceptance::where('maker_id', $makerId)->when($rateId !== null, fn ($query) => $query->where('rate_id', $rateId))
            ->get()->toBase()->keyBy('rate_id');
        if ($rows->isEmpty()) {
            return [collect(), collect()];
        }
        $receipts = Audit::where('action', self::ACTION)->where('subject_id', $makerId)
            ->when($rateId !== null, fn ($query) => $query->where('details->acceptance_id', $rows->first()->id))
            ->latest('id')->get()->toBase();
        $byAcceptance = $receipts->groupBy(fn ($row) => $row->details['acceptance_id']);
        $signed = $rows->map(function ($row) use ($byAcceptance) {
            // Pre-versioned agreements have no audit receipt. Never backfill or reinterpret their signatures.
            if (! $byAcceptance->has($row->id)) {
                return $row;
            }

            return $byAcceptance[$row->id]->first(function ($receipt) use ($row) {
                $terms = $receipt->details['agreement'] ?? [];
                $provider = config('marketplace.checkout_provider');
                // Earlier v1 copies predate the provider field. Only native agreements included payout clauses.
                $scope = $terms['provider'] ?? (($terms['clauses'] ?? null) === [] ? 'shopify' : 'everbranch');

                return $scope === $provider && ($terms['version'] ?? null) === self::VERSION
                    && ($terms['maker_id'] ?? null) === $row->maker_id && ($terms['rate_id'] ?? null) === $row->rate_id
                    && match ($provider) {
                        'everbranch' => filled($terms['clauses']['Payouts'] ?? null),
                        'shopify' => ($terms['clauses'] ?? null) === [],
                        default => false,
                    };
            });
        })->filter();

        return [$signed, $receipts];
    }

    /** A prior rate signature alone never permits participation in a shop-funded sale. */
    public static function saleReceipt(int $makerId, int $rateId): ?int
    {
        if (config('marketplace.checkout_provider') !== 'everbranch') {
            return null;
        }
        [$signed] = self::signatures($makerId, $rateId);
        $receipt = $signed->get($rateId);
        if (! $receipt instanceof Audit) {
            return null;
        }
        $terms = $receipt->details['agreement'] ?? [];

        return ($terms['provider'] ?? null) === 'everbranch'
            && ($terms['sale_version'] ?? null) === self::SALE_VERSION
            && ($terms['sale_max_bps'] ?? null) === self::SALE_MAX_BPS
            && ($terms['clauses']['Marketplace sales'] ?? null) === self::SALE_CLAUSE
            ? $receipt->id : null;
    }

    private function pricing(Maker $maker, RateAgreement $rate): array
    {
        if ($rate->kind !== MarketplaceRates::STANDARD || config('marketplace.checkout_provider') === 'shopify') {
            return ['fee' => $rate->label(), 'processing' => null];
        }
        $labels = MarketplaceRates::labels();

        return [
            'fee' => $labels[$maker->hasRetailFeeBenefit() ? 'retail' : 'standard'].' commission',
            'processing' => $labels['processing'].' processing per paid order, shared by merchandise value.',
        ];
    }

    private function terms(Maker $maker, RateAgreement $rate, string $scope): array
    {
        $base = $this->pricing($maker, $rate) + [
            'version' => self::VERSION, 'provider' => config('marketplace.checkout_provider'), 'maker_id' => $maker->id, 'shop' => $maker->name,
            'rate_id' => $rate->id, 'rate_version' => $rate->version, 'scope' => $scope, 'scope_key' => $rate->scope_key,
            'operator' => 'Markets & Makers is operated by Evergrove Software LLC.',
            'terms' => $rate->terms, 'consent' => 'I am authorized to accept this agreement for '.$maker->name.'.',
        ];
        // The original central Shopify cart still requires rate acceptance. It has no native Stripe terms.
        if (config('marketplace.checkout_provider') === 'shopify') {
            return $base + ['clauses' => []];
        }
        $days = max(14, app(MarketplaceMakerSettlements::class)->initialHoldDays());
        $timing = config('marketplace.stripe_platform.business_day_payouts') === true
            ? 'After that, sales qualify on the third US banking day after payment or when fulfilled, whichever is later.'
            : 'After that, eligible transfers run on Mondays.';
        $cancellations = 'Refunds reverse the related earnings. We cover card fees for ordinary buyer cancellations.';
        if ($rate->kind === MarketplaceRates::STANDARD) {
            $cancellations .= ' Only under separately accepted cancellation terms may we recover your share of nonrefundable card fees after review if you cannot fulfill an order or send the wrong item.';
        }

        $sales = [];
        if (config('marketplace.maker_sale_terms') && $rate->kind === MarketplaceRates::STANDARD && config('marketplace.checkout_provider') === 'everbranch') {
            $base['sale_version'] = self::SALE_VERSION;
            $base['sale_max_bps'] = self::SALE_MAX_BPS;
            $sales['Marketplace sales'] = self::SALE_CLAUSE;
        }

        return $base + [
            'clauses' => [
                ...$sales,
                'Your shop' => 'Keep listings, stock and delivery times accurate. Honor orders and published returns. Use buyer details only to fulfill orders and resolve issues.',
                'Payment and tax' => 'We collect payment and applicable sales tax at checkout. Keep your own business and tax records. Shopify checkout has separate terms.',
                'Payouts' => "Until your first confirmed bank deposit, each sale must be fulfilled and held for at least {$days} days from payment. {$timing} Bank arrival can take longer.",
                'Cancellations' => 'Buyers can cancel eligible card items within 30 minutes before payment is collected.',
                'Refunds' => $cancellations,
                'Shipping' => 'Shipping credits offset postage and adjustments. A negative balance pauses new labels.',
                'Delays' => 'Payment reviews, disputes, failed deposits and negative balances can delay transfers. Update bank details in Stripe or contact support.',
            ],
        ];
    }

    private function digest(array $terms, Identity $owner): string
    {
        // MySQL can reorder JSON object keys when saving the receipt.
        ksort($terms['clauses']);
        ksort($terms);

        return hash('sha256', json_encode([$owner->id, $terms], JSON_THROW_ON_ERROR));
    }

    public function review(Maker $maker, Identity $owner): array
    {
        $path = $this->launch->plan($maker)['path'] ?? null;
        $marketplace = $this->marketplace($path);
        [$accepted, $receipts] = self::signatures($maker->id);
        $offers = $marketplace ? $this->current($maker) : collect();
        $agreements = $offers->map(function ($offer, $id) use ($maker, $owner, $accepted) {
            $acceptance = $accepted->get($id);
            $terms = $acceptance
                ? $acceptance->details['agreement'] ?? null
                : $this->terms($maker, $offer['rate'], $offer['scope']);

            $pricing = $acceptance ? $this->pricing($maker, $offer['rate']) : $terms;

            return $offer + ['acceptance' => $acceptance, 'terms' => $terms, 'pricing' => $pricing,
                'digest' => $acceptance ? null : $this->digest($terms, $owner)];
        })->sortBy(fn ($offer) => $offer['acceptance'] !== null);

        $visible = $accepted->only($offers->keys()->all())->whereInstanceOf(Audit::class)->pluck('id');
        $history = $receipts->whereNotIn('id', $visible)->map(fn ($record) => [
            'accepted' => $record, 'terms' => $record->details['agreement'],
        ]);

        $scheduleReady = $this->scheduleReady();

        return compact('agreements', 'path', 'marketplace', 'history', 'scheduleReady');
    }

    /** A missing payout calendar during rollout is not consent to a weekly schedule. */
    private function scheduleReady(): bool
    {
        return config('marketplace.checkout_provider') !== 'everbranch'
            || ! config('marketplace.stripe_platform.live')
            || is_bool(config('marketplace.stripe_platform.business_day_payouts'));
    }

    private function marketplace(?string $path): bool
    {
        // Existing native makers can have an agreement before a launch plan exists.
        return in_array(config('marketplace.checkout_provider'), ['everbranch', 'shopify'], true)
            && in_array($path, [null, 'marketplace', 'both'], true);
    }

    public function accept(Maker $maker, Identity $owner, int $rateId, string $digest): void
    {
        // Create the singleton before opening the transaction. The lock must precede snapshot reads.
        app(MarketplaceAccess::class)->settings();
        DB::transaction(function () use ($maker, $owner, $rateId, $digest) {
            // Serialize against both policy publication and scoped rate revisions.
            Setting::lockForUpdate()->findOrFail(1);
            $maker = Maker::lockForUpdate()->findOrFail($maker->id);
            abort_unless($maker->status === 'approved' && $this->marketplace($this->launch->plan($maker)['path'] ?? null), 403);
            abort_unless(Identity::whereKey($owner->id)->where('active', true)->lockForUpdate()->first()
                && Membership::where('maker_id', $maker->id)->where('identity_id', $owner->id)
                    ->where('role', 'owner')->where('active', true)->lockForUpdate()->first(), 403);
            if (! $this->scheduleReady()) {
                throw ValidationException::withMessages(['rate' => 'Review the agreement when your payout schedule is confirmed.']);
            }
            $offer = $this->current($maker)->get($rateId);
            $agreement = $offer ? $this->terms($maker, $offer['rate'], $offer['scope']) : null;
            if (! $agreement || ! hash_equals($this->digest($agreement, $owner), $digest)) {
                throw ValidationException::withMessages(['rate' => 'Your agreement changed. Review the current terms before accepting.']);
            }

            $acceptance = $this->rates->accept($maker, $owner, $offer['rate']);
            if ($acceptance->wasRecentlyCreated || ! self::accepted($maker->id, $rateId)) {
                Audit::create(['identity_id' => $owner->id, 'action' => self::ACTION, 'subject_id' => $maker->id,
                    'details' => ['acceptance_id' => $acceptance->id, 'digest' => $digest, 'agreement' => $agreement]]);
            }
        });
    }
}
