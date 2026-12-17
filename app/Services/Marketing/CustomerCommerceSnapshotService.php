<?php

namespace App\Services\Marketing;

use App\Models\CandleCashBalance;
use App\Models\CandleCashTransaction;
use App\Models\MarketingProfile;
use App\Models\MarketingProfileLink;
use App\Models\Order;
use App\Models\SquareOrder;
use App\Models\SquarePayment;
use App\Models\TenantMarketingSetting;
use App\Models\TenantSite;
use App\Models\WebsiteCustomer;
use App\Models\WebsiteOrder;
use App\Support\Marketing\CandleCashMeasurement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/** A read-only view over original records, never a second customer or money ledger. */
class CustomerCommerceSnapshotService
{
    public function __construct(private CanonicalMarketingProfileResolver $identities) {}

    /** Authenticated Website shoppers need an explicit, unambiguous association. */
    public function forWebsiteCustomer(WebsiteCustomer $customer, int $tenantId): ?array
    {
        if ($tenantId <= 0 || (int) $customer->tenant_id !== $tenantId) {
            return null;
        }
        $links = MarketingProfileLink::query()->forTenantId($tenantId)
            ->where('source_type', 'website_customer')->where('source_id', (string) $customer->id)
            ->with('marketingProfile')->get();
        if ($links->contains(fn ($link) => $link->marketingProfile === null)) {
            return null;
        }
        $profile = $this->identities->oneCanonical($links->pluck('marketingProfile'), $tenantId);

        return $profile ? $this->forProfile($profile, $tenantId) : null;
    }

    public function forProfile(MarketingProfile $profile, int $tenantId, int $limit = 50): array
    {
        return $this->snapshot($profile, $tenantId, max(1, min(100, $limit)));
    }

    /** Filter before pagination, independently of the profile's recent-purchases window. */
    public function websiteOrdersForProfile(MarketingProfile $profile, TenantSite $site): Builder
    {
        $tenantId = (int) $site->tenant_id;
        $canonical = $this->identities->byId($tenantId, (int) $profile->id);
        if (! $canonical || $tenantId <= 0 || (int) $profile->tenant_id !== $tenantId) {
            throw (new ModelNotFoundException)->setModel(MarketingProfile::class, [$profile->id]);
        }
        $aliases = $this->aliasIds($canonical, $tenantId);
        // The order or its shopper must be explicitly linked. Either source pointing
        // outside this canonical profile is a conflict, even if the other one matches.
        $links = MarketingProfileLink::query()->forTenantId($tenantId)
            ->where(fn ($q) => $q->where(fn ($order) => $order->where('source_type', 'website_order')
                ->whereRaw('source_id = CAST(website_orders.id AS CHAR)'))
                ->orWhere(fn ($shopper) => $shopper->where('source_type', 'website_customer')
                    ->whereRaw('source_id = CAST(website_orders.website_customer_id AS CHAR)')));

        return WebsiteOrder::query()->withoutPosSimulation()->forTenantId($tenantId)->where('tenant_site_id', $site->id)
            ->whereExists((clone $links)->whereIntegerInRaw('marketing_profile_id', $aliases)->toBase())
            ->whereNotExists($links->whereIntegerNotInRaw('marketing_profile_id', $aliases)->toBase());
    }

    /** Reporting rebuilds a broader explicitly linked window without downloading a customer directory. */
    public function forReportingProfile(MarketingProfile $profile, int $tenantId): array
    {
        return $this->snapshot($profile, $tenantId, 5000);
    }

    /** Internal event relationship evidence; source selection never bypasses original admission or mirror priority. */
    public function forSelectedSources(MarketingProfile $profile, int $tenantId, array $sources): array
    {
        abort_unless(count($sources) <= 5000 && collect($sources)->every(fn ($source) => is_array($source)
            && in_array($source['type'] ?? null, ['pos_sale', 'order', 'square_order', 'square_payment', 'website_order'], true)
            && is_string($source['id'] ?? null) && $source['id'] !== ''), 422);

        return $this->snapshot($profile, $tenantId, 5000, [], $sources);
    }

    /** Internal dependency witnesses use the same original ownership, money and mirror admission. */
    public function forDependencySources(MarketingProfile $profile, int $tenantId, array $sources): array
    {
        abort_unless(count($sources) <= 5000 && collect($sources)->every(fn ($source) => is_array($source)
            && in_array($source['type'] ?? null, ['pos_sale', 'order', 'square_order', 'square_payment', 'website_order', 'website_customer'], true)
            && is_string($source['id'] ?? null) && $source['id'] !== ''), 422);
        abort_if(collect($sources)->contains('type', 'website_customer')
            && ! collect($sources)->contains('type', 'website_order'), 422, 'Select exact Website orders for customer dependency witnesses.');

        return $this->snapshot($profile, $tenantId, 5000, [], $sources, true);
    }

