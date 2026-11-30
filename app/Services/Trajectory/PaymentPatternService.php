<?php

namespace App\Services\Trajectory;

use App\Models\Trajectory\Account;
use App\Models\Trajectory\Allocation;
use App\Models\Trajectory\Event;
use App\Models\Trajectory\Record;
use App\Models\Trajectory\Space;
use App\Models\Trajectory\Transaction;
use Carbon\CarbonImmutable;

/** Pattern evidence is read-only. An amount or regular interval alone does not identify a payee. */
class PaymentPatternService
{
    public static function identity(string $descriptor): ?string
    {
        $merchant = ClassificationService::merchant($descriptor);
        if (preg_match('/^(?:sq|square|paypal)\s*\*\s*([a-z][a-z0-9 &.\'-]{3,60})$/i', $merchant, $parts)) {
            $merchant = trim($parts[1]);
        }
        if ($merchant === '' || ClassificationService::isAmbiguousMerchant($merchant) ||
            preg_match('/\b(?:online market(?:place)?|superstore|department store|supercenter|wm supercenter)\b/i', $merchant)) {
            return null;
        }

        return $merchant;
    }

    public static function spellingKey(string $description): ?string
    {
        $name = self::identity($description);
        if ($name === null) {
            return null;
        }
        $stem = preg_replace('/\s+payments?$/u', '', $name);
        $stem = preg_replace('/([a-z])\1$/u', '$1', $stem);

        return mb_strlen($stem) >= 4 ? self::identity($stem) : null;
    }

    public static function accountLinks(Space $space): array
    {
        $restored = Event::where('space_id', $space->id)->where('action', 'source_coverage_restored')->max('id') ?? 0;
        $pairs = Event::where('space_id', $space->id)->where('action', 'source_coverage_superseded')->where('id', '>', $restored)->get();
        $links = [];
        foreach ($pairs as $event) {
            $old = $event->after['historical_account_id'];
            $live = $event->after['live_account_id'];
            $links[$old][] = $live;
            $links[$live][] = $old;
        }

        return $links;
    }

    public static function cadence(array $dates, bool $fixed): ?string
    {
        if (count($dates) < 3 || count(array_unique($dates)) !== count($dates)) {
            return null;
        }
        sort($dates);
        $gaps = [];
        for ($i = 1; $i < count($dates); $i++) {
            $gaps[] = (int) CarbonImmutable::parse($dates[$i - 1])->diffInDays($dates[$i]);
        }
        foreach (['weekly' => [7, 1], 'biweekly' => [14, 1], 'monthly' => [30, 3], 'quarterly' => [91, 3], 'yearly' => [365, 4]] as $name => [$days, $tolerance]) {
            $regular = count(array_filter($gaps, fn ($gap) => abs($gap - $days) <= $tolerance));
            if ($regular === count($gaps)) {
                return $name;
            }
            if (! $fixed || count($dates) < 5 || $regular < ceil(count($gaps) * .7)) {
                continue;
            }
            $fits = true;
            foreach ($gaps as $gap) {
                $cycles = (int) round($gap / $days);
                if ($cycles < 1 || $cycles > 3 || abs($gap - $days * $cycles) > max($tolerance * $cycles, 3)) {
                    $fits = false;
                    break;
                }
            }
            if ($fits) {
                return $name;
            }
        }

        return null;
    }

