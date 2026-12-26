@extends('marketplace.management-layout', ['consoleRole' => 'operator', 'consoleBase' => route('marketplace.operator.index'), 'consoleContext' => 'Marketplace operations'])
@section('title', 'Pickup operations')
@section('content')
<div class="page-shell"><h1>Pickup operations</h1>
<a class="button secondary compact" href="{{ route('marketplace.operator.pickup.disputes') }}">Review pickup disputes</a>
<section class="panel"><h2>Verified organizer</h2>
@if($claims->isNotEmpty())
<form class="stack" method="post" action="{{ route('marketplace.operator.pickup.program') }}">@csrf
<label>Event and organizer<select name="assignment_id">@foreach($claims as $claim)<option value="{{ $claim->id }}">{{ $claim->market->name }} · {{ $claim->identity->email }}</option>@endforeach</select></label>
<div><button class="button" name="enabled" value="1">Enable reservations</button><button class="text-button" name="enabled" value="0">Close new reservations</button></div></form>
@else<p>No eligible verified event assignments.</p>@endif
</section>
<section class="panel" id="resolutions"><h2>Order resolutions</h2>
@forelse($reviews as $review)<p><a class="text-link" href="{{ route('marketplace.operator.index', ['tab'=>'orders','order'=>$review->line->order_id]) }}">{{ $review->line->order->number }} · {{ $review->line->title }}</a> · {{ str_replace('_',' ',$review->status) }}</p>
@if($review->status === 'refund_review')
    @if(isset($review->private_details['cancelled_at']) && $review->resolve_at->isPast())
        <p>Cancelled market. Check the original payment and refund this item if still owed.</p>
    @else
        <p>The maker requested a refund for this item. Review the original order and use its refund workflow to reconcile the payment.</p>
    @endif
@elseif($review->status === 'shipping_requested' && $review->canArrange())
    @if($review->line->order->heldForPickupChange())<p>Confirm the shipping change with this maker and their customer. Review the order hold before inviting the customer to pay the quote.</p>@endif
    <p class="preserve-lines">Requested shipping address: {{ $review->private_details['customer_request'] }}</p>
    <p>Create a customer-paid shipping invoice in this order’s original merchant account, including applicable taxes. Record <strong>{{ $review->private_details['shipping_key'] }}</strong> in the Stripe or Shopify <code>mm_pickup_reference</code> field or PayPal invoice reference. Wait for the customer to accept through their order.</p>
    <form class="inline-actions" method="post" action="{{ route('marketplace.operator.pickup.quote', $review->order_line_id) }}">@csrf
    <label>Provider invoice ID<input name="invoice_id" required maxlength="110"></label><button class="button">Verify and share quote</button></form>
@elseif(in_array($review->status, ['alternative_confirmed','shipping_offered'], true))
    <p>Review each item on the paid order before clearing the pickup hold. Record the agreed pickup details or the change to shipping in the order.</p>
@elseif($review->status === 'shipping_invoice_review')
    <p>Review shipping invoice {{ $review->private_details['invoice']['id'] }} with the original provider. Void the unused invoice there. Its confirmed cancellation releases the original no-show refund.</p>
@elseif($review->status === 'shipping_payment_review')
    <p>A shipping payment arrived before customer confirmation. Reconcile it with the buyer before closing their original pickup.</p>
@endif
@empty<p>No pickup resolutions are waiting.</p>@endforelse
{{ $reviews->links('marketplace.partials.pagination') }}
</section>
<section class="panel"><h2>Recent verified handoffs</h2>
@forelse($handoffs as $handoff)<p>{{ $handoff->line->order->number }} · {{ $handoff->line->title }} · collected by {{ $handoff->private_details['collector'] }} on {{ $handoff->collected_at->timezone($handoff->terms['timezone'])->format('M j, g:i a T') }}.</p>@empty<p>No code-verified event pickups have been collected yet.</p>@endforelse
</section>
<section class="panel"><h2>Weekly organizer payouts</h2>
<p>Review completed weeks ending Sunday in South Carolina. Confirm the external payment before recording its reference.</p>
@foreach($pending as $row)<form class="inline-actions" method="post" action="{{ route('marketplace.operator.pickup.statements') }}">@csrf
    <input type="hidden" name="identity_id" value="{{ $row->identity_id }}"><strong>Organizer #{{ $row->identity_id }} · ${{ number_format($row->amount_cents / 100,2) }}</strong>
    <label>Week ending<input type="date" name="week_ending" required></label><button class="button compact">Review and approve</button>
</form>@endforeach
@forelse($statements as $statement)
<article><h3>{{ $statement->identity->email }} · {{ $statement->week_ending->format('M j, Y') }}</h3>
<strong>${{ number_format($statement->amount_cents / 100,2) }}</strong> · {{ ucfirst($statement->status) }}
@if($statement->status === 'approved')
<form method="post" action="{{ route('marketplace.operator.pickup.refresh', $statement->id) }}">@csrf<button class="text-button">Review current returns before payment</button></form>
<form class="inline-actions" method="post" action="{{ route('marketplace.operator.pickup.paid', $statement->id) }}">@csrf
<input type="hidden" name="amount_cents" value="{{ $statement->amount_cents }}">
<label>External payment reference<input name="reference" maxlength="180" required></label><button class="button compact">Record sent payment</button></form>@endif</article>
@empty<p>No statements have been approved yet.</p>@endforelse
{{ $statements->links('marketplace.partials.pagination') }}</section></div>
@endsection
