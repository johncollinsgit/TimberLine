<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Operation;
use App\Services\Marketplace\MarketLocation;
use App\Services\Marketplace\MarketplaceAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

class OrganizerDatesController extends Controller
{
    public const KIND = 'market_date_request';

    public function store(Request $request, MarketplaceAccess $access)
    {
        $member = $access->identity($request);
        abort_unless($member, 403);
        $data = $request->validate(['request_id' => 'required|uuid', 'market_id' => 'nullable|integer|min:1', 'name' => 'required|string|max:160',
            'address' => 'required|string|max:1000', 'timezone' => 'required|timezone', 'starts_at' => 'required|date_format:Y-m-d\TH:i',
            'ends_at' => 'required|date_format:Y-m-d\TH:i|after:starts_at', 'revision' => 'nullable|string|size:64', 'context' => 'nullable|string|max:1500', ...MarketLocation::RULES]);
        if (empty($data['market_id']) || ! isset($data['revision'])) {
            $request->validate(['context' => 'required|string|max:1500']);
        }
        $repeat = $request->validate(['occurrences' => 'nullable|integer|between:1,12|prohibits:market_id',
            'weeks' => 'nullable|integer|in:1,2,4|prohibits:market_id']);
        $count = (int) ($repeat['occurrences'] ?? 1);
        $weeks = (int) ($repeat['weeks'] ?? 1);
        $localTimes = [$data['starts_at'], $data['ends_at']];
        $data['context'] ??= 'Organizer updated market details.';
        foreach (['starts_at', 'ends_at'] as $field) {
            $value = CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $data[$field], $data['timezone']);
            $editingStart = $field === 'starts_at' && ! empty($data['market_id']) && isset($data['revision']);
            if ($value->format('Y-m-d\TH:i') !== $data[$field] || (! $editingStart && $value->isPast())) {
                throw ValidationException::withMessages([$field => 'Enter a future local time for this date.']);
            }
            $data[$field] = $value->utc()->toIso8601String();
        }
        $uuid = Uuid::uuid5(Uuid::NAMESPACE_URL, 'mm-market-date:'.$member->id.':'.$data['request_id'])->toString();
        unset($data['request_id']);
        $data['market_id'] = (int) ($data['market_id'] ?? 0) ?: null;
        $dates = [];
        if ($count > 1) {
            $data['series'] = ['occurrences' => $count, 'weeks' => $weeks];
            // Advance the calendar independently of UTC offsets, then validate each local time.
            for ($i = 1; $i < $count; $i++) {
                foreach (['starts_at', 'ends_at'] as $offset => $field) {
                    $clock = CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $localTimes[$offset], 'UTC')
                        ->addWeeks($i * $weeks)->format('Y-m-d\TH:i');
                    $local = CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $clock, $data['timezone']);
                    if ($local->format('Y-m-d\TH:i') !== $clock) {
                        throw ValidationException::withMessages([$field => 'A repeating date falls in a daylight saving time gap. Choose another time.']);
                    }
                    $dates[$i][$field] = $local->utc()->toIso8601String();
                }
                if ($dates[$i]['starts_at'] < ($dates[$i - 1]['ends_at'] ?? $data['ends_at'])) {
                    throw ValidationException::withMessages(['occurrences' => 'The proposed dates overlap. Increase the time between markets.']);
                }
            }
        }
        $saved = DB::transaction(function () use ($member, $uuid, $data, $dates) {
            Identity::where('active', true)->lockForUpdate()->findOrFail($member->id);
            $market = null;
            if ($data['market_id']) {
                $market = Market::whereNull('superseded_by_market_id')->whereIn('status', ['draft', 'published'])
                    ->where('ends_at', '>', now())->lockForUpdate()->findOrFail($data['market_id']);
                abort_unless(MarketOrganizer::where('identity_id', $member->id)->where('market_id', $market->id)
                    ->where('status', 'approved')->lockForUpdate()->first(), 403);
            }
            $proposal = Operation::firstOrCreate(['uuid' => $uuid], ['kind' => self::KIND, 'subject_id' => $member->id, 'status' => 'requested', 'payload' => $data]);
            abort_unless($proposal->kind === self::KIND && $proposal->subject_id == $member->id && $proposal->payload == $data, 409);
            if (! $proposal->wasRecentlyCreated) {
                return $proposal->status === 'applied';
            }
            if (! $market) {
                Audit::create(['identity_id' => $member->id, 'action' => 'market.date_requested', 'subject_id' => $proposal->id]);
            }
            foreach ($dates as $index => $times) {
                Operation::create(['uuid' => Uuid::uuid5(Uuid::NAMESPACE_URL, $uuid.':'.$index)->toString(), 'kind' => self::KIND,
                    'subject_id' => $member->id, 'status' => 'requested', 'payload' => array_replace($data, $times)]);
            }
            if (! $market || ! isset($data['revision'])) {
                return false;
            }
            if (! hash_equals(MarketLocation::version($market), $data['revision'])) {
                throw ValidationException::withMessages(['revision' => 'The listing changed. Refresh it and review the new details before saving.']);
            }
            $startChanged = ! $market->starts_at->copy()->startOfMinute()->equalTo($data['starts_at']);
            if ($startChanged && CarbonImmutable::parse($data['starts_at'])->isPast()) {
                throw ValidationException::withMessages(['starts_at' => 'Choose a future start time.']);
            }
            if ($market->timezone !== $data['timezone'] || $startChanged || ! $market->ends_at->copy()->startOfMinute()->equalTo($data['ends_at'])
                || (MarketLocation::moved($market, $data) && MarketLocation::protected($market))) {
                return false;
            }
            $before = $market->only(['name', 'address']);
            $market->update(['name' => $data['name'], 'address' => $data['address']]);
            MarketLocation::save($market, $data, $before['address'] !== $market->address, $member->id, null);
            $proposal->update(['status' => 'applied', 'result' => ['market_id' => $market->id, 'before' => $before]]);

            return true;
        }, 3);
        if ($saved) {
            return redirect()->route('marketplace.public.organizer.dashboard')->with('status', 'Market details saved.');
        }

        return redirect()->route('marketplace.public.organizer.setup', ['view' => 'requests'])->withFragment('requests')
            ->with('status', $count > 1 ? $count.' dates submitted for individual review.' : 'Date proposal received. The marketplace team will review it.');
    }

    public function inbox()
    {
        $requests = Operation::where('kind', self::KIND)->where('status', 'requested')->latest('id')->paginate(25);

        return view('marketplace.organizer-date-inbox', compact('requests'));
    }

    public function show(int $id)
    {
        $proposal = Operation::where('kind', self::KIND)->where('status', 'requested')->findOrFail($id);
        $fields = $proposal->payload;
        $current = empty($fields['market_id']) ? null : Market::with('pickupLocation')->whereNull('superseded_by_market_id')->findOrFail($fields['market_id']);
        $market = $current ? clone $current : new Market(['status' => 'draft', 'kind' => 'market']);
        $market->fill(collect($fields)->only(['name', 'address', 'timezone', 'starts_at', 'ends_at'])->all());

        return view('marketplace.organizer-date-review', ['proposal' => $proposal, 'editingMarket' => $market, 'current' => $current,
            'submitter' => Identity::find($proposal->subject_id)]);
    }

    public function decline(Request $request, int $id)
    {
        $changed = Operation::where('kind', self::KIND)->whereKey($id)->where('status', 'requested')
            ->update(['status' => 'declined', 'actor_user_id' => $request->user()->id]);
        abort_unless($changed, 409, 'This proposal has already been reviewed.');

        return redirect()->route('marketplace.operator.markets.date-requests')->with('status', 'Date proposal declined.');
    }
}
