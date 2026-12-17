@extends('marketplace.layout')
@section('title','Booth payments')
@section('content')
<div class="page-shell" style="max-width:70rem">
    @include('marketplace.partials.organizer-tools', ['deskPage'=>'payments'])
    <p class="eyebrow">{{ $market->name }} · {{ $market->dateLabel() }}</p>
    <h1>Booth payments</h1>
    @if($market->status === 'published' && $market->ends_at->isFuture())
        <details class="panel" id="redeem-perk">
            <summary><strong>Redeem a customer perk</strong></summary>
            <p>Use the code on the customer’s phone. Hand over the perk only after you see confirmation.</p>
            <form method="post" class="stack" action="{{ route('marketplace.public.organizer.perks.redeem', $market->id) }}">@csrf
                <label>Private code<input name="code" maxlength="48" required autocomplete="off" spellcheck="false" autocapitalize="characters" placeholder="XXXX XXXX XXXX XXXX XXXX"></label>
                <button class="button">Redeem once</button>
            </form>
        </details>
    @endif
    <section class="panel">
        <h2>Everbranch Pay</h2>
        @if(!$available)
            <p>Square invoicing is awaiting setup. You can track fees, waivers and payments collected elsewhere in the vendor desk.</p>
        @elseif($binding)
            <p>Connected to your Square location ending in {{ substr($binding->payload['location'],-4) }}. Create an invoice from a vendor’s accepted reservation.</p>
        @else
            <p>Collect fees directly into the market’s Square account. Square processing fees apply separately.</p>
            <form method="post">@csrf<button class="button" name="action" value="connect">Connect Everbranch Pay</button></form>
        @endif
        <div class="inline-actions">
            <a class="ms-link text-link" href="{{ route('marketplace.public.organizer.vendors',['marketId'=>$market->id,'filter'=>'unpaid']) }}#records">Unpaid balances</a>
            <a class="ms-link text-link" href="{{ route('marketplace.public.organizer.vendors',$market->id) }}#records">Record a payment or waiver</a>
        </div>
        @if($records->count())
        @php
            $deskPhoto = app(\App\Services\Marketplace\MarketCovers::class)->display($market, 'card')['src'];
        @endphp
        <div class="mm-main organizer-records">
        <section class="ms-directory" data-desk-records>
        <div class="ms-sheet">
            <div class="ms-captions" aria-hidden="true"><span>Vendor</span><span>Invoice</span><span>Received</span><span>Invoiced</span></div>
        @foreach($records as $invoice)
            <details class="mm-record" data-mm-detail="invoice-{{ $invoice->id }}" id="invoice-{{ $invoice->id }}">
                <summary>
                    <span class="ms-item">
                        @include('marketplace.partials.sales-image', ['photo'=>$deskPhoto, 'fallback'=>'fees'])
                        <span><strong>{{ $invoice->details['vendor'] }}</strong><small>{{ $invoice->created_at->timezone($market->timezone)->format('M j, Y') }}</small></span>
                    </span>
                    <span><span class="ms-pill">{{ ucfirst(str_replace('_',' ',$invoice->state)) }}</span></span>
                    <span>{{ '$'.number_format(($invoice->received_cents-$invoice->refunded_cents)/100,2) }} received</span>
                    <span class="ms-money">{{ '$'.number_format($invoice->amount_cents/100,2) }}</span>
                </summary>
                <div class="mm-record-body">
            <article class="panel">
                <h3>{{ $invoice->details['vendor'] }} · {{ ucfirst(str_replace('_',' ',$invoice->state)) }}</h3>
                <p>${{ number_format(($invoice->received_cents - $invoice->refunded_cents)/100,2) }} received of ${{ number_format($invoice->amount_cents/100,2) }} · ${{ number_format($invoice->refunded_cents/100,2) }} returned</p>
                @if($available && $invoice->details['identity_id']===$identity->id)
                    <form method="post" class="stack">@csrf
                        <input type="hidden" name="invoice_id" value="{{ $invoice->id }}">
                        @if($invoice->provider_invoice)<button class="button compact secondary" name="action" value="verify">Check Square</button>@endif
                        @if($invoice->state === 'review' && $invoice->created_at->gt(now()->subHour()))
                            <button class="button compact" name="action" value="retry">Reconcile original request</button>
                        @endif
                        @if($invoice->state==='open' && !$invoice->received_cents)
                            <label><input type="checkbox" name="cancel_invoice" value="1"> Close the unpaid invoice and disable its payment link.</label>
                            <button class="text-button" name="action" value="cancel">Cancel invoice</button>
                        @endif
                    </form>
                @endif
            </article>
                </div>
            </details>
        @endforeach
        </div>
        </section>
        </div>
        {{ $records->links('marketplace.partials.pagination') }}
        @endif
    </section>
    @php
        $money = \App\Services\Marketplace\MarketCloseout::money(...);
        $payers = \App\Services\Marketplace\BoothFees::PAYERS;
        $legacy = ($quote['terms'] ?? 'pilot-1') === 'pilot-1';
    @endphp
    <section class="panel" id="booking-fees">
        <span class="eyebrow">{{ $quote['enrolled'] ? 'Enrolled' : 'Optional' }} · {{ $quote['discount'] ? 'Everbranch' : 'Standard' }} pilot</span>
        <h2>{{ $quote['free'] ? 'Your first event is free' : $money($quote['cents']).' estimated booking fees' }}</h2>
        @if(!$quote['free'])
            <p>{{ $quote['paid'] }} paid, confirmed booths · {{ $money($quote['cap']) }} event cap</p>
            @if($legacy)
                <p>Your original rate is {{ $money($quote['discount'] ? 75 : 100) }} per booth. Waived booths are free.</p>
            @else
                <p><strong>{{ rtrim(rtrim(number_format($quote['bps']/100,2), '0'), '.') }}% online</strong>{{ $quote['enrolled'] ? ' · '.$payers[$quote['payer']] : '' }}.
                    The organizer covers {{ $money($quote['offline_cents']) }} per booth paid elsewhere. Waived booths are free.</p>
                <p>At closeout, everyone shares any credit above the cap in proportion to their fee. Square processing is separate.</p>
                @if($quote['gross'] > $quote['cap'])
                    <details>
                        <summary>Estimated credits · {{ $money($quote['vendor_credit']) }} vendors · {{ $money($quote['organizer_credit']) }} organizer</summary>
                        <p>{{ $money($quote['gross']) }} before the cap. No credits have been issued.</p>
                        @foreach($credits as $id => $row)
                            <p>{{ $names[$id] ?? 'Booth #'.$id }} · {{ $money($row['vendor']) }} fee · {{ $money($row['vendor_credit']) }} credit</p>
                        @endforeach
                    </details>
                @endif
                @if($closeout && $closeout->result['rows'] !== $quote['rows'])
                    <p role="alert">Payments changed. Save the final day again to update the booking estimate.</p>
                @endif
            @endif
        @endif
        <p>Estimates only. Square invoices collect booth rent without a platform fee.</p>
        @if(!$quote['enrolled'] && $market->starts_at->isFuture() && in_array($market->status,['draft','published']))
            <form method="post" class="stack">@csrf
                <input type="hidden" name="maximum" value="{{ $quote['cap'] }}">
                <input type="hidden" name="fingerprint" value="{{ $quote['fingerprint'] }}">
                @if($quote['cap'] && $quote['bps'])
                    <label>Online booking fee
                        <select name="payer" required>
                            @foreach($payers as $value => $label)
                                <option value="{{ $value }}" @selected($value === $quote['payer'])>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                @else
                    <input type="hidden" name="payer" value="{{ $quote['payer'] }}">
                @endif
                <label><input type="checkbox" name="agree" value="1" required> Lock these rates for this event. No charge today.</label>
                <button class="button secondary" name="action" value="enroll">Enroll this event</button>
            </form>
        @endif
    </section>
    @if($sandbox)
        <details class="panel">
            <summary>Square Sandbox · Test bookings</summary>
            <p>Use fictional vendors only. Each vendor reviews the fee and authorizes the test from their private invitation. No real money moves.</p>
            @if($organizerCredit)
                <p role="status"><strong>Organizer credit · {{ $money($organizerCredit) }}</strong> · Review separately. Vendor card refunds exclude your share.</p>
            @endif
            @foreach($testVendors as $testVendor)
                @php($parts = \App\Services\Marketplace\BoothFees::charge($quote, $testVendor->fee_cents, true))
                <p>{{ $testVendor->name }} · {{ $money($testVendor->fee_cents) }} rent + {{ $money($parts['vendor']) }} vendor fee · {{ $money($parts['organizer']) }} from organizer</p>
            @endforeach
            @foreach($testCredits as $credit)
                <p>Vendor #{{ $credit->payload['vendor_id'] }} · {{ $money($credit->payload['cents']) }} credit · {{ ucfirst($credit->status) }}</p>
                @if($credit->status !== 'refunded' && $market->ends_at->isPast())
                    <form method="post" class="stack">@csrf
                        <input type="hidden" name="credit_id" value="{{ $credit->id }}">
                        <label><input type="checkbox" name="test" value="1" required> Return the excess test fee</label>
                        <button class="button secondary" name="action" value="sandbox-refund">Test refund</button>
                    </form>
                @endif
            @endforeach
        </details>
    @endif
</div>
@endsection
