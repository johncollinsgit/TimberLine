<?php

declare(strict_types=1);

namespace App\Services\Marketplace;

use App\Models\MarketingProfileLink;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\IdentityFactor;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Operation;
use App\Models\SquarePayment;
use App\Models\Tenant;
use App\Services\Inventory\StockLedger;
use App\Services\Marketing\CanonicalMarketingProfileResolver;
use App\Services\PaymentsCore\Contract;
use App\Services\PaymentsCore\MySqlPaymentJournal;
use App\Services\PaymentsCore\PaymentJournal;
use App\Services\Pos\PosCustomerPurchases;
use App\Services\Pos\PosReceiptCustomers;
use App\Services\Pos\PosService;
use App\Services\Pos\PosStore;
use App\Services\Pos\StockPosCommerce;
use Carbon\CarbonImmutable;
use Throwable;

/** Read-only, local Pay evidence. Never infer a purchase from a card, invitation or manual closeout. */
final class VerifiedMarketSale
{
    public function __construct(
        private PosStore $store,
        private StockLedger $inventory,
        private CanonicalMarketingProfileResolver $profiles,
        private PaymentJournal $journal,
        private PosCustomerPurchases $purchases,
    ) {}

    public function verify(int $makerId, int $marketId, int $identityId, string $saleId): bool
    {
        try {
            return $this->signedIn($identityId) && $this->recheck($makerId, $marketId, $identityId, $saleId);
        } catch (Throwable) {
            return false;
        }
    }

    private function signedIn(int $identityId): bool
    {
        $request = request();

        return $identityId > 0 && $request->hasSession() && (int) $request->session()->get('marketplace_identity') === $identityId
            && (int) $request->session()->get('marketplace_factor_version', 0) === (int) IdentityFactor::whereKey($identityId)->value('version');
    }

    /** @return list<array{sale_id:string,market_id:int,maker_id:int}> */
    public function recent(int $identityId): array
    {
        return $this->matches($identityId, false);
    }

    /** All signed-in buyer receipts, without customer details, payment references or internal sale IDs. */
    public function receipts(int $identityId): array
    {
        return $this->matches($identityId, true);
    }

    private function matches(int $identityId, bool $history): array
    {
        try {
            if (! $this->signedIn($identityId) || ! ($member = Identity::where('active', true)->find($identityId))) {
                return [];
            }
            $prefix = $this->store->runtime().':';
            $grants = [];
            foreach (Operation::where('kind', MarketProgramHq::LINK)->where('status', 'approved')->where('actor_user_id', '>', 0)->cursor() as $op) {
                $map = $op->payload;
                $grants[$map['tenant_id']][$map['event_id']][] = [(int) $op->subject_id, (int) $map['maker_id']];
            }
            if (! $grants) {
                return [];
            }
            // Only explicitly selected receipts are candidates. The exact same evidence checks run below.
            $ids = MarketingProfileLink::whereIn('tenant_id', array_keys($grants))->where('source_type', 'pos_sale')
                ->where('match_method', 'register_selected')->where('source_id', 'like', $prefix.'%')
                ->whereHas('marketingProfile', fn ($q) => $q->whereColumn('marketing_profiles.tenant_id', 'marketing_profile_links.tenant_id')
                    ->where('normalized_email', strtolower(trim($member->email))))
                ->latest('id')->when(! $history, fn ($q) => $q->limit(100))->get(['tenant_id', 'source_id'])
                ->filter(fn ($link) => str_starts_with($link->source_id, $prefix))->groupBy('tenant_id');
            $candidates = [];
            foreach ($ids as $tenant => $links) {
                $saleIds = $links->map(fn ($link) => substr($link->source_id, strlen($prefix)));
                $pools = $this->inventory->rows('pools', $tenant)->where('reviewed_by', '>', 0)->whereNotNull('event_key')->pluck('event_key', 'id');
                $sales = $saleIds->chunk(500)->lazy()->flatMap(fn ($batch) => $this->store->rows('sales', $tenant)
                    ->where('state', 'succeeded')->whereIn('id', $batch)->get());
                foreach ($sales as $sale) {
                    try {
                        $terms = app(PosService::class)->snapshot($sale)['terms'] ?? [];
                        $pool = $terms['stock_pool_id'] ?? '';
                    } catch (Throwable) {
                        continue;
                    }
                    if (! preg_match('/^event:(\d+)$/D', $pools[$pool] ?? '', $match)) {
                        continue;
                    }
                    foreach ($grants[$tenant][$match[1]] ?? [] as [$marketId, $makerId]) {
                        $candidates[] = [$sale->created_at, $sale->id, $marketId, $makerId,
                            $history ? ['total' => (int) $sale->amount_minor, 'items' => $terms['display'] ?? []] : null];
                    }
                }
            }
            rsort($candidates);
            $found = [];
            foreach ($candidates as [$when, $sale, $market, $maker, $receipt]) {
                if ((! $history && isset($found[$sale])) || ! $this->verify($maker, $market, $identityId, $sale)) {
                    continue;
                }
                if ($history) {
                    // Conflicting reviewed mappings cannot identify the booth unambiguously.
                    if (array_key_exists($sale, $found)) {
                        $found[$sale] = null;

                        continue;
                    }
                    $found[$sale] = ['market_id' => $market, 'maker_id' => $maker, 'date' => CarbonImmutable::parse($when, 'UTC'),
                        'total' => $receipt['total'], 'items' => array_map(fn ($item) => [
                            'title' => $item['title'] ?? 'Booth purchase', 'quantity' => $item['quantity'] ?? null,
                        ], $receipt['items'])];

                    continue;
                }
                $found[$sale] = ['sale_id' => $sale, 'market_id' => $market, 'maker_id' => $maker];
                if (count($found) === 20) {
                    break;
                }
            }

            return array_values(array_filter($found));
        } catch (Throwable) {
            return [];
        }
    }

