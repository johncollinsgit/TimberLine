<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketCall;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\VendorAccount;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

class MarketLayout
{
    public const MAP = 'market_booth_layout';

    private const ARRIVALS = 'market_arrivals';

    public function __construct(private MarketApplications $applications) {}

    private function recordKey(int $marketId, string $kind): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'mm:'.$kind.':'.$marketId)->toString();
    }

    // All writers acquire the same market lock as the application, invitation and billing desks.
    private function record(int $marketId, string $kind): Operation
    {
        $uuid = $this->recordKey($marketId, $kind);

        return Operation::firstOrNew(['uuid' => $uuid, 'kind' => $kind, 'subject_id' => $marketId], ['status' => 'applied']);
    }

    /** Merge private reservations and public shops once. Never send contact details or invite keys to the map. */
    public function roster(Market $market): Collection
    {
        $arrivals = $this->record($market->id, self::ARRIVALS)->payload ?? [];
        $shops = $this->participants([$market->id])->get(['m.id', 'm.name', 'm.status as shop_status', 'p.booth', 'p.status', 'p.created_at']);
        $vendors = VendorAccount::where('market_id', $market->id)->whereIn('status', VendorAccount::ACTIVE)->get();

        return $this->mergeRoster($market, $shops, $vendors, $arrivals)->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE);
    }

    /** Already-authorized dates only. Keep vendor identities, contacts and ledgers off Home. */
    public function homeCounts(Collection $dates): Collection
    {
        $ids = $dates->pluck('id');
        $shops = $this->participants($ids->all())
            ->get(['p.market_id', 'm.id', 'm.status as shop_status', 'p.booth', 'p.status', 'p.created_at'])->groupBy('market_id');
        $vendors = VendorAccount::whereIn('market_id', $ids)->whereIn('status', VendorAccount::ACTIVE)
            ->get(['market_id', 'id', 'maker_id', 'status', 'booth', 'accepted_at', 'details', 'fee_cents', 'paid_cents', 'due_on'])
            ->groupBy('market_id');
        $keys = $ids->mapWithKeys(fn ($id) => [$id => $this->recordKey($id, self::ARRIVALS)]);
        $arrivals = Operation::where('kind', self::ARRIVALS)->whereIn('uuid', $keys->values())
            ->get(['uuid', 'subject_id', 'payload'])->filter(fn ($row) => $row->uuid === $keys->get($row->subject_id))->keyBy('subject_id');

        return $dates->mapWithKeys(function (Market $date) use ($shops, $vendors, $arrivals) {
            $accounts = $vendors->get($date->id, collect());
            $rows = $this->mergeRoster($date, $shops->get($date->id, collect()), $accounts, $arrivals->get($date->id)?->payload ?? []);
            $confirmed = $rows->where('confirmed', true);
            $unpaid = $accounts->filter(fn ($vendor) => $vendor->balanceCents() > 0);
            $deadlines = $unpaid->map(fn ($vendor) => $vendor->due_on?->shiftTimezone($date->timezone)->endOfDay())->filter();

            return [$date->id => [
                'checkIn' => $confirmed->whereNull('arrived')->count(),
                'booths' => $confirmed->filter(fn ($row) => blank($row['booth']))->count(),
                'forms' => $rows->sum('forms'),
                'unpaid' => $unpaid->count(),
                'deadline' => $deadlines->min(),
                'overdue' => $deadlines->filter(fn ($deadline) => $deadline->isPast())->count(),
            ]];
        });
    }

    private function participants(array $ids): \Illuminate\Database\Query\Builder
    {
        return DB::table('marketplace_market_makers as p')->join('marketplace_makers as m', 'p.maker_id', '=', 'm.id')
            ->whereIn('p.market_id', $ids)->whereIn('p.status', ['approved', 'invited']);
    }

    private function mergeRoster(Market $market, Collection $shops, Collection $vendors, array $arrivals): Collection
    {
        $entries = $shops->mapWithKeys(fn ($row) => ['m'.$row->id => [
            'name' => $row->name ?? null, 'booth' => $row->booth, 'confirmed' => $row->status === 'approved' && $row->shop_status === 'approved',
            'balance' => 0, 'forms' => 0, 'vendor_revision' => null, 'since' => $row->created_at,
        ]]);
        foreach ($vendors as $vendor) {
            $key = $vendor->maker_id ? 'm'.$vendor->maker_id : 'v'.$vendor->id;
            $shop = $entries->get($key);
            $entries[$key] = [
                'name' => $shop['name'] ?? $vendor->name ?? null, 'booth' => $vendor->booth ?? $shop['booth'] ?? null,
                'confirmed' => $vendor->status === 'confirmed' && (! $vendor->maker_id || ($shop['confirmed'] ?? false)),
                'balance' => $vendor->balanceCents(), 'forms' => count(array_diff_key($vendor->outstanding(), ['balance' => true])),
                'vendor_revision' => $vendor->revision, 'since' => (string) $vendor->accepted_at,
            ];
        }
        $event = $this->applications->eventVersion($market);

        return $entries->map(function ($row, $key) use ($arrivals, $event) {
            $admission = hash('sha256', $event.'|'.$key.'|'.$row['since']);
            $arrival = $arrivals[$key] ?? [];
            $row['admission'] = $admission;
            $row['version'] = $arrival['version'] ?? 0;
            $row['arrived'] = $row['confirmed'] && ($arrival['admission'] ?? null) === $admission ? $arrival['at'] : null;

            return $row;
        });
    }

    public function plan(MarketCall $call, Collection $roster): array
    {
        if (isset($call->details['layout_labels'])) {
            return $this->record($call->market_id, self::MAP)->payload['cells'];
        }

        $width = $call->details['columns'] ?? 6;

        // Preserve labels assigned in the older free-text roster, even outside the initial grid.
        return collect($call->booths())->merge($roster->pluck('booth')->filter(fn ($label) => filled($label)))
            ->uniqueStrict(fn ($label) => mb_strtolower(trim($label)))->values()
            ->map(fn ($label, $i) => ['label' => $label, 'x' => $i % $width, 'y' => intdiv($i, $width), 'kind' => 'booth'])->all();
    }

    public function save(int $marketId, Identity $identity, array $data): void
    {
        DB::transaction(function () use ($marketId, $identity, $data) {
            $market = $this->applications->managed($marketId, $identity, true);
            $this->applications->requireScheduledDate($market);
            $call = $this->applications->settings($marketId);
            abort_unless($call->revision === (int) $data['revision'], 409, 'The map changed. Reload before editing.');
            $cells = [];
            $names = [];
            $booths = [];
            foreach ($data['cells'] as $cell) {
                $position = (int) $cell['x'].':'.(int) $cell['y'];
                $label = trim($cell['label']);
                $key = mb_strtolower($label);
                if (isset($cells[$position]) || isset($names[$key]) || blank($label) || preg_match('/\p{Cc}/u', $label)) {
                    throw ValidationException::withMessages(['cells' => 'Use a unique name and position for each booth or landmark.']);
                }
                $names[$key] = true;
                $cells[$position] = ['label' => $label, 'kind' => $cell['kind'], 'x' => (int) $cell['x'], 'y' => (int) $cell['y']];
                if ($cell['kind'] === 'booth') {
                    $booths[$key] = $label;
                }
            }
            if (! $booths) {
                throw ValidationException::withMessages(['cells' => 'Keep at least one booth.']);
            }

            foreach ($this->roster($market) as $row) {
                abort_if(filled($row['booth']) && ! isset($booths[mb_strtolower(trim($row['booth']))]), 409,
                    'A reserved booth is missing. Move its vendor or release the reservation first.');
            }

            $this->record($marketId, self::MAP)->fill(['payload' => ['cells' => array_values($cells)]])->save();
            // The existing assignment routes also need a current allow-list, without private positions or attendance.
            $call->fill(['owner_id' => $call->owner_id ?? $identity->id, 'revision' => $call->revision + 1,
                'details' => [...$call->details, 'layout_labels' => array_values($booths)]])->save();
            Audit::create(['identity_id' => $identity->id, 'subject_id' => $marketId, 'action' => 'market.layout_saved',
                'details' => ['booths' => count($booths), 'revision' => $call->revision]]);
        }, 3);
    }

    public function assign(int $marketId, Identity $identity, array $data): void
    {
        DB::transaction(function () use ($marketId, $identity, $data) {
            $market = $this->applications->managed($marketId, $identity, true);
            $this->applications->requireScheduledDate($market);
            $row = $this->roster($market)->get($data['key']);
            abort_unless($row && $row['confirmed'] && (string) $row['booth'] === (string) ($data['previous'] ?? null)
                && (int) $row['vendor_revision'] === (int) ($data['vendor_revision'] ?? null), 409, 'The roster changed. Reload the map.');
            $id = (int) substr($data['key'], 1);
            if (str_starts_with($data['key'], 'm')) {
                $this->applications->assign($marketId, $identity, [...$data, 'maker_id' => $id]);

                return;
            }
            $call = $this->applications->settings($marketId);
            abort_unless($call->revision === (int) $data['revision'], 409, 'Reload the map first.');
            $booth = $data['booth'] ?? null;
            abort_if($booth !== null && ! in_array($booth, $call->booths(), true), 422);
            app(VendorDesk::class)->update($marketId, $id, $identity,
                ['action' => 'save', 'revision' => $row['vendor_revision'], 'booth' => $booth]);
        }, 3);
    }

    // A later invitation may reuse the old roster row. A former arrival must not carry forward.
    public function clearArrival(int $marketId, string $key): void
    {
        $record = $this->record($marketId, self::ARRIVALS);
        $presence = $record->payload ?? [];
        if (isset($presence[$key]['at'])) {
            $presence[$key]['at'] = null;
            $presence[$key]['version']++;
            $record->update(['payload' => $presence]);
        }
    }

    public function checkIn(int $marketId, Identity $identity, array $data): void
    {
        DB::transaction(function () use ($marketId, $identity, $data) {
            $market = $this->applications->managed($marketId, $identity, true);
            $this->applications->requireScheduledDate($market);
            $key = $data['key'];
            $row = $this->roster($market)->get($key);
            abort_unless($market->status === 'published' && $row && $row['confirmed'] && $row['admission'] === $data['admission']
                && $row['version'] === (int) $data['version'] && (bool) $row['arrived'] !== (bool) $data['present'], 409,
                'Attendance or the roster changed. Refresh and check the confirmed vendor.');
            $record = $this->record($marketId, self::ARRIVALS);
            $presence = $record->payload ?? [];
            $presence[$key] = ['version' => $row['version'] + 1, 'admission' => $row['admission'],
                'at' => $data['present'] ? now()->toIso8601String() : null, 'by' => $identity->id];
            $record->fill(['payload' => $presence])->save();
            Audit::create(['identity_id' => $identity->id, 'subject_id' => $marketId,
                'action' => $data['present'] ? 'market.vendor_arrived' : 'market.arrival_undone', 'details' => ['key' => $key]]);
        }, 3);
    }
}
