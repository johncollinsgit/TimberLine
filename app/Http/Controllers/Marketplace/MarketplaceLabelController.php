<?php

namespace App\Http\Controllers\Marketplace;

use App\Models\Marketplace\LedgerEntry;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceCarrier;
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
        $shippingCredit = $lines->sum('shipping_credit_cents') + LedgerEntry::where('maker_id', $id)
            ->whereIn('order_line_id', $lines->pluck('id'))->where('kind', 'shipping_refund')->sum('amount_cents');
        $history = Operation::where('kind', MarketplaceLabels::KIND)->whereIn('subject_id', $lines->pluck('id'))->get();
        $adjustments = Operation::where('kind', 'fedex_adjustment')->whereIn('subject_id', $history->pluck('id'))->get();
        $blocked = ! $order->test_mode && $this->labels->blocked($id);
        $matches = $this->labels->contentsMatch($lines, $boxes);
        $cleared = $this->labels->cleared($order);
        $carrier = MarketplaceCarrier::forBox($boxes->first());
        $eligible = $maker->status === 'approved' && ! $blocked && $cleared
            && ! $lines->contains(fn ($line) => $line->fulfilled_at)
            && $boxes->every(fn ($box) => $this->labels->readyForLabel($order, $box))
            && ! $boxes->contains(fn ($box) => in_array($box['operation']?->status, MarketplaceLabels::HOLDS, true));

        $buy = $eligible && $matches;
        $labelsReady = $matches && $boxes->every(fn ($box) => $box['operation']?->status === 'purchased');
        $handoffIssue = $labelsReady ? $this->labels->handoffIssue($order, $lines) : null;
        $repack = ! $matches && $eligible && ! $this->labels->active($lines->first())
            && $lines->contains(fn ($line) => $line->refunded_quantity > 0)
            && $lines->contains(fn ($line) => $line->quantity > $line->refunded_quantity)
            ? $this->labels->repackVersion($lines, $boxes) : null;

        return response()->view('marketplace.labels', compact('maker', 'order', 'boxes', 'lines', 'adjustments', 'blocked', 'buy', 'history', 'matches', 'repack', 'shippingCredit', 'labelsReady', 'handoffIssue', 'cleared', 'carrier'))->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, int $id, int $order): RedirectResponse
    {
        [, $order,$boxes] = $this->context($request, $id, $order);
        $identity = $this->access->identity($request)->id;
        $input = $request->validate([
            'handoff' => 'nullable|string|size:64', 'quote' => 'nullable|uuid', 'action' => 'required|in:buy,void,refresh,ship,replace,repack',
            'version' => 'required_if:action,repack|string|size:64', 'index' => 'required_unless:action,ship,repack|integer|min:0',
            'parcel' => 'nullable|uuid', 'accepted' => 'required_if:action,buy|integer|min:1', 'confirm' => 'required_if:action,void,ship|accepted_if:action,void,ship',
        ]);
        if ($input['action'] === 'repack') {
            $this->labels->repack($order, $id, $identity, $input['version']);
        } elseif ($input['action'] === 'ship') {
            $this->labels->dispatch($order, $id, $identity, $input['handoff'] ?? null);
        } else {
            $box = $boxes->get($input['index']);
            abort_unless($box && (in_array($input['action'], ['buy', 'replace'], true) || $box['operation']), 404);
            abort_unless($box['quote']?->uuid === ($input['quote'] ?? null), 409, 'This shipment changed. Review the current label.');
            if ($input['action'] === 'buy') {
                abort_unless($box['uuid'] === ($input['parcel'] ?? null), 409, 'Review the current box before buying a label.');
            }
            match ($input['action']) {
                'buy' => $this->labels->buy($order, $id, $input['index'], $input['accepted'], $identity, $input['quote'] ?? null, $input['parcel']),
                'replace' => $this->labels->replace($order, $id, $input['index'], $identity),
                'void' => $this->labels->requestVoid($box['operation'], $identity),
                'refresh' => $this->labels->refresh($box['operation']),
            };
        }

        $redirect = redirect()->route('marketplace.public.maker.labels', [$id, $order->id]);

        return $input['action'] === 'ship' ? $redirect->with('status', $order->test_mode ? 'Test handoff complete.' : 'Your customer can now track each box in Orders.') : $redirect;
    }

    public function slip(Request $request, int $id, int $order, int $index): Response
    {
        [$maker,$order,$boxes] = $this->context($request, $id, $order);
        $box = $boxes->get($index);
        abort_unless($box, 404);
        abort_unless($this->labels->cleared($order), 409, 'Review this shipment before packing.');
        $lines = $order->lines()->where('maker_id', $id)->get()->keyBy('listing_id');
        abort_unless($this->labels->contentsMatch($lines, $boxes), 409, 'Repack the remaining items before printing.');
        $items = [];
        foreach ($box['items'] as $listingId => $quantity) {
            $line = $lines->get($listingId);
            abort_unless($line && $quantity > 0 && $quantity <= $line->quantity - $line->refunded_quantity, 409, 'Reconcile changed items before packing.');
            $items[] = ['name' => $line->title, 'quantity' => $quantity];
        }
        abort_unless($items, 409);

        // Only expose the printable fields for this maker and parcel to the template.
        return response()->view('marketplace.packing-slip', [
            'makerName' => $maker->name, 'number' => $order->number, 'test' => $order->test_mode,
            'destination' => \Illuminate\Support\Arr::only($order->checkout->snapshot['carrier']['destination'], ['name', 'street1', 'street2', 'city', 'state', 'zip', 'country']),
            'items' => $items, 'boxNumber' => $boxes->keys()->search($index, true) + 1, 'count' => $boxes->count(),
        ])->withHeaders(['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer', 'X-Robots-Tag' => 'noindex, nofollow']);
    }

    public function print(Request $request, int $id, int $order, int $index): Response
    {
        [, $order, $boxes] = $this->context($request, $id, $order);
        abort_unless($this->labels->contentsMatch($order->lines()->where('maker_id', $id)->get(), $boxes), 409, 'Review the changed order before printing.');
        $op = $boxes->get($index)['operation'] ?? null;
        abort_unless($op, 404);
        $carrier = MarketplaceCarrier::forBox($boxes->get($index))->value;

        return response($this->labels->document($op), 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$carrier.'-'.$order->id.'-'.($index + 1).'.pdf"',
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
                (int) str_replace('.', '', $data['amount']) * ($data['direction'] === 'charge' ? -1 : 1)),
        };

        return back()->with('status', 'Shipment review recorded.');
    }
}
