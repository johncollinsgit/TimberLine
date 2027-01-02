<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Market;
use App\Models\Marketplace\Operation;
use Illuminate\Database\Eloquent\Collection as Markets;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

/** Short public announcements. Never edit tickets, bookings or the source event from a notice. */
final class MarketNotices
{
    public const TYPES = ['update' => 'Market update', 'weather' => 'Weather', 'schedule' => 'Schedule change', 'cancelled' => 'Cancelled'];

    private const KIND = 'market_announcement';

    private function uuid(string $key): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'marketsandmakers.com/announcements/'.$key)->toString();
    }

    public function zone(?Market $event): string
    {
        return $event?->timezone ?: 'America/New_York';
    }

    /** Called under the same transaction and revision as the rest of this page. */
    public function save(string $key, int $marketId, array $input, bool $reset): void
    {
        if (! $reset && ! array_key_exists('notice_text', $input)) {
            return;
        }

        $uuid = $this->uuid($key);
        if ($reset || $input['notice_text'] === null || $input['notice_text'] === '') {
            Operation::where('uuid', $uuid)->where('kind', self::KIND)->delete();

            return;
        }

        $data = Validator::make($input, [
            'notice_text' => ['required', 'string', 'max:180', 'not_regex:/[<>]/'],
            'notice_type' => ['required', Rule::in(array_keys(self::TYPES))],
            'notice_for' => ['nullable', 'integer', 'min:1'],
            'notice_until' => ['nullable', 'date_format:Y-m-d'],
            'notice_keep_closed' => ['nullable', 'boolean'],
        ], [
            'notice_text.not_regex' => 'Use plain text for your announcement.',
            'notice_text.max' => 'Keep the announcement to 180 characters or fewer.',
            'notice_until.date_format' => 'Choose a valid end date.',
        ])->validate();
        $target = $marketId ?: (int) ($data['notice_for'] ?? 0);
        if ($marketId && ! empty($data['notice_for']) && (int) $data['notice_for'] !== $marketId) {
            abort(403);
        }
        if (! $target && $data['notice_type'] === 'cancelled') {
            throw ValidationException::withMessages(['notice_for' => 'Select the date being cancelled.']);
        }
        $event = null;
        if ($target) {
            $event = Market::whereKey($target)->whereNull('superseded_by_market_id')
                ->whereIn('status', $marketId ? ['draft', 'published'] : ['published'])
                ->where('ends_at', '>', now())
                ->when(! $marketId, fn ($q) => $q->whereHas('source', fn ($s) => $s->where('venue_slug', Str::after($key, 'venue:'))))
                ->first();
            if (! $event) {
                throw ValidationException::withMessages(['notice_for' => 'Select an upcoming date at this market.']);
            }
        }
        $zone = $this->zone($event);
        $keepClosed = $data['notice_type'] === 'cancelled' && (bool) ($data['notice_keep_closed'] ?? false);
        $dateEnd = $event?->ends_at->copy()->timezone($zone)->toDateString();
        $until = $keepClosed ? $dateEnd : ($data['notice_until'] ?? $dateEnd);
        if (! $until || $until < now($zone)->toDateString()) {
            throw ValidationException::withMessages(['notice_until' => 'Choose today or a later date.']);
        }
        $end = Carbon::parse($until, $zone)->endOfDay();
        $expires = $event ? min($end->timestamp, $event->ends_at->timestamp) : $end->timestamp;
        $payload = [
            'key' => $key, 'target' => $target, 'type' => $data['notice_type'],
            'text' => Str::squish($data['notice_text']), 'until' => $until, 'expires' => $expires,
            'keep_closed' => $keepClosed,
        ];
        Operation::updateOrCreate(['uuid' => $uuid, 'kind' => self::KIND],
            ['subject_id' => $marketId, 'status' => 'active', 'payload' => $payload]);
    }

    /** Look up only a venue and its published dates, without loading any logo or photo bytes. */
    private function active(array $keys, bool $includePastCancellations = false): array
    {
        $scope = [];
        foreach ($keys as $key) {
            $scope[$this->uuid($key)] = $key;
        }
        $output = [];
        foreach (array_chunk(array_keys($scope), 500) as $ids) {
            $rows = Operation::where('kind', self::KIND)->where('status', 'active')->whereIn('uuid', $ids)->get(['uuid', 'payload']);
            foreach ($rows as $row) {
                $data = $row->payload;
                $keepClosed = ($data['type'] ?? null) === 'cancelled'
                    && ($includePastCancellations || ($data['keep_closed'] ?? false) === true);
                if (($data['key'] ?? null) === $scope[$row->uuid] && ($keepClosed || ($data['expires'] ?? 0) > now()->timestamp)) {
                    $output[$data['key']] = $data + ['label' => self::TYPES[$data['type']]];
                }
            }
        }

        return $output;
    }

    public function editable(string $key): ?array
    {
        return $this->active([$key])[$key] ?? null;
    }

    private function forDate(Market $date, array $notices, ?array $main): ?array
    {
        $own = $notices['market:'.$date->id] ?? null;
        $wider = ($main['target'] ?? 0) === $date->id ? $main : null;
        $notice = ($wider['type'] ?? '') === 'cancelled' ? $wider : ($own ?? $wider);

        return ($notice['target'] ?? null) === $date->id ? $notice : null;
    }

    /** Load date and venue notices once for a mixed set of public cards. */
    public function attach(Markets $dates, bool $includePastCancellations = false): void
    {
        $dates->loadMissing('source');
        $keys = $dates->map(fn ($date) => 'market:'.$date->id)->all();
        foreach ($dates->pluck('source.venue_slug')->filter()->unique() as $slug) {
            if (isset(config('marketplace_venues')[$slug])) {
                $keys[] = 'venue:'.$slug;
            }
        }
        $notices = $this->active($keys, $includePastCancellations);
        foreach ($dates as $date) {
            $main = $notices['venue:'.$date->source?->venue_slug] ?? null;
            $notice = $this->forDate($date, $notices, $main);
            $date->hasCancellationNotice = ($notice['type'] ?? '') === 'cancelled';
        }
    }

    public function cancelled(Market $date): bool
    {
        $this->attach($date->newCollection([$date]));

        return $date->hasCancellationNotice;
    }

    public function guide(string $venue, Collection $dates, ?Market $event): array
    {
        $keys = $dates->map(fn ($date) => 'market:'.$date->id)->all();
        $parent = 'venue:'.$venue;
        if (isset(config('marketplace_venues')[$venue])) {
            $keys[] = $parent;
        }
        $notices = $this->active($keys);
        $main = $notices[$parent] ?? null;
        $local = [];
        foreach ($dates as $date) {
            $notice = $this->forDate($date, $notices, $main);
            if ($notice) {
                $local[$date->id] = $notice;
            }
        }

        return [
            'general' => empty($main['target']) ? $main : null,
            'dates' => $local,
            'selected' => $event ? ($local[$event->id] ?? null) : null,
        ];
    }
}