    /** Server-internal prior-history read for an already verified receipt attribution. */
    public function forReceiptAttributionHistory(MarketingProfile $profile, int $tenantId, object $sale, array $payment): array
    {
        $store = app(\App\Services\Pos\PosStore::class);
        if ((int) $sale->tenant_id !== $tenantId || $sale->runtime_id !== $store->runtime() || $sale->state !== 'succeeded') {
            throw new \App\Services\Pos\PosException('paid_evidence_required');
        }
        $original = app(\App\Services\Pos\PosService::class)->snapshot($sale);
        $currentPayment = app(\App\Services\Pos\PosSalePaymentEvidence::class)->read($sale, $original);
        if (! $currentPayment || ($currentPayment['id'] ?? null) !== ($payment['id'] ?? null)
            || ($currentPayment['provider_id'] ?? null) !== ($payment['provider_id'] ?? null)) {
            throw new \App\Services\Pos\PosException('paid_evidence_required');
        }
        $payment = $currentPayment;
        if (($payment['kind'] ?? null) !== 'payment' || ($payment['state'] ?? null) !== 'succeeded'
            || ($payment['sale_id'] ?? null) !== $sale->id || ($payment['request_id'] ?? null) !== $sale->payment_request_id
            || ($payment['amount_minor'] ?? null) !== (int) $sale->amount_minor || empty($payment['provider_id'])
            || \App\Services\PaymentsCore\Contract::hash($payment['binding'] ?? []) !== \App\Services\PaymentsCore\Contract::hash($original['binding'])) {
            throw new \App\Services\Pos\PosException('paid_evidence_required');
        }
        $excluded = ['pos_sale' => [$store->runtime().':'.$sale->id]];
        if (in_array($original['binding']['provider'], ['square', 'square_native'], true)
            && ! in_array($payment['source'] ?? '', ['everbranch_cash', 'everbranch_rewards_only'], true)) {
            $orders = SquarePayment::forTenantId($tenantId)->where('square_payment_id', $payment['provider_id'])
                ->where('location_id', $original['binding']['location_id'])->pluck('square_order_id')->filter()->all();
            $excluded['square_order'] = array_values(array_unique(array_filter([$sale->provider_order_id, ...$orders])));
            $tenders = SquarePayment::forTenantId($tenantId)->whereIn('square_order_id', $excluded['square_order'])
                ->where('location_id', $original['binding']['location_id'])->limit(101)->pluck('square_payment_id');
            if ($tenders->count() > 100) {
                throw new \App\Services\Pos\PosException('customer_identity_review_required');
            }
            $excluded['square_payment'] = array_values(array_unique([$payment['provider_id'], ...$tenders->all()]));
        }

        return $this->snapshot($profile, $tenantId, 100, $excluded);
    }

