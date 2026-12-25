<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketCall;
use App\Models\Marketplace\Operation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Store a per-date snapshot so editing a series never rewrites history or accepted offers. */
final class MarketSeries
{
    public const FIELDS = [
        'weather' => 'Weather policy', 'faq' => 'Public FAQ', 'vendor_faq' => 'Vendor FAQ',
        'setup' => 'Vendor setup', 'booth_policy' => 'Booth cancellation policy',
        'fee' => 'Booth fee ($)', 'questions' => 'Application questions',
    ];

    public function __construct(private CoordinatorAccess $access) {}

    public function canCancel(Identity $identity, Market $market): bool
    {
        return $market->ends_at->isFuture() && $this->access->eligible($identity, $market, true);
    }

    public function canManageSeries(Identity $identity, Market $market): bool
    {
        return $market->starts_at->isFuture() && $this->access->eligible($identity, $market);
    }

    public function settings(Market $market): array
    {
        return (CoordinatorAccess::date($market->id)?->payload['values'] ?? []) + array_fill_keys(array_keys(self::FIELDS), null);
    }

    /** Explicit links only. The caller owns the date and series locks. */
    public function link(Market $market, Operation $series, ?Operation $date, User $admin): void
    {
        $this->access->admin($admin);
        $snapshot = $date?->payload ?? $this->baseline($market);
        $snapshot['organization'] = $series->subject_id;
        $this->inherit($market, $date, $snapshot, $series);
    }

    private function baseline(Market $market): array
    {
        $details = MarketCall::find($market->id)?->details ?? [];
        $questions = implode("\n", array_filter([$details['question'] ?? null, ...($details['extra_questions'] ?? [])], 'filled'));
        $fee = app(VendorDesk::class)->settings($market->id)['fee_cents'];
        $values = [];
        if (filled($questions)) {
            $values['questions'] = $questions;
        }
        if (filled($details['fee'] ?? null) || $fee !== null) {
            $values['fee'] = $fee === null ? null : number_format($fee / 100, 2, '.', '');
        }

        return ['market' => $market->id, 'revision' => 0, 'values' => $values, 'overrides' => array_keys($values)];
    }

    private function inherit(Market $event, ?Operation $row, array $snapshot, Operation $series): void
    {
        $new = array_diff_key($series->payload['values'], array_flip($snapshot['overrides']));
        $changed = array_filter($new, fn ($v, $k) => $v !== ($snapshot['values'][$k] ?? null), ARRAY_FILTER_USE_BOTH);
        if (! $row?->subject_id || $changed) {
            $this->write($event, $snapshot, $series->id, $changed, $series->payload['author'] ?? null);
        }
    }

    public function editor(Identity $identity, Market $event, bool $defaults, bool $lock = false): array
    {
        $row = CoordinatorAccess::date($event->id, $lock);
        $date = $row?->payload ?? $this->baseline($event);
        $series = $row?->subject_id ? Operation::where('kind', CoordinatorAccess::SERIES)
            ->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($row->subject_id) : null;
        $canManage = $series && $this->canManageSeries($identity, $event);
        abort_if($defaults && ! $canManage, 403);
        $future = collect();
        $dates = collect();
        if ($defaults) {
            $dates = Operation::where('kind', CoordinatorAccess::DATE)->where('subject_id', $series->id)
                ->when($lock, fn ($q) => $q->lockForUpdate())->get()->keyBy('payload.market');
            $future = Market::whereKey($dates->keys())->whereNull('superseded_by_market_id')
                ->whereIn('status', ['published', 'draft'])->where('starts_at', '>', now())->orderBy('starts_at')->orderBy('id')
                ->when($lock, fn ($q) => $q->lockForUpdate())->get();
            app(MarketNotices::class)->attach($future);
            $future = $future->reject(fn ($market) => $market->hasCancellationNotice);
        }
        $values = $defaults ? $series->payload['values'] : $date['values'];
        $version = hash('sha256', json_encode([$date, $series?->id, $series?->payload['revision'],
            $future->map(fn ($m) => [$m->id, $m->dateLabel(), $dates[$m->id]->payload['revision']])->values()], JSON_THROW_ON_ERROR));

        return compact('defaults', 'series', 'canManage', 'future', 'dates', 'date', 'values', 'version');
    }

    public function appendFaq(Identity $identity, Market $market, bool $vendors, string $text): void
    {
        $this->save($identity, $market->id, true, $vendors ? 'vendor_faq' : 'faq', $text, false, null, true);
    }

