@extends('marketplace.management-layout', ['consoleRole'=>'maker', 'consoleContext'=>$maker->name, 'consoleBase'=>'/maker/'.$maker->id, 'consoleTitle'=>'FedEx shipping', 'consoleTab'=>'orders'])
@section('title','FedEx shipping')
@section('content')
@php
    $update = route('marketplace.public.maker.labels.update',[$maker->id,$order->id]);
    $destination = $order->checkout->snapshot['carrier']['destination'];
    $ready = $boxes->every(fn ($box) => $box['operation']?->status === 'purchased');
@endphp
<div class="heading-row">
    <a class="text-link" href="/maker/{{ $maker->id }}#orders">&larr; Orders</a>
    <strong>{{ $order->number }} @if($order->test_mode)&middot; Test order @endif</strong>
</div>
<section class="panel">
    <h2>Ship to {{ $destination['name'] }}</h2>
    <p>{{ implode(', ',array_filter(\Illuminate\Support\Arr::only($destination,['street1','street2','city','state','zip']))) }}</p>
    <p>{{ $boxes->count() }} {{ \Illuminate\Support\Str::plural('box',$boxes->count()) }} &middot;
        Shipping credit &#36;{{ number_format($lines->sum('shipping_credit_cents')/100,2) }}</p>
    @if($order->test_mode)
        <div class="notice">Test labels only. Do not use these for shipping.</div>
    @elseif($blocked)
        <div class="notice">New labels are paused. Check your shipment reviews and earnings balance.</div>
    @endif
    @if($buy && $boxes->contains(fn ($box) => ! $box['operation']))
        <p>We deduct each label price from your earnings. FedEx may adjust the price after measuring the package.</p>
    @endif
    @foreach($history->where('status','voided') as $retired)
        <p>Voided {{ $retired->result['tracking'] }} &middot; &#36;{{ number_format($retired->result['cents']/100,2) }} credited</p>
    @endforeach
    @foreach($adjustments as $adjustment)
        <p>FedEx {{ $adjustment->payload['delta'] > 0 ? 'credit' : 'charge' }} &middot; &#36;{{ number_format(abs($adjustment->payload['delta'])/100,2) }} &middot; {{ $adjustment->payload['reference'] }}</p>
    @endforeach
</section>
@foreach($boxes as $index => $box)
    @php($op = $box['operation'])
    <section class="panel">
        <div class="heading-row"><h2>Box {{ $loop->iteration }} &middot; {{ str_replace('_',' ',$box['service']) }}</h2>
            <span class="badge">{{ ucfirst(str_replace('_',' ', $op?->status ?? 'Unlabeled')) }}</span>
        </div>
        <p>{{ $box['parcel']['length'] }} &times; {{ $box['parcel']['width'] }} &times; {{ $box['parcel']['height'] }} in &middot; {{ $box['parcel']['weight'] }} oz</p>
        <ul>@foreach($box['items'] as $listing => $quantity)<li>{{ $quantity }} &times; {{ $lines->get($listing)?->title }}</li>@endforeach</ul>
        @if($buy && ($op?->status === 'voided' || (! $op && $box['quote']?->created_at->addMinutes(15)->isPast())))
            <p>{{ $op ? 'Discard the old label.' : 'The replacement quote expired.' }} Check today&rsquo;s rate for the same service and box. Your customer pays nothing extra.</p>
            <form action="{{ $update }}" method="post">@csrf
                <input type="hidden" name="index" value="{{ $index }}">
                    @if($box['quote'])<input type="hidden" name="quote" value="{{ $box['quote']->uuid }}">@endif
                <button class="button" name="action" value="replace">Get replacement price</button>
            </form>
        @elseif(! $op)
            @if($buy)
                @if($box['quote'])
                    <p>Replacement quote &middot; valid for 15 minutes. The shipping credit stays the same. Your earnings cover any difference.</p>
                @endif
                <form action="{{ $update }}" method="post">@csrf
                    <input type="hidden" name="index" value="{{ $index }}">
                    @if($box['quote'])<input type="hidden" name="quote" value="{{ $box['quote']->uuid }}">@endif
                    <input type="hidden" name="accepted" value="{{ $box['cents'] }}">
                    <button class="button" name="action" value="buy">{{ $order->test_mode ? 'Create test label' : 'Buy FedEx label' }} &middot; &#36;{{ number_format($box['cents']/100,2) }}</button>
                </form>
            @else
                <p>Label purchase unavailable. If you shipped separately, enter tracking from Orders.</p>
            @endif
        @else
            @if($op->result)
                <p>Postage &#36;{{ number_format($op->result['cents']/100,2) }} &middot; {{ str_replace('_',' ',$op->result['status']) }}</p>
            @endif
            @if(in_array($op->status,['purchased','shipped'],true))
                <p><a class="text-link" href="{{ \App\Services\Marketplace\MarketplaceLabels::tracking($op->result['tracking'])['url'] }}" rel="noreferrer">Track {{ $op->result['tracking'] }}</a></p>
                <a class="button" target="_blank" rel="noopener" href="{{ route('marketplace.public.maker.labels.print',[$maker->id,$order->id,$index]) }}">Open printable PDF</a>
                <p class="help">Print at actual size on 4 &times; 6 or letter paper. Reprinting is free.</p>
                @if($op->result['refund'] === 'rejected')
                    <p>The carrier declined the void. Contact support before using this label.</p>
                @elseif($op->status === 'purchased' && ! $op->result['refund'] && in_array($op->result['status'],['pre_transit','unknown'],true))
                    <details><summary>Void this unused label</summary>
                        <form action="{{ $update }}" method="post">@csrf
                            <input type="hidden" name="index" value="{{ $index }}">
                    @if($box['quote'])<input type="hidden" name="quote" value="{{ $box['quote']->uuid }}">@endif
                            <label><input type="checkbox" name="confirm" value="1" required> This box has not shipped. I will not use the label.</label>
                            <p>Once FedEx confirms the void, you can request a new price for this box. Void all labels before shipping separately.</p>
                            <button class="button secondary" name="action" value="void">Request void</button>
                        </form>
                    </details>
                @endif
            @elseif($op->status === 'sending')
                <p role="status">Waiting for FedEx. Refresh to check the original shipment without buying another label.</p>
            @elseif($op->status === 'void_pending')
                <p role="status">Do not use this label. Your credit will appear when FedEx confirms the void.</p>
            @elseif($op->status === 'voided')
                <p>Postage credited. Discard this label.</p>
            @else
                <p>No postage was purchased. Ship separately and add tracking in Orders.</p>
            @endif
            @unless(in_array($op->status,['unused','voided'],true))
                <form action="{{ $update }}" method="post">@csrf
                    <input type="hidden" name="index" value="{{ $index }}">
                    @if($box['quote'])<input type="hidden" name="quote" value="{{ $box['quote']->uuid }}">@endif
                    <button class="button secondary" name="action" value="refresh">Refresh carrier status</button>
                </form>
            @endunless
        @endif
    </section>
@endforeach
@if($ready)
    <form class="panel" action="{{ $update }}" method="post">@csrf
        <h2>Ready to hand off?</h2>
        <label><input type="checkbox" name="confirm" value="1" required> I handed every box to FedEx.</label>
        <button class="button" name="action" value="ship">Mark shipped &amp; share tracking</button>
    </form>
@endif
@endsection
