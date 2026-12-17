@extends('marketplace.management-layout', ['consoleRole'=>'operator','consoleContext'=>'Channel commissions','consoleTitle'=>'Shopify commissions','consoleBase'=>'/marketplace/operations'])
@section('title', 'Shopify channel commissions')
@push('head')
<style>
    .channel-book{max-width:66rem;margin:auto;overflow-wrap:anywhere;font-variant-numeric:tabular-nums}
    .channel-book .channel-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:.55rem}
    .channel-book .channel-stats>*{padding:.65rem .8rem;background:#f1f5ef;border-radius:10px;font-size:.8rem}
    .channel-book .channel-stats strong{display:block;font-size:1.12rem}
    .channel-book .panel{margin:10px 0;padding:14px 16px}
    .channel-book .heading-row{gap:8px;flex-wrap:wrap}
    .channel-book .panel h2{font-size:1.15rem;margin:0}
    .channel-book p{margin:.45rem 0;line-height:1.45;font-size:.87rem}
    .channel-book details{padding:.75rem 0 0;margin:.65rem 0}
    .channel-book .stack{margin-top:12px;gap:10px}
    .channel-book .inline-actions{gap:.6rem;align-items:end}
    .channel-book .inline-actions label{flex:1;min-width:8rem}
    .channel-book .channel-stats .alert{background:#fcf0dd;color:#743a14}
    .channel-book a{text-decoration:underline;text-underline-offset:3px}
    @media(max-width:680px){.channel-book .channel-stats{grid-template-columns:repeat(2,minmax(0,1fr))}}
</style>
@endpush
@section('content')
@php
    $money = \App\Services\Marketplace\MarketCloseout::money(...);
    $link = fn ($state) => route('marketplace.operator.channel-commissions', array_filter(['state' => $state, 'maker' => $filters['maker'] ?? null]));
@endphp
<section class="channel-book">
    <div class="heading-row">
        <h1>Shopify commissions</h1>
        <form method="get" class="inline-actions">
            @if(!empty($filters['maker']))<input type="hidden" name="maker" value="{{ $filters['maker'] }}">@endif
            <label><span class="sr-only">Receipts</span><select name="state"><option value="">All receipts</option>
                @foreach(\App\Services\Marketplace\ShopifyCommissionReport::FILTERS as $state=>$label)
                    <option value="{{ $state }}" @selected(($filters['state'] ?? '') === $state)>{{ $label }}</option>
                @endforeach
            </select></label><button class="button compact">Filter</button>
        </form>
    </div>
    <p>{{ $receipts->total() }} receipts · <a href="{{ $link('action') }}">{{ $totals['action'] }} need attention</a>
        @if(array_filter($filters)) · <a href="{{ route('marketplace.operator.channel-commissions') }}">Clear filters</a>@endif
    </p>
    <div class="channel-stats">
        <span>Agreed fees<strong>{{ $money($totals['expected']) }}</strong></span>
        <span>Partner payouts<strong>{{ $money($totals['collected']) }}</strong></span>
        <span>Outstanding<strong>{{ $money($totals['due']) }}</strong></span>
        <span @class(['alert'=>$totals['over']])>Overpaid<strong>{{ $money($totals['over']) }}</strong></span>
    </div>
    <p>Usage submitted {{ $money($totals['submitted']) }} · Invoiced {{ $money($totals['billed']) }}</p>
    <p>Still needed · <a href="{{ $link('billing') }}">Usage {{ $money($totals['usage_gap']) }}</a> ·
        <a href="{{ $link('invoice') }}">Invoices {{ $money($totals['invoice_gap']) }}</a> ·
        <a href="{{ $link('payout') }}">Payouts {{ $money($totals['payout_gap']) }}</a></p>
    <p>Credits recorded · Usage {{ $money($totals['reversed']) }} · Invoices {{ $money($totals['billed_credits']) }} · Payouts {{ $money($totals['collected_credits']) }}</p>
    @if($totals['test'] || $totals['review'])
        <p>Excluded from totals · {{ $totals['test'] }} tests · {{ $totals['review'] }} under review</p>
    @endif
    <details>
        <summary>Check a $100 sale and refund</summary>
        <p>Example at current rates. Each order keeps the terms its maker accepted.</p>
        @foreach($examples as $example)
            <p><b>{{ $example['label'] }} · {{ $example['rate'] }}</b> · {{ $money($example['fee']) }} on $100 of merchandise.
                A $40 refund credits {{ $money($example['credit']) }}. Refunding the last $60 credits {{ $money($example['remaining']) }}.</p>
        @endforeach
        <p>Match the fee to submitted usage, then enter the invoice line and Partner payout separately. After a refund, check the usage reversal and enter each confirmed credit as a negative amount. A full reversal should leave all three balances at zero.</p>
        <p><a href="{{ $link('proof') }}">Find $100 orders</a> · <a href="{{ $link('credit') }}">Review outstanding credits</a></p>
    </details>
    @forelse($receipts as $row)
        @php
            $r = $row['result'];
            $amounts = $row['amounts'];
            $flags = $row['flags'];
        @endphp
        <article class="panel" id="receipt-{{ $row['id'] }}">
            <div class="heading-row">
                <h2><a href="{{ route('marketplace.operator.channel-commissions', ['maker'=>$row['maker']]) }}">{{ $makers[$row['maker']] ?? 'Maker #'.$row['maker'] }}</a> · {{ $r['number'] ?? 'Receipt #'.$row['id'] }}</h2>
                <span @class(['badge', 'warning'=>in_array('action',$flags), 'good'=>in_array('matched',$flags)])>{{ $row['status'] }}</span>
            </div>
            <p>Merchandise {{ isset($r['merchandise_cents']) ? $money($r['merchandise_cents']) : 'pending' }}
                @if(isset($r['commission_bps'])) · {{ rtrim(rtrim(number_format($r['commission_bps']/100,2),'0'),'.') }}% @endif
                @if($r['unit_fee'] ?? 0) + {{ $money($r['unit_fee']) }} per unit @endif
                @if(isset($r['fee_cents'])) · <b>Agreed fee {{ $money($r['fee_cents']) }}</b>@endif
            </p>
            @if($amounts)
                <p>Submitted {{ $money($amounts['submitted']) }} · Invoiced {{ $money($amounts['billed']) }} · Received {{ $money($amounts['collected']) }}</p>
                @if(in_array('missing',$flags))<p>Check the shop’s billing approval and order link before matching an invoice.</p>@endif
                @if(in_array('correction',$flags))<p>Confirm the original billing cycle and Partner credit before recording a reversal.</p>@endif
                @if(isset($row['pending']))<p>Awaiting usage confirmation · {{ $money($row['pending']) }}</p>@endif
                @if(isset($row['held']))<p>{{ $row['held'] > 0 ? 'Held usage' : 'Held correction' }} · {{ $money($row['held']) }}</p>@endif
                @if($amounts['due'])<p><b>{{ $money($amounts['due']) }} outstanding</b>
                    @foreach(['usage_gap'=>'usage','invoice_gap'=>'invoice','payout_gap'=>'payout'] as $key=>$step)
                        @if($amounts[$key]) · {{ $money($amounts[$key]) }} awaiting {{ $step }}@endif
                    @endforeach
                </p>@endif
                @if($row['credits'])
                    <p><b>Excess to check</b>@foreach($row['credits'] as $label=>$credit) · {{ $label }} {{ $money($credit) }}@endforeach</p>
                @endif
            @endif
            @if($row['records'] || $row['terms'] || ($amounts && ($amounts['submitted'] || $amounts['billed'] || $amounts['collected'] || $amounts['reversed'])))
                <details><summary>Partner evidence · {{ count($row['records']) }} entries</summary>
                    @if($row['terms'])<p>Accepted terms · {{ $row['terms'] }}</p>@endif
                    @if($amounts && $amounts['reversed'])<p>Usage reversed · {{ $money($amounts['reversed']) }}</p>@endif
                    @foreach($row['records'] as $record)
                        <p>{{ $record->created_at->toDateString() }} · {{ $record->status === 'billed' ? 'Invoice' : 'Partner payout' }} · {{ $money($record->payload['delta']) }} · {{ $record->payload['reference'] }}</p>
                    @endforeach
                    @if($amounts && ($amounts['submitted'] || $amounts['billed'] || $amounts['collected']))
                        <form class="stack" method="post" action="{{ route('marketplace.operator.commission.match',$row['id']) }}">@csrf
                            <input type="hidden" name="fingerprint" value="{{ $row['fingerprint'] }}">
                            <div class="inline-actions">
                                <label>Statement<select name="stage"><option value="billed">Invoice</option><option value="collected" @selected((!$amounts['invoice_gap'] && $amounts['payout_gap']) || (!isset($row['credits']['Invoice']) && $amounts['over']))>Partner payout</option></select></label>
                                <label>Unique statement line<input name="reference" minlength="5" maxlength="120" required></label>
                                <label>USD · negative for credits<input name="amount" type="number" step=".01" required></label>
                            </div>
                            <label class="check"><input type="checkbox" name="verified" value="1" required> I matched this statement line to this order. Recording it moves no money.</label>
                            <button class="button compact">Record evidence</button>
                        </form>
                    @endif
                </details>
            @endif
        </article>
    @empty<p>No matching receipts.</p>@endforelse
    {{ $receipts->links('marketplace.partials.pagination') }}
</section>
@endsection
