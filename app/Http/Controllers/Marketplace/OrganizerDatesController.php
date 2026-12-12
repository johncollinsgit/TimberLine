<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Operation;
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
            'ends_at' => 'required|date_format:Y-m-d\TH:i|after:starts_at', 'context' => 'required|string|max:1500']);
        foreach (['starts_at', 'ends_at'] as $field) {
            $value = CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $data[$field], $data['timezone']);
            if ($value->format('Y-m-d\TH:i') !== $data[$field] || $value->isPast()) {
                throw ValidationException::withMessages([$field => 'Enter a future local time for this date.']);
            }
            $data[$field] = $value->utc()->toIso8601String();
        }
        $uuid = Uuid::uuid5(Uuid::NAMESPACE_URL, 'mm-market-date:'.$member->id.':'.$data['request_id'])->toString();
        unset($data['request_id']);
        $data['market_id'] = (int) ($data['market_id'] ?? 0) ?: null;
        DB::transaction(function () use ($member, $uuid, $data) {
            Identity::where('active', true)->lockForUpdate()->findOrFail($member->id);
            if ($data['market_id']) {
                abort_unless(MarketOrganizer::where('identity_id', $member->id)->where('market_id', $data['market_id'])->where('status', 'approved')
                    ->whereHas('market', fn ($q) => $q->whereNull('superseded_by_market_id')->whereIn('status', ['draft', 'published'])->where('ends_at', '>', now()))->exists(), 403);
            }
            $proposal = Operation::firstOrCreate(['uuid' => $uuid], ['kind' => self::KIND, 'subject_id' => $member->id, 'status' => 'requested', 'payload' => $data]);
            abort_unless($proposal->kind === self::KIND && $proposal->subject_id == $member->id && $proposal->payload == $data, 409);
        });

        return redirect()->route('marketplace.public.organizer.setup')->withFragment('requests')->with('status', 'Date proposal received. The marketplace team will review it.');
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
        $market = empty($fields['market_id']) ? new Market(['status' => 'draft', 'kind' => 'market'])
            : Market::with('pickupLocation')->whereNull('superseded_by_market_id')->findOrFail($fields['market_id']);
        $market->fill(collect($fields)->only(['name', 'address', 'timezone', 'starts_at', 'ends_at'])->all());

        return view('marketplace.organizer-date-review', ['proposal' => $proposal, 'editingMarket' => $market]);
    }

    public function decline(Request $request, int $id)
    {
        $changed = Operation::where('kind', self::KIND)->whereKey($id)->where('status', 'requested')
            ->update(['status' => 'declined', 'actor_user_id' => $request->user()->id]);
        abort_unless($changed, 409, 'This proposal has already been reviewed.');

        return redirect()->route('marketplace.operator.markets.date-requests')->with('status', 'Date proposal declined.');
    }
}
