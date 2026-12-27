<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** A read-only overview. The individual date tools recheck their own grants and state. */
class OrganizerHome
{
    public function __construct(
        private MarketNotices $notices,
        private MarketLayout $layout,
        private MarketApplications $applications,
        private MarketOrganizerChat $chat,
    ) {}

    public function forOrganizer(Identity $identity, ?int $date, int $page = 1): array
    {
        $tasks = collect();
        $next = null;
        $dates = Market::whereIn('id', MarketOrganizer::where('identity_id', $identity->id)
            ->where('status', 'approved')->select('market_id'))
            ->whereNull('superseded_by_market_id')->whereIn('status', ['draft', 'published'])
            ->where('ends_at', '>', now())->when($date, fn ($query) => $query->whereKey($date))
            ->select(['id', 'name', 'starts_at', 'ends_at', 'timezone', 'address', 'status']);

        // The picker is paginated separately. Rank work before slicing so later dates can lead.
        $dates->orderBy('starts_at')->orderBy('id')->chunk(100, function ($batch) use ($identity, $tasks, &$next) {
            $this->notices->attach($batch);
            $current = $batch->reject(fn (Market $event) => $event->hasCancellationNotice);
            if ($current->isEmpty()) {
                return;
            }
            $next ??= $this->label($current->first());
            $this->appendTasks($identity, $current, $tasks);
        });

        $tasks = $tasks->sortBy('sort')->values();
        $lead = $tasks->shift();
        $page = min(max($page, 1), max(1, (int) ceil($tasks->count() / 3)));
        $rows = new LengthAwarePaginator($tasks->forPage($page, 3)->values(), $tasks->count(), 3, $page, [
            'path' => route('marketplace.public.organizer.dashboard'), 'pageName' => 'tasks',
            'query' => array_filter(['date' => $date]), 'fragment' => 'organizer-tasks',
        ]);

        return compact('lead', 'rows', 'next');
    }

    private function label(Market $date): array
    {
        return [
            'id' => $date->id, 'name' => $date->name,
            'when' => $date->starts_at->timezone($date->timezone)->format('D, M j · g:i a T'),
        ];
    }

    private function appendTasks(Identity $identity, Collection $dates, Collection $tasks): void
    {
        $ids = $dates->pluck('id');
        $counts = $this->layout->homeCounts($dates);
        $reviews = $this->applications->reviewCounts($identity, $dates->filter(fn ($market) => $market->starts_at->isFuture())->pluck('id'));
        $inbox = MarketAudience::unreadChannels($identity, $ids);
        $questions = $this->chat->unreadForOrganizer($identity, $ids);

        foreach ($dates as $market) {
            $id = $market->id;
            $work = $counts->get($id);
            $start = $market->starts_at->timezone($market->timezone);
            $today = $market->status === 'published' && $start->lt(now($market->timezone)->addDay()->startOfDay());
            $live = $today && $start->lte(now());
            $add = function (string $kind, int $priority, string $title, string $action, string $url, string $note = '', int $due = 0) use ($market, $tasks, $start): void {
                $tasks->push($this->label($market) + compact('kind', 'title', 'action', 'url', 'note') + [
                    'sort' => [$priority, $due, $start->timestamp, $market->id, $kind],
                ]);
            };

            $map = route('marketplace.public.organizer.layout', $id);
            if ($today && ($n = $work['checkIn'])) {
                $add('check-in', $live ? 0 : 2, $n.' '.Str::plural('vendor', $n).' to check in',
                    'Open check-in', $map.'#check-in', $live ? 'In progress' : 'Today', $start->timestamp);
            }
            if ($n = $work['booths']) {
                $add('booths', $live ? 1 : 5, $n.' '.Str::plural('booth', $n).' to assign', 'Assign booths', $map);
            }
            if ($n = $work['forms']) {
                $add('forms', $live ? 1 : 5, $n.' missing '.Str::plural('form', $n), 'View forms',
                    route('marketplace.public.organizer.vendors', ['marketId' => $id, 'filter' => 'forms']).'#records');
            }
            if ($n = $work['unpaid']) {
                $due = $work['deadline'];
                $note = $due ? ($n === 1 ? 'Due ' : 'First due ').$due->format('M j') : '';
                if ($work['overdue']) {
                    $note .= ' · '.$work['overdue'].' overdue';
                }
                $add('payments', $due ? 2 : 6, $n.' unpaid booth '.Str::plural('balance', $n), 'View balances',
                    route('marketplace.public.organizer.vendors', ['marketId' => $id, 'filter' => 'unpaid']).'#records',
                    $note, $due?->timestamp ?? 0);
            }
            if ($n = $reviews->get($id)) {
                $add('review', 3, $n.' vendor '.Str::plural('application', $n), 'Review applications',
                    route('marketplace.public.applications.manage', ['marketId' => $id, 'queue' => 'review']).'#review');
            }
            if ($channel = $inbox->get($id)) {
                $add('inbox', 4, $channel === 'team' ? 'Unread team messages' : 'Unread vendor messages', 'Read messages',
                    route('marketplace.public.organizer.messages', ['marketId' => $id, 'channel' => $channel]));
            }
            if ($n = $questions->get($id)) {
                $add('questions', 4, $n.' unread shopper '.Str::plural('message', $n), 'Open inbox',
                    route('marketplace.public.account.messages', ['inquiries' => $id]).'#organizer-inbox');
            }
        }
    }
}
