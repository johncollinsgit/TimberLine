<?php

namespace App\Http\Controllers\Marketplace;

use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceFedEx;
use App\Services\Marketplace\MarketplaceLabels;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class MarketplaceLabelController
{
    public function __construct(private MarketplaceAccess $access, private MarketplaceLabels $labels) {}

    private function context(Request $request, int $id, int $order): array
    {
        abort_if($request->attributes->has('studio_maker'), 403);
        $maker = $this->access->maker($request, $id);
        $order = Order::whereHas('lines', fn ($q) => $q->where('maker_id', $id))->findOrFail($order);

        return [$maker, $order, $this->labels->boxes($order, $id)];
    }

    public function show(Request $request, int $id, int $order): Response
    {
        [$maker,$order,$boxes] = $this->context($request, $id, $order);
        $lines = $order->lines()->where('maker_id', $id)->get()->keyBy('listing_id');
        $adjustments = Operation::where('kind', 'fedex_adjustment')->whereIn('subject_id', $boxes->pluck('operation.id')->filter())->get();
        $blocked = ! $order->test_mode && $this->labels->blocked($id);
        $buy = $maker->status === 'approved' && ! $blocked && ! $order->review_required && ! $lines->contains(fn ($line) => $line->fulfilled_at || $line->refunded_quantity)
            && config('marketplace.fedex.labels') && app(MarketplaceFedEx::class)->configured()
            && ! $boxes->contains(fn ($box) => in_array($box['operation']?->status, ['voided', 'unused'], true));

        return response()->view('marketplace.labels', compact('maker', 'order', 'boxes', 'lines', 'adjustments', 'blocked', 'buy'))->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, int $id, int $order): RedirectResponse
    {
        [, $order,$boxes] = $this->context($request, $id, $order);
        $identity = $this->access->identity($request)->id;
        $input = $request->validate([
            'action' => 'required|in:buy,void,refresh,ship', 'index' => 'required_unless:action,ship|integer|min:0',
            'accepted' => 'required_if:action,buy|integer|min:1', 'confirm' => 'required_if:action,void,ship|accepted_if:action,void,ship',
        ]);
        if ($input['action'] === 'ship') {
            $this->labels->dispatch($order, $id, $identity);
        } else {
            $box = $boxes->get($input['index']);
            abort_unless($box && ($input['action'] === 'buy' || $box['operation']), 404);
            match ($input['action']) {
                'buy' => $this->labels->buy($order, $id, $input['index'], $input['accepted'], $identity),
                'void' => $this->labels->requestVoid($box['operation'], $identity),
                'refresh' => $this->labels->refresh($box['operation']),
            };
        }

        return redirect()->route('marketplace.public.maker.labels', [$id, $order->id])->with('status', 'Shipment updated.');
    }

    public function print(Request $request, int $id, int $order, int $index): Response
    {
        [,,$boxes] = $this->context($request, $id, $order);
        $op = $boxes->get($index)['operation'] ?? null;
        abort_unless($op, 404);

        return response($this->labels->document($op), 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="FedEx-'.$order.'-'.($index + 1).'.pdf"',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'Referrer-Policy' => 'no-referrer',
        ]);
    }

    public function operations(Request $request): Response
    {
        $pending = $this->labels->attention();
        $negative = $this->labels->negativeBalances()->get();
        $ops = Operation::where('kind', MarketplaceLabels::KIND)
            ->when($request->boolean('holds'), fn ($q) => $q->whereIn('status', MarketplaceLabels::HOLDS))
            ->latest('id')->simplePaginate(25)->withQueryString();
        $lines = OrderLine::with(['order', 'maker'])->whereIn('id', $ops->pluck('subject_id'))->get()->keyBy('id');
        $names = Maker::whereIn('id', $negative->pluck('maker_id'))->pluck('name', 'id');
        $adjustments = Operation::where('kind', 'fedex_adjustment')->whereIn('subject_id', $ops->pluck('id'))->get();

        return response()->view('marketplace.label-operations', compact('pending', 'negative', 'ops', 'lines', 'names', 'adjustments'))->header('Cache-Control', 'private, no-store');
    }

    public function review(Request $request, string $uuid): RedirectResponse
    {
        $op = Operation::where('kind', MarketplaceLabels::KIND)->where('uuid', $uuid)->firstOrFail();
        $data = $request->validate([
            'action' => 'required|in:refresh,adjust,resolve',
            'confirm' => 'required_unless:action,refresh|accepted_if:action,adjust,resolve',
            'reference' => 'required_if:action,adjust|string|max:100',
            'evidence' => 'required_unless:action,refresh|string|min:10|max:240',
            'direction' => 'required_if:action,adjust|in:charge,credit',
            'amount' => 'required_if:action,adjust|decimal:2|min:0.01|max:1000',
        ]);
        match ($data['action']) {
            'refresh' => $this->labels->refresh($op),
            'resolve' => $this->labels->resolve($op, $request->user()->id, $data['evidence']),
            'adjust' => $this->labels->adjust($op, $request->user()->id, $data['reference'], $data['evidence'],
                (int) str_replace('.','',$data['amount']) * ($data['direction'] === 'charge' ? -1 : 1)),
        };

        return back()->with('status','Shipment review recorded.');
    }
}