    private function snapshot(MarketingProfile $profile, int $tenantId, int $limit, array $excluded = [], ?array $selected = null, bool $dependencySources = false): array
    {
        $canonical = $this->identities->byId($tenantId, (int) $profile->id);
        if (! $canonical || $tenantId <= 0) {
            throw (new ModelNotFoundException)->setModel(MarketingProfile::class, [$profile->id]);
        }

        $ids = $this->aliasIds($canonical, $tenantId);
        $selection = null;
        if ($selected !== null) {
            $keys = collect($selected)->map(fn ($source) => $source['type'].':'.$source['id'])->all();
            $selection = collect($selected)->groupBy('type')->map(fn ($rows) => $rows->pluck('id')->all())->all();
            // A selected tender must still yield to its linked original order.
            $orders = ! empty($selection['square_payment']) ? SquarePayment::forTenantId($tenantId)->whereIn('square_payment_id', $selection['square_payment'])
                ->pluck('square_order_id')->filter()->all() : [];
            $selection['square_order'] = array_values(array_unique([...($selection['square_order'] ?? []), ...$orders]));
        }
        $links = MarketingProfileLink::query()->forTenantId($tenantId)
            ->whereIn('marketing_profile_id', $ids)
            ->when($selection !== null, fn ($query) => $query->where(function ($query) use ($selection): void {
                // All native receipts retain their original mirror priority; unrelated
                // external customer histories need not be downloaded to prove an event.
                $query->where('source_type', 'pos_sale');
                foreach ($selection as $type => $sourceIds) {
                    if ($sourceIds && $type !== 'pos_sale') {
                        $query->orWhere(fn ($query) => $query->where('source_type', $type)->whereIn('source_id', $sourceIds));
                    }
                }
            }))->get()
            ->reject(fn ($link) => in_array($link->source_id, $excluded[$link->source_type] ?? [], true));
        $native = $links->contains('source_type', 'pos_sale')
            ? app(\App\Services\Pos\PosCustomerPurchases::class)->forProfiles($tenantId, $ids, $limit, $excluded['pos_sale'] ?? [], $dependencySources)
            : ['purchases' => [], 'square_payments' => [], 'square_orders' => [], 'shopify_orders' => [], 'issues' => []];
        $issues = $native['issues'];
        $purchases = collect($native['purchases']);

        if ($selected !== null) {
            $selectedKeys = array_fill_keys([...$keys, ...array_map(fn ($id) => 'square_order:'.$id, $selection['square_order'])], true);
            $links = $links->filter(fn ($link) => isset($selectedKeys[$link->source_type.':'.$link->source_id]));
        }

        if ($links->contains('source_type', 'order') && Schema::hasTable('orders')) {
            $orderIds = $this->sourceIds($links, 'order', $tenantId, $canonical, $issues);
            $orders = $orderIds ? Order::query()->forTenantId($tenantId)->whereIn('id', $orderIds)
                ->latest('ordered_at')->latest('id')->limit($limit + 1)->get() : collect();
            foreach ($orders as $order) {
                if (app(\App\Services\Pos\PosCustomerPurchases::class)->sourceConflicts($tenantId, 'order', (string) $order->id, $canonical->id, $dependencySources)) {
                    $issues[] = 'customer_identity_review_required';

                    continue;
                }
                if (in_array($order->shopify_store_key.':'.$order->shopify_order_id, $native['shopify_orders'], true)) {
                    continue;
                }
                $evidence = (array) data_get($order->attribution_meta, 'customer_commerce', []);
                if ($evidence['test'] ?? false) {
                    continue;
                }
                $state = strtolower((string) ($evidence['financial_status'] ?? 'unverified'));
                $confirmed = in_array($state, ['paid', 'partially_refunded', 'refunded'], true)
                    && ! ($evidence['conflicted'] ?? false)
                    && filled($order->shopify_order_id) && filled($order->shopify_store_key)
                    && (int) ($evidence['tenant_id'] ?? 0) === $tenantId
                    && (string) ($evidence['shopify_order_id'] ?? '') === (string) $order->shopify_order_id
                    && (string) ($evidence['store_key'] ?? '') === (string) $order->shopify_store_key;
                $purchases->push($this->row('order', (string) $order->id,
                    (string) ($order->order_number ?: $order->shopify_name ?: 'Order '.$order->id),
                    $this->channel((string) ($evidence['source_name'] ?? '')),
                    $confirmed ? $state : 'unverified', $confirmed,
                    $this->minor($confirmed ? ($evidence['total_price'] ?? null) : $order->total_price),
                    $this->minor($confirmed ? ($evidence['refund_total'] ?? null) : $order->refund_total),
                    $confirmed ? ($evidence['currency'] ?? null) : $order->currency_code,
                    $order->ordered_at?->toIso8601String()));
            }
        }

        $squareOrders = collect();
        if ($links->contains('source_type', 'square_order') && Schema::hasTable('square_orders')) {
            $sourceIds = $this->sourceIds($links, 'square_order', $tenantId, $canonical, $issues);
            $squareOrders = $sourceIds ? SquareOrder::query()->forTenantId($tenantId)->whereIn('square_order_id', $sourceIds)
                ->latest('closed_at')->latest('id')->limit($limit + 1)->get() : collect();
            $payments = $squareOrders->isNotEmpty() ? SquarePayment::query()->forTenantId($tenantId)
                ->whereIn('square_order_id', $squareOrders->pluck('square_order_id'))
                ->where('status', 'COMPLETED')->get()->groupBy('square_order_id') : collect();
            $conflictingPayments = $this->conflictingSourceIds('square_payment', $payments->flatten(1)->pluck('square_payment_id'), $tenantId, $canonical, $issues);
            foreach ($squareOrders as $order) {
                if (app(\App\Services\Pos\PosCustomerPurchases::class)->sourceConflicts($tenantId, 'square_order', $order->square_order_id, $canonical->id, $dependencySources)) {
                    $issues[] = 'customer_identity_review_required';

                    continue;
                }
                $tenders = $payments->get($order->square_order_id, collect());
                if (in_array($order->square_order_id, $native['square_orders'], true)
                    || $tenders->contains(fn ($payment) => in_array($payment->square_payment_id, $native['square_payments'], true))) {
                    continue;
                }
                $confirmed = app(SquarePurchaseEvidence::class)->confirmedOrder($order, $tenders);
                if ($tenders->contains(fn ($payment) => in_array($payment->square_payment_id, $conflictingPayments, true))) {
                    continue;
                }
                $refunded = app(SquarePurchaseEvidence::class)->recordedRefunds($order, $tenders);
                if (! $confirmed) {
                    $issues[] = 'square_order_payment_evidence_incomplete';
                }
                $inPerson = $tenders->isNotEmpty() && $tenders->every(fn ($payment) => in_array(
                    strtoupper((string) data_get($payment->raw_payload, 'card_details.entry_method', '')),
                    ['CONTACTLESS', 'CHIP', 'SWIPED', 'MAGSTRIPE'], true));
                $purchases->push($this->row('square_order', $order->square_order_id, 'Square order '.$order->square_order_id,
                    $inPerson ? 'in_person' : 'unknown', $confirmed ? 'paid' : 'unverified', $confirmed,
                    $this->integer($order->total_money_amount), $refunded, $order->total_money_currency,
                    $order->closed_at?->toIso8601String()));
            }
        }

        if ($links->contains('source_type', 'square_payment') && Schema::hasTable('square_payments')) {
            $sourceIds = $this->sourceIds($links, 'square_payment', $tenantId, $canonical, $issues);
            $payments = $sourceIds ? SquarePayment::query()->forTenantId($tenantId)->whereIn('square_payment_id', $sourceIds)
                ->latest('created_at_source')->latest('id')->limit($limit + 1)->get() : collect();
            $conflictingOrders = $this->conflictingSourceIds('square_order', $payments->pluck('square_order_id')->filter(), $tenantId, $canonical, $issues);
            foreach ($payments as $payment) {
                if (app(\App\Services\Pos\PosCustomerPurchases::class)->sourceConflicts($tenantId, 'square_payment', $payment->square_payment_id, $canonical->id, $dependencySources)) {
                    $issues[] = 'customer_identity_review_required';

                    continue;
                }
                if (in_array($payment->square_payment_id, $native['square_payments'], true) || in_array((string) $payment->square_order_id, $native['square_orders'], true) || in_array((string) $payment->square_order_id, $conflictingOrders, true)) {
                    continue;
                }
                // A provider payment is another representation of its original order.
                if ($payment->square_order_id && $squareOrders->contains('square_order_id', $payment->square_order_id)) {
                    continue;
                }
                $collected = app(SquarePurchaseEvidence::class)->collectedAmount($payment);
                $confirmed = strtoupper((string) $payment->status) === 'COMPLETED' && $collected !== null;
                $refunded = data_get($payment->raw_payload, 'refunded_money.currency') === $payment->currency ? $this->integer(data_get($payment->raw_payload, 'refunded_money.amount')) : null;
                if ($refunded !== null && ($collected === null || $refunded > $collected)) {
                    $refunded = null;
                }
                $entry = strtoupper((string) data_get($payment->raw_payload, 'card_details.entry_method', ''));
                $channel = in_array($entry, ['CONTACTLESS', 'CHIP', 'SWIPED', 'MAGSTRIPE'], true) ? 'in_person' : 'unknown';
                $purchases->push($this->row('square_payment', $payment->square_payment_id, 'Square payment '.$payment->square_payment_id,
                    $channel, $confirmed ? 'paid' : 'unverified', $confirmed,
                    $collected, $refunded,
                    $payment->currency, $payment->created_at_source?->toIso8601String()));
            }
        }

        if ($links->contains(fn ($link) => in_array($link->source_type, ['website_customer', 'website_order'], true)) && Schema::hasTable('website_orders')) {
            $customerIds = $this->sourceIds($links, 'website_customer', $tenantId, $canonical, $issues);
            $orderIds = $this->sourceIds($links, 'website_order', $tenantId, $canonical, $issues);
            // Only an explicit source association admits Website records. No contact matching.
            $websiteOrders = $customerIds || $orderIds ? WebsiteOrder::query()->withoutPosSimulation()->forTenantId($tenantId)
                ->where(fn ($q) => $q->whereIn('website_customer_id', $customerIds)->orWhereIn('id', $orderIds))
                ->when($dependencySources, fn ($query) => $query->whereIn('id', $selection['website_order'] ?? []))
                ->latest('paid_at')->latest('id')->limit($limit + 1)->get() : collect();
            $conflictingOrders = $this->conflictingSourceIds('website_order', $websiteOrders->pluck('id')->map('strval'), $tenantId, $canonical, $issues);
            $conflictingCustomers = $this->conflictingSourceIds('website_customer', $websiteOrders->pluck('website_customer_id')->filter()->map('strval'), $tenantId, $canonical, $issues);
            foreach ($websiteOrders as $order) {
                if (in_array((string) $order->id, $conflictingOrders, true) || in_array((string) $order->website_customer_id, $conflictingCustomers, true)) {
                    continue;
                }
                $state = strtolower((string) $order->payment_status);
                $confirmed = $order->paid_at !== null && in_array($state, ['paid', 'partially_refunded', 'refunded'], true);
                $purchases->push($this->row('website_order', (string) $order->id, (string) ($order->number ?: 'Order '.$order->id),
                    'online', $confirmed ? $state : 'unverified', $confirmed,
                    $this->integer($order->total_cents), $this->integer($order->refunded_cents), $order->currency,
                    ($order->paid_at ?? $order->created_at)?->toIso8601String()));
            }
        }

        $purchases = $purchases->unique('id')->sortByDesc('occurred_at')->values();
        if ($selected !== null) {
            $selectedKeys = array_fill_keys($keys, true);
            $purchases = $purchases->filter(fn ($purchase) => isset($selectedKeys[$purchase['source'].':'.$purchase['source_id']]))->values();
        }
        $shown = $purchases->take($limit)->values();

        $behavior = $selected === null ? app(CustomerBehaviorProfile::class)->build($tenantId, $shown->all(), $purchases->count() > $limit, $issues)
            : ['profile' => null, 'purchases' => $shown->all()];

        return [
            'behavior' => $behavior['profile'],
            'contract_version' => 1,
            'included_for_every_tenant' => true,
            'customer_id' => (int) $canonical->id,
            'tenant_id' => $tenantId,
            'purchases' => $behavior['purchases'],
            'confirmed_purchase_count' => $shown->where('confirmed', true)->count(),
            'unverified_record_count' => $shown->where('confirmed', false)->count(),
            'coverage' => 'explicitly_linked_records_only',
            'has_more' => $purchases->count() > $limit,
            'issues' => array_values(array_unique($issues)),
            'rewards' => $selected === null ? $this->rewards($canonical, $tenantId) : null,
        ];
    }

