@extends('marketplace.management-layout',['consoleRole'=>'operator','consoleTitle'=>'Shipping labels','consoleTab'=>'labels','consoleBase'=>'/marketplace/operations','consoleContext'=>'Markets & Makers'])
@section('title','Shipping labels')
@push('head')
<style>
details[name="fedex-review"]>summary {list-style:none;text-decoration:underline;text-underline-offset:3px;cursor:pointer}
details[name="fedex-review"]>summary::-webkit-details-marker {display:none}
</style>
@endpush
@section('content')
<div class="heading-row"><h1>Shipping labels</h1><a class="text-link" href="{{ route('marketplace.operator.labels',['holds'=>1]) }}">Review {{ $pending['unresolved'] }} pending</a> <a class="text-link" href="{{ route('marketplace.operator.labels') }}">All shipments</a></div>
@if($negative->isNotEmpty())
<section class="panel">
    <h2>Labels paused</h2>
    <p>These live balances carry forward until future earnings or verified credits cover them.</p>
    @foreach($negative as $row)<p>{{ $names[$row->maker_id] ?? $row->maker_id }} &middot; &minus;&#36;{{ number_format(abs($row->balance)/100,2) }}</p>@endforeach
</section>
@endif
@forelse($ops as $op)
    @php
        $line = $lines[$op->subject_id];
        $url = route('marketplace.operator.labels.review',$op->uuid);
    @endphp
    <section class="panel">
        <h2>{{ $line->maker->name }} &middot; {{ $line->order->number }} @if($line->order->test_mode) &middot; TEST @endif</h2>
        <p>{{ $op->payload['shipment'] }} &middot; {{ str_replace('_',' ',$op->status) }}</p>
        @if($op->status==='review')
            <p role="status">The postage amounts disagree. Check the original shipment and invoice with EasyPost. Do not retry the purchase.</p>
        @endif
        @if($op->result)
            <p>{{ $op->result['tracking'] }} &middot; &#36;{{ number_format($op->result['cents']/100,2) }} &middot; {{ str_replace('_',' ',$op->result['status']) }}</p>
        @endif
        @unless(in_array($op->status,['unused','voided'],true))
            <form method="post" action="{{ $url }}">@csrf<button class="button secondary" name="action" value="refresh">Refresh status</button></form>
        @endunless
        @if(in_array($op->status,['sending','void_pending'],true) && $op->updated_at->lt(now()->subMinutes(15)))
            <details name="fedex-review"><summary>Resolve a missing provider request</summary>
                <form method="post" action="{{ $url }}">@csrf
                    <label>Carrier support reference and findings<input name="evidence" required minlength="10" maxlength="240"></label>
                    <label><input type="checkbox" name="confirm" value="1" required> The provider confirmed this request did not go through.</label>
                    <button class="button secondary" name="action" value="resolve">{{ $op->status === 'sending' ? 'Retire purchase request' : 'Restore active label' }}</button>
                </form>
            </details>
        @endif
        @foreach($adjustments->where('subject_id',$op->id) as $entry)
            <p>{{ $entry->payload['reference'] }} &middot; &#36;{{ number_format($entry->payload['delta']/100,2) }} &middot; {{ $entry->payload['evidence'] }}</p>
        @endforeach
        @if($op->result)
            <details name="fedex-review"><summary>Review adjustment</summary>
                <p>Only record a separate invoice adjustment. Label purchases and confirmed voids are recorded automatically.</p>
                <form action="{{ $url }}" method="post">@csrf
                    <label>Carrier transaction ID<input name="reference" required maxlength="100" minlength="5"></label>
                    <label>Invoice reference and reason<input name="evidence" required minlength="10" maxlength="240"></label>
                    <label>Maker balance<select name="direction" required><option value="">Choose</option><option value="charge">Deduct additional postage</option><option value="credit">Credit a reversal</option></select></label>
                    <label>Confirmed USD amount<input name="amount" required inputmode="decimal" placeholder="0.00" pattern="[0-9]+\.[0-9]{2}"></label>
                    <label><input type="checkbox" name="confirm" required value="1"> I matched the provider invoice to this shipment and verified the amount.</label>
                    <button class="button" name="action" value="adjust">Post adjustment</button>
                </form>
            </details>
        @endif
    </section>
@empty
<p>No shipments in this view.</p>
@endforelse
{{ $ops->links() }}
@endsection
