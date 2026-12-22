<?php

namespace App\Http\Controllers\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Operation;
use App\Services\Marketplace\MakerQuality;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceNotifications;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class MakerQualityController
{
    public function __construct(private MarketplaceAccess $access, private MakerQuality $quality) {}

    private function owner(Request $request, int $id): Maker
    {
        abort_unless(config('marketplace.top_maker_preview'), 404);
        abort_if($request->attributes->has('studio_maker'), 403);
        $maker = $this->access->maker($request, $id);
        abort_unless($maker->status === 'approved', 403);

        return $maker;
    }

    public function show(Request $request, int $id)
    {
        $maker = $this->owner($request, $id);
        $actor = $this->access->identity($request);
        $selection = $request->validate(['order' => ['nullable', 'integer', 'min:1'], 'review' => ['nullable', 'integer', 'min:1']]);
        $reviews = Operation::where('kind', MakerQuality::APPEAL)->where('subject_id', $id);
        $latest = (clone $reviews)->latest('id')->first();
        $appeal = isset($selection['review']) ? $reviews->findOrFail($selection['review']) : $latest;
        $mine = $appeal && $appeal->payload['owner'] === $actor->id;
        if (isset($selection['review'])) {
            abort_unless($mine, 404);
        }
        $order = isset($selection['order']) ? $this->quality->timingRecords($maker, orderId: (int) $selection['order'])->first() : null;
        $score = $this->quality->snapshot($maker);
        if (isset($selection['review']) && $appeal->status === 'answered' && ! $request->isMethod('HEAD') && ! $request->prefetch()) {
            app(MarketplaceNotifications::class)->readMakerQuality($actor, $id, $appeal->id);
        }

        return response()->view('marketplace.quality', [
            'maker' => $maker, 'score' => $score,
            'pending' => $latest?->status === 'pending', 'appeal' => $mine ? $appeal : null, 'order' => $order,
            'missingOrder' => isset($selection['order']) && ! $order,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function timing(Request $request, int $id, ?int $orderId = null)
    {
        $maker = $this->owner($request, $id);
        $data = $request->validate(['number' => ['nullable', 'string', 'max:100']]);
        $number = trim($data['number'] ?? '');
        $records = $this->quality->timingRecords($maker, $number === '' || $orderId ? null : $number, $orderId);
        $order = $orderId ? $records->first() : null;
        abort_if($orderId && ! $order, 404);

        return response()->view('marketplace.quality-orders', compact('maker', 'records', 'order', 'number'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function appeal(Request $request, int $id)
    {
        $maker = $this->owner($request, $id);
        $actor = $this->access->identity($request);
        $data = $request->validate([
            'request_key' => ['required', 'uuid'],
            'reason' => ['required', Rule::in(array_keys(MakerQuality::REASONS))],
            'note' => ['required', 'string', 'max:800'],
            'order_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $order = isset($data['order_id']) ? $this->quality->timingRecords($maker, orderId: (int) $data['order_id'])->first() : null;
        if (isset($data['order_id']) && ! $order) {
            throw ValidationException::withMessages(['order_id' => 'This order is no longer eligible. You can still request a general review.']);
        }
        $score = $this->quality->snapshot($maker);
        DB::transaction(function () use ($id, $actor, $data, $score, $order) {
            Maker::whereKey($id)->where('status', 'approved')->lockForUpdate()->firstOrFail();
            if (Operation::where('uuid', $data['request_key'])->exists()
                || Operation::where('kind', MakerQuality::APPEAL)->where('subject_id', $id)->where('status', 'pending')->exists()) {
                return;
            }
            $appeal = Operation::create([
                'kind' => MakerQuality::APPEAL, 'subject_id' => $id, 'status' => 'pending', 'uuid' => $data['request_key'],
                'payload' => ['owner' => $actor->id, 'reason' => $data['reason'], 'note' => $data['note'], 'score' => $score,
                    ...($order ? ['timing_order' => $order] : [])],
            ]);
            Audit::create(['action' => 'maker.quality.requested', 'subject_id' => $appeal->id, 'details' => ['maker' => $id]]);
        }, 3);

        return to_route('marketplace.public.maker.quality', $id);
    }

    private function operator(Request $request): void
    {
        abort_unless(config('marketplace.top_maker_preview'), 404);
        abort_unless($this->access->operator($request->user()), 403);
    }

    public function index(Request $request)
    {
        $this->operator($request);
        $appeals = Operation::where('kind', MakerQuality::APPEAL)->where('status', 'pending')->oldest('id')->simplePaginate(10);
        $makers = Maker::whereIn('id', $appeals->pluck('subject_id'))->get()->keyBy('id');

        return response()->view('marketplace.community.quality', compact('appeals', 'makers'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function answer(Request $request, int $appeal)
    {
        $this->operator($request);
        $data = $request->validate(['answer' => ['required', 'string', 'max:800']]);
        DB::transaction(function () use ($request, $appeal, $data) {
            $record = Operation::where('kind', MakerQuality::APPEAL)->lockForUpdate()->findOrFail($appeal);
            if ($record->status !== 'pending') {
                return;
            }
            $record->update(['status' => 'answered', 'result' => ['answer' => $data['answer'], 'reviewer' => $request->user()->id]]);
            Audit::create(['action' => 'maker.quality.answered', 'subject_id' => $appeal, 'details' => ['reviewer' => $request->user()->id]]);
            app(MarketplaceNotifications::class)->makerQualityAnswered($record->payload['owner'], $record->subject_id, $record->id);
        }, 3);

        return to_route('marketplace.operator.quality')->with('status', 'Review closed. The reply is saved in Top Maker.');
    }
}
