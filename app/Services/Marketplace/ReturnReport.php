<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class ReturnReport
{
    public function __construct(
        private ReturnStudy $study,
        private VerifiedPurchase $purchases,
        private MakerQuality $quality,
        private ConversationProducts $products,
        private PurchaseHistory $history,
    ) {}

    public function summary(): array
    {
        $now = CarbonImmutable::now('UTC');
        $members = Identity::whereIn('id', $this->study->invited())->where('active', true)->get()->keyBy('id');
        $counts = array_fill_keys([
            'joined', 'visitors', 'day7', 'day28', 'back7', 'back28', 'buyers', 'repeatEligible', 'repeat',
            'paid', 'retained', 'fulfilled', 'marketPickups', 'timed', 'onTime', 'collectionTimed', 'collectedOnTime', 'refunded', 'issues', 'questions', 'answered', 'helpful',
            'opened', 'privateQuestions', 'privateAnswered', 'privateOpened', 'muted', 'blocked', 'slots', 'new',
            'shopifyPaid', 'shopifyRetained', 'shopifyWithStatus', 'shopifyFulfilled', 'shopifyRefunded',
        ], 0);
        $start = null;
        $videoMutes = Operation::where('kind', VideoAlertPreferences::KIND)->whereIn('subject_id', $members->keys())
            ->distinct()->pluck('subject_id')->flip();
        foreach (Operation::where('kind', ReturnStudy::KIND)->where('status', 'enrolled')
            ->whereIn('subject_id', $members->keys())->lazyById(100) as $record) {
            $member = $members->get($record->subject_id);
            $data = $record->payload;
            $since = CarbonImmutable::parse($data['since'])->utc();
            if ($since->gt($now)) {
                continue;
            }
            $end = $since->addDays(90)->min($now);
            $start = $start ? $start->min($since) : $since;
            $counts['joined']++;
            $counts['muted'] += (int) ($member->video_notices_muted_at !== null || $videoMutes->has($member->id));
            $counts['blocked'] += (int) DB::table('marketplace_friendships')->where('actor_kind', 'person')
                ->where(fn ($q) => $q->where(fn ($low) => $low->where('low_id', $member->id)->where('low_blocked', true))
                    ->orWhere(fn ($high) => $high->where('high_id', $member->id)->where('high_blocked', true)))->exists();
            $this->visits($counts, $data, $end);
            $this->questions($counts, $member, $data, $since, $end);
            if (isset($data['private_replies'])) {
                $private = $data['private_replies'];
                $starts = $since->max(CarbonImmutable::parse($private['since'])->utc());
                $windows = $this->products->replyWindows($member, array_keys($private['questions'] ?? []), $starts, $end);
                $opens = $private['opens'] ?? [];
                foreach ($windows as $replies) {
                    $counts['privateQuestions']++;
                    $counts['privateAnswered'] += (int) (bool) $replies;
                    $counts['privateOpened'] += (int) (bool) array_intersect_key($opens, array_fill_keys($replies, true));
                }
            }
            $shops = $member->memberships()->pluck('maker_id');
            $this->orders($counts, $member, $data, $since, $end, $shops);
            $this->shopifyOrders($counts, $member, $since, $end, $shops);
        }

        return ['counts' => $counts, 'start' => $start, 'now' => $now];
    }

    private function visits(array &$counts, array $data, CarbonImmutable $end): void
    {
        foreach ($data['suggestions'] ?? [] as $display) {
            $counts['slots'] += $display['slots'];
            $counts['new'] += $display['new'];
        }
        $days = array_keys($data['visits'] ?? []);
        if (! $days) {
            return;
        }
        sort($days);
        $counts['visitors']++;
        $first = CarbonImmutable::parse($days[0], 'UTC');
        foreach ([7, 28] as $window) {
            $until = $first->addDays($window)->endOfDay();
            if ($until->gt($end)) {
                continue;
            }
            $counts['day'.$window]++;
            if (isset($days[1]) && $days[1] <= $until->toDateString()) {
                $counts['back'.$window]++;
            }
        }
    }

    private function questions(array &$counts, Identity $member, array $data, CarbonImmutable $since, CarbonImmutable $end): void
    {
        $shops = $member->memberships()->pluck('maker_id');
        $questions = VideoComments::visible()->whereNull('parent_id')->whereNull('reported_at')
            ->where('identity_id', $member->id)->whereBetween('published_at', [$since, $end->subHours(48)])
            ->where('body', 'like', '%?%')->whereNull('maker_id')->whereNull('market_id')
            ->whereHas('video', fn ($q) => $q->whereNotIn('maker_id', $shops))
            ->with('video:id,maker_id')->get(['id', 'video_id', 'published_at']);
        if ($questions->isEmpty()) {
            return;
        }
        $answers = VideoComments::visible()->whereIn('parent_id', $questions->pluck('id'))
            ->where('actor_kind', 'maker')->where('identity_id', '<>', $member->id)->whereNull('reported_at')
            ->select(['id', 'parent_id', 'video_id', 'maker_id', 'identity_id', 'published_at'])
            ->withExists(['likes as thanked' => fn ($q) => $q->where('identity_id', $member->id)])->get()->groupBy('parent_id');
        foreach ($questions as $question) {
            $counts['questions']++;
            $replies = $answers->get($question->id, collect())->filter(fn ($reply) => $reply->maker_id === $question->video->maker_id
                && $reply->video_id === $question->video_id && $reply->published_at?->between($question->published_at, $question->published_at->copy()->addHours(48))
                && ! VideoComments::blocked($reply->identity_id, $member->id));
            if ($replies->isNotEmpty()) {
                $counts['answered']++;
                $counts['helpful'] += (int) $replies->contains('thanked', true);
                $counts['opened'] += (int) $replies->contains(fn ($reply) => isset($data['answers'][$reply->id]));
            }
        }
    }

    private function orders(array &$counts, Identity $member, array $data, CarbonImmutable $since, CarbonImmutable $end, Collection $shops): void
    {
        $orders = Order::forBuyer($member)->where('identity_id', $member->id)->where('test_mode', false)
            ->whereIn('status', ['paid', 'partially_refunded', 'refunded'])
            ->where('total_cents', '>', 0)->whereBetween('created_at', [$since, $end])
            ->with(['lines.maker', 'lines.eventPickup', 'lines.returns'])->orderBy('created_at')->orderBy('id')->get();
        $deadline = null;
        $again = false;
        foreach ($orders as $order) {
            $lines = $order->lines->whereNotIn('maker_id', $shops);
            if ($lines->isEmpty()) {
                continue;
            }
            $counts['paid']++;
            $counts['issues'] += (int) isset($data['issues'][$order->id]);
            $counts['refunded'] += (int) ($order->status !== 'paid' || $lines->contains(fn ($line) => $line->refunded_quantity > 0));
            $kept = $lines->filter(fn ($line) => $line->quantity > $line->refunded_quantity && $line->netMerchandiseCents() > 0);
            if ($kept->isEmpty() || ! $this->purchases->eligibleRetainedOrder($order)) {
                continue;
            }
            $counts['retained']++;
            // Keep missing collection times in coverage, but never import a later handoff into the study.
            $marketPickup = str_starts_with($order->group_key, 'pickup:') && $kept->every(fn ($line) => $line->eventPickup?->status === 'collected' && $line->fulfilled_at?->lte($end)
                && ! $line->eventPickup->collected_at?->gt($end));
            if ($marketPickup) {
                $counts['marketPickups']++;
            }
            $fulfilledBy = fn (CarbonImmutable $until) => $kept->every(fn ($line) => $line->fulfilled_at?->lte($until)
                && ($line->eventPickup?->status !== 'collected' || $line->eventPickup->collected_at?->lte($until)));
            if (! $fulfilledBy($end) || ! $kept->every($this->purchases->eligibleLine(...))) {
                continue;
            }
            $counts['fulfilled']++;
            // A carrier scan cannot establish readiness at a market.
            $ready = $marketPickup ? $this->quality->orderTiming($order, $kept, $end) : null;
            if ($ready !== null) {
                $counts['timed']++;
                $counts['onTime'] += (int) $ready;
            }
            $collected = $marketPickup ? $this->pickupHandoff($kept, $end) : null;
            if ($collected !== null) {
                $counts['collectionTimed']++;
                $counts['collectedOnTime'] += (int) $collected;
            }
            if (! $deadline) {
                $deadline = $order->created_at->toImmutable()->addDays(60);
                $counts['buyers']++;
            } elseif ($order->created_at->lte($deadline) && $fulfilledBy($deadline)) {
                $again = true;
            }
        }
        if ($deadline?->lte($end)) {
            $counts['repeatEligible']++;
            $counts['repeat'] += (int) $again;
        }
    }

    private function pickupHandoff(Collection $kept, CarbonImmutable $end): ?bool
    {
        $onTime = true;
        foreach ($kept as $line) {
            $pickup = $line->eventPickup;
            $start = $pickup?->terms['starts_at'] ?? null;
            $finish = $pickup?->terms['ends_at'] ?? null;
            if ($pickup?->status !== 'collected' || ! $pickup->collected_at?->lte($end)
                || isset($pickup->private_details['alternative_terms'])
                || ! is_string($start) || ! CarbonImmutable::canBeCreatedFromFormat($start, DATE_ATOM)
                || ! is_string($finish) || ! CarbonImmutable::canBeCreatedFromFormat($finish, DATE_ATOM)) {
                return null;
            }
            $from = CarbonImmutable::parse($start);
            $until = CarbonImmutable::parse($finish);
            if ($from->gte($until)) {
                return null;
            }
            $onTime = $onTime && $pickup->collected_at->betweenIncluded($from, $until);
        }

        return $onTime;
    }

    private function shopifyOrders(array &$counts, Identity $member, CarbonImmutable $since, CarbonImmutable $end, Collection $shops): void
    {
        $seen = [];
        $checkouts = $this->history->hostedCheckouts($member)->whereBetween('paid_at', [$since, $end])
            ->whereIn('status', ['paid', 'partially_refunded', 'refunded'])->latest('paid_at')->latest('id')->cursor();
        foreach ($checkouts as $checkout) {
            $receipt = $checkout->provider_cart['receipt'] ?? [];
            $maker = (int) ($checkout->snapshot['maker_id'] ?? 0);
            $domain = $checkout->snapshot['domain'] ?? '';
            $stored = $checkout->provider_order_gid;
            $raw = $checkout->provider_cart['order_gid'] ?? $stored;
            $reference = is_string($raw) && str_starts_with($raw, 'gid://shopify/Order/') ? ChannelPrivacy::orderReferences($raw)[0] : $stored;
            $key = $domain.'|'.$reference;
            if ($maker < 1 || $shops->contains($maker) || $checkout->group_key !== 'shop:'.$maker
                || ! $domain || ! $reference || isset($seen[$key]) || ($checkout->snapshot['mode'] ?? null) !== 'live'
                || ($receipt['test'] ?? null) !== false || ! isset($receipt['fee_cents']) || ($receipt['gross_cents'] ?? 0) <= 0) {
                continue;
            }

            $seen[$key] = true;
            $counts['shopifyPaid']++;
            $counts['shopifyRefunded'] += (int) ($checkout->status !== 'paid' || ($receipt['refund_cents'] ?? 0) > 0);
            if ($checkout->status !== 'refunded' && ($receipt['merchandise_cents'] ?? 0) > 0 && ($receipt['units'] ?? 0) > 0) {
                $counts['shopifyRetained']++;
                $counts['shopifyWithStatus'] += (int) filled($receipt['fulfillment'] ?? null);
                $counts['shopifyFulfilled'] += (int) (($receipt['fulfillment'] ?? null) === 'FULFILLED');
            }
        }
    }
}