    public function save(Identity $identity, int $marketId, bool $defaults, string $key, ?string $value, bool $reset, ?string $version, bool $append = false): void
    {
        abort_unless(isset(self::FIELDS[$key]), 422);
        DB::transaction(function () use ($identity, $marketId, $defaults, $key, $value, $reset, $version, $append) {
            $applications = app(MarketApplications::class);
            $event = $applications->managed($marketId, $identity, true);
            abort_if(! $event->starts_at->isFuture() || ! Identity::where('active', true)->whereKey($identity->id)->lockForUpdate()->exists(), 409);
            $applications->requireScheduledDate($event);
            $state = $this->editor($identity, $event, $defaults, true);
            if (! $append && ! hash_equals($state['version'], (string) $version)) {
                throw ValidationException::withMessages(['version' => 'These dates changed. Reload and check them before saving.']);
            }
            $series = $state['series'];
            if ($append) {
                $previous = $state['values'][$key] ?? '';
                if (str_contains("\n\n".$previous."\n\n", "\n\n".trim($value)."\n\n")) {
                    return;
                }
                $value = trim($previous."\n\n".$value);
            }
            $value = $this->validate($key, $value);
            if ($defaults) {
                abort_if($reset, 422);
                $payload = $series->payload;
                $payload['values'][$key] = $value;
                $payload['author'] = $identity->id;
                $payload['revision']++;
                $series->update(['payload' => $payload]);
                foreach ($state['future'] as $date) {
                    $row = $state['dates'][$date->id];
                    $this->inherit($date, $row, $row->payload, $series);
                }
            } else {
                $snapshot = $state['date'];
                $snapshot['overrides'] = array_values(array_diff($snapshot['overrides'], [$key]));
                if ($reset) {
                    abort_unless($series, 422);
                    $value = $series->payload['values'][$key] ?? null;
                } else {
                    $snapshot['overrides'][] = $key;
                }
                $this->write($event, $snapshot, $series?->id ?? 0, [$key => $value], $identity->id);
            }
            Audit::create(['identity_id' => $identity->id, 'action' => $defaults ? 'market.series_defaults' : 'market.date_policy',
                'subject_id' => $defaults ? $series->id : $event->id, 'details' => ['field' => $key, 'reset' => $reset]]);
        }, 3);
    }

    private function validate(string $key, ?string $value): ?string
    {
        $value = filled($value) ? trim($value) : null;
        if ($key === 'fee') {
            Validator::make(['fee' => $value], ['fee' => ['nullable', 'regex:/^\d{1,5}(?:\.\d{1,2})?$/']])->validate();

            return $value === null ? null : number_format((float) $value, 2, '.', '');
        }
        if ($key === 'questions' && $value !== null) {
            $questions = array_values(array_filter(array_map('trim', preg_split('/\R/u', $value)), 'filled'));
            Validator::make(compact('questions'), ['questions' => 'array|max:6', 'questions.*' => 'string|max:500|distinct:ignore_case'])->validate();

            return implode("\n", $questions);
        }
        Validator::make([$key => $value], [$key => 'nullable|string|max:4000'])->validate();

        return $value;
    }

    /** A date edited via the existing vendor desk or application tools becomes an explicit exception. */
    public function preserve(int $marketId, string $key, ?string $value): void
    {
        $row = CoordinatorAccess::date($marketId, true);
        if (! $row) {
            return;
        }
        $payload = $row->payload;
        $payload['values'][$key] = $value;
        $payload['overrides'] = array_values(array_unique([...$payload['overrides'], $key]));
        $payload['revision']++;
        $row->update(['payload' => $payload]);
    }

    private function write(Market $event, array $snapshot, int $seriesId, array $changes, ?int $author): void
    {
        $snapshot['revision']++;
        $snapshot['values'] = array_replace($snapshot['values'], $changes);
        Operation::updateOrCreate(['uuid' => CoordinatorAccess::key('date/'.$event->id), 'kind' => CoordinatorAccess::DATE], [
            'subject_id' => $seriesId, 'status' => 'active', 'payload' => $snapshot,
        ]);
        if (! array_intersect(['fee', 'questions', 'booth_policy', 'setup'], array_keys($changes))) {
            return;
        }
        $call = app(MarketApplications::class)->settings($event->id);
        $details = $call->details;
        if (array_key_exists('fee', $changes)) {
            $details['fee'] = $changes['fee'] === null ? null : '$'.$changes['fee'];
            app(VendorDesk::class)->seriesFee($event->id, $changes['fee']);
        }
        if (array_key_exists('questions', $changes)) {
            $questions = $changes['questions'] ? explode("\n", $changes['questions']) : [];
            $details['question'] = array_shift($questions);
            $details['extra_questions'] = $questions;
        }
        foreach (['setup', 'booth_policy'] as $field) {
            if (array_key_exists($field, $changes)) {
                $details[$field] = $changes[$field];
            }
        }
        $call->fill(['revision' => $call->revision + 1, 'owner_id' => $call->owner_id ?? $author, 'details' => $details])->save();
    }
}
