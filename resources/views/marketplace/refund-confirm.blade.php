@extends('marketplace.layout')
@section('title', 'Review refund')
@section('content')
<div class="page-shell narrow">
    <span class="eyebrow">Original payment provider</span>
    <h1>{{ $preview['quantity'] === 0 ? 'Refund shipping only' : 'Review this refund' }}</h1>
    <section class="panel">
        <h2>{{ $line->order->number }}{{ $line->order->test_mode ? ' · TEST' : '' }}</h2>
        @if($preview['quantity'] === 0)
            <p>Shipping ${{ number_format($preview['shipping_cents']/100, 2) }} · Tax ${{ number_format($preview['shipping_tax_cents']/100, 2) }}</p>
            <p class="fine-print">Items, stock and carrier labels stay unchanged. Allocate the shipping cost after confirmation.</p>
        @else
            <p>{{ $preview['quantity'] }} × {{ $line->title }} · ${{ number_format($preview['shipping_cents']/100, 2) }} shipping</p>
            <p class="fine-print">The total includes applicable discounts and tax adjustments.</p>
        @endif
        <form method="post" action="{{ route('marketplace.operator.refund', $line->id) }}" class="stack">
            @csrf
            @if($returnCase)
                <input type="hidden" name="return_id" value="{{ $returnCase->id }}">
            @endif
            <input type="hidden" name="quantity" value="{{ $preview['quantity'] }}">
            <input type="hidden" name="shipping_cents" value="{{ $preview['shipping_cents'] }}">
            @if($preview['quantity'] === 0)
                <input type="hidden" name="remaining_shipping_cents" value="{{ $preview['remaining_shipping_cents'] }}">
            @endif
            <input type="hidden" name="expected_cents" value="{{ $preview['amount_cents'] }}">
            <input type="hidden" name="uuid" value="{{ $returnCase?->refundKey() ?? \Illuminate\Support\Str::uuid() }}">
            <label class="check"><input type="checkbox" name="confirm" value="1" required>I approve this refund to the original payment method.</label>
            <button class="button">Issue ${{ number_format($preview['amount_cents']/100, 2) }} refund</button>
            <a href="/marketplace/operations?tab=orders">Cancel</a>
        </form>
    </section>
</div>
@endsection