    private function aliasIds(MarketingProfile $canonical, int $tenantId): array
    {
        $ids = [(int) $canonical->id];
        $frontier = $ids;
        for ($depth = 0; $frontier !== [] && $depth < 32; $depth++) {
            $frontier = MarketingProfile::query()->forTenantId($tenantId)
                ->whereIn('merged_into_profile_id', $frontier)->whereNotIn('id', $ids)
                ->limit(1001)->pluck('id')->map(fn ($id) => (int) $id)->all();
            $ids = [...$ids, ...$frontier];
            if (count($ids) > 1000) {
                throw (new ModelNotFoundException)->setModel(MarketingProfile::class);
            }
        }
        if ($frontier !== []) {
            throw (new ModelNotFoundException)->setModel(MarketingProfile::class);
        }

        return $ids;
    }

    private function sourceIds(Collection $links, string $type, int $tenantId, MarketingProfile $canonical, array &$issues): array
    {
        $ids = $links->where('source_type', $type)->pluck('source_id')->filter()->map(fn ($id) => (string) $id)->unique()->values();
        $conflicts = $this->conflictingSourceIds($type, $ids, $tenantId, $canonical, $issues);

        return $ids->reject(fn ($id) => in_array($id, $conflicts, true))->all();
    }

    private function conflictingSourceIds(string $type, Collection $ids, int $tenantId, MarketingProfile $canonical, array &$issues): array
    {
        if ($ids->isEmpty()) {
            return [];
        }
        $conflicts = MarketingProfileLink::query()->forTenantId($tenantId)->where('source_type', $type)
            ->whereIn('source_id', $ids)->with('marketingProfile')->get()
            ->filter(fn ($link) => $this->identities->canonical($link->marketingProfile, $tenantId)?->id !== $canonical->id)
            ->pluck('source_id')->map(fn ($id) => (string) $id)->all();
        if ($conflicts !== []) {
            $issues[] = 'customer_identity_review_required';
        }

        return $conflicts;
    }

