@extends('marketplace.layout')
@section('title', 'Returns received by makers')
@section('content')
<div class="page-shell narrow stack">
    <a class="back-link" href="{{ route('marketplace.operator.index', ['tab' => 'orders']) }}">← Customer orders</a>
    <h1>Returns received by makers</h1>
    @forelse($cases as $case)
        <section class="panel stack">
            <h2>{{ $case->line->title }}</h2>
            <p>{{ $case->line->maker->name }} · Order {{ $case->line->order->number }} @if($case->line->order->test_mode) · Test order @endif</p>
            <p>{{ $case->quantity }} {{ Str::plural('item', $case->quantity) }} · {{ $case->label() }}</p>
            @if(! $case->refundConfirmed())
                <form class="stack" method="post" action="{{ route('marketplace.operator.refund.preview', $case->order_line_id) }}">
                    @csrf
                    <input type="hidden" name="return_id" value="{{ $case->id }}">
                    <input type="hidden" name="quantity" value="{{ $case->quantity }}">
                    <label>Shipping to refund ($)<input type="number" min="0" step=".01" name="shipping_amount" value="0.00" required></label>
                    <button class="button compact">Review original payment refund</button>
                </form>
            @endif
        </section>
    @empty
        <p>Items marked received by their maker will appear here for payment review.</p>
    @endforelse
    {{ $cases->links() }}
</div>
@endsection