    /** The redemption caller must supply the original IDs from its authorized, saved award. */
    public function recheck(int $makerId, int $marketId, int $identityId, string $saleId): bool
    {
        if (min($makerId, $marketId, $identityId) < 1 || ! preg_match('/^[a-f0-9]{32}$/D', $saleId)) {
            return false;
        }
        try {
            $identity = Identity::where('active', true)->find($identityId);
            $maker = Maker::where('status', 'approved')->find($makerId);
            $tenant = (int) $maker?->tenant_id;
            $market = Market::where('status', 'published')->whereNull('superseded_by_market_id')->find($marketId);
            if (! $identity || ! filter_var($identity->email, FILTER_VALIDATE_EMAIL) || ! $market || ! $tenant
                || ! Tenant::whereKey($tenant)->exists() || ! $market->makers()->wherePivot('status', 'approved')->whereKey($makerId)->exists()) {
                return false;
            }
            $sale = $this->store->rows('sales', $tenant)->where('id', $saleId)->where('state', 'succeeded')
                ->where('commerce_source', StockPosCommerce::VERSION)->where('stock_state', 'committed')
                ->whereBetween('created_at', [$market->starts_at, $market->ends_at])->where('created_at', '<=', now())->first();
            if (! $sale || ! $sale->attempt_id || $sale->currency !== 'usd' || (int) $sale->amount_minor < 1) {
                return false;
            }
            $snapshot = app(PosService::class)->snapshot($sale);
            $terms = $snapshot['terms'] ?? [];
            if (($snapshot['binding']['provider'] ?? null) !== 'square_native' || ($snapshot['binding']['environment'] ?? null) !== 'live'
                || ($snapshot['tender'] ?? 'card') !== 'card' || ! empty($snapshot['reward_only']) || ! empty($snapshot['development_acceptance_id'])
                || ($terms['source'] ?? null) !== StockPosCommerce::VERSION || ($terms['total_minor'] ?? null) !== (int) $sale->amount_minor
                || ($snapshot['sale']['sale_id'] ?? null) !== $saleId || empty($terms['display']) || ! is_array($terms['display'])
                || ! $this->reviewedEvent($tenant, $makerId, $market, $sale, $terms['stock_pool_id'] ?? '')) {
                return false;
            }
            foreach ($terms['display'] as $line) {
                if (empty($line['item_id']) || ! empty($line['custom_charge']) || ! empty($line['booth_fee'])
                    || preg_match('/\b(booth|stall|vendor fee|application fee|EBT|SNAP|gift card|donation|token)\b/i', (string) ($line['title'] ?? ''))) {
                    return false;
                }
            }
            $customer = $this->profiles->byEmail($tenant, $identity->email);
            if (! $customer || $customer->archived_at || strtolower(trim($identity->email)) !== strtolower(trim((string) $customer->normalized_email))) {
                return false;
            }
            $links = MarketingProfileLink::forTenantId($tenant)->where('source_type', 'pos_sale')
                ->where('source_id', $this->store->runtime().':'.$saleId)->limit(2)->get();
            if ($links->count() !== 1 || $links->first()->match_method !== 'register_selected'
                || $this->profiles->byId($tenant, (int) $links->first()->marketing_profile_id)?->id !== $customer->id) {
                return false;
            }
            $receipt = app(PosReceiptCustomers::class)->decorate($sale, $snapshot);
            if ($this->profiles->byId($tenant, (int) ($receipt['customer']['id'] ?? 0))?->id !== $customer->id) {
                return false;
            }

            return $this->paid($tenant, $sale, $snapshot, (int) $customer->id);
        } catch (Throwable) {
            // Historical projections are optional. Missing, conflicting or unreadable evidence never grants a stamp.
            return false;
        }
    }