    private function row(string $source, string $sourceId, string $number, string $channel, string $status,
        bool $confirmed, ?int $amount, ?int $refunded, ?string $currency, ?string $date): array
    {
        $currency = strtoupper(trim((string) $currency));
        // These source adapters currently use two-decimal money. Fail closed for
        // other currency scales instead of silently showing an incorrect value.
        $supportedCurrency = in_array($currency, ['USD', 'CAD', 'EUR', 'GBP', 'AUD', 'NZD', 'CHF', 'SEK', 'NOK', 'DKK', 'MXN', 'BRL', 'ZAR', 'SGD', 'HKD'], true);
        if (! $supportedCurrency || $amount === null || ($refunded !== null && $refunded > $amount)) {
            $confirmed = false;
            $status = 'unverified';
        }
        if (! $supportedCurrency) {
            $amount = $refunded = null;
        }
        if ($confirmed && $refunded > 0) {
            $status = $refunded === $amount ? 'refunded' : 'partially_refunded';
        }

        return ['id' => $source.':'.$sourceId, 'source' => $source, 'source_id' => $sourceId,
            'number' => $number, 'channel' => $channel, 'status' => $status, 'confirmed' => $confirmed,
            'amount_minor' => $amount, 'refunded_minor' => $refunded,
            'currency' => $currency ?: null, 'currency_scale' => $supportedCurrency ? 2 : null, 'occurred_at' => $date];
    }