    public function preview(Space $space, Transaction $tx, ?int $accountFilter): array
    {
        abort_unless($tx->space_id === $space->id && ! $tx->removed && ! $tx->pending && (! $accountFilter || $accountFilter === $tx->account_id), 404);
        $empty = ['matches' => [], 'nearby' => [], 'plan' => null, 'suggested_category' => null];
        $merchant = self::identity($tx->merchant);
        if (! $merchant || $tx->amount_cents === 0 || ! in_array($tx->flow, ['expense', 'income', 'refund', 'debt_payment'], true)) {
            return [...$empty, 'reason' => 'Review this entry individually. Its description or money movement cannot identify a single recurring purpose.'];
        }
        $accounts = Account::where('space_id', $space->id)->whereKey($tx->account_id)->get()->keyBy('id');
        if (! $accountFilter) {
            $ids = [$tx->account_id, ...(self::accountLinks($space)[$tx->account_id] ?? [])];
            $accounts = Account::where('space_id', $space->id)->whereIn('id', array_unique($ids))->where('currency', $accounts->firstOrFail()->currency)->get()->keyBy('id');
        }
        $candidates = Transaction::where('space_id', $space->id)->whereIn('account_id', $accounts->keys())->where('removed', false)->where('pending', false)
            ->whereBetween('amount_cents', [$tx->amount_cents - 1, $tx->amount_cents + 1])->orderByDesc('posted_on')->orderByDesc('id')->get();
        $rows = $candidates->filter(fn ($r) => self::identity($r->merchant) === $merchant);
        $exact = $rows->where('amount_cents', $tx->amount_cents);
        $observedCadence = fn ($group) => self::cadence($group->pluck('posted_on')->map(fn ($d) => $d->toDateString())->all(), true);
        $exactCadence = $observedCadence($exact);
        $cadence = $exactCadence;
        $key = self::spellingKey($merchant);
        $related = $candidates->filter(function ($r) use ($key, $merchant, $tx) {
            $name = self::identity($r->merchant);

            return $key !== null && $name !== null && $name !== $merchant && self::spellingKey($name) === $key
                && $r->reviewed && $r->amount_cents === $tx->amount_cents && $r->flow === $tx->flow;
        });
        if ($related->isNotEmpty()) {
            $combined = $exact->concat($related);
            $reviewed = $combined->where('reviewed', true)->pluck('category')->unique();
            $jointCadence = $observedCadence($combined);
            if ($related->count() >= 2 && $reviewed->count() === 1 && $reviewed->first() !== 'uncategorized' && $jointCadence && (! $exactCadence || $exactCadence === $jointCadence)) {
                $cadence = $jointCadence;
            } else {
                $related = collect();
            }
        }
        if (! $cadence) {
            return [...$empty, 'reason' => 'The posted dates and exact amounts do not establish a recurring series on this account.'];
        }
        $bound = Record::where('space_id', $space->id)->where('active', true)->whereIn('kind', ['medical_payment', 'medical_membership', 'medical_share', 'tax_remittance'])->get()->map(fn ($r) => $r->data['transaction_id'] ?? null)->filter()->flip();
        $allocations = Allocation::whereIn('transaction_id', $rows->modelKeys())->get()->groupBy('transaction_id');
        $describe = function ($r, bool $allowChange) use ($accounts, $space, $allocations, $bound) {
            $parts = $allocations->get($r->id, collect());
            $a = $accounts[$r->account_id];

            return ['id' => $r->id, 'version' => (int) $r->version, 'date' => $r->posted_on->toDateString(), 'merchant' => $r->merchant, 'account' => $a->name,
                'category' => $r->category, 'flow' => $r->flow, 'amount' => number_format($r->amount_cents / 100, 2).' '.$a->currency,
                'eligible' => $allowChange && in_array($r->flow, ['expense', 'refund', 'income'], true) && ! $bound->has($r->id) && $parts->count() === 1 && $parts[0]->space_id === $space->id && $parts[0]->amount_cents === $r->amount_cents && ! app(AttributionService::class)->hasActiveDetails($r)];
        };
        $plans = Record::where('space_id', $space->id)->where('kind', 'recurring')->where('active', true)->get()
            ->filter(fn ($r) => ($r->data['confirmed'] ?? false) && $accounts->has($r->data['account_id'] ?? 0) && $r->data['amount_cents'] === $tx->amount_cents && $r->data['cadence'] === $cadence);
        $named = $plans->filter(fn ($r) => self::identity($r->data['merchant'] ?? '') === $merchant);
        $plan = $exactCadence && $named->count() === 1 ? $named->first() : null;
        $loan = $plan ? Record::where('space_id', $space->id)->where('kind', 'debt')->where('active', true)->get()->first(fn ($r) => ($r->data['confirmed'] ?? false) && ($r->data['recurring_record_id'] ?? null) === $plan->id) : null;
        $categories = $exact->concat($related)->where('reviewed', true)->where('flow', $tx->flow)->where('category', '!=', 'uncategorized')->pluck('category');
        $category = $categories->count() >= 2 && $categories->unique()->count() === 1 ? $categories->first() : null;
        $reason = $exact->count().' posted payments match this description, account and amount. The dates suggest a '.$cadence.' pattern. Only checked entries will change.';
        if ($related->isNotEmpty()) {
            $reason = $exact->count().' payments have this bank description. Another '.$related->count().' reviewed payments with similar descriptions have the same amount and fit the '.$cadence.' pattern. Verify the payee before applying a category.';
        }
        if (! $plan && $plans->isNotEmpty()) {
            $reason .= ' The amount and timing also fit '.implode(', ', $plans->pluck('name')->all()).'. The payee description differs. Verify the recipient before choosing a category.';
            $category = null;
        }

        $matches = $exact->take(100)->map(fn ($r) => $describe($r, true))->values()->all();
        $relatedEvidence = $related->take(100)->map(fn ($r) => $describe($r, false))->values()->all();
        $proof = hash('sha256', json_encode([$space->id, $tx->id, $accountFilter, $cadence, $matches, $relatedEvidence, $plan?->id, $plan?->version, $loan?->id, $loan?->version], JSON_THROW_ON_ERROR));
        if ($exact->count() > 100) {
            $reason .= ' Showing the most recent 100.';
        }

        return ['reason' => $reason, 'plan' => $plan?->name, 'proof' => $proof, 'loan_category' => $loan ? $plan->data['category'] : null, 'suggested_category' => $plan?->data['category'] ?? $category,
            'matches' => $matches, 'similar_descriptions' => $relatedEvidence, 'nearby' => $rows->where('amount_cents', '!=', $tx->amount_cents)->take(50)->map(fn ($r) => $describe($r, false))->values()->all()];
    }
}
