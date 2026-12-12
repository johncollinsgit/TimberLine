@extends('marketplace.layout')
@section('title','Booth payments')
@section('content')
<div class="page-shell narrow">
    <a class="text-link" href="{{ route('marketplace.public.organizer.vendors',$market->id) }}">← Vendor desk</a>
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
        @foreach($records as $invoice)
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
        @endforeach
        {{ $records->links('marketplace.partials.pagination') }}
    </section>
    <section class="panel">
        <span class="eyebrow">Optional organizer pilot</span>
        <h2>{{ $quote['free'] ? 'Your first event is free' : 'Your event estimate' }}</h2>
        <p>Pay $1 per fully paid, confirmed booth, up to $40 per event. Paid Everbranch members with verified billing pay 75¢ per booth, up to $30. Waived spaces are free.</p>
        <p>{{ $quote['paid'] }} paid booths · <strong>${{ number_format($quote['cents']/100,2) }}</strong> estimated · ${{ number_format($quote['cap']/100,2) }} maximum</p>
        @if($quote['enrolled'])
            <p>You’re enrolled. This estimate is separate from the fees vendors pay you.</p>
        @elseif($market->starts_at->isFuture() && in_array($market->status,['draft','published']))
            <form method="post" class="stack">@csrf
                <input type="hidden" name="maximum" value="{{ $quote['cap'] }}">
                <label><input type="checkbox" name="agree" value="1" required> I agree to this event’s pilot price and maximum. I’ll review the total before paying.</label>
                <button class="button secondary" name="action" value="enroll">Enroll this event</button>
            </form>
        @endif
    </section>
</div>
@endsection
