@extends('marketplace.management-layout', ['consoleRole'=>'maker', 'consoleContext'=>$maker->name, 'consoleBase'=>'/maker/'.$maker->id, 'consoleTitle'=>$carrier->value.' shipping', 'consoleTab'=>'orders'])
@section('title',$carrier->value.' shipping')
@push('head')
<style>
.mm-main:has(.fedex-desk) {max-width:1080px}
.fedex-desk {display:grid;gap:14px;grid-template-columns:repeat(auto-fit,minmax(min(100%,340px),1fr));align-items:start}
.fedex-desk .panel {padding:18px;margin:0;border-radius:12px;overflow-wrap:anywhere}
.fedex-desk .bar,.fedex-desk .box-title {display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:4px 12px}
.fedex-desk .wide {grid-column:1/-1}
.fedex-desk h2,.fedex-desk .panel>h2 {margin:0}
.fedex-desk p {margin:4px 0;line-height:1.5}
.fedex-desk .bar strong {font-size:13px}
.fedex-desk .bar .orders-link {width:auto;margin:0}
.fedex-desk .shipping-issue {display:grid;width:100%;gap:4px}
.fedex-desk .shipping-issue .button {width:max-content;max-width:100%;margin-top:4px}
.fedex-desk .stamp {display:inline-block;font-size:12px;color:#795527;background:#fcf0d4;padding:5px 10px;border-radius:6px}
.fedex-desk .summary {display:flex;gap:10px 28px;flex-wrap:wrap;align-items:center;justify-content:space-between}
.fedex-desk .summary p {margin:0}
.fedex-desk .route {font-size:13px;color:#52675b;line-height:1.4}
.fedex-desk .panel.focus-box {border:1px solid #8aa993;box-shadow:0 3px 10px #3255410b}
.fedex-desk .slip {min-height:44px;display:inline-flex;align-items:center}
.fedex-desk .hold {color:#75480e;background:#fff6e5;border-radius:8px;padding:8px 12px;font-size:14px}
.fedex-desk .summary h2,.fedex-desk .box-title h2 {font-size:18px;line-height:1.23}
.fedex-desk .box-title span {white-space:nowrap}
.fedex-desk .box-items {margin:0 0 8px}
.fedex-desk .box-items li {display:flex;align-items:center;gap:8px}
.fedex-desk .box-items li+li {margin-top:6px}
.fedex-desk .box-items img {width:34px;height:34px;object-fit:cover;border-radius:6px}
.fedex-desk .box-items b {margin-left:auto;font-variant-numeric:tabular-nums}
@media(min-width:800px){
    .fedex-desk.single .summary {grid-column:auto;align-items:stretch;align-self:stretch;flex-direction:column;gap:14px}
    .fedex-desk.single .stamp {align-self:flex-start}
}
.fedex-desk .balance {display:grid;gap:5px}
.fedex-desk .balance strong {font-size:13px}
.fedex-desk progress {accent-color:#276543;width:100%;height:7px}
.fedex-desk .muted {color:#53675c;font-size:12px}
.fedex-desk .box-title span {font-size:11px;color:#275439;background:#e8f1e9;padding:4px 9px;border-radius:6px;font-weight:600}
.fedex-desk .box-title .waiting {color:#75480e;background:#fcf0d4}
.fedex-desk ul {padding:8px 0;margin:8px 0;border-top:1px solid #e5ebe5;border-bottom:1px solid #e5ebe5;list-style:none;font-size:14px}
.fedex-desk .button {display:flex;justify-content:center;align-items:center;gap:8px;min-height:44px;width:100%;margin:10px 0 0;font-size:14px}
.fedex-desk .tools {display:flex;justify-content:space-between;align-items:center;border-top:1px solid #e5ebe5;margin-top:10px;gap:4px 16px;flex-wrap:wrap}
.fedex-desk .tools details {border:none;padding:0;margin:0}
.fedex-desk .tools details[open] {flex-basis:100%}
.fedex-desk summary {list-style:none;text-decoration:underline;text-underline-offset:3px}
.fedex-desk summary::-webkit-details-marker {display:none}
.fedex-desk .button.secondary {background:white;border:1px solid #c5d4c8;color:#1b412f}
.fedex-desk summary,.fedex-desk .refresh {cursor:pointer;font-size:13px;min-height:44px;line-height:44px}
.fedex-desk .refresh {border:0;padding:0;background:none;color:#1a523a;font-weight:600}
.fedex-desk .text-link {display:inline-flex;align-items:center;font-size:13px;min-height:44px}
.fedex-desk .check {display:flex;align-items:center;gap:8px;margin:8px 0;min-height:44px}
@media(max-width:650px){
    .mm-main:has(.fedex-desk) {padding:10px 12px 28px}
    .fedex-desk {gap:10px}
    .fedex-desk .panel {padding:14px}
    .fedex-desk .panel:has(.tools) {padding-bottom:4px}
    .fedex-desk .balance {width:100%}
}
</style>
@endpush
@section('content')
@php
    $update = route('marketplace.public.maker.labels.update',[$maker->id,$order->id]);
    $destination = $order->checkout->snapshot['carrier']['destination'];
    $next = $buy ? $boxes->filter(fn ($box) => ! $box['operation'] || in_array($box['operation']->status, ['voided', 'unused'], true))->keys()->first() : null;
    $count = $boxes->filter(fn ($box) => in_array($box['operation']?->status,['purchased','shipped','delivered'],true))->count();
@endphp
<div @class(['fedex-desk','single'=>$boxes->count()===1 && $matches])>
<div class="bar wide">
    <a class="button secondary orders-link" href="/maker/{{ $maker->id }}?tab=orders">Back to orders</a>
    <strong>{{ $order->number }}</strong>
</div>
<section class="panel summary wide">
    <div>
        <h2>Ship to {{ $destination['name'] }}</h2>
        <p>{{ implode(', ',array_filter([$destination['street1'],$destination['street2'] ?? null,$destination['city']])) }}, {{ $destination['state'] }} {{ $destination['zip'] }}</p>
    </div>
    <div class="balance">
        <strong>@if($matches && $boxes->count() > 1){{ $count }} of {{ $boxes->count() }} labels ready &middot; @endif &#36;{{ number_format($shippingCredit/100,2) }} shipping credit</strong>
        @if($matches && $boxes->count() > 1)<progress value="{{ $count }}" max="{{ $boxes->count() }}" aria-label="Labels ready"></progress>@endif
    </div>
    @if($order->test_mode)
        <span class="stamp">Test only. Do not ship.</span>
    @endif
    @if($handoffIssue || $blocked)
        <div class="shipping-issue" role="status">
            <strong>{{ $handoffIssue ? 'Handoff on hold' : 'New labels paused' }}</strong>
            <p>{{ $handoffIssue ?: 'Check shipment reviews and your balance.' }}</p>
            @if($handoffIssue)
                <a class="button secondary" href="{{ route('marketplace.public.help') }}">Contact support</a>
            @else
                <a class="button secondary" href="/maker/{{ $maker->id }}?tab=earnings">Open Finances</a>
            @endif
        </div>
    @elseif(!$order->test_mode && $buy && $boxes->contains(fn ($box) => ! $box['operation']))
        <p>We deduct postage and any carrier adjustments from your earnings.</p>
    @endif
    @if(!$cleared && !$handoffIssue && !$boxes->contains(fn($b)=>in_array($b['operation']?->status,\App\Services\Marketplace\MarketplaceLabels::HOLDS,true)))
        <p class="hold" role="status">Packing is paused until the final payment and order review are complete.</p>
    @endif
    @foreach($history->where('status','voided') as $retired)
        <p>Voided {{ $retired->result['tracking'] }} &middot; &#36;{{ number_format($retired->result['cents']/100,2) }} credited</p>
    @endforeach
    @foreach($adjustments as $adjustment)
        <p>{{ $adjustment->payload['carrier'] ?? 'FedEx' }} {{ $adjustment->payload['delta'] > 0 ? 'credit' : 'charge' }} &middot; &#36;{{ number_format(abs($adjustment->payload['delta'])/100,2) }} &middot; {{ $adjustment->payload['reference'] }}</p>
    @endforeach
</section>
@if(! $matches && ! $lines->contains(fn ($line) => $line->fulfilled_at))
<section class="panel wide">
    <h2>Order changed</h2>
    @php($remaining = $lines->filter(fn ($line) => $line->quantity > $line->refunded_quantity))
    @if($remaining->isEmpty())
        <p>No items remain to ship. Void any unused labels.</p>
    @else
        <ul>@foreach($remaining as $line)<li>{{ $line->quantity - $line->refunded_quantity }} &times; {{ $line->title }}</li>@endforeach</ul>
        @if($repack)
            <p>Use your saved box sizes for the remaining items. Check the new price before buying a label. Your customer pays nothing extra.</p>
            <form action="{{ $update }}" method="post">@csrf
                <input type="hidden" name="version" value="{{ $repack }}">
                <button class="button" name="action" value="repack">Repack and check {{ $carrier->value }} rates</button>
            </form>
        @else
            <p>Void any unused labels and resolve pending reviews before repacking.</p>
        @endif
    @endif
</section>
@endif
@foreach($boxes as $index => $box)
    @continue(! $matches && ! $box['operation'])
    @php($op = $box['operation'])
    <section @class(['panel','focus-box'=>$index===$next])>
        <div class="box-title"><h2>Box {{ $loop->iteration }} &middot; {{ $carrier->serviceName($box['service']) }}</h2>
            <span @class(['waiting'=>!$matches || in_array($op?->status,\App\Services\Marketplace\MarketplaceLabels::HOLDS,true)])>{{ match($op?->status){'purchased'=> $matches ? 'Label ready' : 'Do not use','void_pending'=>'Void pending','sending'=>'Checking','review'=>'Review required',null=>'Needs label',default=>ucfirst($op->status)} }}</span>
        </div>
        <p class="route">From {{ $box['origin']['city'] }}, {{ $box['origin']['state'] }} {{ $box['origin']['zip'] }}@if($box['return']!==$box['origin']) · Returns to {{ $box['return']['zip'] }}@endif</p>
        <div class="bar">
            <p>{{ $box['parcel']['length'] }} &times; {{ $box['parcel']['width'] }} &times; {{ $box['parcel']['height'] }} in &middot; {{ $box['parcel']['weight'] }} oz</p>
            @if($cleared && $matches)
                <a class="text-link slip" target="_blank" rel="noopener" href="{{ route('marketplace.public.maker.labels.slip',[$maker->id,$order->id,$index]) }}">Packing slip</a>
            @endif
        </div>
        <ul class="box-items">
            @foreach($box['items'] as $listing => $quantity)
                @php($line = $lines->get($listing))
                <li>
                    @if($photo = $order->itemPhoto($line))<img src="{{ $photo }}" alt="" referrerpolicy="no-referrer">@endif
                    <span>{{ $line?->title }}</span><b>× {{ $quantity }}</b>
                </li>
            @endforeach
        </ul>
        @if($buy && (in_array($op?->status, ['voided', 'unused'], true) || (! $op && $box['quote']?->created_at->addMinutes(15)->isPast())))
            <p>{{ match($op?->status) { 'voided' => 'Discard the old label.', 'unused' => 'No postage was purchased.', default => 'The replacement quote expired.' } }} Check today&rsquo;s rate for the same service and box. Your customer pays nothing extra.</p>
            <form action="{{ $update }}" method="post">@csrf
                <input type="hidden" name="index" value="{{ $index }}">
                @if($box['quote'])<input type="hidden" name="quote" value="{{ $box['quote']->uuid }}">@endif
                <button class="button {{ $index === $next ? '' : 'secondary' }}" name="action" value="replace">Get replacement price</button>
            </form>
        @elseif(! $op)
            @if($buy)
                @if($box['quote'])
                    <p>Replacement quote valid for 15 minutes. Your earnings cover any difference.</p>
                @endif
                <form action="{{ $update }}" method="post">@csrf
                    <input type="hidden" name="index" value="{{ $index }}">
                    @if($box['quote'])<input type="hidden" name="quote" value="{{ $box['quote']->uuid }}">@endif
                    <input type="hidden" name="parcel" value="{{ $box['uuid'] }}">
                    <input type="hidden" name="accepted" value="{{ $box['cents'] }}">
                    <button class="button {{ $index === $next ? '' : 'secondary' }}" name="action" value="buy">{{ $order->test_mode ? 'Create test label' : 'Buy '.$carrier->value.' label' }} &middot; &#36;{{ number_format($box['cents']/100,2) }}</button>
                </form>
            @elseif($cleared)
                <p>Label purchase paused. Check your shipping setup.</p>
            @endif
        @else
            @if($op->result)
                <div class="bar">
                    <p>Postage &#36;{{ number_format($op->result['cents']/100,2) }}</p>
                    @if(in_array($op->status,['purchased','shipped','delivered'],true))
                        <a class="text-link" href="{{ \App\Services\Marketplace\MarketplaceLabels::tracking($op->result['tracking'], carrier: $carrier)['url'] }}" rel="noreferrer">Track {{ $op->result['tracking'] }}</a>
                    @endif
                </div>
                @if(!in_array($op->result['status'],['unknown','pre_transit'],true))
                    <p>{{ ucfirst(str_replace('_',' ',$op->result['status'])) }}</p>
                @endif
            @endif
            @if(in_array($op->status,['purchased','shipped','delivered'],true))
                @if($cleared && $matches)
                <a class="button secondary" target="_blank" rel="noopener" href="{{ route('marketplace.public.maker.labels.print',[$maker->id,$order->id,$index]) }}">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M6 8V3h12v5M6 17H3v-7a2 2 0 012-2h14a2 2 0 012 2v7h-3M6 14h12v7H6zM16 11h2"/></svg>
                    Open printable PDF
                </a>
                <p class="muted">Actual size &middot; 4 &times; 6 or letter paper</p>
                @endif
                <div class="tools">
                    @if($op->result['refund'] === 'rejected')
                        <p>The carrier declined the void. Contact support before using this label.</p>
                    @elseif(\App\Services\Marketplace\MarketplaceLabels::canVoid($op))
                        <details><summary>Void label</summary>
                            <form action="{{ $update }}" method="post">@csrf
                                <input type="hidden" name="index" value="{{ $index }}">
                                @if($box['quote'])<input type="hidden" name="quote" value="{{ $box['quote']->uuid }}">@endif
                                <label class="check"><input type="checkbox" name="confirm" value="1" required> This box has not shipped. I will not use the label.</label>
                                <p>Wait for {{ $carrier->value }} confirmation before replacing this label.</p>
                                <button class="button secondary" name="action" value="void">Request void</button>
                            </form>
                        </details>
                    @endif
                    @include('marketplace.partials.refresh-label')
                </div>
            @elseif($op->status === 'review')
                <p role="status" class="hold">Postage amounts disagree. Keep this box on hold and contact support before shipping.</p>
            @elseif($op->status === 'sending')
                <p role="status">Waiting for {{ $carrier->value }}. Refresh to check this label.</p>
            @elseif($op->status === 'void_pending')
                <p role="status">Do not use this label. Your credit will appear when {{ $carrier->value }} confirms the void.</p>
            @elseif($op->status === 'voided')
                <p>Postage credited. Discard this label.</p>
            @else
                <p>No postage was purchased. Ship separately and add tracking in Orders.</p>
            @endif
            @if(in_array($op->status,['sending','void_pending','review'],true))
                @include('marketplace.partials.refresh-label')
            @endif
        @endif
    </section>
@endforeach
@if($labelsReady && !$handoffIssue)
    <form class="panel wide" action="{{ $update }}" method="post">@csrf
        <input type="hidden" name="handoff" value="{{ \App\Services\Marketplace\MarketplaceLabels::handoff($boxes) }}">
        <h2>{{ $carrier->value }} handoff</h2>
        <label class="check"><input type="checkbox" name="confirm" value="1" required> I handed every box to {{ $carrier->value }}.</label>
        <button class="button" name="action" value="ship">Mark shipped</button>
    </form>
@endif
</div>
@endsection