    private function channel(string $source): string
    {
        return match (strtolower(trim($source))) {
            'pos', 'everbranch_pos' => 'in_person',
            'web', 'online_store' => 'online',
            default => 'unknown',
        };
    }

    private function rewards(MarketingProfile $profile, int $tenantId): array
    {
        $balance = Schema::hasTable('candle_cash_balances')
            ? CandleCashBalance::query()->where('marketing_profile_id', $profile->id)->first() : null;
        $settings = Schema::hasTable('tenant_marketing_settings')
            ? TenantMarketingSetting::query()->forTenantId($tenantId)
                ->where('key', 'candle_cash_program_config')->first() : null;
        $transactions = Schema::hasTable('candle_cash_transactions')
            ? CandleCashTransaction::query()->where('marketing_profile_id', $profile->id)
                ->latest('id')->limit(21)->get() : collect();
        $history = $transactions->take(20)->map(function (CandleCashTransaction $transaction): array {
            $raw = $transaction->getRawOriginal();
            $delta = $raw['candle_cash_delta'] ?? (CandleCashMeasurement::isLegacyPointsOriginTransaction($raw)
                ? CandleCashMeasurement::legacyPointsToStartingCandleCash($raw['points'] ?? 0)
                : CandleCashMeasurement::normalizeStoredAmount($raw['points'] ?? 0));

            // Never expose private staff descriptions, provider payloads or notes.
            return ['id' => (int) $transaction->id, 'amount' => number_format((float) $delta, 2, '.', ''),
                'label' => (float) $delta > 0 ? 'Rewards earned' : ((float) $delta < 0 ? 'Rewards used or adjusted' : 'Rewards adjustment'),
                'occurred_at' => $transaction->created_at?->toIso8601String()];
        })->all();

        return ['available' => true, 'ledger' => 'candle_cash', 'unit' => 'reward_credit',
            'label' => trim((string) data_get($settings?->value, 'label', '')) ?: app(\App\Services\Tenancy\TenantDisplayLabelResolver::class)->label($tenantId, 'rewards_label', 'Rewards'),
            'balance' => $balance ? number_format($balance->balance, 2, '.', '') : null,
            'program_status' => $settings ? 'configured' : 'not_configured',
            'history' => $history, 'has_more' => $transactions->count() > 20,
            'purchase_earning_verified' => false];
    }

    private function minor(mixed $value): ?int
    {
        if (! is_numeric($value) || ! preg_match('/^([0-9]{1,11})(?:\.([0-9]{1,2}))?$/D', (string) $value, $match)) {
            return null;
        }

        return ((int) $match[1]) * 100 + (int) str_pad($match[2] ?? '', 2, '0');
    }

    private function integer(mixed $value): ?int
    {
        return (is_int($value) && $value >= 0) || (is_string($value) && ctype_digit($value) && strlen($value) <= 13)
            ? (int) $value : null;
    }
}
