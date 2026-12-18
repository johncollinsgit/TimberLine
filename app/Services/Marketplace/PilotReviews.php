<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\PaymentEvent;
use App\Models\Marketplace\Statement;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

class PilotReviews
{
    private const PREFIX = 'mm_pilot_review_';

    public const IMPORT_FAILURE = 'maker.import_preview_failed';

    public const IMPORT_SUCCESS = 'maker.import_preview_staged';

    public const RESULTS = ['pass' => 'Checked', 'hold' => 'On hold', 'rollback' => 'Rollback requested'];

    public function today(): string
    {
        return CarbonImmutable::now('America/New_York')->toDateString();
    }

    public function failedImports()
    {
        $latest = Audit::whereIn('action', [self::IMPORT_FAILURE, self::IMPORT_SUCCESS])
            ->selectRaw('MAX(id)')->groupBy('subject_id');

        return Audit::whereIn('id', $latest)->where('action', self::IMPORT_FAILURE)->oldest('id');
    }

    // Counts are independent signals. Never infer completion, revenue or an instruction to retry.
    public function queues(): array
    {
        $stale = now()->subMinutes(30);

        return [
            'imports' => [$this->failedImports()->count(), 'Shops with failed previews', route('marketplace.operator.support')],
            'payments' => [
                Order::where('test_mode', false)->where('review_required', true)->count()
                    + Checkout::whereIn('status', ['unknown', 'wallet_unknown', 'paypal_capture_unknown'])->count(),
                'Held orders and uncertain sessions', route('marketplace.operator.index', ['tab' => 'orders']),
            ],
            'uploads' => [MakerVideo::where('status', 'review')->count(), 'Awaiting moderation', route('marketplace.operator.videos')],
            'reminders' => [
                Operation::where('kind', VendorNotices::MAIL)->where(fn ($q) => $q->whereIn('status', ['failed', 'unverified'])
                    ->orWhere(fn ($q) => $q->whereIn('status', ['sending', 'queued'])->where('updated_at', '<', $stale)))->count(),
                'Failed, uncertain or waiting over 30 min', route('marketplace.operator.index', ['tab' => 'activity']),
            ],
            'labels' => [
                Operation::where('kind', MarketplaceLabels::KIND)->whereIn('status', MarketplaceLabels::HOLDS)->count(),
                'Awaiting carrier review', route('marketplace.operator.labels', ['holds' => 1]),
            ],
            'transfers' => [
                Statement::whereIn('status', ['review', 'approved', 'sending', 'transferred', 'payout_failed', 'stopped'])->whereNull('paid_at')->count(),
                'Unpaid or awaiting review', route('marketplace.operator.index', ['tab' => 'statements']),
            ],
            'mismatches' => [
                PaymentEvent::where('status', 'failed')->count()
                    + Operation::where('kind', MarketplaceHostedShopify::FEE)->where('status', 'review')->count(),
                'Failed payment events and Shopify fee reviews', route('marketplace.operator.channel-commissions', ['state' => 'review']),
            ],
        ];
    }

    private function kind(string $key): string
    {
        return self::PREFIX.$key;
    }

    public function overview(): array
    {
        $today = $this->today();
        $keys = array_keys(array_merge(...array_values(PilotChecklist::CHECKS)));
        $latest = Operation::whereIn('id', Operation::whereIn('kind', array_map($this->kind(...), $keys))
            ->selectRaw('MAX(id)')->groupBy('kind', 'subject_id'))->get()->keyBy(fn ($row) => $row->kind.'.'.$row->subject_id);
        $queues = $this->queues();
        $progress = $blockers = $checks = [];
        foreach (PilotChecklist::CHECKS as $area => $list) {
            $progress[$area] = 0;
            foreach ($list as $key => [$title, $environments, $instructions]) {
                $records = [];
                $pending = [];
                $blocked = [];
                foreach ($environments as $stage) {
                    $record = $latest->get($this->kind($key).'.'.$stage);
                    $records[$stage] = $record;
                    if (! $record) {
                        $pending[] = $stage;
                    } elseif ($record->status !== 'pass') {
                        $blocked[] = $stage;
                        $blockers[] = compact('area', 'key', 'stage', 'title', 'record');
                    } elseif ($area === 'daily' && ($record->payload['date'] !== $today || $record->payload['count'] !== $queues[$key][0])) {
                        $pending[] = $stage;
                    }
                }
                $complete = ! $pending && ! $blocked;
                $progress[$area] += (int) $complete;
                $next = $blocked[0] ?? $pending[0] ?? $environments[0];
                $checks[$area][$key] = compact('title', 'instructions', 'environments', 'records', 'complete', 'next', 'blocked', 'pending');
            }
        }

        return compact('today', 'progress', 'blockers', 'checks', 'queues');
    }

    public function history(string $key, int $stage)
    {
        return Operation::where('kind', $this->kind($key))->where('subject_id', $stage)->latest('id')->simplePaginate(6)->withQueryString();
    }

    // Each entry is immutable. The predecessor in the unique key also serializes simultaneous first reviews.
    public function record(string $key, int $stage, User $actor, array $data): void
    {
        DB::transaction(function () use ($key, $stage, $actor, $data) {
            $kind = $this->kind($key);
            $current = Operation::where('kind', $kind)->where('subject_id', $stage)->latest('id')->lockForUpdate()->first();
            $today = $this->today();
            abort_if((int) $data['previous'] !== (int) $current?->id || $data['day'] !== $today,
                409, 'This review changed. Refresh the checklist before recording it again.');
            $count = null;
            if (isset(PilotChecklist::CHECKS['daily'][$key])) {
                $count = $this->queues()[$key][0];
                abort_if((string) $count !== (string) ($data['count'] ?? null), 409, 'The queue changed. Refresh it before signing off.');
            }
            $clearing = $current && $current->status !== 'pass' && $data['result'] === 'pass';
            abort_if($clearing && empty($data['resolved']), 409, 'Confirm recovery and recheck the affected route before closing this blocker.');
            $uuid = Uuid::uuid5(Uuid::NAMESPACE_URL, $kind.':'.$stage.':'.(int) $current?->id)->toString();
            $entry = Operation::firstOrCreate(['uuid' => $uuid], [
                'kind' => $kind, 'subject_id' => $stage, 'actor_user_id' => $actor->id, 'status' => $data['result'],
                'payload' => [
                    'date' => $today, 'performed' => $data['performed'], 'reviewer' => $actor->name ?: 'Operator '.$actor->id,
                    'backup' => $data['backup'] ?? null, 'reference' => $data['reference'], 'note' => $data['note'],
                    'follow_up' => $data['result'] === 'pass' ? null : $data['follow_up'],
                    'previous' => $current?->id, 'resolved' => $clearing, 'count' => $count,
                ],
            ]);
            abort_unless($entry->wasRecentlyCreated, 409, 'Another operator saved this review. Refresh the page.');
            Audit::create(['actor_user_id' => $actor->id, 'action' => 'market.pilot_review', 'subject_id' => $entry->id,
                'details' => ['check' => $key, 'stage' => $stage, 'result' => $entry->status]]);
        }, 3);
    }
}