    private function reviewedEvent(int $tenant, int $maker, Market $market, object $sale, string $pool): bool
    {
        $links = Operation::where('kind', MarketProgramHq::LINK)->where('subject_id', $market->id)->where('status', 'approved')
            ->whereNotNull('actor_user_id')->get()->filter(fn ($link) => $link->actor_user_id > 0
                && ($link->payload['tenant_id'] ?? null) === $tenant && ($link->payload['maker_id'] ?? null) === $maker);
        $event = $links->count() === 1 ? ($links->first()->payload['event_id'] ?? null) : null;
        if (! is_int($event) || $event < 1 || ! $this->inventory->rows('pools', $tenant)->where('id', $pool)
            ->where('event_key', 'event:'.$event)->where('reviewed_by', '>', 0)->exists()) {
            return false;
        }
        $occurred = CarbonImmutable::parse($sale->created_at, 'UTC');
        foreach ($this->inventory->rows('event_links', $tenant)->where('event_id', $event)->where('reviewed_by', '>', 0)->pluck('metadata') as $source) {
            $metadata = json_decode($source, true, 64, JSON_THROW_ON_ERROR);
            $day = $occurred->setTimezone($metadata['timezone'] ?? $market->timezone)->toDateString();
            if (MarketProgramHq::validDates($metadata) && $metadata['start_on'] <= $day && $metadata['end_on'] >= $day) {
                return true;
            }
        }

        return false;
    }

    private function paid(int $tenant, object $sale, array $snapshot, int $customer): bool
    {
        $payment = $this->journal instanceof MySqlPaymentJournal && $this->store->db->transactionLevel() > 0
            ? $this->journal->getForReporting($tenant, $sale->attempt_id)
            : $this->journal->get($tenant, $sale->attempt_id);
        if (($payment['state'] ?? null) !== 'succeeded' || ($payment['kind'] ?? null) !== 'payment'
            || ($payment['id'] ?? null) !== $sale->attempt_id || ($payment['tenant_id'] ?? null) !== $tenant
            || ($payment['request_id'] ?? null) !== $sale->payment_request_id || ($payment['sale_id'] ?? null) !== $sale->id
            || ($payment['currency'] ?? null) !== 'usd' || ($payment['amount_minor'] ?? null) !== (int) $sale->amount_minor
            || ($payment['source'] ?? 'square') !== 'square' || ! empty($payment['parked_for_review']) || empty($payment['provider_id'])
            || Contract::hash($payment['binding'] ?? []) !== Contract::hash($snapshot['binding'])
            || Contract::hash($payment['terms'] ?? []) !== Contract::hash($snapshot['sale'])) {
            return false;
        }
        if ($this->store->db->table('payment_core_operations')->where('tenant_id', $tenant)->where('kind', 'refund')
            ->where('original_id', $sale->attempt_id)->exists()
            || $this->store->rows('events', $tenant)->where('sale_id', $sale->id)
                ->whereIn('code', ['square_refund_observed', 'customer_refund_confirmed', 'late_payment_after_reviewed_closure', 'payment_parked_for_review'])->exists()
            || $this->store->rows('outbox', $tenant)->where('sale_id', $sale->id)->whereIn('state', ['review', 'retry'])->exists()
            || $this->purchases->confirmedRefunds($sale, null, true) !== 0
            || $this->purchases->sourceConflicts($tenant, 'square_payment', $payment['provider_id'], $customer, true)) {
            return false;
        }

        foreach (SquarePayment::forTenantId($tenant)->where('square_payment_id', $payment['provider_id'])->get() as $mirror) {
            $details = $mirror->raw_payload ?? [];
            if ($mirror->status !== 'COMPLETED' || $mirror->source_type !== 'CARD'
                || ! empty($details['refund_ids']) || ! empty($details['refunded_money']['amount'])
                || str_contains(strtoupper((string) data_get($details, 'card_details.card.card_brand')), 'EBT')) {
                return false;
            }
        }

        return true;
    }
}
