<?php

namespace App\Services\Trajectory;

use App\Models\Trajectory\Account;
use App\Models\Trajectory\Record;
use App\Models\Trajectory\Space;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SeasonalSpendingService
{
    public const CATEGORIES = ['edisto', 'christmas'];

    public function cards(Space $space, CarbonImmutable $month, Collection $accounts, Collection $catalog, ?int $accountId, ?int $programId): array
    {
        if ($space->kind !== 'household' || ! in_array($month->month, [11, 12], true)) {
            return [];
        }

        return $this->report($space, $month, $accounts, $catalog, $accountId, $programId, null);
    }

    public function detail(Space $space, string $month, string $category, ?int $accountId, ?int $programId): array
    {
        $period = CarbonImmutable::parse($month.'-01', $space->timezone);
        abort_unless($space->kind === 'household' && in_array($period->month, [11, 12], true) && in_array($category, self::CATEGORIES, true), 404);
        $accounts = Account::where('space_id', $space->id)->get();
        abort_if($accountId !== null && ! $accounts->contains('id', $accountId), 404);
        abort_if($programId !== null && ! Record::where('space_id', $space->id)->where('kind', 'program')->where('active', true)->whereKey($programId)->exists(), 404);
        $catalog = collect(app(AnalysisCategoryService::class)->definitions($space))->keyBy('key');

        return $this->report($space, $period, $accounts, $catalog, $accountId, $programId, $category)[0];
    }

    private function report(Space $space, CarbonImmutable $month, Collection $accounts, Collection $catalog, ?int $accountId, ?int $programId, ?string $detail): array
    {
        $from = $month->startOfYear()->toDateString();
        $today = CarbonImmutable::now($space->timezone);
        $through = $from <= $today->toDateString() ? $month->endOfYear()->min($today)->toDateString() : null;
        $accounts = $accountId === null ? $accounts : $accounts->where('id', $accountId);
        $covered = $through !== null && $accounts->isNotEmpty() && $accounts->every(fn ($a) => $a->history_start !== null && $a->history_start->toDateString() <= $from
            && $a->observed_at !== null && $a->observed_at->toDateString() >= $through);
        $configured = $catalog->only(self::CATEGORIES)->filter(fn ($definition) => ($definition['direction'] ?? null) === 'expense'
            && ! empty($definition['record_id']))->keys()->all();
        $membership = [];
        foreach ($catalog as $key => $definition) {
            $parent = $key;
            $seen = [];
            while ($parent && ! isset($seen[$parent])) {
                if (in_array($parent, $configured, true)) {
                    if ($detail === null || $detail === $parent) {
                        $membership[$key] = $parent;
                    }
                    break;
                }
                $seen[$parent] = true;
                $parent = $catalog->get($parent)['parent_key'] ?? null;
            }
        }
        $lines = $through && $membership ? $this->entries($space, $from, $through, $accountId, $programId, $membership, $catalog) : collect();
        $result = [];
        foreach ($detail ? [$detail] : self::CATEGORIES as $category) {
            $hasDefinition = in_array($category, $configured, true);
            $own = $lines->where('season', $category)->values();
            $known = $hasDefinition && $through !== null && ($covered || $own->isNotEmpty());
            $summary = $this->totals($own);
            if (! $known) {
                foreach (['purchases_cents', 'refunds_cents', 'net_spent_cents'] as $key) {
                    $summary[$key] = null;
                }
            }
            $status = $known ? ($covered ? 'complete' : 'partial') : 'unavailable';
            $card = ['space_id' => $space->id, 'account_id' => $accountId, 'program_id' => $programId, 'category' => $category, 'month' => $month->format('Y-m'),
                'from' => $from, 'through' => $through, 'range_covered' => $covered, 'configured' => $hasDefinition, 'status' => $status,
                'reason' => ! $hasDefinition ? 'category_not_configured' : ($through === null ? 'upcoming_year' : ($covered ? null : 'incomplete_history')), ...$summary];
            if ($detail !== null) {
                $card['groups'] = $own->groupBy('group_key')->map(fn ($group, $key) => ['key' => $key, 'label' => $group->first()['group_label'],
                    'kind' => $group->first()['group_kind'], ...$this->totals($group)])->sortByDesc('purchases_cents')->values()->all();
                $card['entries'] = $own->map(fn ($line) => collect($line)->except(['group_label', 'group_kind', 'season'])->all())->all();
            }
            $result[] = $card;
        }

        return $result;
    }

    private function entries(Space $space, string $from, string $through, ?int $accountId, ?int $programId, array $membership, Collection $catalog): Collection
    {
        $attribution = app(AttributionService::class);
        $keys = array_keys($membership);
        $leafIds = $catalog->only($keys)->pluck('record_id')->filter()->all();
        // Use the scoped allocation/date/flow indexes before decrypting ledger evidence. Unclassified
        // deposits are candidates only because the canonical reader can match an exact purchase refund.
        $ids = DB::table('trajectory_allocations as a')->join('trajectory_transactions as t', 't.id', '=', 'a.transaction_id')
            ->where('a.space_id', $space->id)->where('t.posted_on', '>=', $from)
            ->where('t.posted_on', '<', CarbonImmutable::parse($through)->addDay()->toDateString())->where('t.removed', false)->where('t.pending', false)
            ->whereIn('t.flow', ['expense', 'refund', 'unclassified_deposit'])
            ->when($accountId !== null, fn ($q) => $q->where('t.space_id', $space->id)->where('t.account_id', $accountId))
            ->where(function ($q) use ($space, $keys, $leafIds, $attribution): void {
                $q->whereIn('t.category', $keys)->orWhere('t.flow', 'unclassified_deposit');
                if ($attribution->available()) {
                    $q->orWhereExists(fn ($d) => $d->selectRaw('1')->from('trajectory_allocation_details as d')->whereColumn('d.transaction_id', 't.id')
                        ->where('d.space_id', $space->id)->where('d.active', true)
                        ->where(fn ($where) => $where->whereIn('d.category', $keys)->orWhereIn('d.subcategory_record_id', $leafIds)));
                }
            })->pluck('t.id')->all();
        if (! $ids) {
            return collect();
        }
        $source = app(LedgerService::class)->entries($space, $from, $through, $ids, $accountId);
        $lines = $attribution->expandEntries($space, $source, $programId);
        $result = [];
        foreach ($lines as $line) {
            $key = $line['category'];
            if (! isset($membership[$key]) || ! in_array($line['flow'], ['expense', 'refund'], true) || $line['amount_cents'] === 0) {
                continue;
            }
            $season = $membership[$key];
            $merchant = trim($line['merchant']) ?: 'Unspecified merchant';
            $child = $key !== $season;
            $merchantKey = ClassificationService::merchant($merchant) ?: $merchant;
            $result[] = ['key' => $line['entry_key'], 'id' => $line['id'], 'date' => $line['date'], 'merchant' => $merchant,
                'category' => $key, 'amount_cents' => $line['amount_cents'], 'flow' => $line['flow'], 'season' => $season,
                'group_key' => $child ? 'category:'.$key : 'merchant:'.hash('sha256', $merchantKey),
                'group_kind' => $child ? 'category' : 'merchant', 'group_label' => $child ? $catalog[$key]['label'] : $merchant];
        }

        return collect($result)->sortByDesc('date')->values();
    }

    private function totals(Collection $lines): array
    {
        $purchases = -(int) $lines->where('amount_cents', '<', 0)->sum('amount_cents');
        $refunds = (int) $lines->where('amount_cents', '>', 0)->sum('amount_cents');

        return ['purchases_cents' => $purchases, 'refunds_cents' => $refunds, 'net_spent_cents' => $purchases - $refunds,
            'entry_count' => $lines->count(), 'transaction_count' => $lines->pluck('id')->unique()->count()];
    }
}
